<?php

declare(strict_types=1);

namespace App\Media\Metadata;

/**
 * MCast: Intelligent PT-BR + EN Title Case & optional noise cleanup for music metadata.
 */
final class SmartMetadataFormatter
{
    /** @var array<string, true> */
    private const array LOWERCASE_WORDS = [
        // PT-BR
        'a' => true, 'as' => true, 'o' => true, 'os' => true,
        'e' => true, 'ou' => true, 'de' => true, 'da' => true,
        'do' => true, 'das' => true, 'dos' => true, 'em' => true,
        'na' => true, 'no' => true, 'nas' => true, 'nos' => true,
        'com' => true, 'por' => true, 'para' => true, 'pra' => true,
        'sem' => true, 'sob' => true, 'ao' => true, 'aos' => true,
        'à' => true, 'às' => true, 'um' => true, 'uma' => true,
        'uns' => true, 'umas' => true, 'num' => true, 'numa' => true,
        // EN
        'an' => true, 'the' => true, 'and' => true, 'but' => true,
        'or' => true, 'nor' => true, 'for' => true, 'so' => true,
        'yet' => true, 'at' => true, 'by' => true, 'from' => true,
        'in' => true, 'into' => true, 'of' => true, 'off' => true,
        'on' => true, 'onto' => true, 'out' => true, 'over' => true,
        'to' => true, 'up' => true, 'with' => true, 'vs' => true,
        'vs.' => true, 'ft' => true, 'ft.' => true, 'feat' => true,
        'feat.' => true, 'w/' => true,
    ];

    /** @var array<string, string> */
    private const array PRESERVE_ACRONYMS = [
        'dj' => 'DJ',
        'djs' => 'DJs',
        'mc' => 'MC',
        'fm' => 'FM',
        'am' => 'AM',
        'ac/dc' => 'AC/DC',
        'inxs' => 'INXS',
        'abba' => 'ABBA',
        'rem' => 'REM',
        'r.e.m.' => 'R.E.M.',
        'bts' => 'BTS',
        'usa' => 'USA',
        'uk' => 'UK',
        'nyc' => 'NYC',
        'vip' => 'VIP',
        'hq' => 'HQ',
        'hd' => 'HD',
        'tv' => 'TV',
        'bpm' => 'BPM',
        'mp3' => 'MP3',
        'ii' => 'II',
        'iii' => 'III',
        'iv' => 'IV',
        'vi' => 'VI',
        'vii' => 'VII',
        'viii' => 'VIII',
        'ix' => 'IX',
        'xi' => 'XI',
        'xii' => 'XII',
        'u2' => 'U2',
        'ub40' => 'UB40',
        'elo' => 'ELO',
        'omd' => 'OMD',
        'r&b' => 'R&B',
    ];

    /** @var array<string, string> Unambiguous PT-BR words & Brazilian proper names missing diacritics */
    private const array PT_ACCENT_MAP = [
        'veronica' => 'verônica', 'monica' => 'mônica', 'sonia' => 'sônia', 'tania' => 'tânia',
        'cassia' => 'cássia', 'legiao' => 'legião', 'acustico' => 'acústico', 'acustica' => 'acústica',
        'coracao' => 'coração', 'cancao' => 'canção', 'paixao' => 'paixão', 'solidao' => 'solidão',
        'emocao' => 'emoção', 'ilusao' => 'ilusão', 'verao' => 'verão', 'nacao' => 'nação',
        'razao' => 'razão', 'estacao' => 'estação', 'programacao' => 'programação',
        'musica' => 'música', 'musicas' => 'músicas', 'sabado' => 'sábado', 'dedicatoria' => 'dedicatória',
        'joao' => 'joão', 'sao' => 'são', 'fabio' => 'fábio', 'flavio' => 'flávio',
        'sergio' => 'sérgio', 'cesar' => 'césar', 'jose' => 'josé', 'andre' => 'andré',
        'ines' => 'inês', 'ninguem' => 'ninguém', 'alguem' => 'alguém', 'tambem' => 'também',
        'voce' => 'você', 'atras' => 'atrás', 'alem' => 'além', 'proximo' => 'próximo',
        'ultimo' => 'último', 'unico' => 'único', 'classico' => 'clássico', 'romantico' => 'romântico',
    ];

    public static function format(?string $value, bool $cleanNoise = false, bool $fixAccents = true): ?string
    {
        if (null === $value) {
            return null;
        }

        $text = trim($value);
        if ('' === $text) {
            return $text;
        }

        if ($cleanNoise) {
            $text = self::cleanNoise($text);
            if ('' === $text) {
                return $text;
            }
        }

        // Collapse repeated whitespace
        $text = preg_replace('/\s+/u', ' ', $text) ?? $text;

        $words = preg_split('/(\s+)/u', $text, -1, PREG_SPLIT_DELIM_CAPTURE);
        if (false === $words) {
            return $text;
        }

        // Collect indices of actual word tokens (non-whitespace)
        $wordIndices = [];
        foreach ($words as $i => $tok) {
            if ('' !== trim($tok)) {
                $wordIndices[] = $i;
            }
        }

        $firstWordIdx = $wordIndices[0] ?? -1;
        $lastWordIdx = $wordIndices !== [] ? $wordIndices[count($wordIndices) - 1] : -1;
        $forceNextCap = true;

        foreach ($words as $i => $tok) {
            if ('' === trim($tok)) {
                continue;
            }

            $isFirst = ($i === $firstWordIdx);
            $isLast = ($i === $lastWordIdx);
            $words[$i] = self::formatToken($tok, $isFirst || $isLast || $forceNextCap, $fixAccents);

            // Force capitalization after sentence/clause separators
            $trimmed = trim($tok);
            $lastChar = mb_substr($trimmed, -1, 1, 'UTF-8');
            $forceNextCap = in_array($lastChar, [':', '-', '—', '–', '/', '('], true);
        }

        return implode('', $words);
    }

