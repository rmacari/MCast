<?php

declare(strict_types=1);

namespace App\Service\StationWebsite;

use App\Entity\Station;
use phpseclib3\Net\SFTP;
use RuntimeException;
use ZipArchive;

final class SitePublisher
{
    public function __construct(
        private readonly SiteStore $store,
        private readonly SiteBuilder $builder
    ) {
    }

    /** @return array{ok: bool, message: string} */
    public function testConnection(Station $station): array
    {
        $config = $this->store->readConfig($station);
        $h = $config['hosting'] ?? [];
        $protocol = (string)($h['protocol'] ?? 'ftp');
        $host = trim((string)($h['host'] ?? ''));
        $port = (int)($h['port'] ?? ($protocol === 'ftp' || $protocol === 'ftps' ? 21 : 22));
        $user = trim((string)($h['username'] ?? ''));
        $pass = (string)($h['password'] ?? '');
        $remoteDir = '/' . trim((string)($h['remote_dir'] ?? '/public_html'), '/');

        if ($host === '' || $user === '') {
            return ['ok' => false, 'message' => 'Informe host e usuário do servidor externo.'];
        }

        if ($protocol === 'sftp') {
            $displayDir = '/' . trim((string)($h['remote_dir'] ?? '/'), '/');
            if ($displayDir === '/') {
                $displayDir = '/';
            }
            $sftp = $this->connectSftp($host, $port, $user, $pass);
            $remoteDir = $this->resolveSftpRemoteDir($sftp, (string)($h['remote_dir'] ?? '/'));
            $ok = $sftp->chdir($remoteDir);
            return $ok
                ? ['ok' => true, 'message' => 'Conexão SFTP OK e diretório ' . $displayDir . ' acessível.']
                : ['ok' => false, 'message' => 'Conectado via SFTP, mas o diretório remoto ' . $displayDir . ' não foi encontrado.'];
        }

        if ($protocol === 'ftp' || $protocol === 'ftps') {
            $conn = $this->connectFtp($host, $port, $user, $pass, $protocol === 'ftps', (bool)($h['passive'] ?? true));
            $ok = @ftp_chdir($conn, $remoteDir);
            @ftp_close($conn);
            return $ok
                ? ['ok' => true, 'message' => 'Conexão ' . strtoupper($protocol) . ' OK e diretório ' . $remoteDir . ' acessível.']
                : ['ok' => false, 'message' => 'Conectado via ' . strtoupper($protocol) . ', mas o diretório remoto ' . $remoteDir . ' não foi encontrado.'];
        }

        return ['ok' => false, 'message' => 'Protocolo ' . strtoupper($protocol) . ': use FTP, FTPS, SFTP ou baixe o pacote .zip.'];
    }

