<?php

declare(strict_types=1);

namespace App\Console\Command\Migrate;

use App\Console\Command\CommandAbstract;
use App\Container\EnvironmentAwareTrait;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Process\Process;

#[AsCommand(
    name: 'mcast:migrate:azuracast:job',
    description: 'Run a queued AzuraCast migration job (internal)'
)]
final class RunJobCommand extends CommandAbstract
{
    use EnvironmentAwareTrait;

    protected function configure(): void
    {
        $this->addArgument('job', InputArgument::REQUIRED, 'Job ID');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $id = preg_replace('/[^a-f0-9]/', '', (string)$input->getArgument('job')) ?? '';
        $dir = '/var/azuracast/migrations/' . $id;
        $jobFile = $dir . '/job.json';
        if ('' === $id || !is_file($jobFile)) {
            $output->writeln('<error>Job não encontrado.</error>');
            return self::FAILURE;
        }
        $job = json_decode((string)file_get_contents($jobFile), true);
        if (!is_array($job)) {
            return self::FAILURE;
        }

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
            $msg = 'Cutover em andamento. Aguarde a conclusão e tente novamente.';
            $this->update($jobFile, ['status' => 'failed', 'stage' => 'failed', 'finished_at' => time(), 'error' => $msg]);
            $output->writeln('<error>' . $msg . '</error>');
            return self::FAILURE;
        }
        // Keep LOCK_SH on .admission.lock until the worker process finishes so cutover cannot race this job.
        register_shutdown_function(static function () use ($admissionLock): void {
            if (is_resource($admissionLock)) {
                @flock($admissionLock, LOCK_UN);
                @fclose($admissionLock);
            }
        });

        $lock = @fopen('/var/azuracast/migrations/.lock', 'c');
        $lockAcquired = false;
        if (is_resource($lock)) {
            $maxWait = max(0, (int)(getenv('MCAST_MIGRATION_LOCK_WAIT_SECONDS') ?: 30));
            $deadline = time() + $maxWait;
            $announcedWait = false;
            do {
                if (flock($lock, LOCK_EX | LOCK_NB)) {
                    $lockAcquired = true;
                    break;
                }
                if (!$announcedWait && $maxWait > 0) {
                    $announcedWait = true;
                    $this->update($jobFile, [
                        'status' => 'queued',
                        'stage' => 'waiting_lock',
                        'log' => 'Aguardando conclusão de outro job de migração em execução...',
                    ]);
                }
                if (time() >= $deadline) {
                    break;
                }
                sleep(1);
            } while (true);
        }
        if (!$lockAcquired) {
            $msg = 'Outro job de migração está em execução. Aguarde a conclusão e tente novamente.';
            $this->update($jobFile, [
                'status' => 'failed',
                'stage' => 'failed',
                'finished_at' => time(),
                'error' => $msg,
            ]);
            if (is_resource($lock)) {
                fclose($lock);
            }
            $output->writeln('<error>' . $msg . '</error>');
            return self::FAILURE;
        }
        // Idempotent worker claim under exclusive .lock: if another dispatch already completed/ran this job, do not re-run.
        $freshJob = json_decode((string)@file_get_contents($jobFile), true);
        if (is_array($freshJob) && in_array((string)($freshJob['status'] ?? ''), ['running', 'done', 'done_with_warnings', 'failed'], true)) {
            if (is_resource($lock)) {
                @flock($lock, LOCK_UN);
                @fclose($lock);
            }
            return self::SUCCESS;
        }
        $this->update($jobFile, ['status' => 'running', 'stage' => 'preparing_database', 'progress' => 15, 'started_at' => time(), 'log' => 'Preparando banco de origem...', 'error' => null]);
        $tempDb = null;
        $dbProcess = null;
        $sourceDsn = (string)($job['source_dsn'] ?? '');
        $mediaPath = (string)($job['media_path'] ?? '');
        $sourceUser = (string)($job['source_user'] ?? '');
        $sourcePassword = (string)($job['source_password'] ?? '');
        $cleanup = [];

