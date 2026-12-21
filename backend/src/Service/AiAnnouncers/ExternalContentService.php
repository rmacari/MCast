<?php

declare(strict_types=1);

namespace App\Service\AiAnnouncers;

/**
 * Weather (MET Norway / Open-Meteo), Sports, and Traffic connectors with strict provenance & fail-closed guards.
 * Never fabricates weather, sports scores, or traffic bulletins when source/terms/location are missing.
 */
final class ExternalContentService
{
    public const string USER_AGENT = 'MCast/1.0 (https://github.com/rmacari/MCast; weather-client)';
    public const int WEATHER_CACHE_TTL_SECONDS = 1800; // 30 minutes per MET Norway TOS

    /**
     * Fetch current weather forecast with attribution and local caching.
     *
     * @param array{provider?: string, city?: string, latitude?: ?float, longitude?: ?float, terms_accepted?: bool} $config
     * @return ?array{city: string, temperature_c: float, symbol: string, source_name: string, source_url: string, retrieved_at: string}
     */
    public function fetchWeather(string $cacheDir, array $config, ?callable $httpGet = null): ?array
    {
        $provider = (string)($config['provider'] ?? 'met_norway');
        $city = trim((string)($config['city'] ?? ''));
        $lat = $config['latitude'] ?? null;
        $lon = $config['longitude'] ?? null;

        if ('' === $city || !is_numeric($lat) || !is_numeric($lon)) {
            return null;
        }
        if ('met_norway' === $provider && !($config['terms_accepted'] ?? false)) {
            return null;
        }

        $latF = round((float)$lat, 4);
        $lonF = round((float)$lon, 4);
        $cacheKey = substr(md5(sprintf('%s:%.3f:%.3f', $provider, $lat, $lon)), 0, 12);
        $cachePath = $cacheDir . '/.mcast-weather-cache-' . $cacheKey . '.json';
        $cacheKey = "{$provider}|{$latF}|{$lonF}";

        if (is_file($cachePath)) {
            $cached = json_decode((string)file_get_contents($cachePath), true);
            if (
                is_array($cached)
                && ($cached['cache_key'] ?? '') === $cacheKey
                && (time() - (int)($cached['cached_at'] ?? 0)) < self::WEATHER_CACHE_TTL_SECONDS
                && is_array($cached['payload'] ?? null)
            ) {
                return $cached['payload'];
            }
        }

        $payload = ('open_meteo' === $provider)
            ? $this->fetchOpenMeteo($city, $latF, $lonF, $httpGet)
            : $this->fetchMetNorway($city, $latF, $lonF, $httpGet);

        if (null !== $payload && is_dir($cacheDir)) {
            @file_put_contents($cachePath, json_encode([
                'cache_key' => $cacheKey,
                'cached_at' => time(),
                'payload' => $payload,
            ], JSON_UNESCAPED_UNICODE));
        }

        return $payload;
    }

    /**
     * Sports scores require a dedicated configured provider; never fabricate scores from AI memory.
     */
    public function fetchSportsScores(array $sportsConfig): ?array
    {
        $provider = trim((string)($sportsConfig['scores_provider'] ?? ''));
        if ('' === $provider) {
            return null;
        }
        return null; // Ready for future licensed scores provider plugin.
    }