    private static function formatToken(string $token, bool $forceCap, bool $fixAccents = true): string
    {
        // Separate leading/trailing punctuation like "(" or ")"
        if (!preg_match('/^([(\["\'«]*)(.+?)([)\]".,!?;:»]*)$/u', $token, $m)) {
            return $token;
        }

        $lead = $m[1];
        $core = $m[2];
        $trail = $m[3];

        // If preceded by opening bracket/quote, force capitalization
        if ('' !== $lead && preg_match('/[(\["\'«]/u', $lead)) {
            $forceCap = true;
        }

        $lower = mb_strtolower($core, 'UTF-8');
        if ($fixAccents && isset(self::PT_ACCENT_MAP[$lower])) {
            $lower = self::PT_ACCENT_MAP[$lower];
            $core = $lower;
        }

        // Exact acronym match
        if (isset(self::PRESERVE_ACRONYMS[$lower])) {
            return $lead . self::PRESERVE_ACRONYMS[$lower] . $trail;
        }

        // Decade patterns like 80s, 80's, 90s, 90's
        if (preg_match('/^\d{2,4}\'?s$/u', $lower)) {
            return $lead . $lower . $trail;
        }

        // Keep short prepositions/articles lowercase unless forced
        if (!$forceCap && isset(self::LOWERCASE_WORDS[$lower])) {
            return $lead . $lower . $trail;
        }

        // Handle hyphenated or slash-separated subwords (e.g. "re-recorded", "rock/pop")
        if (preg_match('/[-\/]/u', $core)) {
            $parts = preg_split('/([-\/])/u', $core, -1, PREG_SPLIT_DELIM_CAPTURE);
            if (false !== $parts) {
                $out = '';
                foreach ($parts as $idx => $part) {
                    if ('-' === $part || '/' === $part) {
                        $out .= $part;
                    } else {
                        $out .= self::capitalizeWord($part, 0 === $idx);
                    }
                }
                return $lead . $out . $trail;
            }
        }

        return $lead . self::capitalizeWord($core, true) . $trail;
    }

    private static function capitalizeWord(string $word, bool $capFirst): string
    {
        $lower = mb_strtolower($word, 'UTF-8');
        if (isset(self::PRESERVE_ACRONYMS[$lower])) {
            return self::PRESERVE_ACRONYMS[$lower];
        }

        // Handle apostrophe contractions: I'll, Don't, Can't, It's, O'Connor, Rock'n'Roll
        if (str_contains($lower, "'") || str_contains($lower, '’')) {
            $normalized = str_replace('’', "'", $lower);
            $parts = explode("'", $normalized);
            $first = self::ucfirstUtf8($parts[0]);
            $rest = [];
            for ($k = 1; $k < count($parts); $k++) {
                $p = $parts[$k];
                // Keep common English contraction suffixes lowercase ('ll, 't, 's, 're, 've, 'm, 'd, 'n)
                if (in_array($p, ['ll', 't', 's', 're', 've', 'm', 'd', 'n'], true)) {
                    $rest[] = $p;
                } else {
                    $rest[] = self::ucfirstUtf8($p);
                }
            }
            return $first . "'" . implode("'", $rest);
        }

        return $capFirst ? self::ucfirstUtf8($lower) : $lower;
    }

    private static function ucfirstUtf8(string $str): string
    {
        if ('' === $str) {
            return '';
        }
        $first = mb_strtoupper(mb_substr($str, 0, 1, 'UTF-8'), 'UTF-8');
        return $first . mb_substr($str, 1, null, 'UTF-8');
    }

    private static function cleanNoise(string $text): string
    {
        // Replace underscores with spaces
        $text = str_replace('_', ' ', $text);

        // Strip common YouTube/download tags in parentheses or brackets
        $patterns = [
            '/\s*[\(\[]\s*(?:official\s+)?(?:music\s+)?(?:video|audio|lyric(?:s)?(?:\s+video)?|visualizer|hq|hd|4k|full\s+hd|mv)\s*[\)\]]/iu',
        ];
        foreach ($patterns as $pattern) {
            $text = preg_replace($pattern, '', $text) ?? $text;
        }

        $text = preg_replace('/\s+/u', ' ', $text) ?? $text;
        return trim($text, " \t\n\r\0\x0B-");
    }
}