        try {
            if ('' !== (string)($job['dump_path'] ?? '')) {
                $tempDb = $this->startTempDatabase($id, (string)$job['dump_path'], $dir, $output, $dbProcess);
                $this->update($jobFile, ['stage' => 'importing', 'progress' => 45, 'log' => 'Banco de origem pronto; importando...']);
                $sourceDsn = 'mysql:unix_socket=' . $tempDb['socket'] . ';dbname=migration_source';
                $sourceUser = 'root';
                $sourcePassword = '';
                $mediaPath = (string)($job['media_path'] ?? '');
                $cleanup[] = $tempDb['datadir'];
            }
            if ('' === $sourceDsn) {
                throw new \RuntimeException('DSN de origem ausente.');
            }

            $args = [
                '/usr/local/bin/php',
                $this->environment->getBaseDirectory() . '/backend/bin/console',
                'mcast:migrate:azuracast',
                (string)$job['station'],
                '--json',
                '--source-dsn=' . $sourceDsn,
                '--source-user=' . $sourceUser,
            ];
            if ('' !== $mediaPath) {
                $args[] = '--media-source=' . $mediaPath;
            }
            foreach (['source_station' => '--source-station='] as $key => $flag) {
                if (!empty($job[$key])) {
                    $args[] = $flag . $job[$key];
                }
            }
            if (!empty($job['execute'])) {
                $args[] = '--execute';
                $args[] = '--allow-existing';
            }
            if (!empty($job['import_users'])) {
                $args[] = '--import-users';
            }
            if (!empty($job['import_history'])) {
                $args[] = '--import-history';
            }
            if (!empty($job['include_admin_roles'])) {
                $args[] = '--include-admin-roles';
            }
            if (!empty($job['create_station'])) {
                $args[] = '--create-station';
            }
            if (!empty($job['scan_media'])) {
                $args[] = '--scan-media';
            }

            $this->update($jobFile, ['stage' => 'importing', 'progress' => 45]);
            $process = new Process(
                $args,
                $this->environment->getBaseDirectory(),
                ['MCAST_SOURCE_PASSWORD' => $sourcePassword],
                null,
                7200
            );
            $process->run(function ($type, $buffer) use ($jobFile): void {
                $log = trim((string)@file_get_contents($jobFile));
                $current = json_decode($log, true);
                $current = is_array($current) ? $current : [];
                $current['log'] = mb_substr(($current['log'] ?? '') . $buffer, -20000);
                @file_put_contents($jobFile, json_encode($current, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            });
            $payload = json_decode((string)file_get_contents($jobFile), true) ?: [];
            $payload['log'] = mb_substr(($payload['log'] ?? '') . $process->getOutput() . $process->getErrorOutput(), -20000);
            $hasScanWarning = false;
            $scanErrorMsg = '';
            $rawOut = trim($process->getOutput());
            if ($rawOut !== '' && str_contains($rawOut, '"scan_error"')) {
                $decoded = json_decode($rawOut, true);
                $errCandidate = is_array($decoded)
                    ? (string)($decoded['import']['scan_error'] ?? $decoded['scan_error'] ?? '')
                    : '';
                if ($errCandidate !== '') {
                    $hasScanWarning = true;
                    $scanErrorMsg = $errCandidate;
                }
            }
            $finalStatus = $process->isSuccessful()
                ? ($hasScanWarning ? 'done_with_warnings' : 'done')
                : 'failed';
            $payload['status'] = $finalStatus;
            $payload['stage'] = $finalStatus;
            $payload['progress'] = $process->isSuccessful() ? 100 : 0;
            $payload['exit_code'] = $process->getExitCode();
            if ($hasScanWarning) {
                $payload['scan_error'] = $scanErrorMsg;
            }
            $payload['finished_at'] = time();
            $this->update($jobFile, $payload);
            return $process->isSuccessful() ? self::SUCCESS : self::FAILURE;
        } catch (\Throwable $e) {
            $this->update($jobFile, ['status' => 'failed', 'error' => $e->getMessage(), 'finished_at' => time()]);
            $output->writeln('<error>' . $e->getMessage() . '</error>');
            return self::FAILURE;
        } finally {
            if (is_resource($lock)) {
                flock($lock, LOCK_UN);
                fclose($lock);
            }
            if (is_array($tempDb)) {
                try {
                    (new Process(['mariadb-admin', '--socket=' . $tempDb['socket'], '-uroot', 'shutdown']))->run();
                } catch (\Throwable) {
                }
                if (is_resource($dbProcess)) {
                    @proc_terminate($dbProcess);
                    @proc_close($dbProcess);
                }
                if (!empty($tempDb['socket'])) {
                    @unlink((string)$tempDb['socket']);
                }
                foreach (array_reverse($cleanup) as $path) {
                    $this->removeTree($path);
                }
            }
            @unlink('/tmp/mcast_mig_' . $id . '.sock');
            if (is_dir($jobDir . '/extract')) {
                $this->removeTree($jobDir . '/extract');
            }
            if (is_file($jobDir . '/backup.zip')) {
                @unlink($jobDir . '/backup.zip');
            }
        }
    }

    /** @return array{socket: string, datadir: string} */
    private function startTempDatabase(string $id, string $dump, string $dir, OutputInterface $output, &$dbProcess): array
    {
        $datadir = '/tmp/mcast_mig_db_' . $id;
        $socket = '/tmp/mcast_mig_' . $id . '.sock';
        @unlink($socket);
        $this->removeTree($datadir);
        try {
            $runAsUser = (function_exists('posix_geteuid') && 0 === posix_geteuid()) ? 'azuracast' : null;
            $initArgs = ['mariadb-install-db', '--datadir=' . $datadir, '--auth-root-authentication-method=normal', '--skip-test-db'];
            if (null !== $runAsUser) {
                $initArgs[] = '--user=' . $runAsUser;
            }
            $init = new Process($initArgs);
            $init->setTimeout(300);
            $init->run();
            if (!$init->isSuccessful()) {
                throw new \RuntimeException('Falha ao inicializar o banco temporário: ' . $init->getErrorOutput());
            }
            $cmd = [
                'mariadbd',
                '--datadir=' . $datadir,
                '--socket=' . $socket,
                '--skip-networking',
                '--skip-local-infile',
                '--secure-file-priv=/dev/null',
                '--innodb-buffer-pool-size=32M',
                '--performance-schema=OFF',
                '--pid-file=' . $dir . '/db.pid',
            ];
            if (null !== $runAsUser) {
                $cmd[] = '--user=' . $runAsUser;
            }
            $dbProcess = proc_open($cmd, [0 => ['file', '/dev/null', 'r'], 1 => ['file', $dir . '/db.log', 'a'], 2 => ['file', $dir . '/db.log', 'a']], $pipes, $dir);
            if (!is_resource($dbProcess)) {
                throw new \RuntimeException('Falha ao iniciar o banco temporário.');
            }
            $timeoutSec = max(2, min(300, (int)(getenv('MCAST_TEMP_DB_TIMEOUT_SECONDS') ?: 60)));
            $maxLoops = $timeoutSec * 2;
            $dbReady = false;
            $exitedEarly = false;
            for ($i = 0; $i < $maxLoops; $i++) {
                usleep(500000);
                if (file_exists($socket)) {
                    $probe = new Process(['mariadb', '--socket=' . $socket, '-uroot', '-e', 'SELECT 1'], $dir);
                    $probe->setTimeout(5);
                    $probe->run();
                    if ($probe->isSuccessful()) {
                        $dbReady = true;
                        break;
                    }
                }
                $st = proc_get_status($dbProcess);
                if (empty($st['running'])) {
                    $exitedEarly = true;
                    break;
                }
            }
            if (!$dbReady) {
                $dbLogTail = '';
                if (is_file($dir . '/db.log')) {
                    $lines = @file($dir . '/db.log', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
                    $dbLogTail = trim(implode(' | ', array_slice($lines, -5)));
                }
                $reason = $exitedEarly
                    ? 'processo encerrado prematuramente'
                    : sprintf('timeout após %ds aguardando conexão', $timeoutSec);
                throw new \RuntimeException(
                    'Banco temporário não iniciou (' . $reason . ').'
                    . ($dbLogTail !== '' ? ' db.log: ' . $dbLogTail : '')
                );
            }
            $importPass = bin2hex(random_bytes(16));
            $setupSql = sprintf(
                "CREATE DATABASE migration_source CHARACTER SET utf8mb4; " .
                "CREATE USER 'mig_import'@'localhost' IDENTIFIED BY '%s'; " .
                "GRANT ALL PRIVILEGES ON migration_source.* TO 'mig_import'@'localhost'; " .
                "FLUSH PRIVILEGES;",
                $importPass
            );
            $create = new Process(['mariadb', '--socket=' . $socket, '-uroot'], $dir, null, $setupSql);
            $create->run();
            if (!$create->isSuccessful()) {
                throw new \RuntimeException($create->getErrorOutput());
            }
            $import = Process::fromShellCommandline(
                'sed -E \'/^CREATE DATABASE|^USE /d\' ' . escapeshellarg($dump) . ' | mariadb --socket=' . escapeshellarg($socket) . ' --binary-mode --local-infile=0 -umig_import migration_source',
                $dir,
                ['MYSQL_PWD' => $importPass],
                null,
                7200
            );
            $import->run();
            if (!$import->isSuccessful()) {
                throw new \RuntimeException('Falha ao importar o dump: ' . $import->getErrorOutput());
            }
            $output->writeln('Banco temporário pronto.');
            return ['socket' => $socket, 'datadir' => $datadir];
        } catch (\Throwable $e) {
            if (is_resource($dbProcess)) {
                @proc_terminate($dbProcess);
                @proc_close($dbProcess);
                $dbProcess = null;
            }
            @unlink($socket);
            $this->removeTree($datadir);
            throw $e;
        }
    }

    private function update(string $jobFile, array $payload): void
    {
        $current = json_decode((string)@file_get_contents($jobFile), true);
        $current = is_array($current) ? $current : [];
        @file_put_contents($jobFile, json_encode(array_merge($current, $payload), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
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
            $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
        }
        @rmdir($dir);
    }
}