    /** @return array<string, mixed> */
    public function publish(Station $station, string $defaultApiOrigin = ''): array
    {
        $build = $this->builder->build($station, $defaultApiOrigin);
        $config = $this->store->readConfig($station);
        $mode = (string)($config['hosting']['mode'] ?? 'local');

        if ($mode === 'local') {
            $this->recordStatus($station, 'ok', 'Site local gerado com ' . $build['files'] . ' arquivo(s).');
            return [
                'mode' => 'local',
                'build' => $build,
                'uploaded' => 0,
                'skipped' => 0,
                'message' => 'Site publicado localmente (' . $build['files'] . ' arquivos).',
            ];
        }

        $h = $config['hosting'] ?? [];
        $protocol = (string)($h['protocol'] ?? 'ftp');
        if ($protocol !== 'ftp' && $protocol !== 'ftps' && $protocol !== 'sftp') {
            throw new RuntimeException('Para publicação direta neste servidor, selecione FTP, FTPS ou SFTP (ou use Baixar .zip).');
        }

        $host = trim((string)($h['host'] ?? ''));
        $port = (int)($h['port'] ?? (($protocol === 'sftp') ? 22 : 21));
        $user = trim((string)($h['username'] ?? ''));
        $pass = (string)($h['password'] ?? '');
        $remoteDir = '/' . trim((string)($h['remote_dir'] ?? '/public_html'), '/');

        if ($host === '' || $user === '') {
            throw new RuntimeException('Configure host e usuário FTP antes de publicar.');
        }

        if ($protocol === 'sftp') {
            return $this->publishSftp($station, $host, $port, $user, $pass, $remoteDir, $build);
        }

        $conn = $this->connectFtp($host, $port, $user, $pass, $protocol === 'ftps', (bool)($h['passive'] ?? true));
        $distDir = $this->store->getDistDir($station);
        $prevManifest = $this->store->readDeployManifest($station);
        $newManifest = [];
        $uploaded = 0;
        $skipped = 0;

        try {
            $this->ensureFtpDir($conn, $remoteDir);
            $it = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($distDir, \FilesystemIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::SELF_FIRST
            );
            foreach ($it as $item) {
                $rel = str_replace('\\', '/', $it->getSubPathName());
                $remotePath = rtrim($remoteDir, '/') . '/' . $rel;
                if ($item->isDir()) {
                    $this->ensureFtpDir($conn, $remotePath);
                    continue;
                }
                $hash = sha1_file($item->getPathname()) ?: '';
                $newManifest[$rel] = $hash;
                if (($prevManifest[$rel] ?? '') === $hash) {
                    $skipped++;
                    continue;
                }
                if (!@ftp_put($conn, $remotePath, $item->getPathname(), FTP_BINARY)) {
                    throw new RuntimeException('Falha ao enviar arquivo via FTP: ' . $rel);
                }
                $uploaded++;
            }
            $this->store->saveDeployManifest($station, $newManifest);
            $msg = sprintf('Publicado via %s: %d enviado(s), %d inalterado(s).', strtoupper($protocol), $uploaded, $skipped);
            $this->recordStatus($station, 'ok', $msg);
            return [
                'mode' => 'external',
                'protocol' => $protocol,
                'build' => $build,
                'uploaded' => $uploaded,
                'skipped' => $skipped,
                'message' => $msg,
            ];
        } catch (\Throwable $e) {
            $this->recordStatus($station, 'error', $e->getMessage());
            throw $e;
        } finally {
            @ftp_close($conn);
        }
    }

