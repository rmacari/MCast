<?php

declare(strict_types=1);

namespace App\Service\SongFeedback;

use RuntimeException;

/**
 * Atomic per-station JSON store for song likes/dislikes, zero-result request searches,
 * and listener repertoire suggestions ("Não encontrou sua música?").
 */
final class SongFeedbackStore
{
    public const int MAX_SONGS = 1500;
    public const int MAX_SEARCHES = 500;
    public const int MAX_SUGGESTIONS = 500;

    public static function emptyState(): array
    {
        return [
            'songs' => [],
            'zero_searches' => [],
            'suggestions' => [],
            'next_suggestion_id' => 1,
        ];
    }

    public function read(string $directory): array
    {
        $path = $this->dataPath($directory);
        if (!is_file($path)) {
            return self::emptyState();
        }
        $raw = @file_get_contents($path);
        if (!is_string($raw) || '' === trim($raw)) {
            return self::emptyState();
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? array_merge(self::emptyState(), $decoded) : self::emptyState();
    }

    /**
     * Computes dynamic rotation weight (1..5, neutral = 3) per song_id
     * based on net listener likes - dislikes.
     *
     * @return array<string, int>
     */
    public function getWeightMap(string $directory): array
    {
        $state = $this->read($directory);
        $songs = is_array($state['songs'] ?? null) ? $state['songs'] : [];
        $weights = [];
        foreach ($songs as $songId => $row) {
            if (!is_string($songId) || '' === $songId || !is_array($row)) {
                continue;
            }
            $likes = (int)($row['likes'] ?? 0);
            $dislikes = (int)($row['dislikes'] ?? 0);
            $net = $likes - $dislikes;
            $weight = match (true) {
                $net >= 5 => 5,
                $net >= 2 => 4,
                $net <= -5 => 1,
                $net <= -2 => 2,
                default => 3,
            };
            if (3 !== $weight) {
                $weights[$songId] = $weight;
            }
        }
        return $weights;
    }

    public function mutate(string $directory, callable $mutator): mixed
    {
        if (!is_dir($directory) && !@mkdir($directory, 0770, true) && !is_dir($directory)) {
            throw new RuntimeException('Cannot create song feedback storage directory.');
        }
        $lockPath = $directory . '/.mcast-song-feedback.lock';
        $fp = @fopen($lockPath, 'c+');
        if (false === $fp) {
            throw new RuntimeException('Cannot open song feedback lock file.');
        }
        try {
            if (!flock($fp, LOCK_EX)) {
                throw new RuntimeException('Cannot lock song feedback state.');
            }
            $now = time();
            $state = $this->read($directory);
            $out = $mutator($state, $now);
            $nextState = $out['state'];

            $path = $this->dataPath($directory);
            $tmp = $path . '.tmp.' . getmypid();
            $encoded = json_encode($nextState, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . PHP_EOL;
            if (false === @file_put_contents($tmp, $encoded, LOCK_EX)) {
                throw new RuntimeException('Cannot write song feedback state.');
            }
            if (!@rename($tmp, $path)) {
                @unlink($tmp);
                throw new RuntimeException('Cannot replace song feedback state.');
            }
            @chmod($path, 0600);
            return $out['result'] ?? null;
        } finally {
            flock($fp, LOCK_UN);
            fclose($fp);
        }
    }

    public function getSongSummary(string $directory, string $songId, string $voterKey): array
    {
        $state = $this->read($directory);
        $entry = $state['songs'][$songId] ?? null;
        if (!is_array($entry)) {
            return ['song_id' => $songId, 'likes' => 0, 'dislikes' => 0, 'my_vote' => null];
        }
        return self::summarizeSong($songId, $entry, $voterKey);
    }

    public function vote(
        string $directory,
        string $songId,
        string $title,
        string $artist,
        string $vote,
        string $voterKey,
    ): array {
        return $this->mutate($directory, static function (array $state, int $now) use ($songId, $title, $artist, $vote, $voterKey): array {
            $songs = is_array($state['songs'] ?? null) ? $state['songs'] : [];
            $entry = is_array($songs[$songId] ?? null) ? $songs[$songId] : [
                'title' => $title,
                'artist' => $artist,
                'votes' => [],
                'updated_at' => $now,
            ];
            if ('' !== $title) {
                $entry['title'] = $title;
            }
            if ('' !== $artist) {
                $entry['artist'] = $artist;
            }
            $votes = is_array($entry['votes'] ?? null) ? $entry['votes'] : [];
            $current = $votes[$voterKey]['v'] ?? null;
            if ('none' === $vote || $current === $vote) {
                unset($votes[$voterKey]);
            } elseif (in_array($vote, ['up', 'down'], true)) {
                $votes[$voterKey] = ['v' => $vote, 'at' => $now];
            }
            $entry['votes'] = $votes;
            $entry['updated_at'] = $now;
            $songs[$songId] = $entry;
            if (count($songs) > self::MAX_SONGS) {
                uasort($songs, static fn(array $a, array $b): int => ((int)($b['updated_at'] ?? 0)) <=> ((int)($a['updated_at'] ?? 0)));
                $songs = array_slice($songs, 0, self::MAX_SONGS, true);
            }
            $state['songs'] = $songs;
            return ['state' => $state, 'result' => self::summarizeSong($songId, $entry, $voterKey)];
        });
    }

    public function recordZeroSearch(string $directory, string $term, string $ipHash): void
    {
        $clean = trim(preg_replace('/\s+/', ' ', $term) ?? '');
        if (mb_strlen($clean, 'UTF-8') < 3) {
            return;
        }
        $norm = mb_strtolower($clean, 'UTF-8');
        $this->mutate($directory, static function (array $state, int $now) use ($clean, $norm, $ipHash): array {
            $searches = is_array($state['zero_searches'] ?? null) ? $state['zero_searches'] : [];
            $entry = is_array($searches[$norm] ?? null) ? $searches[$norm] : [
                'term' => $clean,
                'count' => 0,
                'ips' => [],
                'last_at' => $now,
            ];
            $entry['count'] = (int)($entry['count'] ?? 0) + 1;
            $entry['last_at'] = $now;
            if ('' !== $ipHash) {
                $ips = is_array($entry['ips'] ?? null) ? $entry['ips'] : [];
                $ips[$ipHash] = $now;
                $entry['ips'] = $ips;
            }
            $searches[$norm] = $entry;
            if (count($searches) > self::MAX_SEARCHES) {
                uasort($searches, static fn(array $a, array $b): int => ((int)($b['last_at'] ?? 0)) <=> ((int)($a['last_at'] ?? 0)));
                $searches = array_slice($searches, 0, self::MAX_SEARCHES, true);
            }
            $state['zero_searches'] = $searches;
            return ['state' => $state, 'result' => true];
        });
    }

    public function addSuggestion(
        string $directory,
        string $artist,
        string $title,
        string $requesterName,
        string $note,
        string $ipHash,
    ): array {
        return $this->mutate($directory, static function (array $state, int $now) use ($artist, $title, $requesterName, $note, $ipHash): array {
            $id = max(1, (int)($state['next_suggestion_id'] ?? 1));
            $state['next_suggestion_id'] = $id + 1;
            $item = [
                'id' => $id,
                'artist' => mb_substr(trim($artist), 0, 120, 'UTF-8'),
                'title' => mb_substr(trim($title), 0, 140, 'UTF-8'),
                'requester_name' => mb_substr(trim($requesterName), 0, 60, 'UTF-8'),
                'note' => mb_substr(trim($note), 0, 240, 'UTF-8'),
                'ip_hash' => $ipHash,
                'status' => 'pending',
                'created_at' => $now,
                'updated_at' => $now,
            ];
            $list = is_array($state['suggestions'] ?? null) ? $state['suggestions'] : [];
            $list[] = $item;
            if (count($list) > self::MAX_SUGGESTIONS) {
                $list = array_slice($list, -self::MAX_SUGGESTIONS);
            }
            $state['suggestions'] = $list;
            return ['state' => $state, 'result' => $item];
        });
    }

    public function updateSuggestionStatus(string $directory, int $id, string $status): ?array
    {
        if (!in_array($status, ['pending', 'added', 'rejected'], true)) {
            return null;
        }
        return $this->mutate($directory, static function (array $state, int $now) use ($id, $status): array {
            $list = is_array($state['suggestions'] ?? null) ? $state['suggestions'] : [];
            $found = null;
            foreach ($list as $idx => $item) {
                if ((int)($item['id'] ?? 0) === $id) {
                    $list[$idx]['status'] = $status;
                    $list[$idx]['updated_at'] = $now;
                    $found = $list[$idx];
                    break;
                }
            }
            $state['suggestions'] = $list;
            return ['state' => $state, 'result' => $found];
        });
    }

    public function deleteSuggestion(string $directory, int $id): bool
    {
        return (bool)$this->mutate($directory, static function (array $state) use ($id): array {
            $list = is_array($state['suggestions'] ?? null) ? $state['suggestions'] : [];
            $before = count($list);
            $state['suggestions'] = array_values(array_filter(
                $list,
                static fn(mixed $item): bool => is_array($item) && (int)($item['id'] ?? 0) !== $id
            ));
            return ['state' => $state, 'result' => count($state['suggestions']) < $before];
        });
    }

    public function buildReport(string $directory, int $days = 30): array
    {
        $state = $this->read($directory);
        $cutoff = $days > 0 ? (time() - ($days * 86400)) : 0;
        $rows = [];
        $totalLikes = 0;
        $totalDislikes = 0;

        foreach (is_array($state['songs'] ?? null) ? $state['songs'] : [] as $songId => $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $likes = 0;
            $dislikes = 0;
            foreach (is_array($entry['votes'] ?? null) ? $entry['votes'] : [] as $rec) {
                $at = (int)($rec['at'] ?? 0);
                if ($cutoff > 0 && $at > 0 && $at < $cutoff) {
                    continue;
                }
                if (($rec['v'] ?? '') === 'up') {
                    $likes++;
                } elseif (($rec['v'] ?? '') === 'down') {
                    $dislikes++;
                }
            }
            $total = $likes + $dislikes;
            if (0 === $total) {
                continue;
            }
            $totalLikes += $likes;
            $totalDislikes += $dislikes;
            $rows[] = [
                'song_id' => (string)$songId,
                'title' => (string)($entry['title'] ?? ''),
                'artist' => (string)($entry['artist'] ?? ''),
                'likes' => $likes,
                'dislikes' => $dislikes,
                'total' => $total,
                'approval_pct' => (int)round(($likes / $total) * 100),
            ];
        }

        $topLiked = $rows;
        usort($topLiked, static fn(array $a, array $b): int => [$b['likes'], $b['approval_pct']] <=> [$a['likes'], $a['approval_pct']]);
        $topDisliked = array_values(array_filter($rows, static fn(array $r): bool => $r['dislikes'] > 0));
        usort($topDisliked, static fn(array $a, array $b): int => [$b['dislikes'], $a['approval_pct']] <=> [$a['dislikes'], $b['approval_pct']]);

        $zeroSearches = [];
        foreach (is_array($state['zero_searches'] ?? null) ? $state['zero_searches'] : [] as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $zeroSearches[] = [
                'term' => (string)($entry['term'] ?? ''),
                'count' => (int)($entry['count'] ?? 0),
                'unique_listeners' => is_array($entry['ips'] ?? null) ? count($entry['ips']) : 0,
                'last_at' => (int)($entry['last_at'] ?? 0),
            ];
        }
        usort($zeroSearches, static fn(array $a, array $b): int => [$b['count'], $b['last_at']] <=> [$a['count'], $a['last_at']]);

        $suggestions = array_values(array_reverse(is_array($state['suggestions'] ?? null) ? $state['suggestions'] : []));
        $pendingSuggestions = count(array_filter($suggestions, static fn(array $s): bool => ($s['status'] ?? 'pending') === 'pending'));
        $totalVotes = $totalLikes + $totalDislikes;

        return [
            'days' => $days,
            'summary' => [
                'total_likes' => $totalLikes,
                'total_dislikes' => $totalDislikes,
                'total_votes' => $totalVotes,
                'approval_pct' => $totalVotes > 0 ? (int)round(($totalLikes / $totalVotes) * 100) : 0,
                'zero_search_count' => count($zeroSearches),
                'pending_suggestions' => $pendingSuggestions,
            ],
            'top_liked' => array_slice($topLiked, 0, 50),
            'top_disliked' => array_slice($topDisliked, 0, 50),
            'zero_searches' => array_slice($zeroSearches, 0, 100),
            'suggestions' => $suggestions,
        ];
    }

    private function dataPath(string $directory): string
    {
        return rtrim($directory, '/') . '/mcast-song-feedback.json';
    }

    private static function summarizeSong(string $songId, array $entry, string $voterKey): array
    {
        $likes = 0;
        $dislikes = 0;
        $votes = is_array($entry['votes'] ?? null) ? $entry['votes'] : [];
        foreach ($votes as $rec) {
            if (($rec['v'] ?? '') === 'up') {
                $likes++;
            } elseif (($rec['v'] ?? '') === 'down') {
                $dislikes++;
            }
        }
        $myVote = isset($votes[$voterKey]['v']) ? (string)$votes[$voterKey]['v'] : null;
        return [
            'song_id' => $songId,
            'likes' => $likes,
            'dislikes' => $dislikes,
            'my_vote' => $myVote,
        ];
    }
}
