<?php

declare(strict_types=1);

namespace App\Controller\Frontend;

use App\Console\Command\Migrate\AzuraCastInspectCommand;
use App\Container\EnvironmentAwareTrait;
use App\Http\Response;
use App\Http\ServerRequest;
use Psr\Http\Message\ResponseInterface;
use Symfony\Component\Process\Process;

/**
 * Minimal token-protected migration wizard. Designed to be reached by public
 * IP on the staging ports before the final cutover.
 */
final class MigrationWizardAction
{
    use EnvironmentAwareTrait;

    public function __invoke(ServerRequest $request, Response $response): ResponseInterface
    {
        $token = getenv('MCAST_MIGRATION_TOKEN') ?: trim((string)@file_get_contents('/var/azuracast/migration_token'));
        if ('' === $token) {
            return $response->withStatus(503)->write($this->page(
                'Migração indisponível',
                '<p>Defina <code>MCAST_MIGRATION_TOKEN</code> ou crie <code>/var/azuracast/migration_token</code> antes de usar o wizard.</p>'
            ));
        }

        $provided = (string)(
            $request->getParsedBody()['token']
            ?? ($request->getHeaderLine('X-Migration-Token') ?: null)
            ?? $request->getCookieParams()['mcast_mig_token']
            ?? ''
        );
        if (!hash_equals($token, $provided)) {
            return $response->withStatus(403)->write($this->page(
                'Acesso negado',
                '<form method="post"><label>Token de migração<input type="password" name="token" required autofocus></label><button type="submit">Entrar</button></form>'
            ));
        }

        $isHttps = 'https' === strtolower((string)$request->getUri()->getScheme())
            || 'https' === strtolower(trim((string)$request->getHeaderLine('X-Forwarded-Proto')));
        $cookieHeader = 'mcast_mig_token=' . rawurlencode($token)
            . '; Path=/migrate; HttpOnly; SameSite=Strict'
            . ($isHttps ? '; Secure' : '');
        $response = $response->withAddedHeader('Set-Cookie', $cookieHeader);

        $query = $request->getQueryParams();
        $uploadId = preg_replace('/[^a-f0-9]/', '', (string)($query['upload_id'] ?? '')) ?? '';
        $isMutating = $request->isPost() || !empty($query['upload_chunk']) || !empty($query['upload_complete']);
        $admissionLock = null;
        if ($isMutating) {
            @mkdir('/var/azuracast/migrations', 0750, true);
            $admissionLock = @fopen('/var/azuracast/migrations/.admission.lock', 'c') ?: @fopen('/var/azuracast/migrations/.admission.lock', 'r');
            $admissionAcquired = is_resource($admissionLock) && @flock($admissionLock, LOCK_SH | LOCK_NB);
            if (!$admissionAcquired || is_file('/var/azuracast/migrations/.cutover_in_progress')) {
                if (is_resource($admissionLock)) {
                    if ($admissionAcquired) {
                        @flock($admissionLock, LOCK_UN);
                    }
                    @fclose($admissionLock);
                }
                $cutoverMsg = 'Cutover em andamento. Aguarde a conclusão antes de iniciar novas migrações.';
                if (!empty($query['upload_chunk']) || !empty($query['upload_complete'])) {
                    return $response->withStatus(503)->withJson(['error' => $cutoverMsg]);
                }
                return $response->withStatus(503)->write($this->page('Cutover em andamento', '<p class="err">' . $cutoverMsg . '</p>'));
            }
            register_shutdown_function(static function () use ($admissionLock): void {
                if (is_resource($admissionLock)) {
                    @flock($admissionLock, LOCK_UN);
                    @fclose($admissionLock);
                }
            });
        }
        if (!empty($query['upload_chunk']) && '' !== $uploadId) {
            $chunk = (int)($query['chunk'] ?? -1);
            if ($chunk < 0 || $chunk > 10000) {
                return $response->withStatus(422)->withJson(['error' => __('Invalid chunk index.')]);
            }
            $partRoot = '/var/azuracast/migrations/.uploads';
            @mkdir($partRoot, 0775, true);
            // Clean stale upload dirs older than 24h while respecting active per-upload locks
            // and never unlinking .lock inodes that other processes may be waiting on.
            foreach (glob($partRoot . '/*') ?: [] as $stale) {
                if (!is_dir($stale) || @filemtime($stale) >= time() - 86400) {
                    continue;
                }
                $staleLock = @fopen($partRoot . '/' . basename($stale) . '.lock', 'c');
                if (is_resource($staleLock) && @flock($staleLock, LOCK_EX | LOCK_NB)) {
                    try {
                        if (is_dir($stale) && @filemtime($stale) < time() - 86400) {
                            $this->removeTree($stale);
                        }
                    } finally {
                        @flock($staleLock, LOCK_UN);
                        @fclose($staleLock);
                    }
                } elseif (is_resource($staleLock)) {
                    @fclose($staleLock);
                }
            }

            $uploadDir = $partRoot . '/' . $uploadId;
            @mkdir($uploadDir, 0775, true);
            $lockFp = @fopen($partRoot . '/' . $uploadId . '.lock', 'c');
            if (is_resource($lockFp)) {
                @flock($lockFp, LOCK_EX);
            }
            try {
                $body = (string)$request->getBody();
                $chunkLen = strlen($body);
                if ($chunkLen > 16 * 1024 * 1024) {
                    return $response->withStatus(413)->withJson(['error' => __('Chunk exceeds the 16 MB limit.')]);
                }
                $chunkFile = $uploadDir . '/' . $chunk . '.part';
                $incomingHash = hash('sha256', $body);
                if (is_file($chunkFile)) {
                    $existingHash = @hash_file('sha256', $chunkFile);
                    if (is_string($existingHash) && hash_equals($existingHash, $incomingHash)) {
                        return $response->withJson(['ok' => true, 'chunk' => $chunk, 'bytes' => $chunkLen, 'idempotent' => true]);
                    }
                    return $response->withStatus(409)->withJson(['error' => __('Content conflict for chunk ') . $chunk . '.']);
                }

                $maxGlobalBytes = (int)(getenv('MCAST_MIGRATION_MAX_UPLOAD_BYTES') ?: (2 * 1024 * 1024 * 1024));
                $quotaLock = @fopen($partRoot . '/.quota.lock', 'c');
                if (!is_resource($quotaLock) || !@flock($quotaLock, LOCK_EX)) {
                    if (is_resource($quotaLock)) {
                        @fclose($quotaLock);
                    }
                    return $response->withStatus(503)->withJson(['error' => __('Could not acquire the global quota lock. Please try again.')]);
                }
                try {
                    $uploadBytes = $chunkLen;
                    foreach (glob($uploadDir . '/*.part') ?: [] as $existingPart) {
                        $uploadBytes += (int)@filesize($existingPart);
                    }
                    $activeReservations = $this->loadActiveQuotaReservations($partRoot);
                    $globalBytes = $chunkLen + $this->computeGlobalUploadBytes($partRoot, $activeReservations);
                    if ($uploadBytes > $maxGlobalBytes || $globalBytes > $maxGlobalBytes) {
                        return $response->withStatus(413)->withJson(['error' => __('Global upload limit exceeded.')]);
                    }

                    $tmpChunk = $chunkFile . '.tmp.' . getmypid();
                    if (false === @file_put_contents($tmpChunk, $body) || !@rename($tmpChunk, $chunkFile)) {
                        @unlink($tmpChunk);
                        return $response->withStatus(500)->withJson(['error' => __('Failed to write upload chunk.')]);
                    }
                } finally {
                    if (is_resource($quotaLock)) {
                        @flock($quotaLock, LOCK_UN);
                        @fclose($quotaLock);
                    }
                }
                return $response->withJson(['ok' => true, 'chunk' => $chunk, 'bytes' => $uploadBytes, 'global_bytes' => $globalBytes]);
            } finally {
                if (is_resource($lockFp)) {
                    @flock($lockFp, LOCK_UN);
                    @fclose($lockFp);
                }
            }
        }

        if (!empty($query['upload_complete']) && '' !== $uploadId) {
            $partRoot = '/var/azuracast/migrations/.uploads';
            $uploadDir = $partRoot . '/' . $uploadId;
            if (!is_dir($uploadDir)) {
                return $response->withStatus(422)->withJson(['error' => __('Upload not found.')]);
            }
            $lockFp = @fopen($partRoot . '/' . $uploadId . '.lock', 'c');
            if (is_resource($lockFp)) {
                @flock($lockFp, LOCK_EX);
            }
            try {
                $stateFile = $uploadDir . '/complete.json';
                $existingState = is_file($stateFile) ? json_decode((string)@file_get_contents($stateFile), true) : null;
                if (is_array($existingState) && ($existingState['status'] ?? '') === 'queued' && !empty($existingState['job_id'])) {
                    $existingJobId = (string)$existingState['job_id'];
                    $existingJobDir = '/var/azuracast/migrations/' . $existingJobId;
                    $jobData = is_file($existingJobDir . '/job.json')
                        ? json_decode((string)@file_get_contents($existingJobDir . '/job.json'), true)
                        : null;
                    $realStatus = is_array($jobData) ? (string)($jobData['status'] ?? 'queued') : 'queued';
                    // Only reconcile worker dispatch if the job is still queued; never re-dispatch terminal jobs.
                    if ('queued' === $realStatus) {
                        $this->dispatchWorkerIfNeeded($existingJobDir, $existingJobId);
                    }
                    $payload = [
                        'ok' => true,
                        'job' => $existingJobId,
                        'status' => $realStatus,
                        'idempotent' => true,
                    ];
                    if (is_array($jobData) && !empty($jobData['error'])) {
                        $payload['job_error'] = (string)$jobData['error'];
                    }
                    return $response->withJson($payload);
                }

                $body = (array)$request->getParsedBody();
                $expectedChunks = (int)($body['total_chunks'] ?? 0);
                $expectedSize = (int)($body['total_size'] ?? 0);
                if ($expectedChunks <= 0) {
                    return $response->withStatus(422)->withJson(['error' => __('Incomplete upload: invalid total_chunks.')]);
                }

                $actualSize = 0;
                $orderedParts = [];
                for ($i = 0; $i < $expectedChunks; $i++) {
                    $pFile = $uploadDir . '/' . $i . '.part';
                    if (!is_file($pFile)) {
                        // Preserve valid received parts so the client can retry only missing chunks.
                        return $response->withStatus(422)->withJson(['error' => __('Incomplete upload: missing chunk ') . $i . '.']);
                    }
                    $actualSize += (int)filesize($pFile);
                    $orderedParts[] = $pFile;
                }
                $maxGlobalBytes = (int)(getenv('MCAST_MIGRATION_MAX_UPLOAD_BYTES') ?: (2 * 1024 * 1024 * 1024));
                if ($actualSize > $maxGlobalBytes) {
                    return $response->withStatus(413)->withJson(['error' => __('Backup exceeds the allowed size limit.')]);
                }
                if ($expectedSize > 0 && $actualSize !== $expectedSize) {
                    return $response->withStatus(422)->withJson(['error' => __('Incomplete upload: size mismatch.')]);
                }
                $maxAssemblyBytes = (int)(getenv('MCAST_MIGRATION_MAX_ASSEMBLY_BYTES') ?: ($maxGlobalBytes * 2));
                $quotaLock = @fopen($partRoot . '/.quota.lock', 'c');
                if (!is_resource($quotaLock) || !@flock($quotaLock, LOCK_EX)) {
                    if (is_resource($quotaLock)) {
                        @fclose($quotaLock);
                    }
                    return $response->withStatus(503)->withJson(['error' => __('Could not acquire the global quota lock. Please try again.')]);
                }
                try {
                    $activeReservations = $this->loadActiveQuotaReservations($partRoot);
                    $globalBytes = $this->computeGlobalUploadBytes($partRoot, $activeReservations, $uploadId) + $actualSize;
                    if ($globalBytes > $maxAssemblyBytes) {
                        $this->saveQuotaReservations($partRoot, $activeReservations);
                        return $response->withStatus(413)->withJson(['error' => __('Insufficient global space to assemble the backup.')]);
                    }
                    $activeReservations[$uploadId] = [
                        'bytes' => $actualSize,
                        'pid' => getmypid(),
                        'created_at' => time(),
                    ];
                    $this->saveQuotaReservations($partRoot, $activeReservations);
                } finally {
                    if (is_resource($quotaLock)) {
                        @flock($quotaLock, LOCK_UN);
                        @fclose($quotaLock);
                    }
                }

                try {
                // Durable idempotent job_id reservation before assembly/enqueue.
                $reservedJobId = (is_array($existingState) && !empty($existingState['job_id']))
                    ? (string)$existingState['job_id']
                    : bin2hex(random_bytes(12));
                $tmpState = $stateFile . '.tmp.' . getmypid();
                @file_put_contents($tmpState, json_encode(['status' => 'reserved', 'job_id' => $reservedJobId, 'updated_at' => time()]));
                @rename($tmpState, $stateFile);

                $assembled = $uploadDir . '/assembled.zip';
                @unlink($assembled);
                $outFp = @fopen($assembled, 'wb');
                if (false === $outFp) {
                    return $response->withStatus(500)->withJson(['error' => __('Failed to assemble the backup.')]);
                }
                try {
                    foreach ($orderedParts as $pFile) {
                        $inFp = @fopen($pFile, 'rb');
                        if (false === $inFp) {
                            throw new \RuntimeException('Falha ao ler parte do backup.');
                        }
                        stream_copy_to_stream($inFp, $outFp);
                        fclose($inFp);
                    }
                } finally {
                    fclose($outFp);
                }

                try {
                    $jobId = $this->queueZip($assembled, [
                        'station' => (string)($body['station'] ?? ''),
                        'source_station' => (string)($body['source_station'] ?? ''),
                        'media_path' => (string)($body['media_path'] ?? ''),
                        'execute' => !empty($body['execute']),
                        'import_users' => !empty($body['import_users']),
                        'import_history' => !empty($body['import_history']),
                        'include_admin_roles' => !empty($body['include_admin_roles']),
                        'create_station' => !empty($body['create_station']),
                        'scan_media' => !empty($body['scan_media']),
                    ], $reservedJobId);
                } catch (\Throwable $e) {
                    @unlink($assembled);
                    return $response->withStatus(422)->withJson(['error' => $e->getMessage()]);
                }

                // Mark durable completion and clean up assembled + part files (keep complete.json for idempotent retries).
                $tmpState2 = $stateFile . '.tmp.' . getmypid();
                @file_put_contents($tmpState2, json_encode(['status' => 'queued', 'job_id' => $jobId, 'updated_at' => time()]));
                @rename($tmpState2, $stateFile);
                @unlink($assembled);
                foreach ($orderedParts as $pFile) {
                    @unlink($pFile);
                }
                $jobDataNow = is_file('/var/azuracast/migrations/' . $jobId . '/job.json')
                    ? json_decode((string)@file_get_contents('/var/azuracast/migrations/' . $jobId . '/job.json'), true)
                    : null;
                $realStatusNow = is_array($jobDataNow) ? (string)($jobDataNow['status'] ?? 'queued') : 'queued';
                return $response->withJson(['ok' => true, 'job' => $jobId, 'status' => $realStatusNow]);
                } finally {
                    $this->releaseQuotaReservation($partRoot, $uploadId);
                }
            } finally {
                if (is_resource($lockFp)) {
                    @flock($lockFp, LOCK_UN);
                    @fclose($lockFp);
                }
            }
        }

        $jobId = preg_replace('/[^a-f0-9]/', '', (string)($query['job'] ?? '')) ?? '';
        if ('' !== $jobId) {
            return $response->write($this->jobPage($jobId));
        }

        // Uploaded backup: extract, queue a background job and redirect to status.
        if ($request->isPost()) {
            $uploaded = $request->getUploadedFiles()['backup'] ?? null;
            if ($uploaded && $uploaded->getError() === UPLOAD_ERR_OK) {
                $zipPath = '/var/azuracast/migrations/.upload-' . bin2hex(random_bytes(8)) . '.zip';
                @mkdir('/var/azuracast/migrations', 0775, true);
                $uploaded->moveTo($zipPath);
                try {
                    $body = (array)$request->getParsedBody();
                    $jobId = $this->queueZip($zipPath, [
                        'station' => (string)($body['station'] ?? ''),
                        'source_station' => (string)($body['source_station'] ?? ''),
                        'media_path' => (string)($body['media_path'] ?? ''),
                        'execute' => !empty($body['execute']),
                        'import_users' => !empty($body['import_users']),
                        'import_history' => !empty($body['import_history']),
                        'include_admin_roles' => !empty($body['include_admin_roles']),
                        'create_station' => !empty($body['create_station']),
                        'scan_media' => !empty($body['scan_media']),
                    ]);
                    return $response->withHeader('Location', '/migrate?job=' . $jobId)->withStatus(302);
                } catch (\Throwable $e) {
                    @unlink($zipPath);
                    return $response->withStatus(422)->write($this->page('Falha no backup', '<p class="err">' . htmlspecialchars($e->getMessage()) . '</p><p><a href="/migrate">Voltar</a></p>'));
                }
            }
        }

        $output = '';
        $error = '';
        $values = [
            'station' => (string)($request->getParsedBody()['station'] ?? ''),
            'source_dsn' => (string)($request->getParsedBody()['source_dsn'] ?? ''),
            'source_user' => (string)($request->getParsedBody()['source_user'] ?? ''),
            'source_password' => (string)($request->getParsedBody()['source_password'] ?? ''),
            'source_station' => (string)($request->getParsedBody()['source_station'] ?? ''),
            'media_source' => (string)($request->getParsedBody()['media_source'] ?? ''),
            'execute' => !empty($request->getParsedBody()['execute']),
            'import_users' => !empty($request->getParsedBody()['import_users']),
            'import_history' => !empty($request->getParsedBody()['import_history']),
            'include_admin_roles' => !empty($request->getParsedBody()['include_admin_roles']),
            'create_station' => !empty($request->getParsedBody()['create_station']),
            'scan_media' => !empty($request->getParsedBody()['scan_media']),
        ];

        if ($request->isPost() && '' !== $values['station'] && '' !== $values['source_dsn']) {
            if ('' !== $values['media_source']) {
                $rawMedia = $values['media_source'];
                $stationsRoot = realpath('/var/azuracast/stations');
                $realMedia = (!str_contains($rawMedia, "\0") && !str_contains($rawMedia, '..'))
                    ? realpath($rawMedia)
                    : false;
                if (
                    false === $realMedia
                    || !is_dir($realMedia)
                    || false === $stationsRoot
                    || !str_starts_with(rtrim($realMedia, '/') . '/', rtrim($stationsRoot, '/') . '/')
                ) {
                    $error = 'Pasta de mídia inválida: deve existir dentro de /var/azuracast/stations/.';
                    return $response->withStatus(422)->write($this->page('Migração AzuraCast -> MCast', $this->form($values, $output, $error, $provided)));
                }
                $values['media_source'] = $realMedia;
            }

            @mkdir('/var/azuracast/migrations', 0775, true);
            $lock = @fopen('/var/azuracast/migrations/.lock', 'c');
            if (false === $lock || !flock($lock, LOCK_EX | LOCK_NB)) {
                if (is_resource($lock)) {
                    fclose($lock);
                }
                $error = 'Outro job de migração está em execução. Aguarde a conclusão e tente novamente.';
                return $response->withStatus(409)->write($this->page('Migração AzuraCast -> MCast', $this->form($values, $output, $error, $provided)));
            }

            $phpBinary = is_executable('/usr/local/bin/php') ? '/usr/local/bin/php' : (PHP_BINDIR . '/php');
            $args = [
                $phpBinary,
                $this->environment->getBaseDirectory() . '/backend/bin/console',
                'mcast:migrate:azuracast',
                $values['station'],
                '--source-dsn=' . $values['source_dsn'],
                '--source-user=' . $values['source_user'],
            ];
            foreach (['source_station' => '--source-station=', 'media_source' => '--media-source='] as $key => $flag) {
                if ('' !== $values[$key]) {
                    $args[] = $flag . $values[$key];
                }
            }
            if ($values['execute']) {
                $args[] = '--execute';
                $args[] = '--allow-existing';
            }
            if ($values['import_users']) {
                $args[] = '--import-users';
            }
            if ($values['import_history']) {
                $args[] = '--import-history';
            }
            if ($values['include_admin_roles']) {
                $args[] = '--include-admin-roles';
            }
            if ($values['create_station']) {
                $args[] = '--create-station';
            }
            if ($values['scan_media']) {
                $args[] = '--scan-media';
            }

            try {
                $process = new Process(
                    $args,
                    $this->environment->getBaseDirectory(),
                    ['MCAST_SOURCE_PASSWORD' => $values['source_password']],
                    null,
                    3600
                );
                $process->run();
                $output = mb_substr($process->getOutput() . $process->getErrorOutput(), 0, 20000);
                if (!$process->isSuccessful()) {
                    $error = 'O comando terminou com código ' . $process->getExitCode() . '.';
                }
            } catch (\Throwable $e) {
                $error = 'Falha ao executar a migração: ' . $e->getMessage();
            } finally {
                flock($lock, LOCK_UN);
                fclose($lock);
            }
        }

        return $response->write($this->page('Migração AzuraCast → MCast', $this->form($values, $output, $error, $provided)));
    }