    /**
     * Traffic bulletins via TomTom Traffic Incidents API v5 (free tier: 2,500 req/day).
     *
     * @param array<string, mixed> $trafficConfig
     * @param array<string, mixed> $weatherFallback
     * @return array<string, mixed>|null
     */
    public function fetchTraffic(
        array $trafficConfig,
        string $cacheDir = '',
        array $weatherFallback = [],
        ?callable $httpGet = null
    ): ?array {
        $provider = strtolower(trim((string)($trafficConfig['provider'] ?? '')));
        $apiKey = trim((string)($trafficConfig['api_key'] ?? ''));
        $city = trim((string)($trafficConfig['city'] ?? '')) ?: trim((string)($weatherFallback['city'] ?? ''));
        $lat = isset($trafficConfig['latitude']) && is_numeric($trafficConfig['latitude'])
            ? (float)$trafficConfig['latitude']
            : (isset($weatherFallback['latitude']) && is_numeric($weatherFallback['latitude']) ? (float)$weatherFallback['latitude'] : null);
        $lon = isset($trafficConfig['longitude']) && is_numeric($trafficConfig['longitude'])
            ? (float)$trafficConfig['longitude']
            : (isset($weatherFallback['longitude']) && is_numeric($weatherFallback['longitude']) ? (float)$weatherFallback['longitude'] : null);

        if ('tomtom' !== $provider || '' === $apiKey || '' === $city || null === $lat || null === $lon) {
            return null;
        }

        $radiusKm = max(5, min(50, (int)($trafficConfig['radius_km'] ?? 15)));
        $cacheFile = '' !== $cacheDir
            ? rtrim($cacheDir, '/') . '/mcast-traffic-cache-' . md5($lat . ',' . $lon . ',' . $radiusKm) . '.json'
            : '';
        if ('' !== $cacheFile && is_file($cacheFile) && (time() - (int)@filemtime($cacheFile)) < 900) {
            $cached = json_decode((string)@file_get_contents($cacheFile), true);
            if (is_array($cached) && !empty($cached['text'])) {
                return $cached;
            }
        }

        $dLat = $radiusKm / 111.0;
        $dLon = $radiusKm / max(20.0, 111.0 * cos(deg2rad($lat)));
        $bbox = sprintf('%.5f,%.5f,%.5f,%.5f', $lon - $dLon, $lat - $dLat, $lon + $dLon, $lat + $dLat);
        $fields = '{incidents{properties{iconCategory,magnitudeOfDelay,events{description},from,to,delay,roadNumbers}}}';
        $url = 'https://api.tomtom.com/traffic/services/5/incidentDetails'
            . '?key=' . urlencode($apiKey)
            . '&bbox=' . urlencode($bbox)
            . '&fields=' . urlencode($fields)
            . '&language=pt-PT&timeValidityFilter=present';

        $raw = $this->httpGet($url, $httpGet);
        if (null === $raw) {
            return null;
        }
        $json = json_decode($raw, true);
        if (!is_array($json) || !isset($json['incidents']) || !is_array($json['incidents'])) {
            return null;
        }

        $items = [];
        foreach ($json['incidents'] as $inc) {
            $p = is_array($inc['properties'] ?? null) ? $inc['properties'] : [];
            $mag = (int)($p['magnitudeOfDelay'] ?? 0);
            $delaySec = (int)($p['delay'] ?? 0);
            $desc = trim((string)($p['events'][0]['description'] ?? ''));
            $from = trim((string)($p['from'] ?? ''));
            $to = trim((string)($p['to'] ?? ''));
            $roads = is_array($p['roadNumbers'] ?? null) ? implode('/', array_filter(array_map('strval', $p['roadNumbers']))) : '';
            if ('' === $desc && '' === $from && '' === $roads) {
                continue;
            }
            $where = $roads !== '' ? $roads : $from;
            if ($from !== '' && $where !== $from) {
                $where .= ' (' . $from . ($to !== '' ? ' até ' . $to : '') . ')';
            } elseif ($to !== '' && $from !== '') {
                $where .= ' até ' . $to;
            }
            $delayMin = $delaySec >= 60 ? (int)round($delaySec / 60) : 0;
            $label = ($desc !== '' ? $desc : 'Lentidão')
                . ($where !== '' ? ' em ' . $where : '')
                . ($delayMin > 0 ? ' (atraso de ~' . $delayMin . ' min)' : '');
            $items[] = ['score' => ($mag * 1000) + $delaySec, 'label' => $label];
        }
        usort($items, static fn (array $a, array $b): int => $b['score'] <=> $a['score']);
        $top = array_slice($items, 0, 3);

        $text = [] !== $top
            ? 'Trânsito agora em ' . $city . ': ' . implode('; ', array_column($top, 'label')) . '.'
            : 'Trânsito fluindo normalmente em ' . $city . ', sem ocorrências graves registradas no momento.';

        $result = [
            'city' => $city,
            'text' => $text,
            'incidents_count' => count($items),
            'source_name' => 'TomTom Traffic',
            'source_url' => 'https://www.tomtom.com/traffic-index/',
        ];
        if ('' !== $cacheFile) {
            @file_put_contents($cacheFile, json_encode($result, JSON_UNESCAPED_UNICODE));
        }
        return $result;
    }

