<?php

declare(strict_types=1);

namespace App\Flysystem\Adapter;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use League\Flysystem\Config;
use League\Flysystem\DirectoryAttributes;
use League\Flysystem\FileAttributes;
use League\Flysystem\PathPrefixer;
use League\Flysystem\StorageAttributes;
use League\Flysystem\UnableToCheckDirectoryExistence;
use League\Flysystem\UnableToCheckFileExistence;
use League\Flysystem\UnableToCopyFile;
use League\Flysystem\UnableToCreateDirectory;
use League\Flysystem\UnableToDeleteDirectory;
use League\Flysystem\UnableToDeleteFile;
use League\Flysystem\UnableToMoveFile;
use League\Flysystem\UnableToReadFile;
use League\Flysystem\UnableToRetrieveMetadata;
use League\Flysystem\UnableToSetVisibility;
use League\Flysystem\UnableToWriteFile;
use League\Flysystem\Visibility;
use RuntimeException;

final class GoogleDriveAdapter implements ExtendedAdapterInterface
{
    private const string FOLDER_MIME = 'application/vnd.google-apps.folder';
    private const string API_BASE = 'https://www.googleapis.com/drive/v3';
    private const string UPLOAD_BASE = 'https://www.googleapis.com/upload/drive/v3';
    private const string TOKEN_URL = 'https://oauth2.googleapis.com/token';

    private PathPrefixer $prefixer;
    private ?string $accessToken = null;
    private int $accessTokenExpiresAt = 0;

    /** @var array<string, array<string, mixed>> */
    private array $pathCache = [];

    public function __construct(
        private readonly Client $httpClient,
        private readonly string $clientId,
        private readonly string $clientSecret,
        private readonly string $refreshToken,
        private readonly string $rootFolderId = 'root',
        string $prefix = ''
    ) {
        $this->prefixer = new PathPrefixer($prefix);
    }

    public function fileExists(string $path): bool
    {
        try {
            $meta = $this->resolvePath($path);
            return null !== $meta && self::FOLDER_MIME !== ($meta['mimeType'] ?? '');
        } catch (\Throwable $e) {
            throw UnableToCheckFileExistence::forLocation($path, $e);
        }
    }

    public function directoryExists(string $path): bool
    {
        try {
            $normalized = trim($this->prefixer->prefixPath($path), '/');
            if ('' === $normalized) {
                return true;
            }
            $meta = $this->resolvePath($path);
            return null !== $meta && self::FOLDER_MIME === ($meta['mimeType'] ?? '');
        } catch (\Throwable $e) {
            throw UnableToCheckDirectoryExistence::forLocation($path, $e);
        }
    }

    public function write(string $path, string $contents, Config $config): void
    {
        try {
            $this->uploadContents($path, $contents);
        } catch (\Throwable $e) {
            throw UnableToWriteFile::atLocation($path, $e->getMessage(), $e);
        }
    }

    public function writeStream(string $path, $contents, Config $config): void
    {
        try {
            $data = stream_get_contents($contents);
            if (false === $data) {
                throw new RuntimeException('Failed to read stream.');
            }
            $this->uploadContents($path, $data);
        } catch (\Throwable $e) {
            throw UnableToWriteFile::atLocation($path, $e->getMessage(), $e);
        }
    }

    public function read(string $path): string
    {
        try {
            $meta = $this->requireFile($path);
            $resp = $this->httpClient->get(self::API_BASE . '/files/' . urlencode((string)$meta['id']), [
                'headers' => ['Authorization' => 'Bearer ' . $this->getAccessToken()],
                'query' => ['alt' => 'media', 'supportsAllDrives' => 'true'],
            ]);
            return (string)$resp->getBody();
        } catch (\Throwable $e) {
            throw UnableToReadFile::fromLocation($path, $e->getMessage(), $e);
        }
    }