    private function queueZip(string $zipPath, array $fields, ?string $reservedJobId = null): string
    {
        @mkdir('/var/azuracast/migrations', 0775, true);
        if (null !== $reservedJobId && '' !== $reservedJobId && is_file('/var/azuracast/migrations/' . $reservedJobId . '/job.json')) {
            $this->dispatchWorkerIfNeeded('/var/azuracast/migrations/' . $reservedJobId, $reservedJobId);
            return $reservedJobId;
        }
        $extractLock = @fopen('/var/azuracast/migrations/.extract.lock', 'c');
        if (false === $extractLock || !flock($extractLock, LOCK_EX | LOCK_NB)) {
            if (is_resource($extractLock)) {
                fclose($extractLock);
            }
            throw new \RuntimeException('Outra extração de backup já está em andamento. Aguarde e tente novamente.');
        }

        try {
            $zipSize = @filesize($zipPath) ?: 0;
            $maxExtractBytes = (int)(getenv('MCAST_MIGRATION_MIN_FREE_BYTES') ?: (4 * 1024 * 1024 * 1024));
            $requiredFree = max($maxExtractBytes, $zipSize * 3);
            $free = @disk_free_space('/var/azuracast/migrations');
            if (false !== $free && $free < $requiredFree) {
                throw new \RuntimeException('Espaço em disco insuficiente para extrair o backup com segurança.');
            }
            $id = (null !== $reservedJobId && '' !== $reservedJobId) ? $reservedJobId : bin2hex(random_bytes(12));
            $jobDir = '/var/azuracast/migrations/' . $id;
            @mkdir($jobDir . '/extract', 0775, true);
            try {
                $finalZip = $jobDir . '/backup.zip';
                if (!@rename($zipPath, $finalZip) && !@copy($zipPath, $finalZip)) {
                    throw new \RuntimeException('Não foi possível armazenar o backup.');
                }
                @unlink($zipPath);
                $this->extractZip($finalZip, $jobDir . '/extract');
                [$dump, $mediaDir] = $this->findDumpAndMedia($jobDir . '/extract');
                if (null === $dump) {
                    throw new \RuntimeException('O backup não contém um arquivo .sql.');
                }
            } catch (\Throwable $e) {
                $this->removeTree($jobDir);
                throw $e;
            }
        } finally {
            flock($extractLock, LOCK_UN);
            fclose($extractLock);
        }
        $requestedMediaPath = trim((string)($fields['media_path'] ?? ''));
        $safeRequestedMedia = '';
        if ($requestedMediaPath !== '') {
            $realReq = realpath($requestedMediaPath);
            $allowedBase = realpath('/var/azuracast/stations');
            if ($realReq !== false && $allowedBase !== false && str_starts_with($realReq, $allowedBase . DIRECTORY_SEPARATOR) && is_dir($realReq)) {
                $safeRequestedMedia = $realReq;
            }
        }
        $job = [
            'id' => $id,
            'status' => 'queued',
            'stage' => 'queued',
            'created_at' => time(),
            'station' => (string)($fields['station'] ?? ''),
            'source_station' => trim((string)($fields['source_station'] ?? '')),
            'dump_path' => $dump,
            'media_path' => $mediaDir ?? $safeRequestedMedia,
            'source_user' => '',
            'source_password' => '',
            'execute' => !empty($fields['execute']),
            'import_users' => !empty($fields['import_users']),
            'import_history' => !empty($fields['import_history']),
            'include_admin_roles' => !empty($fields['include_admin_roles']),
            'create_station' => !empty($fields['create_station']),
            'scan_media' => !empty($fields['scan_media']),
            'worker_dispatched' => false,
        ];
        $tmpJob = $jobDir . '/job.json.tmp.' . getmypid();
        file_put_contents($tmpJob, json_encode($job, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        @rename($tmpJob, $jobDir . '/job.json');
        @chown($jobDir, 'azuracast');
        @chown($jobDir . '/job.json', 'azuracast');
        $this->dispatchWorkerIfNeeded($jobDir, $id);
        return $id;
    }

    private function dispatchWorkerIfNeeded(string $jobDir, string $id): void
    {
        $jobFile = $jobDir . '/job.json';
        if (!is_file($jobFile)) {
            return;
        }
        $job = json_decode((string)@file_get_contents($jobFile), true);
        if (!is_array($job) || ($job['status'] ?? '') !== 'queued') {
            return;
        }
        $dispatchFile = $jobDir . '/dispatch.json';
        $dispatch = is_file($dispatchFile) ? json_decode((string)@file_get_contents($dispatchFile), true) : null;
        if (is_array($dispatch)) {
            $pid = (int)($dispatch['pid'] ?? 0);
            if ($pid > 0 && function_exists('posix_kill') && @posix_kill($pid, 0)) {
                return;
            }
        }
        $workerBin = getenv('MCAST_MIGRATION_WORKER_BIN') ?: '/usr/local/bin/php';
        if (!is_executable($workerBin)) {
            throw new \RuntimeException('Falha ao disparar o worker de migração (binário indisponível). Tente novamente.');
        }
        $cmd = 'nohup ' . escapeshellarg($workerBin) . ' ' . escapeshellarg($this->environment->getBaseDirectory() . '/backend/bin/console')
            . ' mcast:migrate:azuracast:job ' . escapeshellarg($id)
            . ' > ' . escapeshellarg($jobDir . '/worker.log') . ' 2>&1 & echo $!';
        $out = [];
        $rc = 0;
        @exec($cmd, $out, $rc);
        $pid = (int)trim((string)($out[0] ?? '0'));
        if ($rc !== 0 || $pid <= 0) {
            throw new \RuntimeException('Falha ao disparar o worker de migração. Tente novamente.');
        }
        // Write only to separate dispatch.json so we NEVER overwrite worker updates in job.json.
        $tmpDisp = $dispatchFile . '.tmp.' . getmypid();
        @file_put_contents($tmpDisp, json_encode(['pid' => $pid, 'dispatched_at' => time()], JSON_PRETTY_PRINT));
        @rename($tmpDisp, $dispatchFile);
        @chown($dispatchFile, 'azuracast');
    }

    private function jobPage(string $id): string
    {
        $file = '/var/azuracast/migrations/' . $id . '/job.json';
        if (!is_file($file)) {
            return $this->page('Job não encontrado', '<p>Job inexistente.</p>');
        }
        $job = json_decode((string)file_get_contents($file), true) ?: [];
        $status = (string)($job['status'] ?? 'unknown');
        $stage = (string)($job['stage'] ?? '');
        $progress = max(0, min(100, (int)($job['progress'] ?? 0)));
        $log = (string)($job['log'] ?? '');
        $worker = (string)@file_get_contents('/var/azuracast/migrations/' . $id . '/worker.log');
        $refresh = in_array($status, ['queued', 'running'], true)
            ? '<script>setTimeout(()=>location.reload(),4000)</script>'
            : '';
        return $this->page('Migração — ' . $status, $refresh . '<p>Status: <strong>' . htmlspecialchars($status) . '</strong>' . ('' !== $stage ? ' · etapa: <strong>' . htmlspecialchars($stage) . '</strong>' : '') . '</p>'
            . '<div style="height:12px;background:#111827;border:1px solid #334155;border-radius:99px;overflow:hidden;margin:12px 0"><div style="height:100%;width:' . $progress . '%;background:#f97316"></div></div><p>' . $progress . '%</p>'
            . (empty($job['error']) ? '' : '<p class="err">' . htmlspecialchars((string)$job['error']) . '</p>')
            . '<pre class="out">' . htmlspecialchars(mb_substr($log . "\n" . $worker, -20000)) . '</pre>'
            . '<p><a href="/migrate">Voltar</a></p>');
    }

    private function extractZip(string $zipPath, string $target): void
    {
        $zip = new \ZipArchive();
        if (true !== $zip->open($zipPath)) {
            throw new \RuntimeException('ZIP inválido.');
        }
        $maxEntries = 50000;
        $maxTotalBytes = 4 * 1024 * 1024 * 1024; // 4 GB real written ceiling (large media uses rsync)
        if ($zip->numFiles > $maxEntries) {
            $zip->close();
            throw new \RuntimeException('ZIP excede o limite máximo de arquivos permitido.');
        }
        $actualBytesWritten = 0;
        try {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);
                if (is_array($stat)) {
                    $uncompressed = (int)($stat['size'] ?? 0);
                    $compressed = max(1, (int)($stat['comp_size'] ?? 1));
                    if ($uncompressed > 64 * 1024 && ($uncompressed / $compressed) > 100) {
                        throw new \RuntimeException('ZIP rejeitado: taxa de compressão suspeita (possível zip bomb).');
                    }
                }
                $name = (string)$zip->getNameIndex($i);
                $name = str_replace('\\', '/', $name);
                if (str_contains($name, "\0") || str_contains($name, '..') || str_starts_with($name, '/')) {
                    continue;
                }
                $dest = rtrim($target, '/') . '/' . $name;
                if (str_ends_with($name, '/')) {
                    @mkdir($dest, 0775, true);
                    continue;
                }
                @mkdir(dirname($dest), 0775, true);
                $stream = $zip->getStream($name);
                if (false !== $stream) {
                    $out = fopen($dest, 'wb');
                    if (false !== $out) {
                        $remaining = $maxTotalBytes - $actualBytesWritten;
                        $copied = (int)stream_copy_to_stream($stream, $out, $remaining + 1);
                        fclose($out);
                        $actualBytesWritten += $copied;
                        if ($actualBytesWritten > $maxTotalBytes) {
                            fclose($stream);
                            @unlink($dest);
                            throw new \RuntimeException('ZIP excede o tamanho máximo real descompactado (4 GB).');
                        }
                    }
                    fclose($stream);
                }
            }
        } finally {
            $zip->close();
        }
    }

