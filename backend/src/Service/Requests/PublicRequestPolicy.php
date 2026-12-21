<?php

declare(strict_types=1);

namespace App\Service\Requests;

use App\Entity\Station;
use App\Entity\StationMedia;
use App\Radio\AutoDJ\Scheduler;
use App\Utilities\Time;
use Carbon\CarbonImmutable;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Public listener rules shared by the request form and the live chat.
 */
final readonly class PublicRequestPolicy
{
    public function __construct(
        private Scheduler $scheduler
    ) {
    }

    public function violation(
        Station $station,
        StationMedia $mediaItem,
        EntityManagerInterface $em
    ): ?string {
        $nowLocal = CarbonImmutable::now($station->getTimezoneObject());

        // A. Active program request policy (all | program_only | disabled).
        $activePrograms = [];
        foreach ($station->playlists as $programPl) {
            if (
                !$programPl->is_enabled
                || 'program' !== $programPl->category
                || !is_array($programPl->program_config)
                || 0 === $programPl->schedule_items->count()
            ) {
                continue;
            }
            if (!$this->scheduler->isPlaylistScheduledToPlayNow($programPl, $nowLocal, true)) {
                continue;
            }
            $isRecorded = 'recorded' === ($programPl->program_config['mode'] ?? null);
            $pol = (string)($programPl->program_config['request_policy'] ?? 'all');
            $activePrograms[] = [
                'playlist' => $programPl,
                'recorded' => $isRecorded ? 1 : 0,
                'policyRank' => 'all' === $pol ? 1 : 0,
                'id' => $programPl->id,
            ];
        }

        if (!empty($activePrograms)) {
            usort($activePrograms, static function (array $a, array $b): int {
                return ($a['recorded'] <=> $b['recorded'])
                    ?: ($a['policyRank'] <=> $b['policyRank'])
                    ?: ($a['id'] <=> $b['id']);
            });
            /** @var \App\Entity\StationPlaylist $programPl */
            $programPl = $activePrograms[0]['playlist'];
            $policy = (string)($programPl->program_config['request_policy'] ?? 'all');

            if ('disabled' === $policy) {
                return sprintf(
                    __('Os pedidos de música estão pausados durante o programa %s.'),
                    $programPl->name
                );
            }

            if ('program_only' === $policy) {
                $allowedIds = [$programPl->id => true];
                $extras = is_array($programPl->program_config['extra_music_sources'] ?? null)
                    ? $programPl->program_config['extra_music_sources']
                    : [];
                foreach ($extras as $src) {
                    $extraId = (int)($src['playlist_id'] ?? 0);
                    if ($extraId > 0) {
                        $allowedIds[$extraId] = true;
                    }
                }

                $matchesProgram = false;
                foreach ($mediaItem->playlists as $spm) {
                    if (isset($allowedIds[$spm->playlist->id])) {
                        $matchesProgram = true;
                        break;
                    }
                }

                if (!$matchesProgram) {
                    return sprintf(
                        __('Durante o programa %s, só é possível pedir músicas deste programa.'),
                        $programPl->name
                    );
                }
            }
        }

        // B. Hourly throttle for thematic playlists requested outside their scheduled block.
        $offLimit = (int)$station->backend_config->request_off_block_limit_per_hour;
        if ($offLimit <= 0) {
            return null;
        }

        $offPlaylistIds = [];
        $hasActivePlaylist = false;
        foreach ($mediaItem->playlists as $spm) {
            $pl = $spm->playlist;
            if ($pl->station->id !== $station->id || !$pl->include_in_requests) {
                continue;
            }
            if ($pl->is_enabled && $this->scheduler->isPlaylistScheduledToPlayNow($pl, $nowLocal, true)) {
                $hasActivePlaylist = true;
                break;
            }
            $offPlaylistIds[] = $pl->id;
        }

        if ($hasActivePlaylist || [] === $offPlaylistIds) {
            return null;
        }

        $sinceUtc = Time::nowUtc()->modify('-1 hour');
        $recentOffCount = (int)$em->createQuery(
            <<<'DQL'
                SELECT COUNT(DISTINCT sr.id)
                FROM App\Entity\StationRequest sr
                JOIN sr.track sm
                JOIN sm.playlists spm
                WHERE sr.station = :station
                AND sr.timestamp >= :since
                AND spm.playlist IN (:playlistIds)
            DQL
        )->setParameter('station', $station)
            ->setParameter('since', $sinceUtc)
            ->setParameter('playlistIds', array_values(array_unique($offPlaylistIds)))
            ->getSingleScalarResult();

        if ($recentOffCount >= $offLimit) {
            return sprintf(
                __('Já atingimos o limite de %d pedidos por hora deste estilo fora do horário do programa. Escolha outra música do acervo!'),
                $offLimit
            );
        }

        return null;
    }
}
