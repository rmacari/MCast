<?php

declare(strict_types=1);

namespace App\Service\AiAnnouncers;

/**
 * Online news collector, deduplicator, partner-restriction detector, and human-moderation gate.
 *
 * Policy:
 * - Everyday/general topics may proceed after automated checks ('auto_approved').
 * - Politics, health, crime, tragedies, accusations, and sensitive topics REQUIRE explicit
 *   human approval ('pending_human') before synthesis or broadcast. Without approval, they NEVER air.
 */
final class NewsService
{
    public const string USER_AGENT = 'MCast/1.0 (https://github.com/rmacari/MCast; news-aggregator)';

    /** @var array<string, array{national?: list<string>, international?: list<string>, sports?: list<string>}> */
    public const array RSS_FEEDS = [
        'agencia_brasil' => [
            'national' => ['https://agenciabrasil.ebc.com.br/rss/ultimasnoticias/feed.xml'],
            'international' => ['https://agenciabrasil.ebc.com.br/rss/internacional/feed.xml'],
            'sports' => ['https://agenciabrasil.ebc.com.br/rss/esportes/feed.xml'],
        ],
        'global_voices' => [
            'national' => ['https://pt.globalvoices.org/feed/'],
            'international' => ['https://globalvoices.org/feed/'],
        ],
        'pbs_news' => [
            'international' => ['https://www.pbs.org/newshour/feeds/rss/headlines'],
        ],
        'npr' => [
            'national' => ['https://feeds.npr.org/1001/rss.xml'],
            'international' => ['https://feeds.npr.org/1004/rss.xml'],
        ],
    ];

    private const array SOURCE_NAMES = [
        'station_blog' => 'Blog da Estação',
        'agencia_brasil' => 'Agência Brasil',
        'global_voices' => 'Global Voices',
        'pbs_news' => 'PBS NewsHour',
        'npr' => 'NPR',
    ];

    /** Select a fresh, permitted article from every enabled RSS source in rotation. */
    public function fetchForBroadcast(
        string $directory,
        array $config,
        array $usedUrls = [],
        string $lastSource = '',
        array $usedFingerprints = []
    ): ?array {
        $scope = (string)($config['scope'] ?? 'both');
        $enabled = [];
        foreach (self::SOURCE_NAMES as $key => $name) {
            $settings = $config['sources'][$key] ?? [];
            if (!is_array($settings) || !($settings['enabled'] ?? false)
                || (in_array($key, ['pbs_news', 'npr'], true) && !($settings['terms_accepted'] ?? false))) {
                continue;
            }
            $enabled[] = $key;
        }
        if ([] === $enabled) {
            return null;
        }
        $lastIndex = array_search($lastSource, $enabled, true);
        if (false !== $lastIndex) {
            $enabled = array_merge(array_slice($enabled, $lastIndex + 1), array_slice($enabled, 0, $lastIndex + 1));
        }

        $seenFingerprints = [];
        foreach ($enabled as $key) {
            if ('station_blog' === $key) {
                $blogItem = $this->fetchFromStationBlog(
                    $directory,
                    (array)($config['sources']['station_blog'] ?? []),
                    $usedUrls,
                    $usedFingerprints,
                    $seenFingerprints
                );
                if (null !== $blogItem) {
                    return $blogItem;
                }
                continue;
            }
            foreach (['national', 'international'] as $feedScope) {
                if (($scope === 'national' && $feedScope !== 'national')
                    || ($scope === 'international' && $feedScope !== 'international')
                    || ($feedScope === 'international' && !($config['categories']['international'] ?? true))) {
                    continue;
                }
                foreach (self::RSS_FEEDS[$key][$feedScope] ?? [] as $url) {
                    $xml = $this->fetchCachedRss($directory, $url);
                    if (null === $xml) {
                        continue;
                    }
                    foreach ($this->deduplicate($this->parseRssXml($xml, $key, $feedScope)) as $item) {
                        $normUrl = self::normalizeUrl((string)$item['url']);
                        if (!$this->isBroadcastable($item)
                            || in_array((string)$item['url'], $usedUrls, true)
                            || ('' !== $normUrl && in_array($normUrl, $usedUrls, true))
                            || !$this->isAllowedEditorial($item, (array)($config['categories'] ?? []))) {
                            continue;
                        }
                        $fingerprint = self::fingerprint((string)$item['title']);
                        if (self::matchesUsedFingerprint($fingerprint, $usedFingerprints)) {
                            continue;
                        }
                        $isDuplicate = false;
                        foreach ($seenFingerprints as $seen) {
                            if (self::isSimilarHeadline($fingerprint, $seen)) {
                                $isDuplicate = true;
                                break;
                            }
                        }
                        if ($isDuplicate) {
                            continue;
                        }
                        $seenFingerprints[] = $fingerprint;
                        return [
                            'text' => (string)$item['title'] . ('' !== trim((string)$item['summary'])
                                ? '. Contexto: ' . mb_substr((string)$item['summary'], 0, 220) : ''),
                            'source_name' => self::SOURCE_NAMES[$key],
                            'source_key' => $key,
                            'source_url' => (string)$item['url'],
                            'fingerprint' => $fingerprint,
                        ];
                    }
                }
            }
        }
        return null;
    }