    public function readStream(string $path)
    {
        try {
            $meta = $this->requireFile($path);
            $resp = $this->httpClient->get(self::API_BASE . '/files/' . urlencode((string)$meta['id']), [
                'headers' => ['Authorization' => 'Bearer ' . $this->getAccessToken()],
                'query' => ['alt' => 'media', 'supportsAllDrives' => 'true'],
                'stream' => true,
            ]);
            $stream = $resp->getBody()->detach();
            if (!is_resource($stream)) {
                $tmp = fopen('php://temp', 'r+b');
                if (false === $tmp) {
                    throw new RuntimeException('Unable to open temp stream.');
                }
                fwrite($tmp, (string)$resp->getBody());
                rewind($tmp);
                return $tmp;
            }
            return $stream;
        } catch (\Throwable $e) {
            throw UnableToReadFile::fromLocation($path, $e->getMessage(), $e);
        }
    }

    public function delete(string $path): void
    {
        try {
            $meta = $this->resolvePath($path);
            if (null === $meta) {
                return;
            }
            $this->httpClient->delete(self::API_BASE . '/files/' . urlencode((string)$meta['id']), [
                'headers' => ['Authorization' => 'Bearer ' . $this->getAccessToken()],
                'query' => ['supportsAllDrives' => 'true'],
            ]);
            $this->invalidatePathCache($path);
        } catch (\Throwable $e) {
            throw UnableToDeleteFile::atLocation($path, $e->getMessage(), $e);
        }
    }

    public function deleteDirectory(string $path): void
    {
        try {
            $meta = $this->resolvePath($path);
            if (null === $meta) {
                return;
            }
            $this->httpClient->delete(self::API_BASE . '/files/' . urlencode((string)$meta['id']), [
                'headers' => ['Authorization' => 'Bearer ' . $this->getAccessToken()],
                'query' => ['supportsAllDrives' => 'true'],
            ]);
            $this->invalidatePathCache($path);
        } catch (\Throwable $e) {
            throw UnableToDeleteDirectory::atLocation($path, $e->getMessage(), $e);
        }
    }

    public function createDirectory(string $path, Config $config): void
    {
        try {
            $this->ensureDirectoryPath($this->prefixer->prefixPath($path));
        } catch (\Throwable $e) {
            throw UnableToCreateDirectory::atLocation($path, $e->getMessage(), $e);
        }
    }

    public function setVisibility(string $path, string $visibility): void
    {
        throw UnableToSetVisibility::atLocation($path, 'Google Drive adapter does not support visibility changes.');
    }

    public function visibility(string $path): FileAttributes
    {
        return new FileAttributes($path, null, Visibility::PRIVATE);
    }

    public function mimeType(string $path): FileAttributes
    {
        $attr = $this->getMetadata($path);
        if (!$attr instanceof FileAttributes) {
            throw UnableToRetrieveMetadata::mimeType($path, 'Path is a directory.');
        }
        return $attr;
    }

    public function lastModified(string $path): FileAttributes
    {
        $attr = $this->getMetadata($path);
        if (!$attr instanceof FileAttributes) {
            throw UnableToRetrieveMetadata::lastModified($path, 'Path is a directory.');
        }
        return $attr;
    }

    public function fileSize(string $path): FileAttributes
    {
        $attr = $this->getMetadata($path);
        if (!$attr instanceof FileAttributes) {
            throw UnableToRetrieveMetadata::fileSize($path, 'Path is a directory.');
        }
        return $attr;
    }

    public function getMetadata(string $path): StorageAttributes
    {
        try {
            $meta = $this->resolvePath($path);
            if (null === $meta) {
                throw new RuntimeException('File or directory not found.');
            }
            return $this->toStorageAttributes($path, $meta);
        } catch (\Throwable $e) {
            throw UnableToRetrieveMetadata::create($path, 'metadata', $e->getMessage(), $e);
        }
    }

