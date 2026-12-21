<?php

declare(strict_types=1);

namespace App\Media\Online;

/**
 * A source that can be searched for importable audio.
 */
interface SearchProviderInterface
{
    public function getSource(): string;

    /**
     * Whether the provider has everything it needs to run (API keys, etc.).
     *
     * @param array<string, string> $keys
     */
    public function isConfigured(array $keys): bool;

    /**
     * @param array<string, string> $keys
     *
     * @return list<OnlineTrack>
     */
    public function search(string $query, int $limit, array $keys): array;

    /**
     * @return list<string>
     */
    public function getAudioHostSuffixes(): array;
}