    /**
     * @param array<string, mixed> $settings
     * @param list<string> $usedUrls
     * @param list<string> $usedFingerprints
     * @param list<string> $seenFingerprints
     * @return array<string, string>|null
     */
    private function fetchFromStationBlog(
        string $directory,
        array $settings,
        array $usedUrls,
        array $usedFingerprints,
        array &$seenFingerprints
    ): ?array {
        $postsFile = rtrim($directory, '/') . '/mcast-site/posts.json';
        if (!is_file($postsFile)) {
            return null;
        }
        $posts = json_decode((string)@file_get_contents($postsFile), true);
        if (!is_array($posts)) {
            return null;
        }
        $maxDays = max(1, min(365, (int)($settings['max_days'] ?? 7)));
        $cutoff = time() - ($maxDays * 86400);

        foreach ($posts as $post) {
            if (!is_array($post) || (($post['status'] ?? 'published') === 'draft')) {
                continue;
            }
            $title = trim((string)($post['title'] ?? ''));
            if ($title === '') {
                continue;
            }
            $pubTs = strtotime((string)($post['published_at'] ?? ''));
            if (false === $pubTs || $pubTs < $cutoff) {
                continue;
            }
            $slug = trim((string)($post['slug'] ?? ($post['id'] ?? '')));
            $urlKey = 'station_blog:' . ($slug !== '' ? $slug : md5($title));
            if (in_array($urlKey, $usedUrls, true)) {
                continue;
            }
            $fingerprint = self::fingerprint($title);
            if (self::matchesUsedFingerprint($fingerprint, $usedFingerprints)) {
                continue;
            }
            $isDuplicate = false;
            foreach ($seenFingerprints as $seen) {
                if (self::isSimilarHeadline($fingerprint, $seen)) {
                    $isDuplicate = true;
                    break;
                }
            }
            if ($isDuplicate) {
                continue;
            }
            $seenFingerprints[] = $fingerprint;
            $summary = trim(strip_tags((string)($post['excerpt'] ?? '')));
            if ($summary === '') {
                $summary = trim(preg_replace('/\s+/u', ' ', strip_tags((string)($post['content_html'] ?? ''))) ?? '');
            }
            return [
                'text' => $title . ('' !== $summary ? '. Contexto: ' . mb_substr($summary, 0, 260) : ''),
                'source_name' => self::SOURCE_NAMES['station_blog'],
                'source_key' => 'station_blog',
                'source_url' => $urlKey,
                'fingerprint' => $fingerprint,
                'cite_and_invite_site' => (bool)($settings['cite_and_invite_site'] ?? true),
            ];
        }
        return null;
    }

