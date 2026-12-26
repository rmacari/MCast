<?php

declare(strict_types=1);

namespace App\Radio\Backend\Liquidsoap\Command;

use App\Cache\NowPlayingCache;
use App\Container\EntityManagerAwareTrait;
use App\Entity\Repository\SongHistoryRepository;
use App\Entity\Repository\StationPlaylistMediaRepository;
use App\Entity\Repository\StationQueueRepository;
use App\Entity\Song;
use App\Entity\SongHistory;
use App\Entity\Station;
use App\Entity\StationMedia;
use App\Entity\StationPlaylist;
use App\Entity\StationQueue;
use App\Utilities\Types;
use RuntimeException;

final class FeedbackCommand extends AbstractCommand
{
    use EntityManagerAwareTrait;

    public function __construct(
        private readonly StationQueueRepository $queueRepo,
        private readonly StationPlaylistMediaRepository $spmRepo,
        private readonly SongHistoryRepository $historyRepo,
        private readonly NowPlayingCache $nowPlayingCache
    ) {
    }

    protected function doRun(
        Station $station,
        bool $asAutoDj = false,
        array $payload = []
    ): bool {
        if (!$asAutoDj) {
            return false;
        }

        // Process Liquidsoap list.assoc to JSON mapping
        $payload = array_map(
            fn($dataVal) => match (true) {
                'true' === $dataVal || 'false' === $dataVal => Types::bool(
                    $dataVal,
                    false,
                    true
                ),
                is_numeric($dataVal) => Types::float($dataVal),
                default => $dataVal
            },
            $payload
        );

        // Process extra metadata sent by Liquidsoap (if it exists).
        $historyRow = $this->getSongHistory($station, $payload);
        $this->em->persist($historyRow);

        $this->historyRepo->changeCurrentSong($station, $historyRow);
        $this->em->flush();

        $this->nowPlayingCache->forceUpdate($station);
        $this->broadcastMixedOverlayToChat($station, $historyRow, $payload);
        return true;
    }