    public function buildZip(Station $station, string $defaultApiOrigin = ''): string
    {
        $this->builder->build($station, $defaultApiOrigin);
        $distDir = $this->store->getDistDir($station);
        $zipPath = $this->store->getBaseDir($station) . '/mcast-site-export.zip';
        @unlink($zipPath);

        $zip = new ZipArchive();
        if (true !== $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE)) {
            throw new RuntimeException('Não foi possível criar o arquivo .zip.');
        }

        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($distDir, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $item) {
            if ($item->isFile()) {
                $rel = str_replace('\\', '/', $it->getSubPathName());
                $zip->addFile($item->getPathname(), $rel);
            }
        }
        $zip->close();
        return $zipPath;
    }

    /** @return array<string, mixed> */
    private function publishSftp(
        Station $station,
        string $host,
        int $port,
        string $user,
        string $pass,
        string $remoteDir,
        array $build
    ): array {
        $sftp = $this->connectSftp($host, $port, $user, $pass);
        $remoteDir = $this->resolveSftpRemoteDir($sftp, $remoteDir);
        $distDir = $this->store->getDistDir($station);
        $prevManifest = $this->store->readDeployManifest($station);
        $newManifest = [];
        $uploaded = 0;
        $skipped = 0;

        try {
            if (!$sftp->mkdir($remoteDir, -1, true) && !$sftp->chdir($remoteDir)) {
                throw new RuntimeException('Não foi possível acessar/criar o diretório remoto SFTP ' . $remoteDir);
            }
            $it = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($distDir, \FilesystemIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::SELF_FIRST
            );
            foreach ($it as $item) {
                $rel = str_replace('\\', '/', $it->getSubPathName());
                $remotePath = rtrim($remoteDir, '/') . '/' . $rel;
                if ($item->isDir()) {
                    if (!$sftp->mkdir($remotePath, -1, true) && !$sftp->chdir($remotePath)) {
                        throw new RuntimeException('Não foi possível criar diretório SFTP: ' . $rel);
                    }
                    continue;
                }
                $hash = sha1_file($item->getPathname()) ?: '';
                $newManifest[$rel] = $hash;
                if (($prevManifest[$rel] ?? '') === $hash) {
                    $skipped++;
                    continue;
                }
                if (!$sftp->put($remotePath, $item->getPathname(), SFTP::SOURCE_LOCAL_FILE)) {
                    throw new RuntimeException('Falha ao enviar arquivo via SFTP: ' . $rel);
                }
                $uploaded++;
            }
            $this->store->saveDeployManifest($station, $newManifest);
            $msg = sprintf('Publicado via SFTP: %d enviado(s), %d inalterado(s).', $uploaded, $skipped);
            $this->recordStatus($station, 'ok', $msg);
            return [
                'mode' => 'external',
                'protocol' => 'sftp',
                'build' => $build,
                'uploaded' => $uploaded,
                'skipped' => $skipped,
                'message' => $msg,
            ];
        } catch (\Throwable $e) {
            $this->recordStatus($station, 'error', $e->getMessage());
            throw $e;
        }
    }

    /**
     * Treat "/" (the SFTP login home) as the user's home directory instead of
     * the server's filesystem root. This keeps the UI free of absolute paths.
     */
    private function resolveSftpRemoteDir(SFTP $sftp, string $configured): string
    {
        $trimmed = trim($configured);
        if ($trimmed === '' || $trimmed === '/' || $trimmed === '.') {
            return rtrim($sftp->pwd(), '/') ?: '/';
        }

        return '/' . trim($trimmed, '/');
    }

    private function connectSftp(string $host, int $port, string $user, string $pass): SFTP
    {
        $sftp = new SFTP($host, $port);
        if (!$sftp->login($user, $pass)) {
            throw new RuntimeException('Login SFTP recusado para o usuário ' . $user);
        }
        return $sftp;
    }

    /** @return \FTP\Connection|resource */
    private function connectFtp(string $host, int $port, string $user, string $pass, bool $ssl, bool $passive)
    {
        if (!function_exists('ftp_connect')) {
            throw new RuntimeException('A extensão FTP do PHP não está instalada neste servidor.');
        }

        $conn = $ssl && function_exists('ftp_ssl_connect')
            ? @ftp_ssl_connect($host, $port, 15)
            : @ftp_connect($host, $port, 15);
        if (!$conn) {
            throw new RuntimeException('Não foi possível conectar ao servidor FTP ' . $host . ':' . $port);
        }
        if (!@ftp_login($conn, $user, $pass)) {
            @ftp_close($conn);
            throw new RuntimeException('Login FTP recusado para o usuário ' . $user);
        }
        @ftp_pasv($conn, $passive);
        return $conn;
    }

    /** @param \FTP\Connection|resource $conn */
    private function ensureFtpDir($conn, string $dir): void
    {
        $parts = array_filter(explode('/', trim($dir, '/')), static fn (string $p): bool => $p !== '');
        $path = '';
        foreach ($parts as $part) {
            $path .= '/' . $part;
            if (!@ftp_chdir($conn, $path)) {
                @ftp_mkdir($conn, $path);
            }
        }
    }

    private function recordStatus(Station $station, string $status, string $message): void
    {
        $config = $this->store->readConfig($station);
        $config['hosting']['last_published_at'] = date('c');
        $config['hosting']['last_publish_status'] = $status;
        $config['hosting']['last_publish_message'] = $message;
        $this->store->saveConfig($station, $config);
    }
}