    public function listContents(string $path, bool $deep): iterable
    {
        $normalized = trim($this->prefixer->prefixPath($path), '/');
        if ('' === $normalized) {
            $folderId = $this->rootFolderId;
        } else {
            $meta = $this->resolvePath($path);
            if (null === $meta || self::FOLDER_MIME !== ($meta['mimeType'] ?? '')) {
                return;
            }
            $folderId = (string)$meta['id'];
        }

        yield from $this->listFolderRecursive($folderId, trim($path, '/'), $deep);
    }

    public function move(string $source, string $destination, Config $config): void
    {
        try {
            $meta = $this->requireFile($source);
            $destFull = trim($this->prefixer->prefixPath($destination), '/');
            $destDir = dirname($destFull);
            $destName = basename($destFull);
            $newParentId = ('.' === $destDir || '' === $destDir)
                ? $this->rootFolderId
                : $this->ensureDirectoryPath($destDir);

            $oldParents = implode(',', (array)($meta['parents'] ?? []));
            $query = [
                'addParents' => $newParentId,
                'supportsAllDrives' => 'true',
                'fields' => 'id,name,mimeType,size,modifiedTime,parents',
            ];
            if ('' !== $oldParents) {
                $query['removeParents'] = $oldParents;
            }

            $this->httpClient->patch(self::API_BASE . '/files/' . urlencode((string)$meta['id']), [
                'headers' => ['Authorization' => 'Bearer ' . $this->getAccessToken()],
                'query' => $query,
                'json' => ['name' => $destName],
            ]);
            $this->invalidatePathCache($source);
            $this->invalidatePathCache($destination);
        } catch (\Throwable $e) {
            throw UnableToMoveFile::fromLocationTo($source, $destination, $e);
        }
    }

    public function copy(string $source, string $destination, Config $config): void
    {
        try {
            $meta = $this->requireFile($source);
            $destFull = trim($this->prefixer->prefixPath($destination), '/');
            $destDir = dirname($destFull);
            $destName = basename($destFull);
            $newParentId = ('.' === $destDir || '' === $destDir)
                ? $this->rootFolderId
                : $this->ensureDirectoryPath($destDir);

            $this->httpClient->post(self::API_BASE . '/files/' . urlencode((string)$meta['id']) . '/copy', [
                'headers' => ['Authorization' => 'Bearer ' . $this->getAccessToken()],
                'query' => ['supportsAllDrives' => 'true'],
                'json' => ['name' => $destName, 'parents' => [$newParentId]],
            ]);
            $this->invalidatePathCache($destination);
        } catch (\Throwable $e) {
            throw UnableToCopyFile::fromLocationTo($source, $destination, $e);
        }
    }

    /**
     * @throws GuzzleException
     */
    private function getAccessToken(): string
    {
        if (null !== $this->accessToken && time() < ($this->accessTokenExpiresAt - 60)) {
            return $this->accessToken;
        }

        $resp = $this->httpClient->post(self::TOKEN_URL, [
            'form_params' => [
                'client_id' => $this->clientId,
                'client_secret' => $this->clientSecret,
                'refresh_token' => $this->refreshToken,
                'grant_type' => 'refresh_token',
            ],
        ]);

        $data = json_decode((string)$resp->getBody(), true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($data) || empty($data['access_token'])) {
            throw new RuntimeException('Google Drive OAuth2 token refresh failed.');
        }

        $this->accessToken = (string)$data['access_token'];
        $this->accessTokenExpiresAt = time() + (int)($data['expires_in'] ?? 3600);
        return $this->accessToken;
    }

