<?php

declare(strict_types=1);

namespace App\Media\Online;

/**
 * Known origins for an online import. The source decides which hosts the
 * downloader is allowed to fetch audio and artwork from.
 */
final class TrackSources
{
    public const string ARCHIVE = 'archive';
    public const string JAMENDO = 'jamendo';
    public const string SPOTIFY = 'spotify';
    public const string URL = 'url';
    public const string YOUTUBE = 'youtube';

    public static function all(): array
    {
        return [
            self::ARCHIVE,
            self::JAMENDO,
            self::SPOTIFY,
            self::URL,
            self::YOUTUBE,
        ];
    }

    public static function isValid(string $source): bool
    {
        return in_array($source, self::all(), true);
    }

    /**
     * Host suffixes allowed for the audio download of the given source.
     * An empty list means "no host allowlist" (the generic URL importer still
     * applies the private-network guard).
     *
     * @return list<string>
     */
    public static function audioHostSuffixes(string $source): array
    {
        return match ($source) {
            self::ARCHIVE => ['archive.org'],
            self::JAMENDO => ['jamendo.com'],
            self::YOUTUBE => ['youtube.com', 'googlevideo.com'],
            default => [],
        };
    }

    /**
     * @return list<string>
     */
    public static function artworkHostSuffixes(string $source): array
    {
        return match ($source) {
            self::ARCHIVE => ['archive.org'],
            self::JAMENDO => ['jamendo.com', 'usercontent.jamendo.com'],
            self::SPOTIFY => ['scdn.co', 'spotifycdn.com'],
            self::YOUTUBE => ['ytimg.com', 'youtube.com'],
            default => [],
        };
    }
}
