<?php

declare(strict_types=1);

namespace App\Media\Online;

/**
 * Builds safe target paths inside the station media library.
 */
final class TargetPath
{
    public static function sanitizeDirectory(string $directory): string
    {
        $directory = str_replace('\\', '/', $directory);

        $segments = [];
        foreach (explode('/', $directory) as $segment) {
            $segment = (string)preg_replace('/[\x00-\x1F\x7F]/u', '', $segment);
            $segment = str_replace(['..', '?', '*', ':', '"', '<', '>', '|'], '', $segment);
            $segment = trim($segment, " .\t");

            if ('' !== $segment) {
                $segments[] = mb_substr($segment, 0, 120);
            }
        }

        return implode('/', array_slice($segments, 0, 10));
    }

    public static function buildFilename(string $artist, string $title, string $extension): string
    {
        $extension = strtolower($extension);
        if (!in_array($extension, ['mp3', 'ogg', 'oga', 'opus', 'flac', 'm4a', 'aac', 'wav'], true)) {
            $extension = 'mp3';
        }

        $base = '' !== trim($artist)
            ? trim($artist) . ' - ' . trim($title)
            : trim($title);

        $base = (string)preg_replace('/[\x00-\x1F\x7F\/\\\\:*?"<>|]/u', '', $base);
        $base = (string)preg_replace('/\s+/u', ' ', $base);
        $base = trim($base, " .\t");
        $base = mb_substr($base, 0, 150);

        if ('' === $base || '.' === $base || '..' === $base) {
            $base = 'audio';
        }

        return $base . '.' . $extension;
    }

    /**
     * @param callable(string):bool $exists
     */
    public static function uniquePath(
        callable $exists,
        string $directory,
        string $filename
    ): string {
        $candidate = self::join($directory, $filename);
        if (!$exists($candidate)) {
            return $candidate;
        }

        $extension = pathinfo($filename, PATHINFO_EXTENSION);
        $base = pathinfo($filename, PATHINFO_FILENAME);

        for ($i = 2; $i <= 99; $i++) {
            $next = sprintf('%s (%d).%s', $base, $i, $extension);
            $candidate = self::join($directory, $next);

            if (!$exists($candidate)) {
                return $candidate;
            }
        }

        return self::join($directory, $base . ' (' . bin2hex(random_bytes(3)) . ').' . $extension);
    }

    public static function join(string $directory, string $filename): string
    {
        return '' === $directory ? $filename : $directory . '/' . $filename;
    }
}
