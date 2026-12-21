<?php

declare(strict_types=1);

namespace App\Media\Online;

use InvalidArgumentException;

/**
 * One search hit or one resolved Spotify track, ready to be imported.
 *
 * The object is serialized into the import message, so it is a plain
 * implementation of JsonSerializable with array (de)serialization.
 */
final readonly class OnlineTrack implements \JsonSerializable
{
    private const int MAX_TEXT_LENGTH = 500;
    private const int MAX_URL_LENGTH = 2048;

    public function __construct(
        public string $source,
        public string $sourceId,
        public string $title,
        public string $artist = '',
        public string $album = '',
        public string $year = '',
        public string $genre = '',
        public string $license = '',
        public string $sourcePage = '',
        public string $audioUrl = '',
        public string $coverUrl = '',
        public int $durationSeconds = 0,
        public int $sizeBytes = 0,
    ) {
        if (!TrackSources::isValid($source)) {
            throw new InvalidArgumentException('Unknown online media source.');
        }

        if ('' === trim($title)) {
            throw new InvalidArgumentException('The online track has no title.');
        }

        foreach ([$audioUrl, $coverUrl, $sourcePage] as $url) {
            if ('' !== $url && !preg_match('#^https?://#i', $url)) {
                throw new InvalidArgumentException('Invalid online media URL.');
            }
        }
    }

    public function getKey(): string
    {
        return $this->source . ':' . $this->sourceId;
    }

    public function getExtension(): string
    {
        $path = parse_url($this->audioUrl, PHP_URL_PATH);
        if (!is_string($path)) {
            return '';
        }

        $extension = strtolower((string)pathinfo($path, PATHINFO_EXTENSION));

        return in_array($extension, ['mp3', 'ogg', 'oga', 'opus', 'flac', 'm4a', 'aac', 'wav'], true)
            ? $extension
            : '';
    }

    public function toArray(): array
    {
        return [
            'source' => $this->source,
            'source_id' => $this->sourceId,
            'title' => $this->title,
            'artist' => $this->artist,
            'album' => $this->album,
            'year' => $this->year,
            'genre' => $this->genre,
            'license' => $this->license,
            'source_page' => $this->sourcePage,
            'audio_url' => $this->audioUrl,
            'cover_url' => $this->coverUrl,
            'duration_seconds' => $this->durationSeconds,
            'size_bytes' => $this->sizeBytes,
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    public static function fromArray(array $data): self
    {
        $source = self::text($data['source'] ?? '', 20);
        $sourceId = self::text($data['source_id'] ?? '', 200);
        $title = self::text($data['title'] ?? '', self::MAX_TEXT_LENGTH);

        if ('' === $sourceId) {
            throw new InvalidArgumentException('The online track has no source identifier.');
        }

        return new self(
            source: $source,
            sourceId: $sourceId,
            title: $title,
            artist: self::text($data['artist'] ?? '', self::MAX_TEXT_LENGTH),
            album: self::text($data['album'] ?? '', self::MAX_TEXT_LENGTH),
            year: self::text($data['year'] ?? '', 10),
            genre: self::text($data['genre'] ?? '', 200),
            license: self::text($data['license'] ?? '', self::MAX_TEXT_LENGTH),
            sourcePage: self::url($data['source_page'] ?? ''),
            audioUrl: self::url($data['audio_url'] ?? ''),
            coverUrl: self::url($data['cover_url'] ?? ''),
            durationSeconds: max(0, min(86400, (int)($data['duration_seconds'] ?? 0))),
            sizeBytes: max(0, (int)($data['size_bytes'] ?? 0)),
        );
    }

    private static function text(mixed $value, int $maxLength): string
    {
        if (!is_scalar($value)) {
            return '';
        }

        return mb_substr(trim((string)$value), 0, $maxLength);
    }

    private static function url(mixed $value): string
    {
        $url = self::text($value, self::MAX_URL_LENGTH);

        return preg_match('#^https?://#i', $url) ? $url : '';
    }
}
