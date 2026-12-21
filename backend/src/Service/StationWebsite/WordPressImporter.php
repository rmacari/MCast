<?php

declare(strict_types=1);

namespace App\Service\StationWebsite;

use App\Entity\Station;
use RuntimeException;

final class WordPressImporter
{
    public function __construct(
        private readonly SiteStore $store
    ) {
    }

    /** @return array{imported_posts: int, updated_posts: int, imported_pages: int, downloaded_images: int} */
    public function importFromUrl(Station $station, string $wpUrl, bool $importPages = true): array
    {
        $base = rtrim(trim($wpUrl), '/');
        if (!preg_match('#^https?://#i', $base)) {
            $base = 'https://' . $base;
        }

        $categories = $this->fetchJson($base . '/wp-json/wp/v2/categories?per_page=100');
        $catMap = [];
        if (is_array($categories)) {
            foreach ($categories as $c) {
                if (is_array($c) && isset($c['id'], $c['name'])) {
                    $catMap[(int)$c['id']] = html_entity_decode((string)$c['name'], ENT_QUOTES | ENT_HTML5, 'UTF-8');
                }
            }
        }

        $wpPosts = $this->fetchJson($base . '/wp-json/wp/v2/posts?per_page=100&_embed=1');
        if (!is_array($wpPosts)) {
            throw new RuntimeException('Não foi possível ler os posts em ' . $base . '/wp-json/wp/v2/posts');
        }

        $existingPosts = $this->store->readPosts($station);
        $bySlug = [];
        foreach ($existingPosts as $idx => $p) {
            $bySlug[(string)($p['slug'] ?? '')] = $idx;
        }

        $imported = 0;
        $updated = 0;
        $images = 0;

        foreach ($wpPosts as $wp) {
            if (!is_array($wp)) {
                continue;
            }
            $slug = SiteStore::slugify((string)($wp['slug'] ?? $wp['title']['rendered'] ?? 'post'));
            $title = html_entity_decode(strip_tags((string)($wp['title']['rendered'] ?? 'Sem título')), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $excerpt = html_entity_decode(trim(strip_tags((string)($wp['excerpt']['rendered'] ?? ''))), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $contentHtml = (string)($wp['content']['rendered'] ?? '');
            $publishedAt = (string)($wp['date'] ?? date('c'));

            $cats = [];
            foreach ((array)($wp['categories'] ?? []) as $cid) {
                if (isset($catMap[(int)$cid]) && strtolower($catMap[(int)$cid]) !== 'uncategorized') {
                    $cats[] = $catMap[(int)$cid];
                }
            }

            $coverImage = '';
            $featuredUrl = $wp['_embedded']['wp:featuredmedia'][0]['source_url'] ?? '';
            if (is_string($featuredUrl) && $featuredUrl !== '') {
                $local = $this->downloadMedia($station, $featuredUrl);
                if ($local !== '') {
                    $coverImage = $local;
                    $images++;
                }
            }

            $postData = [
                'id' => isset($bySlug[$slug]) ? ($existingPosts[$bySlug[$slug]]['id'] ?? ('post_' . bin2hex(random_bytes(4)))) : ('post_' . bin2hex(random_bytes(4))),
                'slug' => $slug,
                'title' => $title,
                'excerpt' => $excerpt,
                'content_html' => $contentHtml,
                'cover_image' => $coverImage !== '' ? $coverImage : (isset($bySlug[$slug]) ? (string)($existingPosts[$bySlug[$slug]]['cover_image'] ?? '') : ''),
                'categories' => $cats,
                'status' => 'published',
                'published_at' => $publishedAt,
                'updated_at' => date('c'),
                'author_name' => (string)($wp['_embedded']['author'][0]['name'] ?? ''),
                'seo_title' => $title,
                'seo_description' => mb_substr($excerpt, 0, 160),
            ];

            if (isset($bySlug[$slug])) {
                $existingPosts[$bySlug[$slug]] = $postData;
                $updated++;
            } else {
                $existingPosts[] = $postData;
                $bySlug[$slug] = count($existingPosts) - 1;
                $imported++;
            }
        }

        $this->store->savePosts($station, $existingPosts);

        $importedPages = 0;
        if ($importPages) {
            $wpPages = $this->fetchJson($base . '/wp-json/wp/v2/pages?per_page=50');
            if (is_array($wpPages)) {
                $pages = $this->store->readPages($station);
                foreach ($wpPages as $wpPage) {
                    if (!is_array($wpPage)) {
                        continue;
                    }
                    $wpSlug = strtolower((string)($wpPage['slug'] ?? ''));
                    $targetSlug = null;
                    if (str_contains($wpSlug, 'sobre')) {
                        $targetSlug = 'sobre';
                    } elseif ($wpSlug === 'contato') {
                        $targetSlug = 'contato';
                    }
                    if ($targetSlug === null) {
                        continue;
                    }
                    $html = trim((string)($wpPage['content']['rendered'] ?? ''));
                    if ($html === '') {
                        continue;
                    }
                    foreach ($pages as &$page) {
                        if (($page['slug'] ?? '') === $targetSlug) {
                            $page['title'] = html_entity_decode(strip_tags((string)($wpPage['title']['rendered'] ?? $page['title'])), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                            $page['content_html'] = $html;
                            $importedPages++;
                            break;
                        }
                    }
                    unset($page);
                }
                $this->store->savePages($station, $pages);
            }
        }

        return [
            'imported_posts' => $imported,
            'updated_posts' => $updated,
            'imported_pages' => $importedPages,
            'downloaded_images' => $images,
        ];
    }

    private function safeHttpGet(string $url, int $maxBytes = 10485760): ?string
    {
        $currentUrl = trim($url);
        for ($hop = 0; $hop <= 4; $hop++) {
            if (!preg_match('#^https?://#i', $currentUrl) || !filter_var($currentUrl, FILTER_VALIDATE_URL)) {
                return null;
            }
            $host = strtolower((string)(parse_url($currentUrl, PHP_URL_HOST) ?? ''));
            $ip = $host !== '' ? gethostbyname($host) : '';
            if ('' === $host || in_array($host, ['localhost', '127.0.0.1', '::1'], true)
                || !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                return null;
            }
            $scheme = strtolower((string)(parse_url($currentUrl, PHP_URL_SCHEME) ?? 'https'));
            $port = (int)(parse_url($currentUrl, PHP_URL_PORT) ?? ($scheme === 'https' ? 443 : 80));
            if (!in_array($port, [80, 443], true)) {
                return null;
            }
            $buffer = '';
            $exceeded = false;
            $ch = curl_init($currentUrl);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => false,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
                CURLOPT_RESOLVE => ["{$host}:{$port}:{$ip}"],
                CURLOPT_TIMEOUT => 15,
                CURLOPT_USERAGENT => 'MCast-Website-Importer/1.0',
                CURLOPT_WRITEFUNCTION => static function ($chHandle, string $chunk) use (&$buffer, &$exceeded, $maxBytes): int {
                    if (strlen($buffer) + strlen($chunk) > $maxBytes) {
                        $exceeded = true;
                        return 0;
                    }
                    $buffer .= $chunk;
                    return strlen($chunk);
                },
            ]);
            curl_exec($ch);
            $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $redir = (string)curl_getinfo($ch, CURLINFO_REDIRECT_URL);
            curl_close($ch);
            if ($exceeded) {
                return null;
            }
            if ($code >= 300 && $code < 400 && '' !== $redir && preg_match('#^https?://#i', $redir)) {
                $currentUrl = $redir;
                continue;
            }
            if ($code < 200 || $code >= 400 || '' === $buffer) {
                return null;
            }
            return $buffer;
        }
        return null;
    }

    private function fetchJson(string $url): mixed
    {
        $raw = $this->safeHttpGet($url, 5 * 1024 * 1024);
        if (null === $raw) {
            return null;
        }
        return json_decode($raw, true);
    }

    private function downloadMedia(Station $station, string $url): string
    {
        $ext = strtolower(pathinfo((string)parse_url($url, PHP_URL_PATH), PATHINFO_EXTENSION));
        if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true)) {
            $ext = 'jpg';
        }
        $filename = substr(sha1($url), 0, 16) . '.' . $ext;
        $target = $this->store->getMediaDir($station) . '/blog/' . $filename;
        if (is_file($target) && filesize($target) > 0) {
            return 'media/blog/' . $filename;
        }
        $data = $this->safeHttpGet($url, 10 * 1024 * 1024);
        if (null === $data || @getimagesizefromstring($data) === false) {
            return '';
        }
        @file_put_contents($target, $data);
        return 'media/blog/' . $filename;
    }
}