    private function broadcastMixedOverlayToChat(Station $station, SongHistory $historyRow, array $payload): void
    {
        try {
            $cfg = $station->backend_config;
            $mode = (string)$cfg->public_chat_broadcast_ai_mode;
            if (!$cfg->public_chat_enabled || !in_array($mode, ['text', 'audio', 'both'], true)) {
                return;
            }
            $dir = $station->getRadioConfigDir();
            $songId = (string)$historyRow->song_id;
            $sqId = !empty($payload['sq_id']) ? (int)$payload['sq_id'] : null;
            $match = null;

            // 1) Check mixed talkover overlays (sent-overlays.json).
            $file = $dir . '/mcast-ai-interventions/sent-overlays.json';
            if (is_file($file)) {
                $list = json_decode((string)@file_get_contents($file), true);
                if (is_array($list) && [] !== $list) {
                    foreach (array_reverse($list) as $entry) {
                        if (!is_array($entry)) {
                            continue;
                        }
                        if (null !== $sqId && (int)($entry['target_queue_id'] ?? 0) === $sqId) {
                            $match = $entry;
                            break;
                        }
                        if ('' !== $songId && (string)($entry['target_song_id'] ?? '') === $songId) {
                            $match = $entry;
                            break;
                        }
                    }
                }
            }

            // 2) Fallback: check separated AI interventions (interventions.json) when the track itself is an AI speech.
            if (null === $match) {
                $intFile = $dir . '/mcast-ai-interventions/interventions.json';
                $rawUri = (string)($payload['filename'] ?? $payload['initial_uri'] ?? '');
                if ('' === $rawUri && null !== $sqId) {
                    $sqRow = $this->em->find(\App\Entity\StationQueue::class, $sqId);
                    if ($sqRow instanceof \App\Entity\StationQueue) {
                        $rawUri = (string)($sqRow->autodj_custom_uri ?? '');
                    }
                }
                $uriBase = '' !== $rawUri ? basename($rawUri) : '';
                if (is_file($intFile) && '' !== $uriBase) {
                    $intList = json_decode((string)@file_get_contents($intFile), true);
                    if (is_array($intList) && [] !== $intList) {
                        foreach (array_reverse($intList) as $entry) {
                            if (!is_array($entry)) {
                                continue;
                            }
                            $entryPath = (string)($entry['path'] ?? $entry['file'] ?? '');
                            if ('' !== $entryPath && basename($entryPath) === $uriBase) {
                                $match = $entry;
                                break;
                            }
                        }
                    }
                }
            }

            if (null === $match) {
                return;
            }
            $text = trim((string)($match['text'] ?? $match['display_text'] ?? $match['spoken_text'] ?? ''));
            $path = trim((string)($match['file'] ?? $match['path'] ?? ''));
            $includeText = in_array($mode, ['text', 'both'], true) && '' !== $text;
            $includeAudio = in_array($mode, ['audio', 'both'], true) && '' !== $path && is_file($path);
            if (!$includeText && !$includeAudio) {
                return;
            }
            $voiceId = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($match['id'] ?? ''))
                ?: substr(hash('sha256', $path . '|' . time()), 0, 16);
            $extraDelay = (int)round(max(0.0, (float)($match['mix_delay_seconds'] ?? 0.0)));
            $cliveDelay = 0;
            if ($cfg->external_processor_enabled) {
                $aiFile = $dir . '/mcast-ai-announcers.json';
                $aiRaw = is_file($aiFile) ? @file_get_contents($aiFile) : false;
                $aiData = is_string($aiRaw) ? json_decode($aiRaw, true) : null;
                if (is_array($aiData)) {
                    $cliveDelay = max(0, min(60, (int)($aiData['automation']['clive_delay_seconds'] ?? 0)));
                }
            }
            $configuredDelay = (int)$cfg->public_chat_broadcast_ai_delay_seconds;
            $delay = max(15, min(120, $configuredDelay > 0 ? $configuredDelay : 15)) + $extraDelay + $cliveDelay;
            $author = trim((string)($match['announcer_name'] ?? '')) ?: 'Locutor IA';
            $now = time();
            $publishAt = $now + $delay;
            (new \App\Service\PublicChat\PublicChatStore())->appendMessage($dir, [
                'type' => 'ai',
                'author' => $author,
                'badge' => 'NO AR',
                'color' => '#ff5a1f',
                'text' => $includeText ? $text : '',
                'created_at' => $publishAt,
                'publish_at' => $publishAt,
                'audio_voice_id' => $voiceId,
                'audio_url' => $includeAudio ? '/api/station/' . $station->id . '/chat/voice/' . $voiceId : null,
                'audio_file' => $includeAudio ? $path : null,
            ]);
        } catch (\Throwable) {
            // Never disrupt feedback processing.
        }
    }

    private function getSongHistory(
        Station $station,
        array $payload
    ): SongHistory {
        if (empty($payload['media_id'])) {
            if (empty($payload['artist']) && empty($payload['title'])) {
                throw new RuntimeException('No payload provided.');
            }

            $newSong = Song::createFromArray([
                'artist' => $payload['artist'] ?? '',
                'title' => $payload['title'] ?? '',
            ]);

            if (!$this->historyRepo->isDifferentFromCurrentSong($station, $newSong)) {
                throw new RuntimeException('Song is not different from current song.');
            }

            return new SongHistory(
                $station,
                $newSong
            );
        }

        $media = $this->em->find(StationMedia::class, $payload['media_id']);
        if (!$media instanceof StationMedia) {
            throw new RuntimeException('Media ID does not exist for station.');
        }

        if (!$this->historyRepo->isDifferentFromCurrentSong($station, $media)) {
            throw new RuntimeException('Song is not different from current song.');
        }

        if (!empty($payload['sq_id'])) {
            $sq = $this->em->find(StationQueue::class, $payload['sq_id']);
        } else {
            $sq = $this->queueRepo->findRecentlyCuedSong($station, $media);

            if (null !== $sq) {
                // If there's an existing record, ensure it has all the proper metadata.
                if (null === $sq->media) {
                    $sq->media = $media;
                }

                if (!empty($payload['playlist_id']) && null === $sq->playlist) {
                    $playlist = $this->em->find(StationPlaylist::class, $payload['playlist_id']);
                    if ($playlist instanceof StationPlaylist) {
                        $sq->playlist = $playlist;
                    }
                }

                $this->em->persist($sq);
                $this->em->flush();
            }
        }

        if (null !== $sq) {
            $this->queueRepo->trackPlayed($station, $sq);
            return SongHistory::fromQueue($sq);
        }

        $history = new SongHistory($station, $media);
        $history->media = $media;

        if (!empty($payload['playlist_id'])) {
            $playlist = $this->em->find(StationPlaylist::class, $payload['playlist_id']);
            if ($playlist instanceof StationPlaylist) {
                $history->playlist = $playlist;

                $spm = $this->spmRepo->findByPlaylistAndMedia($playlist, $media);
                if ($spm !== null) {
                    $spm->played();
                    $this->em->persist($spm);
                    $this->em->flush();

                    if ($this->spmRepo->isQueueEmpty($playlist)) {
                        $this->spmRepo->resetQueue($playlist);
                    }
                }
            }
        }

        $history->updateVisibility();

        return $history;
    }
}