    /**
     * @return array<string, mixed>|null
     * @throws GuzzleException
     */
    private function resolvePath(string $path): ?array
    {
        $fullPath = trim($this->prefixer->prefixPath($path), '/');
        if ('' === $fullPath) {
            return ['id' => $this->rootFolderId, 'name' => '', 'mimeType' => self::FOLDER_MIME];
        }
        if (isset($this->pathCache[$fullPath])) {
            return $this->pathCache[$fullPath];
        }

        $segments = explode('/', $fullPath);
        $parentId = $this->rootFolderId;
        $built = '';
        $current = null;

        foreach ($segments as $segment) {
            $built = '' === $built ? $segment : $built . '/' . $segment;
            if (isset($this->pathCache[$built])) {
                $current = $this->pathCache[$built];
                $parentId = (string)$current['id'];
                continue;
            }

            $escaped = str_replace(['\\', "'"], ['\\\\', "\\'"], $segment);
            $q = sprintf("name = '%s' and '%s' in parents and trashed = false", $escaped, $parentId);
            $resp = $this->httpClient->get(self::API_BASE . '/files', [
                'headers' => ['Authorization' => 'Bearer ' . $this->getAccessToken()],
                'query' => [
                    'q' => $q,
                    'pageSize' => 1,
                    'fields' => 'files(id,name,mimeType,size,modifiedTime,parents)',
                    'supportsAllDrives' => 'true',
                    'includeItemsFromAllDrives' => 'true',
                ],
            ]);
            $data = json_decode((string)$resp->getBody(), true, 512, JSON_THROW_ON_ERROR);
            $files = $data['files'] ?? [];
            if (empty($files)) {
                return null;
            }
            $current = $files[0];
            $this->pathCache[$built] = $current;
            $parentId = (string)$current['id'];
        }

        return $current;
    }

    /**
     * @return array<string, mixed>
     * @throws GuzzleException
     */
    private function requireFile(string $path): array
    {
        $meta = $this->resolvePath($path);
        if (null === $meta || self::FOLDER_MIME === ($meta['mimeType'] ?? '')) {
            throw new RuntimeException('File not found: ' . $path);
        }
        return $meta;
    }

    /**
     * @throws GuzzleException
     */
    private function ensureDirectoryPath(string $fullPath): string
    {
        $fullPath = trim($fullPath, '/');
        if ('' === $fullPath) {
            return $this->rootFolderId;
        }

        $segments = explode('/', $fullPath);
        $parentId = $this->rootFolderId;
        $built = '';

        foreach ($segments as $segment) {
            $built = '' === $built ? $segment : $built . '/' . $segment;
            $existing = $this->resolvePath($this->prefixer->stripPrefix($built));
            if (null !== $existing && self::FOLDER_MIME === ($existing['mimeType'] ?? '')) {
                $parentId = (string)$existing['id'];
                continue;
            }

            $resp = $this->httpClient->post(self::API_BASE . '/files', [
                'headers' => ['Authorization' => 'Bearer ' . $this->getAccessToken()],
                'query' => [
                    'supportsAllDrives' => 'true',
                    'fields' => 'id,name,mimeType,modifiedTime,parents',
                ],
                'json' => [
                    'name' => $segment,
                    'mimeType' => self::FOLDER_MIME,
                    'parents' => [$parentId],
                ],
            ]);
            $created = json_decode((string)$resp->getBody(), true, 512, JSON_THROW_ON_ERROR);
            $this->pathCache[$built] = $created;
            $parentId = (string)$created['id'];
        }

        return $parentId;
    }

