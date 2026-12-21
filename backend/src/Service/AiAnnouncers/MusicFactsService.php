<?php

declare(strict_types=1);

namespace App\Service\AiAnnouncers;

/**
 * Verifiable music facts resolver:
 * 1. MCast Editorial registry (station-authored/approved facts with source + validity)
 * 2. Wikidata API / SPARQL (CC0)
 * 3. MusicBrainz API v2 (optional, disabled by default due to commercial API terms; 1 req/s + User-Agent)
 *
 * Returns null whenever match confidence is uncertain (caller announces only artist & title).
 */
final class MusicFactsService
{
    public const string USER_AGENT = 'MCast/1.0 (https://github.com/rmacari/MCast; radio-automation)';
    private static float $lastMusicBrainzCall = 0.0;

    /**
     * Resolve a verifiable music fact for a specific recording.
     *
     * @param array<string, array<string, mixed>> $editorialItems
     * @param array{editorial_enabled?: bool, wikidata_enabled?: bool, musicbrainz_enabled?: bool} $config
     * @return ?array{fact: string, source_name: string, source_url: string, retrieved_at: string, recording_match: string}
     */
    public function resolveForTrack(
        string $artist,
        string $title,
        array $editorialItems,
        array $config,
        ?callable $httpGet = null,
        array $filters = [],
    ): ?array {
        $cleanArtist = trim($artist);
        $cleanTitle = trim($title);
        if ('' === $cleanArtist || '' === $cleanTitle) {
            return null;
        }

        // 1. Station editorial facts first (highest trust, zero external latency).
        if (!isset($config['editorial_enabled']) || (bool)$config['editorial_enabled']) {
            $ed = $this->matchEditorial($cleanArtist, $cleanTitle, $editorialItems);
            if (null !== $ed && self::isFactAllowed($ed['fact'], $filters)) {
                return $ed;
            }
        }

        // 2. Wikidata (CC0 structured data).
        if (!isset($config['wikidata_enabled']) || (bool)$config['wikidata_enabled']) {
            $wd = $this->queryWikidata($cleanArtist, $cleanTitle, $httpGet);
            if (null !== $wd && self::isFactAllowed($wd['fact'], $filters)) {
                return $wd;
            }
        }

        // 3. MusicBrainz (opt-in only; disabled by default due to commercial API terms).
        if ((bool)($config['musicbrainz_enabled'] ?? false)) {
            $mb = $this->queryMusicBrainz($cleanArtist, $cleanTitle, $httpGet);
            if (null !== $mb && self::isFactAllowed($mb['fact'], $filters)) {
                return $mb;
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed> $filters
     */
    public static function isFactAllowed(string $fact, array $filters = []): bool
    {
        $checks = [
            'ignore_album' => '/(?:\bálbum\b|\balbum\b|\bno disco\b|\bdo disco\b|\bdisco de estúdio\b)/iu',
            'ignore_release_year' => '/\b(?:19|20)\d{2}\b/u',
            'ignore_label' => '/\b(?:gravadora|record label|selo discográfico|selo)\b/iu',
            'ignore_producer' => '/\b(?:produtor|produtora|produzido|produzida|producer|produced)\b/iu',
            'ignore_chart_position' => '/\b(?:parada|chart|billboard|top\s*\d+|#\d+)\b/iu',
        ];

        foreach ($checks as $filter => $pattern) {
            if (empty($filters[$filter])) {
                continue;
            }
            if (1 === preg_match($pattern, $fact)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Match an active, non-expired editorial fact for this track/artist.
     */
    private function matchEditorial(string $artist, string $title, array $editorialItems): ?array
    {
        $normArtist = $this->normalize($artist);
        $normTitle = $this->normalize($title);
        $nowTs = time();

        $best = null;
        foreach ($editorialItems as $item) {
            if (!is_array($item) || ($item['type'] ?? '') !== 'music_fact' || !($item['enabled'] ?? true)) {
                continue;
            }
            $validUntil = trim((string)($item['valid_until'] ?? ''));
            if ('' !== $validUntil) {
                $exp = strtotime($validUntil);
                if (false !== $exp && $exp < $nowTs) {
                    continue;
                }
            }
            $itArtist = $this->normalize((string)($item['artist'] ?? ''));
            $itTrack = $this->normalize((string)($item['track'] ?? ''));
            if ('' === $itArtist || $itArtist !== $normArtist) {
                continue;
            }
            // Differentiate versions/covers: if editorial specifies a track, require exact normalized match.
            if ('' !== $itTrack && $itTrack !== $normTitle) {
                continue;
            }
            if (null === $best || (int)($item['priority'] ?? 5) > (int)($best['priority'] ?? 5)) {
                $best = $item;
            }
        }

        if (null === $best) {
            return null;
        }

        return [
            'fact' => (string)$best['content'],
            'source_name' => (string)($best['source_name'] ?: 'Editorial MCast'),
            'source_url' => (string)($best['source_url'] ?? ''),
            'retrieved_at' => (string)($best['updated_at'] ?? gmdate('c')),
            'recording_match' => 'editorial_exact',
        ];
    }

    private function queryWikidata(string $artist, string $title, ?callable $httpGet): ?array
    {
        $search = rawurlencode("{$title} {$artist}");
        $url = "https://www.wikidata.org/w/api.php?action=wbsearchentities&search={$search}&language=en&limit=3&format=json";
        $raw = $this->fetch($url, $httpGet);
        if (null === $raw) {
            return null;
        }
        $data = json_decode($raw, true);
        $hits = is_array($data['search'] ?? null) ? $data['search'] : [];
        foreach ($hits as $hit) {
            $desc = mb_strtolower((string)($hit['description'] ?? ''), 'UTF-8');
            $label = $this->normalize((string)($hit['label'] ?? ''));
            if ($label !== $this->normalize($this->stripVersionTags($title))) {
                continue;
            }
            if (!str_contains($desc, 'song') && !str_contains($desc, 'single') && !str_contains($desc, 'recording')) {
                continue;
            }
            $id = (string)($hit['id'] ?? '');
            if ('' === $id) {
                continue;
            }
            return [
                'fact' => (string)($hit['description'] ?? ''),
                'source_name' => 'Wikidata (CC0)',
                'source_url' => "https://www.wikidata.org/wiki/{$id}",
                'retrieved_at' => gmdate('c'),
                'recording_match' => $this->detectVersionNote($title),
            ];
        }

        return null;
    }

    private function queryMusicBrainz(string $artist, string $title, ?callable $httpGet): ?array
    {
        // Enforce MusicBrainz 1 req/s rate limit.
        $elapsed = microtime(true) - self::$lastMusicBrainzCall;
        if (null === $httpGet && $elapsed < 1.05) {
            usleep((int)((1.05 - $elapsed) * 1_000_000));
        }
        self::$lastMusicBrainzCall = microtime(true);

        $q = rawurlencode(sprintf('recording:"%s" AND artist:"%s"', $title, $artist));
        $url = "https://musicbrainz.org/ws/2/recording?query={$q}&limit=3&fmt=json";
        $raw = $this->fetch($url, $httpGet);
        if (null === $raw) {
            return null;
        }
        $data = json_decode($raw, true);
        $recs = is_array($data['recordings'] ?? null) ? $data['recordings'] : [];
        foreach ($recs as $rec) {
            $score = (int)($rec['score'] ?? 0);
            if ($score < 90) {
                continue;
            }
            $mbId = (string)($rec['id'] ?? '');
            $firstDate = (string)($rec['first-release-date'] ?? '');
            $releaseTitle = (string)($rec['releases'][0]['title'] ?? '');
            if ('' === $firstDate && '' === $releaseTitle) {
                continue;
            }
            $parts = [];
            if ('' !== $firstDate) {
                $parts[] = "lançada em {$firstDate}";
            }
            if ('' !== $releaseTitle) {
                $parts[] = "do álbum {$releaseTitle}";
            }
            return [
                'fact' => implode(', ', $parts),
                'source_name' => 'MusicBrainz',
                'source_url' => "https://musicbrainz.org/recording/{$mbId}",
                'retrieved_at' => gmdate('c'),
                'recording_match' => $this->detectVersionNote($title),
            ];
        }

        return null;
    }

    private function fetch(string $url, ?callable $httpGet): ?string
    {
        if (null !== $httpGet) {
            return $httpGet($url, self::USER_AGENT);
        }
        $ch = curl_init($url);
        if (false === $ch) {
            return null;
        }
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 5,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_USERAGENT => self::USER_AGENT,
            CURLOPT_HTTPHEADER => ['Accept: application/json'],
        ]);
        $out = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return (is_string($out) && $code >= 200 && $code < 300) ? $out : null;
    }

    private function normalize(string $s): string
    {
        $s = mb_strtolower(trim($s), 'UTF-8');
        return (string)preg_replace('/\s+/u', ' ', $s);
    }

    private function stripVersionTags(string $title): string
    {
        return trim((string)preg_replace('/\s*[\(\[](remaster(ed)?|live|acoustic|radio edit|cover|version)[^\)\]]*[\)\]]/iu', '', $title));
    }

    private function detectVersionNote(string $title): string
    {
        $lower = mb_strtolower($title, 'UTF-8');
        if (str_contains($lower, 'remaster')) {
            return 'remaster';
        }
        if (str_contains($lower, 'cover')) {
            return 'cover';
        }
        if (str_contains($lower, 'live') || str_contains($lower, 'ao vivo')) {
            return 'live';
        }
        return 'original';
    }
}