    private function fetchMetNorway(string $city, float $lat, float $lon, ?callable $httpGet): ?array
    {
        $url = sprintf('https://api.met.no/weatherapi/locationforecast/2.0/compact?lat=%.4f&lon=%.4f', $lat, $lon);
        $raw = $this->httpGet($url, $httpGet);
        if (null === $raw) {
            return null;
        }
        $data = json_decode($raw, true);
        $ts0 = $data['properties']['timeseries'][0]['data'] ?? null;
        $temp = $ts0['instant']['details']['air_temperature'] ?? null;
        if (!is_numeric($temp)) {
            return null;
        }
        $symbol = (string)($ts0['next_1_hours']['summary']['symbol_code'] ?? $ts0['next_6_hours']['summary']['symbol_code'] ?? 'cloudy');

        // Extract tomorrow's forecast (min/max/condition/precipitation) from the same MET Norway timeseries
        $tomorrowDate = gmdate('Y-m-d', strtotime('+1 day'));
        $tTemps = [];
        $tPrecip = 0.0;
        $tSymbol = '';
        foreach (($data['properties']['timeseries'] ?? []) as $pt) {
            $tStr = (string)($pt['time'] ?? '');
            if (!str_starts_with($tStr, $tomorrowDate)) {
                continue;
            }
            $ptTemp = $pt['data']['instant']['details']['air_temperature'] ?? null;
            if (is_numeric($ptTemp)) {
                $tTemps[] = (float)$ptTemp;
            }
            $pAmt = $pt['data']['next_6_hours']['details']['precipitation_amount'] ?? $pt['data']['next_1_hours']['details']['precipitation_amount'] ?? 0;
            if (is_numeric($pAmt)) {
                $tPrecip += (float)$pAmt;
            }
            if ('' === $tSymbol || str_contains($tStr, 'T15:00') || str_contains($tStr, 'T12:00')) {
                $sym = (string)($pt['data']['next_6_hours']['summary']['symbol_code'] ?? $pt['data']['next_12_hours']['summary']['symbol_code'] ?? $pt['data']['next_1_hours']['summary']['symbol_code'] ?? '');
                if ('' !== $sym) {
                    $tSymbol = $sym;
                }
            }
        }

        return [
            'city' => $city,
            'temperature_c' => round((float)$temp, 1),
            'symbol' => $symbol,
            'tomorrow_min_c' => [] !== $tTemps ? round(min($tTemps), 1) : null,
            'tomorrow_max_c' => [] !== $tTemps ? round(max($tTemps), 1) : null,
            'tomorrow_symbol' => '' !== $tSymbol ? $tSymbol : null,
            'tomorrow_precip_mm' => round($tPrecip, 1),
            'source_name' => 'MET Norway',
            'source_url' => 'https://www.met.no/',
            'retrieved_at' => gmdate('c'),
        ];
    }

    private function fetchOpenMeteo(string $city, float $lat, float $lon, ?callable $httpGet): ?array
    {
        $url = sprintf(
            'https://api.open-meteo.com/v1/forecast?latitude=%.4f&longitude=%.4f&current=temperature_2m,weather_code&daily=temperature_2m_max,temperature_2m_min,precipitation_probability_max,weather_code&timezone=auto&forecast_days=2',
            $lat,
            $lon
        );
        $raw = $this->httpGet($url, $httpGet);
        if (null === $raw) {
            return null;
        }
        $data = json_decode($raw, true);
        $temp = $data['current']['temperature_2m'] ?? null;
        if (!is_numeric($temp)) {
            return null;
        }
        $daily = is_array($data['daily'] ?? null) ? $data['daily'] : [];
        $tMin = isset($daily['temperature_2m_min'][1]) && is_numeric($daily['temperature_2m_min'][1]) ? round((float)$daily['temperature_2m_min'][1], 1) : null;
        $tMax = isset($daily['temperature_2m_max'][1]) && is_numeric($daily['temperature_2m_max'][1]) ? round((float)$daily['temperature_2m_max'][1], 1) : null;
        $tCode = isset($daily['weather_code'][1]) ? 'code_' . (int)$daily['weather_code'][1] : null;
        $tRainPct = isset($daily['precipitation_probability_max'][1]) && is_numeric($daily['precipitation_probability_max'][1]) ? (int)$daily['precipitation_probability_max'][1] : null;

        return [
            'city' => $city,
            'temperature_c' => round((float)$temp, 1),
            'symbol' => 'code_' . (int)($data['current']['weather_code'] ?? 0),
            'tomorrow_min_c' => $tMin,
            'tomorrow_max_c' => $tMax,
            'tomorrow_symbol' => $tCode,
            'tomorrow_rain_pct' => $tRainPct,
            'source_name' => 'Open-Meteo (non-commercial)',
            'source_url' => 'https://open-meteo.com/',
            'retrieved_at' => gmdate('c'),
        ];
    }

    private function httpGet(string $url, ?callable $httpGet): ?string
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
            CURLOPT_TIMEOUT => 6,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_USERAGENT => self::USER_AGENT,
            CURLOPT_HTTPHEADER => ['Accept: application/json'],
        ]);
        $out = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return (is_string($out) && $code >= 200 && $code < 300) ? $out : null;
    }
}
