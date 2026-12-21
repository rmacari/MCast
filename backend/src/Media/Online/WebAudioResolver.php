<?php

declare(strict_types=1);

namespace App\Media\Online;

use GuzzleHttp\Client;
use RuntimeException;
use Throwable;

/**
 * Resolves a public web page to a direct audio URL.
 *
 * It never executes JavaScript and never bypasses anti-bot/captcha pages: it
 * only reads the HTML and looks for og:audio, <audio>/<source>, JSON-LD
 * contentUrl or a direct audio link. When nothing is found the importer can
 * still try yt-dlp on the page URL.
 */
final readonly class WebAudioResolver
{
    private const int MAX_HTML_BYTES = 2097152;
    private const array AUDIO_EXTENSIONS = ['mp3', 'm4a', 'aac', 'ogg', 'oga', 'opus', 'flac', 'wav'];

    public function __construct(
        private Client $client,
        private UrlGuard $guard
    ) {
    }

    public function resolve(string $pageUrl): ?string
    {
        $url = $this->guard->assertSafe($pageUrl, []);

        for ($redirects = 0; $redirects <= 3; $redirects++) {
            $response = $this->client->request('GET', $url, $this->pinnedOptions([
                'stream' => true,
                'timeout' => 20,
                'connect_timeout' => 10,
                'allow_redirects' => false,
                'headers' => [
                    'User-Agent' => 'MCast/1.0 (https://github.com/rmacari/MCast)',
                    'Accept' => 'text/html,audio/*;q=0.9,*/*;q=0.5',
                ],
            ], $url));

            $status = $response->getStatusCode();

            if (in_array($status, [301, 302, 303, 307, 308], true)) {
                $location = $response->getHeaderLine('Location');
                if ('' === $location) {
                    return null;
                }
                $url = $this->guard->assertSafe($location, []);
                continue;
            }

            if (200 !== $status) {
                return null;
            }

            $contentType = strtolower($response->getHeaderLine('Content-Type'));
            if (str_starts_with($contentType, 'audio/')) {
                return $url;
            }

            if (!str_contains($contentType, 'html') && !str_contains($contentType, 'text/plain')) {
                return null;
            }

            $html = '';
            $body = $response->getBody();
            while (!$body->eof() && strlen($html) < self::MAX_HTML_BYTES) {
                $chunk = $body->read(65536);
                if ('' === $chunk) {
                    break;
                }
                $html .= $chunk;
            }

            foreach (self::extractAudioCandidates($html, $url) as $candidate) {
                try {
                    return $this->guard->assertSafe($candidate, []);
                } catch (Throwable) {
                    continue;
                }
            }

            return null;
        }

        return null;
    }

    /**
     * @return list<string>
     */
    public static function extractAudioCandidates(string $html, string $baseUrl): array
    {
        $candidates = [];

        $dom = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $loaded = @$dom->loadHTML('<?xml encoding="UTF-8">' . $html);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if ($loaded) {
            foreach ($dom->getElementsByTagName('meta') as $meta) {
                $key = strtolower($meta->getAttribute('property') ?: $meta->getAttribute('name'));
                if (in_array($key, ['og:audio', 'og:audio:secure_url', 'twitter:player:stream'], true)) {
                    $candidates[] = $meta->getAttribute('content');
                }
            }

            foreach (['audio', 'source'] as $tag) {
                foreach ($dom->getElementsByTagName($tag) as $node) {
                    $candidates[] = $node->getAttribute('src');
                }
            }

            foreach ($dom->getElementsByTagName('a') as $anchor) {
                $href = $anchor->getAttribute('href');
                if ('' !== $href && self::looksLikeAudioPath($href)) {
                    $candidates[] = $href;
                }
            }

            foreach ($dom->getElementsByTagName('script') as $script) {
                if ('application/ld+json' !== strtolower(trim($script->getAttribute('type')))) {
                    continue;
                }
                $decoded = json_decode(trim($script->textContent), true);
                if (is_array($decoded)) {
                    self::collectJsonAudio($decoded, $candidates);
                }
            }
        }

        if (preg_match_all(
            '#https?://[^\s"\'<>\\\\]+\.(?:' . implode('|', self::AUDIO_EXTENSIONS) . ')(?:\?[^\s"\'<>\\\\]*)?#i',
            $html,
            $matches
        ) > 0) {
            foreach ($matches[0] as $match) {
                $candidates[] = $match;
            }
        }

        $result = [];
        foreach ($candidates as $candidate) {
            $candidate = html_entity_decode(trim((string)$candidate), ENT_QUOTES | ENT_HTML5);
            if ('' === $candidate || str_starts_with($candidate, 'data:')) {
                continue;
            }

            $absolute = self::absolutize($candidate, $baseUrl);
            if (null !== $absolute && !in_array($absolute, $result, true)) {
                $result[] = $absolute;
            }
        }

        return $result;
    }

    /**
     * @param list<string> $candidates
     */
    private static function collectJsonAudio(array $value, array &$candidates): void
    {
        foreach ($value as $key => $item) {
            if (is_string($item)) {
                if (in_array(strtolower((string)$key), ['contenturl', 'audio', 'url'], true) && self::looksLikeAudioPath($item)) {
                    $candidates[] = $item;
                }
                continue;
            }

            if (is_array($item)) {
                self::collectJsonAudio($item, $candidates);
            }
        }
    }

    private static function looksLikeAudioPath(string $value): bool
    {
        $path = (string)parse_url($value, PHP_URL_PATH);

        return in_array(strtolower((string)pathinfo($path, PATHINFO_EXTENSION)), self::AUDIO_EXTENSIONS, true);
    }

    private static function absolutize(string $value, string $baseUrl): ?string
    {
        if (preg_match('#^https?://#i', $value)) {
            return $value;
        }

        $base = parse_url($baseUrl);
        if (!is_array($base) || !isset($base['scheme'], $base['host'])) {
            return null;
        }

        $prefix = $base['scheme'] . '://' . $base['host']
            . (isset($base['port']) ? ':' . $base['port'] : '');

        if (str_starts_with($value, '//')) {
            return $base['scheme'] . ':' . $value;
        }

        if (str_starts_with($value, '/')) {
            return $prefix . $value;
        }

        $path = (string)($base['path'] ?? '/');
        $dir = str_ends_with($path, '/') ? rtrim($path, '/') : dirname($path);
        $dir = '/' === $dir ? '' : rtrim($dir, '/');

        return $prefix . $dir . '/' . $value;
    }

    /**
     * @param array<string, mixed> $options
     *
     * @return array<string, mixed>
     */
    private function pinnedOptions(array $options, string $url): array
    {
        $host = (string)parse_url($url, PHP_URL_HOST);
        $scheme = strtolower((string)parse_url($url, PHP_URL_SCHEME));
        $port = (int)(parse_url($url, PHP_URL_PORT) ?: ('https' === $scheme ? 443 : 80));

        if ('' === $host) {
            throw new RuntimeException('invalid_url');
        }

        $ips = $this->guard->resolveValidatedIps($host);
        if ([] === $ips) {
            throw new RuntimeException('unresolved_host');
        }

        $options['curl'] = [
            CURLOPT_RESOLVE => array_map(
                static fn(string $ip): string => $host . ':' . $port . ':' . $ip,
                $ips
            ),
        ];

        return $options;
    }
}