    public static function fingerprint(string $title): string
    {
        $ascii = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $title);
        $clean = mb_strtolower(false !== $ascii ? $ascii : $title, 'UTF-8');
        $clean = (string)preg_replace('/[^a-z0-9]+/u', ' ', $clean);
        $stop = [
            'a', 'o', 'as', 'os', 'de', 'da', 'do', 'das', 'dos', 'e', 'em', 'no', 'na', 'nos', 'nas',
            'para', 'por', 'com', 'um', 'uma', 'the', 'and', 'of', 'to', 'in', 'on', 'for', 'with',
        ];
        $tokens = array_values(array_filter(
            preg_split('/\s+/', trim($clean)) ?: [],
            static fn(string $t): bool => mb_strlen($t, 'UTF-8') >= 3 && !in_array($t, $stop, true)
        ));
        return implode(' ', array_values(array_unique($tokens)));
    }

    public static function isSimilarHeadline(string $a, string $b, int $minPercent = 50): bool
    {
        $ta = array_values(array_unique(array_filter(explode(' ', $a))));
        $tb = array_values(array_unique(array_filter(explode(' ', $b))));
        if ([] === $ta || [] === $tb) {
            return false;
        }
        $intersection = count(array_intersect($ta, $tb));
        $min = min(count($ta), count($tb));
        return $min > 0 && (int)round(($intersection / $min) * 100) >= $minPercent;
    }

    public static function matchesUsedFingerprint(string $fingerprint, array $usedFingerprints): bool
    {
        foreach ($usedFingerprints as $used) {
            if (is_string($used) && self::isSimilarHeadline($fingerprint, $used)) {
                return true;
            }
        }
        return false;
    }

    public static function normalizeUrl(string $url): string
    {
        $clean = trim($url);
        if ('' === $clean) {
            return '';
        }
        $parts = parse_url($clean);
        if (!is_array($parts) || empty($parts['host'])) {
            return mb_strtolower(rtrim($clean, '/'), 'UTF-8');
        }
        $host = mb_strtolower((string)$parts['host'], 'UTF-8');
        $path = rtrim((string)($parts['path'] ?? ''), '/');
        return $host . $path;
    }

    private function fetchCachedRss(string $directory, string $url): ?string
    {
        $cache = $directory . '/.mcast-news-' . substr(hash('sha256', $url), 0, 16) . '.xml';
        if (is_file($cache) && time() - (int)filemtime($cache) < 900) {
            $cached = @file_get_contents($cache);
            if (is_string($cached) && '' !== $cached) {
                return $cached;
            }
        }
        $ctx = stream_context_create(['http' => ['timeout' => 4, 'user_agent' => self::USER_AGENT]]);
        $xml = @file_get_contents($url, false, $ctx);
        if (!is_string($xml) || '' === $xml) {
            return null;
        }
        @file_put_contents($cache, $xml);
        return $xml;
    }

    private function isAllowedEditorial(array $item, array $categories): bool
    {
        $haystack = mb_strtolower((string)$item['title'] . ' ' . (string)($item['category'] ?? ''), 'UTF-8');
        if (preg_match('/\b(futebol|seleção|campeonato|atleta|olimpíad|esporte|sport|football|soccer|match|team)\w*/iu', $haystack)) {
            return false; // Sports belongs to its separately configured module.
        }
        $category = match (true) {
            (bool)preg_match('/\b(economia|economy|economic|mercado financeiro|inflation|inflação)\b/iu', $haystack) => 'economy',
            (bool)preg_match('/\b(tecnologia|technology|tecnológico|artificial intelligence)\b/iu', $haystack) => 'technology',
            (bool)preg_match('/\b(cultura|culture|cinema|literatura|música|arte)\b/iu', $haystack) => 'culture',
            default => 'general',
        };
        return (bool)($categories[$category] ?? true);
    }

    /** @var list<string> */
    private const array SENSITIVE_KEYWORDS = [
        // Politics
        'eleição', 'eleicao', 'eleições', 'eleicoes', 'presidente', 'senado', 'câmara dos deputados',
        'congresso', 'ministro', 'stf', 'partido', 'candidato', 'governador', 'prefeito', 'deputado',
        'election', 'senate', 'parliament', 'president', 'congress', 'política', 'politica', 'politics',
        // Health / medical
        'vacina', 'epidemia', 'pandemia', 'vírus', 'virus', 'câncer', 'cancer', 'hospital', 'doença',
        'doenca', 'sus ', 'anvisa', 'saúde', 'saude', 'health', 'disease', 'outbreak', 'salud',
        // Crime / accusations / tragedies
        'homicídio', 'homicidio', 'assassinato', 'estupro', 'tráfico', 'trafico', 'preso', 'prisão',
        'prisao', 'polícia', 'policia', 'acusado', 'acusação', 'acusacao', 'denunciado', 'corrupção',
        'corrupcao', 'desabamento', 'incêndio', 'incendio', 'tragédia', 'tragedia', 'mortos', 'vítimas',
        'vitimas', 'atentado', 'tiroteio', 'murder', 'shooting', 'arrested', 'indicted', 'tragedy',
        'killed', 'dead', 'crime', 'crimen', 'asesinato', 'tragedia', 'acusado',
        'shot', 'shoot', 'gun', 'police', 'immigration', 'immigrant', 'deport', 'trial', 'court',
        'judge', 'lawsuit', 'attack', 'victim', 'death', 'terror', 'abuse', 'protest', 'war',
        'military', 'sanction', 'election', 'government', 'trump', 'biden', 'white house',
    ];

    /** @var list<string> */
    private const array PARTNER_RESTRICTION_MARKERS = [
        'agência estado', 'estadão conteúdo', 'folhapress', 'reuters', 'afp', 'france presse',
        'associated press', 'agência efe', 'efe/', 'xinhua', 'ansa', 'lusa', 'deutsche welle',
    ];

    /**
     * Classify whether a news item touches a sensitive topic requiring human approval.
     */
    public function isSensitiveTopic(string $title, string $summary, string $category = ''): bool
    {
        $cat = mb_strtolower(trim($category), 'UTF-8');
        if (in_array($cat, ['politics', 'health', 'crime', 'tragedy'], true)) {
            return true;
        }
        $haystack = mb_strtolower($title . ' ' . $summary, 'UTF-8');
        foreach (self::SENSITIVE_KEYWORDS as $kw) {
            if (str_contains($haystack, $kw)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Detect third-party partner material inside Agência Brasil feeds that may carry republication restrictions.
     */
    public function hasPartnerRestriction(string $sourceKey, string $title, string $summary, string $author): bool
    {
        if ('agencia_brasil' !== $sourceKey) {
            return false;
        }
        $haystack = mb_strtolower($title . ' ' . $summary . ' ' . $author, 'UTF-8');
        foreach (self::PARTNER_RESTRICTION_MARKERS as $marker) {
            if (str_contains($haystack, $marker)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Parse an RSS/Atom XML document into normalized news items with attribution & moderation status.
     *
     * @return list<array<string, mixed>>
     */
    public function parseRssXml(string $xml, string $sourceKey, string $scope, int $maxAgeHours = 24): array
    {
        $prev = libxml_use_internal_errors(true);
        $doc = simplexml_load_string($xml, 'SimpleXMLElement', LIBXML_NOCDATA | LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        if (false === $doc) {
            return [];
        }

        $items = [];
        $cutoff = time() - ($maxAgeHours * 3600);
        $rawItems = $doc->channel->item ?? $doc->entry ?? [];

        foreach ($rawItems as $entry) {
            $title = trim(strip_tags((string)($entry->title ?? '')));
            $link = trim((string)($entry->link['href'] ?? $entry->link ?? ''));
            $desc = trim(strip_tags((string)($entry->description ?? $entry->summary ?? '')));
            $pubRaw = trim((string)($entry->pubDate ?? $entry->updated ?? $entry->published ?? ''));
            $author = trim((string)($entry->author->name ?? $entry->author ?? ''));
            $category = trim((string)($entry->category ?? ''));
            if ('' === $author) {
                $dc = $entry->children('http://purl.org/dc/elements/1.1/');
                $author = trim((string)($dc->creator ?? ''));
            }

            if ('' === $title || '' === $link) {
                continue;
            }
            // Never rebroadcast podcast audio enclosures (PBS/NPR policy).
            if (isset($entry->enclosure) && str_contains(strtolower((string)($entry->enclosure['type'] ?? '')), 'audio')) {
                continue;
            }

            $pubTs = '' !== $pubRaw ? strtotime($pubRaw) : time();
            if (false !== $pubTs && $pubTs < $cutoff) {
                continue;
            }

            $restricted = $this->hasPartnerRestriction($sourceKey, $title, $desc, $author);
            $sensitive = $this->isSensitiveTopic($title, $desc, $category);
            $status = $restricted ? 'blocked_partner_restriction' : ($sensitive ? 'pending_human' : 'auto_approved');

            $items[] = [
                'id' => substr(hash('sha256', $sourceKey . '|' . $link), 0, 16),
                'dedup_key' => hash('sha256', mb_strtolower((string)preg_replace('/[^\p{L}\p{N}]+/u', '', $title), 'UTF-8')),
                'source' => $sourceKey,
                'scope' => $scope,
                'title' => mb_substr($title, 0, 200),
                'summary' => mb_substr($desc, 0, 400),
                'url' => $link,
                'author' => $author,
                'category' => $category,
                'published_at' => false !== $pubTs ? gmdate('c', $pubTs) : gmdate('c'),
                'collected_at' => gmdate('c'),
                'sensitive' => $sensitive,
                'partner_restricted' => $restricted,
                'approval_status' => $status,
                'used_in_interventions' => [],
            ];
        }

        return $items;
    }

    /**
     * Deduplicate items across sources while preserving first-seen attribution.
     *
     * @param list<array<string, mixed>> $items
     * @return list<array<string, mixed>>
     */
    public function deduplicate(array $items): array
    {
        $seen = [];
        $out = [];
        foreach ($items as $item) {
            $key = (string)($item['dedup_key'] ?? $item['url'] ?? '');
            if ('' === $key || isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $out[] = $item;
        }
        return $out;
    }

    /**
     * Only items that are 'auto_approved' or explicitly 'human_approved' may be synthesized or broadcast.
     */
    public function isBroadcastable(array $item): bool
    {
        $status = (string)($item['approval_status'] ?? '');
        if ('blocked_partner_restriction' === $status) {
            return false;
        }
        if (($item['sensitive'] ?? false) && 'human_approved' !== $status) {
            return false;
        }
        return in_array($status, ['auto_approved', 'human_approved'], true);
    }
}
