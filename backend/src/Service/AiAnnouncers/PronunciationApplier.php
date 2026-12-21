<?php

declare(strict_types=1);

namespace App\Service\AiAnnouncers;

/** Applies station-wide and announcer-specific pronunciation overrides exclusively to TTS input text. */
final class PronunciationApplier
{
    /**
     * Apply whole-expression pronunciation rules.
     * Announcer-specific rules take precedence over station-wide rules.
     * Longer terms are matched before shorter terms to avoid partial clobbering.
     *
     * @param array<string, array{id?: string, term: string, spoken: string, language?: string, announcer_id?: ?string}> $rules
     */
    public static function apply(
        string $text,
        array $rules,
        ?string $announcerId = null,
        ?string $model = null,
        ?string $language = 'pt-BR'
    ): string
    {
        if ('' === trim($text)) {
            return $text;
        }
        if ([] === $rules) {
            return self::expandNumbers($text, $language);
        }

        // Merge rules by normalized lowercase term: announcer-specific overrides station-wide.
        $effective = [];
        foreach ($rules as $rule) {
            $term = trim((string)($rule['term'] ?? ''));
            $spoken = trim((string)($rule['spoken'] ?? ''));
            $phoneme = trim((string)($rule['phoneme'] ?? ''));
            $alphabet = trim((string)($rule['phoneme_alphabet'] ?? 'cmu-arpabet'));
            $ruleAnnouncer = $rule['announcer_id'] ?? null;
            if ('' === $term || ('' === $spoken && '' === $phoneme)) {
                continue;
            }
            if (null !== $ruleAnnouncer && '' !== $ruleAnnouncer && $ruleAnnouncer !== $announcerId) {
                continue;
            }
            $key = mb_strtolower($term, 'UTF-8');
            $isSpecific = (null !== $ruleAnnouncer && '' !== $ruleAnnouncer && $ruleAnnouncer === $announcerId);
            if (!isset($effective[$key]) || $isSpecific) {
                $effective[$key] = [
                    'term' => $term,
                    'spoken' => $spoken,
                    'phoneme' => $phoneme,
                    'phoneme_alphabet' => $alphabet,
                ];
            }
        }

        if ([] === $effective) {
            return self::expandNumbers($text, $language);
        }

        // Sort longest terms first so multi-word titles match before single words.
        $ordered = array_values($effective);
        usort($ordered, static fn(array $a, array $b): int => mb_strlen($b['term'], 'UTF-8') <=> mb_strlen($a['term'], 'UTF-8'));

        $phonemeModels = [
            'eleven_turbo_v2',
            'eleven_turbo_v2_5',
            'eleven_flash_v2',
            'eleven_flash_v2_5',
            'eleven_english_v1',
        ];
        $supportsPhoneme = null !== $model && in_array($model, $phonemeModels, true);

        $result = $text;
        foreach ($ordered as $entry) {
            $quoted = preg_quote($entry['term'], '/');
            $pattern = '/(?<![\p{L}\p{N}])' . $quoted . '(?![\p{L}\p{N}])/iu';
            $replacement = $entry['spoken'];
            if ($supportsPhoneme && '' !== $entry['phoneme']) {
                $alphabet = in_array($entry['phoneme_alphabet'], ['ipa', 'cmu-arpabet'], true)
                    ? $entry['phoneme_alphabet']
                    : 'cmu-arpabet';
                $replacement = '<phoneme alphabet="' . htmlspecialchars($alphabet, ENT_XML1 | ENT_QUOTES, 'UTF-8')
                    . '" ph="' . htmlspecialchars($entry['phoneme'], ENT_XML1 | ENT_QUOTES, 'UTF-8')
                    . '">' . htmlspecialchars($entry['term'], ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</phoneme>';
            }
            $replacement = str_replace(['\\', '$'], ['\\\\', '\\$'], $replacement);
            $updated = preg_replace($pattern, $replacement, $result);
            if (is_string($updated)) {
                $result = $updated;
            }
        }

        return self::expandNumbers($result, $language);
    }

    /**
     * Converts numeric expressions (times, temperatures, percentages, decimals, integers)
     * into natural spoken words for the configured language (pt, en, es).
     */
    public static function expandNumbers(string $text, ?string $language = 'pt-BR'): string
    {
        if ('' === trim($text) || !preg_match('/\d/', $text)) {
            return $text;
        }
        $lang = self::normalizeLang($language);

        // Preserve any SSML/phoneme tags untouched.
        $parts = preg_split('/(<[^>]+>)/u', $text, -1, PREG_SPLIT_DELIM_CAPTURE);
        if (!is_array($parts)) {
            return $text;
        }

        foreach ($parts as $idx => $part) {
            if (str_starts_with($part, '<') && str_ends_with($part, '>')) {
                continue;
            }
            $parts[$idx] = self::expandNumbersSegment($part, $lang);
        }

        return implode('', $parts);
    }

    public static function expandNumbersPtBr(string $text): string
    {
        return self::expandNumbers($text, 'pt-BR');
    }

    private static function normalizeLang(?string $language): string
    {
        $l = strtolower(trim((string)$language));
        if (str_starts_with($l, 'en')) {
            return 'en';
        }
        if (str_starts_with($l, 'es')) {
            return 'es';
        }
        return 'pt';
    }

    private static function expandNumbersSegment(string $s, string $lang): string
    {
        // 1. Times: HH:MM in natural radio speech for pt / en / es
        $s = (string)preg_replace_callback('/\b(\d{1,2}):(\d{2})\b/u', static function (array $m) use ($lang): string {
            $h = (int)$m[1];
            $min = (int)$m[2];
            if ($h > 23 || $min > 59) {
                return $m[0];
            }
            return self::timeToWords($h, $min, $lang);
        }, $s);

        // 2. Temperatures: 28°C / 28 °C / 28ºC
        $s = (string)preg_replace_callback('/(-?\d{1,2})(?:[.,](\d))?\s*[°º]\s*C?\b/iu', static function (array $m) use ($lang): string {
            $n = (int)$m[1];
            $base = self::intToWords($n, $lang);
            $deg = match ($lang) {
                'en' => abs($n) === 1 ? ' degree' : ' degrees',
                'es' => abs($n) === 1 ? ' grado' : ' grados',
                default => abs($n) === 1 ? ' grau' : ' graus',
            };
            if (isset($m[2]) && $m[2] !== '' && $m[2] !== '0') {
                $decWord = match ($lang) {
                    'en' => ' point ',
                    'es' => ' coma ',
                    default => ' vírgula ',
                };
                return $base . $decWord . self::intToWords((int)$m[2], $lang) . ($lang === 'en' ? ' degrees' : ($lang === 'es' ? ' grados' : ' graus'));
            }
            return $base . $deg;
        }, $s);

        // 3. Percentages: 25%
        $s = (string)preg_replace_callback('/\b(\d{1,3})\s*%/u', static function (array $m) use ($lang): string {
            $suffix = match ($lang) {
                'en' => ' percent',
                'es' => ' por ciento',
                default => ' por cento',
            };
            return self::intToWords((int)$m[1], $lang) . $suffix;
        }, $s);

        // 4. Decimals: 95.5 or 95,5
        $s = (string)preg_replace_callback('/\b(\d{1,4})[.,](\d{1,2})\b/u', static function (array $m) use ($lang): string {
            $sep = match ($lang) {
                'en' => ' point ',
                'es' => ' coma ',
                default => ' vírgula ',
            };
            return self::intToWords((int)$m[1], $lang) . $sep . self::intToWords((int)$m[2], $lang);
        }, $s);

        // 5. Remaining integers (0..999999), including numbers attached to words/domains (e.g. radio95.example -> radio noventa e cinco.example)
        $s = (string)preg_replace('/([\p{L}])(\d)/u', '$1 $2', $s);
        $s = (string)preg_replace_callback('/(?<!\d)(\d{1,6})(?!\d)/u', static function (array $m) use ($lang): string {
            return self::intToWords((int)$m[1], $lang);
        }, $s);

        // 6. PT-BR common unaccented word safety net for TTS clarity
        if ($lang === 'pt') {
            $ptAccents = [
                'dedicatoria' => 'dedicatória', 'dedicatorias' => 'dedicatórias',
                'musica' => 'música', 'musicas' => 'músicas',
                'noticia' => 'notícia', 'noticias' => 'notícias',
                'transito' => 'trânsito', 'horario' => 'horário', 'horarios' => 'horários',
                'sabado' => 'sábado', 'sabados' => 'sábados',
                'otimo' => 'ótimo', 'otima' => 'ótima',
                'proximo' => 'próximo', 'proxima' => 'próxima',
                'ultimo' => 'último', 'ultima' => 'última', 'ultimas' => 'últimas',
                'episodio' => 'episódio', 'acustico' => 'acústico', 'acustica' => 'acústica',
                'classico' => 'clássico', 'classicos' => 'clássicos', 'classica' => 'clássica',
                'romantico' => 'romântico', 'romantica' => 'romântica',
                'estacao' => 'estação', 'programacao' => 'programação', 'locucao' => 'locução',
                'participacao' => 'participação', 'combinacao' => 'combinação',
                'emocao' => 'emoção', 'coracao' => 'coração', 'cancao' => 'canção',
                'veronica' => 'Verônica', 'monica' => 'Mônica', 'sonia' => 'Sônia',
                'tania' => 'Tânia', 'cassia' => 'Cássia', 'legiao' => 'Legião',
            ];
            $s = (string)preg_replace_callback(
                '/\b(' . implode('|', array_keys($ptAccents)) . ')\b/iu',
                static function (array $m) use ($ptAccents): string {
                    $orig = $m[1];
                    $rep = $ptAccents[mb_strtolower($orig, 'UTF-8')] ?? $orig;
                    if (mb_strtoupper(mb_substr($orig, 0, 1, 'UTF-8'), 'UTF-8') === mb_substr($orig, 0, 1, 'UTF-8')) {
                        return mb_strtoupper(mb_substr($rep, 0, 1, 'UTF-8'), 'UTF-8') . mb_substr($rep, 1, null, 'UTF-8');
                    }
                    return $rep;
                },
                $s
            );
        }

        return $s;
    }

    private static function timeToWords(int $h, int $min, string $lang): string
    {
        if ($lang === 'en') {
            if ($h === 0 && $min === 0) {
                return 'midnight';
            }
            if ($h === 12 && $min === 0) {
                return 'noon';
            }
            $h12 = ($h % 12) === 0 ? 12 : ($h % 12);
            $hWord = self::intToEn($h12);
            $period = match (true) {
                $h < 12 => 'in the morning',
                $h < 18 => 'in the afternoon',
                default => 'at night',
            };
            if ($min === 0) {
                return $hWord . ' ' . $period;
            }
            $mWord = $min < 10 ? ('oh ' . self::intToEn($min)) : self::intToEn($min);
            return $hWord . ' ' . $mWord . ' ' . $period;
        }

        if ($lang === 'es') {
            if ($h === 0 && $min === 0) {
                return 'medianoche';
            }
            if ($h === 12 && $min === 0) {
                return 'mediodía';
            }
            if ($h === 0) {
                return $min === 30 ? 'medianoche y media' : ('medianoche y ' . self::intToEs($min));
            }
            if ($h === 12) {
                return $min === 30 ? 'mediodía y media' : ('mediodía y ' . self::intToEs($min));
            }
            $h12 = $h > 12 ? ($h - 12) : $h;
            $hWord = $h12 === 1 ? 'una' : self::intToEs($h12);
            $period = match (true) {
                $h < 6 => 'de la madrugada',
                $h < 12 => 'de la mañana',
                $h < 20 => 'de la tarde',
                default => 'de la noche',
            };
            if ($min === 0) {
                return $hWord . ' ' . $period;
            }
            if ($min === 30) {
                return $hWord . ' y media ' . $period;
            }
            return $hWord . ' y ' . self::intToEs($min) . ' ' . $period;
        }

        // Portuguese (pt-BR)
        if ($h === 0 && $min === 0) {
            return 'meia-noite';
        }
        if ($h === 12 && $min === 0) {
            return 'meio-dia';
        }
        if ($h === 0) {
            return $min === 30 ? 'meia-noite e meia' : ('meia-noite e ' . self::intToPtBr($min));
        }
        if ($h === 12) {
            return $min === 30 ? 'meio-dia e meia' : ('meio-dia e ' . self::intToPtBr($min));
        }
        $h12 = $h > 12 ? ($h - 12) : $h;
        $hWord = match ($h12) {
            1 => 'uma',
            2 => 'duas',
            default => self::intToPtBr($h12),
        };
        $period = match (true) {
            $h < 6 => 'da madrugada',
            $h < 12 => 'da manhã',
            $h < 18 => 'da tarde',
            default => 'da noite',
        };
        if ($min === 0) {
            return $hWord . ' ' . $period;
        }
        if ($min === 30) {
            return $hWord . ' e meia ' . $period;
        }
        return $hWord . ' e ' . self::intToPtBr($min) . ' ' . $period;
    }

    private static function intToWords(int $n, string $lang): string
    {
        return match ($lang) {
            'en' => self::intToEn($n),
            'es' => self::intToEs($n),
            default => self::intToPtBr($n),
        };
    }

    private static function intToEn(int $n): string
    {
        if ($n < 0) {
            return 'minus ' . self::intToEn(abs($n));
        }
        $u = [
            0 => 'zero', 1 => 'one', 2 => 'two', 3 => 'three', 4 => 'four',
            5 => 'five', 6 => 'six', 7 => 'seven', 8 => 'eight', 9 => 'nine',
            10 => 'ten', 11 => 'eleven', 12 => 'twelve', 13 => 'thirteen', 14 => 'fourteen',
            15 => 'fifteen', 16 => 'sixteen', 17 => 'seventeen', 18 => 'eighteen', 19 => 'nineteen',
        ];
        $t = [20 => 'twenty', 30 => 'thirty', 40 => 'forty', 50 => 'fifty', 60 => 'sixty', 70 => 'seventy', 80 => 'eighty', 90 => 'ninety'];
        if ($n < 20) {
            return $u[$n];
        }
        if ($n < 100) {
            $d = intdiv($n, 10) * 10;
            $r = $n % 10;
            return $r === 0 ? $t[$d] : ($t[$d] . '-' . $u[$r]);
        }
        if ($n < 1000) {
            $h = intdiv($n, 100);
            $r = $n % 100;
            return $r === 0 ? ($u[$h] . ' hundred') : ($u[$h] . ' hundred ' . self::intToEn($r));
        }
        if ($n < 1000000) {
            $th = intdiv($n, 1000);
            $r = $n % 1000;
            return $r === 0 ? (self::intToEn($th) . ' thousand') : (self::intToEn($th) . ' thousand ' . self::intToEn($r));
        }
        return (string)$n;
    }

    private static function intToEs(int $n): string
    {
        if ($n < 0) {
            return 'menos ' . self::intToEs(abs($n));
        }
        $u = [
            0 => 'cero', 1 => 'uno', 2 => 'dos', 3 => 'tres', 4 => 'cuatro',
            5 => 'cinco', 6 => 'seis', 7 => 'siete', 8 => 'ocho', 9 => 'nueve',
            10 => 'diez', 11 => 'once', 12 => 'doce', 13 => 'trece', 14 => 'catorce',
            15 => 'quince', 16 => 'dieciséis', 17 => 'diecisiete', 18 => 'dieciocho', 19 => 'diecinueve',
            20 => 'veinte', 21 => 'veintiuno', 22 => 'veintidós', 23 => 'veintitrés', 24 => 'veinticuatro',
            25 => 'veinticinco', 26 => 'veintiséis', 27 => 'veintisiete', 28 => 'veintiocho', 29 => 'veintinueve',
        ];
        $t = [30 => 'treinta', 40 => 'cuarenta', 50 => 'cincuenta', 60 => 'sesenta', 70 => 'setenta', 80 => 'ochenta', 90 => 'noventa'];
        $h = [100 => 'ciento', 200 => 'doscientos', 300 => 'trescientos', 400 => 'cuatrocientos', 500 => 'quinientos', 600 => 'seiscientos', 700 => 'setecientos', 800 => 'ochocientos', 900 => 'novecientos'];
        if ($n < 30) {
            return $u[$n];
        }
        if ($n < 100) {
            $d = intdiv($n, 10) * 10;
            $r = $n % 10;
            return $r === 0 ? $t[$d] : ($t[$d] . ' y ' . $u[$r]);
        }
        if ($n === 100) {
            return 'cien';
        }
        if ($n < 1000) {
            $c = intdiv($n, 100) * 100;
            $r = $n % 100;
            return $r === 0 ? $h[$c] : ($h[$c] . ' ' . self::intToEs($r));
        }
        if ($n < 1000000) {
            $th = intdiv($n, 1000);
            $r = $n % 1000;
            $thPart = $th === 1 ? 'mil' : (self::intToEs($th) . ' mil');
            return $r === 0 ? $thPart : ($thPart . ' ' . self::intToEs($r));
        }
        return (string)$n;
    }

    private static function intToPtBr(int $n): string
    {
        if ($n < 0) {
            return 'menos ' . self::intToPtBr(abs($n));
        }
        $units = [
            0 => 'zero', 1 => 'um', 2 => 'dois', 3 => 'três', 4 => 'quatro',
            5 => 'cinco', 6 => 'seis', 7 => 'sete', 8 => 'oito', 9 => 'nove',
            10 => 'dez', 11 => 'onze', 12 => 'doze', 13 => 'treze', 14 => 'quatorze',
            15 => 'quinze', 16 => 'dezesseis', 17 => 'dezessete', 18 => 'dezoito', 19 => 'dezenove',
        ];
        $tens = [
            20 => 'vinte', 30 => 'trinta', 40 => 'quarenta', 50 => 'cinquenta',
            60 => 'sessenta', 70 => 'setenta', 80 => 'oitenta', 90 => 'noventa',
        ];
        $hundreds = [
            100 => 'cento', 200 => 'duzentos', 300 => 'trezentos', 400 => 'quatrocentos',
            500 => 'quinhentos', 600 => 'seiscentos', 700 => 'setecentos', 800 => 'oitocentos', 900 => 'novecentos',
        ];

        if ($n < 20) {
            return $units[$n];
        }
        if ($n < 100) {
            $t = intdiv($n, 10) * 10;
            $r = $n % 10;
            return $r === 0 ? $tens[$t] : ($tens[$t] . ' e ' . $units[$r]);
        }
        if ($n === 100) {
            return 'cem';
        }
        if ($n < 1000) {
            $h = intdiv($n, 100) * 100;
            $r = $n % 100;
            return $r === 0 ? $hundreds[$h] : ($hundreds[$h] . ' e ' . self::intToPtBr($r));
        }
        if ($n < 1000000) {
            $th = intdiv($n, 1000);
            $r = $n % 1000;
            $thPart = $th === 1 ? 'mil' : (self::intToPtBr($th) . ' mil');
            if ($r === 0) {
                return $thPart;
            }
            $sep = ($r < 100 || ($r % 100 === 0)) ? ' e ' : ' ';
            return $thPart . $sep . self::intToPtBr($r);
        }

        return (string)$n;
    }
}
