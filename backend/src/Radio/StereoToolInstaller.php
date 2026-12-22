<?php

declare(strict_types=1);

namespace App\Radio;

use App\Utilities\File;
use FFI;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RegexIterator;
use RuntimeException;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

final class StereoToolInstaller
{
    public const string OFFICIAL_ZIP_URL = 'https://download.thimeo.com/Stereo_Tool_Generic_plugin.zip';
    public const string MIRROR_AMD64_URL = 'https://mcast.com.br/libStereoTool_intel64.so';
    public const string MIRROR_AMD64_SHA256 = 'b43d48a4af984e86ae50e8bf80a8df65c01d42a7fc133b86327ade0d916896dc';
    public const string MIRROR_OPT_IN_ENV = 'MCAST_STEREO_TOOL_ALLOW_MIRROR';

    public static function isMirrorEnabled(?string $arch = null): bool
    {
        $raw = getenv(self::MIRROR_OPT_IN_ENV);
        if (false !== $raw && '' !== trim((string)$raw)) {
            $flag = strtolower(trim((string)$raw));
            if (in_array($flag, ['0', 'false', 'no', 'off'], true)) {
                return false;
            }
        }

        $machine = $arch ?? php_uname('m');
        return in_array($machine, ['x86_64', 'amd64'], true);
    }

    public static function installOfficialBinary(): string
    {
        $fsUtils = new Filesystem();
        $libraryPath = StereoTool::getLibraryPath();
        $fsUtils->mkdir($libraryPath);

        $tmpDir = sys_get_temp_dir() . '/mcast_stereo_tool_' . uniqid('', true);
        $zipPath = $tmpDir . '/Stereo_Tool_Generic_plugin.zip';
        $extractDir = $tmpDir . '/extracted';
        $arch = php_uname('m');

        try {
            $fsUtils->mkdir($tmpDir);

            $foundFile = self::isMirrorEnabled($arch)
                ? self::tryDownloadVerifiedAmd64Mirror($tmpDir)
                : null;

            if (null === $foundFile) {
                $fsUtils->mkdir($extractDir);

                $curl = new Process([
                    'curl',
                    '-fsSL',
                    '--connect-timeout',
                    '30',
                    '--retry',
                    '2',
                    '--max-time',
                    '600',
                    '-o',
                    $zipPath,
                    self::OFFICIAL_ZIP_URL,
                ]);
                $curl->setTimeout(660.0);
                try {
                    $curl->mustRun();
                } catch (\Throwable $e) {
                    $detail = trim($curl->getErrorOutput() ?: $e->getMessage());
                    throw new RuntimeException(
                        'Falha ao baixar o binário oficial do Stereo Tool (' . self::OFFICIAL_ZIP_URL . '): ' . $detail,
                        0,
                        $e
                    );
                }

                $unzip = new Process(['unzip', '-o', $zipPath]);
                $unzip->setWorkingDirectory($extractDir);
                $unzip->setTimeout(120.0);
                $unzip->run();
                // unzip returns 0 (OK) or 1 (non-fatal warnings, e.g. Windows backslash separators in Thimeo's ZIP).
                if (!in_array($unzip->getExitCode(), [0, 1], true)) {
                    throw new RuntimeException(
                        'Falha ao extrair o ZIP oficial do Stereo Tool (exit ' . (string)$unzip->getExitCode() . '): '
                        . trim($unzip->getErrorOutput() ?: $unzip->getOutput())
                    );
                }

                $pattern = match ($arch) {
                    'aarch64', 'arm64' => '/libStereoTool_arm64\.so$/i',
                    default => '/libStereoTool_intel64\.so$/i',
                };

                $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($extractDir));
                $regex = new RegexIterator($iterator, $pattern);

                foreach ($regex as $fileInfo) {
                    if ($fileInfo->isFile() && !str_contains($fileInfo->getPathname(), '/Kantar/')) {
                        $foundFile = $fileInfo->getPathname();
                        break;
                    }
                }
            }

            if (null === $foundFile) {
                throw new RuntimeException(
                    sprintf('Could not find Stereo Tool shared library for architecture %s in official package.', $arch)
                );
            }

            File::clearDirectoryContents($libraryPath);

            $destName = basename($foundFile);
            $destPath = $libraryPath . '/' . $destName;
            $fsUtils->copy($foundFile, $destPath, true);
            @chmod($destPath, 0755);

            // Also keep symlink/copy as libStereoTool.so for compatibility
            $compatPath = $libraryPath . '/libStereoTool.so';
            if ($destPath !== $compatPath) {
                $fsUtils->copy($destPath, $compatPath, true);
                @chmod($compatPath, 0755);
            }

            $version = self::detectLibraryVersion($destPath) ?? '11.x';
            $fsUtils->dumpFile($libraryPath . '/' . StereoTool::VERSION_FILE, $version);

            return $version;
        } finally {
            $fsUtils->remove($tmpDir);
        }
    }

    private static function tryDownloadVerifiedAmd64Mirror(string $tmpDir): ?string
    {
        $mirrorPath = $tmpDir . '/libStereoTool_intel64.so';
        $curl = new Process([
            'curl',
            '-fsSL',
            '--connect-timeout',
            '20',
            '--retry',
            '1',
            '--max-time',
            '180',
            '-o',
            $mirrorPath,
            self::MIRROR_AMD64_URL,
        ]);
        $curl->setTimeout(200.0);
        $curl->run();

        if (!$curl->isSuccessful() || !is_file($mirrorPath)) {
            @unlink($mirrorPath);
            return null;
        }

        $actualHash = strtolower((string)@hash_file('sha256', $mirrorPath));
        if (!hash_equals(self::MIRROR_AMD64_SHA256, $actualHash)) {
            @unlink($mirrorPath);
            return null;
        }

        return $mirrorPath;
    }

    private static function detectLibraryVersion(string $binaryPath): ?string
    {
        if (!class_exists(FFI::class)) {
            return null;
        }

        try {
            $ffi = FFI::cdef(
                'int stereo_tool_get_version();',
                $binaryPath
            );
            $raw = (int)$ffi->stereo_tool_get_version();
            if ($raw > 0) {
                return number_format($raw / 100, 2, '.', '');
            }
        } catch (\Throwable) {
            // Fallback to default version string if FFI probe is unavailable
        }

        return null;
    }
}
