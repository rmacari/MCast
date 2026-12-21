<?php

declare(strict_types=1);

namespace App\Entity\StorageLocationAdapter;

use App\Entity\Enums\StorageLocationAdapters;
use App\Entity\StorageLocation;
use App\Flysystem\Adapter\ExtendedAdapterInterface;
use App\Flysystem\Adapter\GoogleDriveAdapter;
use GuzzleHttp\Client;
use InvalidArgumentException;

final class GoogleDriveStorageLocationAdapter extends AbstractStorageLocationLocationAdapter
{
    public function __construct(
        private readonly Client $httpClient
    ) {
    }

    public function getType(): StorageLocationAdapters
    {
        return StorageLocationAdapters::GoogleDrive;
    }

    public function getStorageAdapter(): ExtendedAdapterInterface
    {
        $clientId = trim((string)($this->storageLocation->gdriveClientId ?? ''));
        $clientSecret = trim((string)($this->storageLocation->gdriveClientSecret ?? ''));
        $refreshToken = trim((string)($this->storageLocation->gdriveRefreshToken ?? ''));
        $rootFolderId = trim((string)($this->storageLocation->gdriveFolderId ?? '')) ?: 'root';

        if ('' === $clientId || '' === $clientSecret || '' === $refreshToken) {
            throw new InvalidArgumentException(
                'Google Drive requires Client ID, Client Secret, and Refresh Token.'
            );
        }

        return new GoogleDriveAdapter(
            $this->httpClient,
            $clientId,
            $clientSecret,
            $refreshToken,
            $rootFolderId,
            self::filterPath($this->storageLocation->path)
        );
    }

    public static function filterPath(string $path): string
    {
        return trim($path, '/');
    }

    public static function getUri(StorageLocation $storageLocation, ?string $suffix = null): string
    {
        $path = self::applyPath($storageLocation->path, $suffix);
        $folder = trim((string)($storageLocation->gdriveFolderId ?? '')) ?: 'root';
        $hash = substr(md5($folder . ':' . ($storageLocation->gdriveClientId ?? '')), 0, 10);

        return 'gdrive://' . $hash . '/' . ltrim($path, '/');
    }
}
