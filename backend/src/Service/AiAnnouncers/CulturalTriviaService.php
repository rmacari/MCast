<?php

declare(strict_types=1);

namespace App\Service\AiAnnouncers;

use DateTimeImmutable;

/** Short, sourced cultural anniversaries from the Portuguese Wikipedia daily feed. */
final class CulturalTriviaService
{
    private const string USER_AGENT = 'MCast/1.0 (https://github.com/rmacari/MCast; cultural-trivia)';
    private const string CULTURE_PATTERN = '/\b(arte|artista|ator|atriz|cantor|cantora|música|musical|compositor|compositora|escritor|escritora|poeta|literatura|livro|cinema|filme|diretor|diretora|pintor|pintora|pintura|teatro|dança|museu|fotógraf|arquitet|festival|orquestra|banda)\w*/iu';
    private const string MUSIC_POP_PATTERN = '/\b(música|musical|cantor|cantora|banda|álbum|disco|vinil|rock|pop|jazz|samba|mpb|cinema|filme|festival|show|rádio|televisão|série|oscar|grammy|hit|single)\w*/iu';

    /** @return ?array{text: string, source_name: string, source_url: string} */
    public function fetch(string $directory, DateTimeImmutable $day, array $usedUrls = [], string $mode = 'events_only'): ?array
    {
        $monthDay = $day->format('m/d');
        $kinds = ('all' === $mode) ? ['events', 'births'] : ['events'];
        $pattern = ('music_pop_only' === $mode) ? self::MUSIC_POP_PATTERN : self::CULTURE_PATTERN;
        foreach ($kinds as $kind) {
            $url = 'https://pt.wikipedia.org/api/rest_v1/feed/onthisday/' . $kind . '/' . $monthDay;
            $cache = $directory . '/.mcast-cultural-' . $day->format('md') . '-' . $kind . '.json';
            $raw = is_file($cache) && time() - (int)filemtime($cache) < 86400
                ? @file_get_contents($cache) : false;
            if (!is_string($raw) || '' === $raw) {
                $ctx = stream_context_create(['http' => ['timeout' => 5, 'user_agent' => self::USER_AGENT]]);
                $raw = @file_get_contents($url, false, $ctx);
                if (is_string($raw) && '' !== $raw) {
                    @file_put_contents($cache, $raw);
                }
            }
            $decoded = is_string($raw) ? json_decode($raw, true) : null;
            if (!is_array($decoded) || !is_array($decoded[$kind] ?? null)) {
                continue;
            }
            foreach ($decoded[$kind] as $event) {
                if (!is_array($event)) {
                    continue;
                }
                $description = trim((string)($event['text'] ?? ''));
                $year = (int)($event['year'] ?? 0);
                if ($year < 1000 || $year > (int)$day->format('Y')
                    || ('births' === $kind && $year > (int)$day->format('Y') - 25)
                    || mb_strlen($description) < 15
                    || mb_strlen($description) > 190 || !preg_match($pattern, $description)) {
                    continue;
                }
                $pages = is_array($event['pages'] ?? null) ? $event['pages'] : [];
                $pageUrl = (string)($pages[0]['content_urls']['desktop']['page'] ?? '');
                if (!str_starts_with($pageUrl, 'https://pt.wikipedia.org/wiki/') || in_array($pageUrl, $usedUrls, true)) {
                    continue;
                }
                $text = 'Nesta data, em ' . $year . ', ' . ('births' === $kind
                    ? 'nasceu ' . $description
                    : mb_strtolower(mb_substr($description, 0, 1)) . mb_substr($description, 1));
                return ['text' => rtrim($text, '. ') . '.', 'source_name' => 'Wikipédia', 'source_url' => $pageUrl];
            }
        }
        return null;
    }
}