    /**
     * @throws GuzzleException
     */
    private function uploadContents(string $path, string $contents): void
    {
        $existing = $this->resolvePath($path);
        if (null !== $existing && self::FOLDER_MIME !== ($existing['mimeType'] ?? '')) {
            $this->httpClient->patch(self::UPLOAD_BASE . '/files/' . urlencode((string)$existing['id']), [
                'headers' => [
                    'Authorization' => 'Bearer ' . $this->getAccessToken(),
                    'Content-Type' => 'application/octet-stream',
                ],
                'query' => ['uploadType' => 'media', 'supportsAllDrives' => 'true'],
                'body' => $contents,
            ]);
            $this->invalidatePathCache($path);
            return;
        }

        $fullPath = trim($this->prefixer->prefixPath($path), '/');
        $dir = dirname($fullPath);
        $name = basename($fullPath);
        $parentId = ('.' === $dir || '' === $dir) ? $this->rootFolderId : $this->ensureDirectoryPath($dir);

        $boundary = 'mcast_' . bin2hex(random_bytes(8));
        $metaJson = json_encode(['name' => $name, 'parents' => [$parentId]], JSON_THROW_ON_ERROR);
        $body = "--{$boundary}\r\n"
            . "Content-Type: application/json; charset=UTF-8\r\n\r\n"
            . $metaJson . "\r\n"
            . "--{$boundary}\r\n"
            . "Content-Type: application/octet-stream\r\n\r\n"
            . $contents . "\r\n"
            . "--{$boundary}--";

        $this->httpClient->post(self::UPLOAD_BASE . '/files', [
            'headers' => [
                'Authorization' => 'Bearer ' . $this->getAccessToken(),
                'Content-Type' => 'multipart/related; boundary=' . $boundary,
            ],
            'query' => ['uploadType' => 'multipart', 'supportsAllDrives' => 'true'],
            'body' => $body,
        ]);
        $this->invalidatePathCache($path);
    }

    /**
     * @return iterable<StorageAttributes>
     * @throws GuzzleException
     */
    private function listFolderRecursive(string $folderId, string $relativePrefix, bool $deep): iterable
    {
        $pageToken = null;
        do {
            $query = [
                'q' => sprintf("'%s' in parents and trashed = false", $folderId),
                'pageSize' => 200,
                'fields' => 'nextPageToken,files(id,name,mimeType,size,modifiedTime,parents)',
                'supportsAllDrives' => 'true',
                'includeItemsFromAllDrives' => 'true',
            ];
            if (null !== $pageToken) {
                $query['pageToken'] = $pageToken;
            }

            $resp = $this->httpClient->get(self::API_BASE . '/files', [
                'headers' => ['Authorization' => 'Bearer ' . $this->getAccessToken()],
                'query' => $query,
            ]);
            $data = json_decode((string)$resp->getBody(), true, 512, JSON_THROW_ON_ERROR);
            foreach ($data['files'] ?? [] as $item) {
                $name = (string)($item['name'] ?? '');
                if ('' === $name) {
                    continue;
                }
                $relPath = '' === $relativePrefix ? $name : $relativePrefix . '/' . $name;
                $fullKey = trim($this->prefixer->prefixPath($relPath), '/');
                $this->pathCache[$fullKey] = $item;

                yield $this->toStorageAttributes($relPath, $item);

                if ($deep && self::FOLDER_MIME === ($item['mimeType'] ?? '')) {
                    yield from $this->listFolderRecursive((string)$item['id'], $relPath, true);
                }
            }

            $pageToken = $data['nextPageToken'] ?? null;
        } while (null !== $pageToken);
    }

    /**
     * @param array<string, mixed> $meta
     */
    private function toStorageAttributes(string $path, array $meta): StorageAttributes
    {
        $lastModified = isset($meta['modifiedTime']) ? (strtotime((string)$meta['modifiedTime']) ?: null) : null;
        if (self::FOLDER_MIME === ($meta['mimeType'] ?? '')) {
            return new DirectoryAttributes($path, Visibility::PRIVATE, $lastModified);
        }

        $size = isset($meta['size']) ? (int)$meta['size'] : null;
        $mime = isset($meta['mimeType']) ? (string)$meta['mimeType'] : null;
        return new FileAttributes($path, $size, Visibility::PRIVATE, $lastModified, $mime);
    }

    private function invalidatePathCache(string $path): void
    {
        $fullPath = trim($this->prefixer->prefixPath($path), '/');
        unset($this->pathCache[$fullPath]);
        $prefix = $fullPath . '/';
        foreach (array_keys($this->pathCache) as $k) {
            if (str_starts_with($k, $prefix)) {
                unset($this->pathCache[$k]);
            }
        }
    }
}