    private function removeTree(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($it as $item) {
            if ($item->isDir()) {
                @rmdir($item->getPathname());
            } else {
                @unlink($item->getPathname());
            }
        }
        @rmdir($dir);
    }

    /** @return array{0: ?string, 1: ?string} */
    private function findDumpAndMedia(string $root): array
    {
        $dump = null;
        $media = null;
        $best = 0;
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            if (!$file->isFile()) {
                continue;
            }
            $path = $file->getPathname();
            if (null === $dump && preg_match('/\.sql$/i', $path)) {
                $dump = $path;
            }
        }
        $dirs = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::SELF_FIRST);
        foreach ($it as $item) {
            if ($item->isDir() && str_contains(strtolower($item->getPathname()), 'media')) {
                $count = iterator_count(new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($item->getPathname(), \FilesystemIterator::SKIP_DOTS)));
                if ($count > $best) {
                    $best = $count;
                    $media = $item->getPathname();
                }
            }
        }
        return [$dump, $media];
    }

    private function page(string $title, string $body): string
    {
        return '<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . htmlspecialchars($title) . '</title><style>body{font-family:system-ui;background:#0b1220;color:#e5e7eb;margin:0;padding:24px}main{max-width:960px;margin:auto}h1{font-size:24px}label{display:block;margin:12px 0 4px;font-weight:700}input,select{width:100%;padding:10px;border-radius:8px;border:1px solid #334155;background:#111827;color:#fff;box-sizing:border-box}button{margin-top:16px;padding:11px 18px;border:0;border-radius:8px;background:#f97316;color:#fff;font-weight:800;cursor:pointer}.out{white-space:pre-wrap;background:#020617;border:1px solid #334155;border-radius:8px;padding:14px;margin-top:20px;max-height:520px;overflow:auto}.err{color:#fca5a5}.grid{display:grid;grid-template-columns:1fr 1fr;gap:12px}@media(max-width:700px){.grid{grid-template-columns:1fr}}</style></head><body><main><h1>' . htmlspecialchars($title) . '</h1>' . $body . '</main></body></html>';
    }

    private function form(array $values, string $output, string $error, string $provided): string
    {
        $h = static fn(string $v): string => htmlspecialchars($v, ENT_QUOTES);
        return '<p>Dry-run por padrão. Marque “Executar importação” somente depois de validar. Use portas alternativas, nunca 80/443 antes do cutover.</p>'
            . '<form id="migration-form" method="post" enctype="multipart/form-data">'
            . '<div><label>Backup do AzuraCast (.zip com dump .sql e mídias) — opcional</label><input type="file" name="backup" accept=".zip"></div>'
            . '<p style="color:#94a3b8;font-size:14px">Ou use os caminhos locais abaixo. O upload roda em background com banco temporário.</p>'
            . '<div class="grid"><div><label>Estação de destino</label><input name="station" value="' . $h($values['station']) . '" placeholder="my_station"></div>'
            . '<div><label>Estação de origem (opcional)</label><input name="source_station" value="' . $h($values['source_station']) . '"></div>'
            . '<div><label>DSN do banco de origem (somente se não enviar .zip)</label><input name="source_dsn" value="' . $h($values['source_dsn']) . '" placeholder="mysql:host=...;dbname=azuracast"></div>'
            . '<div><label>Usuário do banco</label><input name="source_user" value="' . $h($values['source_user']) . '"></div>'
            . '<div><label>Senha do banco</label><input type="password" name="source_password" autocomplete="new-password" value=""></div>'
            . '<div><label>Pasta de mídia de origem</label><input name="media_source" value="' . $h($values['media_source']) . '" placeholder="/var/azuracast/stations/.../media"></div></div>'
            . '<label><input type="checkbox" name="execute" value="1" ' . ($values['execute'] ? 'checked' : '') . '> Executar importação (sem dry-run)</label>'
            . '<label><input type="checkbox" name="import_users" value="1" ' . ($values['import_users'] ? 'checked' : '') . '> Importar usuários ausentes</label>'
            . '<label><input type="checkbox" name="import_history" value="1" ' . ($values['import_history'] ? 'checked' : '') . '> Importar histórico de músicas</label>'
            . '<label><input type="checkbox" name="include_admin_roles" value="1" ' . ($values['include_admin_roles'] ? 'checked' : '') . '> Incluir papéis administrativos (perigoso)</label>'
            . '<label><input type="checkbox" name="create_station" value="1" ' . ($values['create_station'] ? 'checked' : '') . '> Criar a estação de destino se não existir</label>'
            . '<label><input type="checkbox" name="scan_media" value="1" ' . ($values['scan_media'] ? 'checked' : '') . '> Rodar scanner de mídia/AutoDJ após importar</label>'
            . '<div id="migration-progress" style="margin-top:10px;color:#fdba74;font-weight:700"></div>'
            . '<button type="submit">Executar</button></form>'
            . '<script>(()=>{const f=document.getElementById("migration-form");if(!f)return;const p=document.getElementById("migration-progress");f.addEventListener("submit",async(e)=>{const input=f.querySelector("input[name=backup]");const file=input&&input.files&&input.files[0];if(!file||file.size<67108864)return;e.preventDefault();const size=8388608,total=Math.ceil(file.size/size),id=Array.from(crypto.getRandomValues(new Uint8Array(16))).map(b=>b.toString(16).padStart(2,"0")).join("");try{for(let i=0;i<total;i++){p.textContent=`Enviando ${i+1}/${total}...`;const r=await fetch(`/migrate?upload_chunk=1&upload_id=${id}&chunk=${i}`,{method:"POST",credentials:"same-origin",body:file.slice(i*size,(i+1)*size)});if(!r.ok)throw new Error("Falha no envio");}p.textContent="Processando backup...";const data=new FormData();data.append("total_chunks",String(total));data.append("total_size",String(file.size));["station","source_station","media_path","execute","import_users","import_history","include_admin_roles","create_station","scan_media"].forEach(k=>{const el=f.querySelector(`[name=${k}]`);if(el&&el.checked!==false&&el.value!=="")data.append(k,el.type==="checkbox"?(el.checked?"1":""):el.value);});const r=await fetch(`/migrate?upload_complete=1&upload_id=${id}`,{method:"POST",credentials:"same-origin",body:data});const d=await r.json();if(!r.ok)throw new Error(d.error||"Falha");location.href=`/migrate?job=${d.job}`;}catch(err){p.textContent=err.message;}})})();</script>'
            . ($error !== '' ? '<p class="err">' . $h($error) . '</p>' : '')
            . ($output !== '' ? '<pre class="out">' . $h($output) . '</pre>' : '');
    }

    /** @return array<string, array{bytes: int, pid: int, created_at: int}> */
    private function loadActiveQuotaReservations(string $partRoot): array
    {
        $file = $partRoot . '/.quota_reservations.json';
        $raw = is_file($file) ? json_decode((string)@file_get_contents($file), true) : [];
        if (!is_array($raw)) {
            return [];
        }
        $active = [];
        foreach ($raw as $uid => $entry) {
            if (!is_string($uid) || !is_array($entry)) {
                continue;
            }
            $pid = (int)($entry['pid'] ?? 0);
            $bytes = (int)($entry['bytes'] ?? 0);
            if ($bytes <= 0) {
                continue;
            }
            if ($pid > 0 && function_exists('posix_kill') && !@posix_kill($pid, 0)) {
                // Process died before releasing its assembly reservation: recover safely.
                continue;
            }
            $active[$uid] = [
                'bytes' => $bytes,
                'pid' => $pid,
                'created_at' => (int)($entry['created_at'] ?? time()),
            ];
        }
        return $active;
    }

    /** @param array<string, array{bytes: int, pid: int, created_at: int}> $reservations */
    private function saveQuotaReservations(string $partRoot, array $reservations): void
    {
        $file = $partRoot . '/.quota_reservations.json';
        $tmp = $file . '.tmp.' . getmypid();
        @file_put_contents($tmp, json_encode($reservations, JSON_PRETTY_PRINT));
        @rename($tmp, $file);
    }

    /** @param array<string, array{bytes: int, pid: int, created_at: int}> $activeReservations */
    private function computeGlobalUploadBytes(string $partRoot, array $activeReservations, ?string $excludeUploadId = null): int
    {
        $total = 0;
        foreach (glob($partRoot . '/*/*.part') ?: [] as $part) {
            $total += (int)@filesize($part);
        }
        $seenZipUids = [];
        foreach (glob($partRoot . '/*/assembled.zip') ?: [] as $zip) {
            $uid = basename(dirname($zip));
            $seenZipUids[$uid] = true;
            $zipSize = (int)@filesize($zip);
            if ($uid === $excludeUploadId) {
                continue;
            }
            $reserved = (int)($activeReservations[$uid]['bytes'] ?? 0);
            $total += max($zipSize, $reserved);
        }
        foreach ($activeReservations as $uid => $entry) {
            if ($uid === $excludeUploadId || isset($seenZipUids[$uid])) {
                continue;
            }
            $total += (int)($entry['bytes'] ?? 0);
        }
        return $total;
    }

    private function releaseQuotaReservation(string $partRoot, string $uploadId): void
    {
        $quotaLock = @fopen($partRoot . '/.quota.lock', 'c');
        if (!is_resource($quotaLock) || !@flock($quotaLock, LOCK_EX)) {
            if (is_resource($quotaLock)) {
                @fclose($quotaLock);
            }
            return;
        }
        try {
            $active = $this->loadActiveQuotaReservations($partRoot);
            unset($active[$uploadId]);
            $this->saveQuotaReservations($partRoot, $active);
        } finally {
            @flock($quotaLock, LOCK_UN);
            @fclose($quotaLock);
        }
    }
}
