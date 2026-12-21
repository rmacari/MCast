<?php

declare(strict_types=1);

namespace App\Service;

use App\Container\EnvironmentAwareTrait;
use App\Container\LoggerAwareTrait;
use App\Container\SettingsAwareTrait;
use App\Entity\Api\Admin\UpdateDetails;
use App\Version;
use Exception;
use GuzzleHttp\Client;
use GuzzleHttp\RequestOptions;
use RuntimeException;

final class AzuraCastCentral
{
    use LoggerAwareTrait;
    use EnvironmentAwareTrait;
    use SettingsAwareTrait;

    private const string BASE_URL = 'https://central.azuracast.com';

    public function __construct(
        private readonly Version $version,
        private readonly Client $httpClient,
    ) {
    }

    /**
     * Check GitHub for MCast updates (never calls AzuraCast Central).
     */
    public function checkForUpdates(): UpdateDetails
    {
        $localCommit = $this->version->getCommitHash() ?? '';
        $rollingUpdates = 0;

        try {
            $response = $this->httpClient->request(
                'GET',
                'https://api.github.com/repos/rmacari/MCast/commits/main',
                [
                    RequestOptions::HTTP_ERRORS => false,
                    RequestOptions::TIMEOUT => 8,
                    RequestOptions::HEADERS => [
                        'Accept' => 'application/vnd.github+json',
                        'User-Agent' => 'MCast-Updater',
                    ],
                ]
            );

            if ($response->getStatusCode() === 200) {
                $payload = json_decode($response->getBody()->getContents(), true, 512, JSON_THROW_ON_ERROR);
                $remoteSha = is_array($payload) ? (string)($payload['sha'] ?? '') : '';
                if ('' !== $remoteSha && '' !== $localCommit && !str_starts_with($remoteSha, $localCommit)) {
                    $rollingUpdates = 1;
                }
            }
        } catch (Exception $e) {
            $this->logger->debug('MCast update check skipped: ' . $e->getMessage());
        }

        return UpdateDetails::fromArray([
            'current_release' => Version::STABLE_VERSION,
            'latest_release' => Version::STABLE_VERSION,
            'needs_release_update' => false,
            'rolling_updates_available' => $rollingUpdates,
            'rolling_updates_list' => [],
        ]);
    }

    public function getUniqueIdentifier(): string
    {
        return $this->readSettings()->app_unique_identifier;
    }

    /**
     * Ping the AzuraCast Central server to retrieve this installation's likely public-facing IP.
     *
     * @param bool $cached
     */
    public function getIp(bool $cached = true): ?string
    {
        $settings = $this->readSettings();
        $ip = ($cached)
            ? $settings->external_ip
            : null;

        if (empty($ip)) {
            try {
                $response = $this->httpClient->request(
                    'GET',
                    self::BASE_URL . '/ip'
                );

                $bodyRaw = $response->getBody()->getContents();
                $body = json_decode($bodyRaw, true, 512, JSON_THROW_ON_ERROR);

                $ip = $body['ip'] ?? null;
            } catch (Exception $e) {
                $this->logger->error('Could not fetch remote IP: ' . $e->getMessage());
                $ip = null;
            }

            if (!empty($ip) && $cached) {
                $settings->external_ip = $ip;
                $this->writeSettings($settings);
            }
        }

        return $ip;
    }
}
