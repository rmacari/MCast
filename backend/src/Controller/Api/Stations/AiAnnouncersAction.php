<?php

declare(strict_types=1);

namespace App\Controller\Api\Stations;

use App\Enums\GlobalPermissions;
use App\Exception\Http\PermissionDeniedException;
use App\Flysystem\StationFilesystems;
use App\Http\Response;
use App\Http\ServerRequest;
use App\Service\AiAnnouncers\InterventionService;
use App\Service\AiAnnouncers\PronunciationApplier;
use App\Service\AiAnnouncers\ScheduleResolver;
use App\Service\AiAnnouncers\Store;
use App\Service\AiAnnouncers\VoiceGenerator;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;
use Symfony\Component\Process\Process;
use Throwable;

/** Independent MCast voice laboratory; never connects samples to the broadcast. */
final class AiAnnouncersAction
{
    use \App\Container\EntityManagerAwareTrait;
    use \App\Container\LoggerAwareTrait;

    public function __construct(
        private Store $store,
        private VoiceGenerator $generator,
        private InterventionService $interventions,
        private StationFilesystems $stationFilesystems,
    ) {
    }

    public function __invoke(ServerRequest $request, Response $response, array $params): ResponseInterface
    {
        $station = $request->getStation();
        $directory = $station->getRadioConfigDir();
        $timezone = ($station->timezone ?? '') ?: 'UTC';
        $programs = $this->stationPrograms($station);
        $body = (array)$request->getParsedBody();
        $id = $params['announcer_id'] ?? null;
        $scheduleId = $params['schedule_id'] ?? null;
        $ruleId = $params['rule_id'] ?? null;
        $draftId = $params['draft_id'] ?? null;
        $action = $params['action'] ?? '';
        $canManageKeys = $request->getAcl()->userAllowed(GlobalPermissions::Settings, $request->getUser());
        try {
            if ('keys' === $action) {
                if (!$canManageKeys) {
                    throw PermissionDeniedException::create($request);
                }
                if (!is_string($body['provider'] ?? null) || !is_string($body['key'] ?? null)) {
                    throw new InvalidArgumentException('Invalid voice provider or API key.');
                }
                $this->store->saveKey($directory, $body['provider'], trim($body['key']), true === ($body['remove'] ?? false));
            } elseif ('schedules' === $action) {
                if ('DELETE' === $request->getMethod()) {
                    $this->store->deleteSchedule($directory, (string)$scheduleId);
                } elseif (in_array($request->getMethod(), ['POST', 'PUT'], true)) {
                    $this->store->saveSchedule($directory, $body, is_string($scheduleId) ? $scheduleId : null);
                }
            } elseif ('program_assignments' === $action) {
                $playlistId = (int)($body['playlist_id'] ?? 0);
                $announcerId = is_string($body['announcer_id'] ?? null) ? trim($body['announcer_id']) : null;
                if (null !== $announcerId && '' !== $announcerId && !isset($programs[$playlistId])) {
                    throw new InvalidArgumentException('Selected program was not found on this station.');
                }
                $this->store->saveProgramAssignment($directory, $playlistId, $announcerId);
            } elseif ('program_settings' === $action) {
                $playlistId = (int)($body['playlist_id'] ?? 0);
                if ($playlistId <= 0 || !isset($programs[$playlistId])) {
                    throw new InvalidArgumentException('Selected program was not found on this station.');
                }
                $this->store->saveProgramSettings(
                    $directory,
                    $playlistId,
                    is_array($body['settings'] ?? null) ? $body['settings'] : []
                );
            } elseif ('manual_generate' === $action) {
                $announcerId = is_string($body['announcer_id'] ?? null) ? trim($body['announcer_id']) : '';
                $text = is_string($body['text'] ?? null) ? trim($body['text']) : '';
                if ('' === $announcerId || '' === $text || mb_strlen($text) > 1000) {
                    throw new InvalidArgumentException('Select an announcer and enter text (1 to 1000 characters).');
                }
                $profile = $this->store->find($directory, $announcerId);
                $data = $this->store->read($directory);
                $key = $data['keys'][$profile['provider']] ?? '';
                if ('' === $key) {
                    throw new InvalidArgumentException('Configure this voice service before generating.');
                }
                $spokenText = PronunciationApplier::apply($text, $data['pronunciations'] ?? [], $announcerId, (string)($profile['model'] ?? ''));
                $audio = $this->generator->generate($profile, $spokenText, $key);
                $previewDir = $directory . '/mcast-ai-manual-previews';
                if (!is_dir($previewDir) && !mkdir($previewDir, 0700, true) && !is_dir($previewDir)) {
                    throw new RuntimeException('Could not save the voice preview.');
                }
                $newDraftId = bin2hex(random_bytes(8));
                $in = tempnam($previewDir, '.man-in-');
                $out = tempnam($previewDir, '.man-out-');
                if (false === $in || false === $out || false === file_put_contents($in, $audio['bytes'])) {
                    throw new RuntimeException('Could not save the voice preview.');
                }
                $revOn = !isset($profile['reverb_enabled']) || (bool)$profile['reverb_enabled'];
                $revInt = isset($profile['reverb_intensity']) ? (int)$profile['reverb_intensity'] : \App\Service\AiAnnouncers\AudioChain::DEFAULT_REVERB_INTENSITY;
                try {
                    $voiceGainDb = max(-12.0, min(12.0, (float)($profile['voice_gain_db'] ?? 0.0)));
                    $duration = \App\Service\AiAnnouncers\AudioChain::processToWav($in, $out, $revOn, $revInt, 121, $voiceGainDb);
                } finally {
                    @unlink($in);
                }
                if ($duration <= 0) {
                    @unlink($out);
                    throw new RuntimeException('The voice service returned invalid audio.');
                }
                chmod($out, 0640);
                rename($out, $previewDir . '/' . $newDraftId . '.wav');
                file_put_contents($previewDir . '/' . $newDraftId . '.json', json_encode([
                    'draft_id' => $newDraftId,
                    'announcer_id' => $announcerId,
                    'announcer_name' => $profile['name'],
                    'duration' => $duration,
                    'text' => $text,
                ], JSON_THROW_ON_ERROR));
                chmod($previewDir . '/' . $newDraftId . '.json', 0600);
                return $response->withJson([
                    'draft_id' => $newDraftId,
                    'announcer_name' => $profile['name'],
                    'duration' => $duration,
                ])->withHeader('Cache-Control', 'no-store');
            } elseif ('manual_audio' === $action) {
                $did = (string)$draftId;
                if (!preg_match('/^[a-f0-9]{16}$/D', $did)) {
                    throw new InvalidArgumentException('Voice audio not found.');
                }
                $path = $directory . '/mcast-ai-manual-queued/' . $did . '.wav';
                if (!is_file($path)) {
                    $path = $directory . '/mcast-ai-manual-previews/' . $did . '.wav';
                }
                if (!is_file($path)) {
                    return $response->withJson(['message' => __('Voice audio not found.')], 404);
                }
                $bytes = (string)file_get_contents($path);
                $total = strlen($bytes);
                $rangeHeader = $request->getHeaderLine('Range');
                if ('' !== $rangeHeader && preg_match('/bytes=(\d*)-(\d*)/i', $rangeHeader, $rm)) {
                    $start = '' !== $rm[1] ? (int)$rm[1] : 0;
                    $end = '' !== $rm[2] ? (int)$rm[2] : ($total - 1);
                    $start = max(0, min($start, max(0, $total - 1)));
                    $end = max($start, min($end, max(0, $total - 1)));
                    $chunk = substr($bytes, $start, ($end - $start) + 1);
                    $response->getBody()->write($chunk);
                    return $response
                        ->withStatus(206)
                        ->withHeader('Content-Type', 'audio/wav')
                        ->withHeader('Accept-Ranges', 'bytes')
                        ->withHeader('Content-Range', sprintf('bytes %d-%d/%d', $start, $end, $total))
                        ->withHeader('Content-Length', (string)strlen($chunk))
                        ->withHeader('Cache-Control', 'no-store')
                        ->withHeader('X-Content-Type-Options', 'nosniff');
                }
                $response->getBody()->write($bytes);
                return $response
                    ->withHeader('Content-Type', 'audio/wav')
                    ->withHeader('Accept-Ranges', 'bytes')
                    ->withHeader('Content-Length', (string)$total)
                    ->withHeader('Cache-Control', 'no-store')
                    ->withHeader('X-Content-Type-Options', 'nosniff');
            } elseif ('pronunciations' === $action) {
                if ('DELETE' === $request->getMethod()) {
                    $this->store->deletePronunciation($directory, (string)$ruleId);
                } elseif (in_array($request->getMethod(), ['POST', 'PUT'], true)) {
                    $this->store->savePronunciation($directory, $body, is_string($ruleId) ? $ruleId : null);
                }
            } elseif ('pronunciation_test' === $action) {
                $announcerId = is_string($body['announcer_id'] ?? null) ? trim($body['announcer_id']) : '';
                $term = is_string($body['term'] ?? null) ? trim($body['term']) : '';
                $spoken = is_string($body['spoken'] ?? null) ? trim($body['spoken']) : '';
                $phrase = is_string($body['sample_phrase'] ?? null) ? trim($body['sample_phrase']) : '';
                if ('' === $announcerId || '' === $phrase) {
                    throw new InvalidArgumentException('Select an announcer and enter a test phrase.');
                }
                $profile = $this->store->find($directory, $announcerId);
                $data = $this->store->read($directory);
                $key = $data['keys'][$profile['provider']] ?? '';
                if ('' === $key) {
                    throw new InvalidArgumentException('Configure this voice service before testing pronunciation.');
                }
                $rules = $data['pronunciations'] ?? [];
                $phoneme = is_string($body['phoneme'] ?? null) ? trim($body['phoneme']) : '';
                $phonemeAlphabet = is_string($body['phoneme_alphabet'] ?? null) ? trim($body['phoneme_alphabet']) : 'cmu-arpabet';
                if ('' !== $term && ('' !== $spoken || '' !== $phoneme)) {
                    $rules['_test'] = [
                        'term' => $term,
                        'spoken' => $spoken,
                        'phoneme' => $phoneme,
                        'phoneme_alphabet' => $phonemeAlphabet,
                        'announcer_id' => $announcerId,
                    ];
                }
                $spokenText = PronunciationApplier::apply($phrase, $rules, $announcerId, (string)($profile['model'] ?? ''));
                $audio = $this->generator->generate($profile, $spokenText, $key);
                $targetDir = $directory . '/mcast-ai-samples';
                if (!is_dir($targetDir)) {
                    @mkdir($targetDir, 0700, true);
                }
                $in = tempnam($targetDir, '.pron-in-');
                $out = tempnam($targetDir, '.pron-out-');
                file_put_contents($in, $audio['bytes']);
                $revOn = !isset($profile['reverb_enabled']) || (bool)$profile['reverb_enabled'];
                $revInt = isset($profile['reverb_intensity']) ? (int)$profile['reverb_intensity'] : \App\Service\AiAnnouncers\AudioChain::DEFAULT_REVERB_INTENSITY;
                try {
                    $voiceGainDb = max(-12.0, min(12.0, (float)($profile['voice_gain_db'] ?? 0.0)));
                    \App\Service\AiAnnouncers\AudioChain::processToWav($in, $out, $revOn, $revInt, 30, $voiceGainDb);
                } finally {
                    @unlink($in);
                }
                chmod($out, 0600);
                rename($out, $this->previewAudioPath($directory, $request, 'pronunciation-test'));
                return $response->withJson(['spoken_text' => $spokenText, 'has_audio' => true])->withHeader('Cache-Control', 'no-store');
            } elseif ('content_modules' === $action && 'PUT' === $request->getMethod()) {
                $this->store->saveContentModules($directory, is_array($body['content_modules'] ?? null) ? $body['content_modules'] : $body);
            } elseif ('content_sources' === $action && 'PUT' === $request->getMethod()) {
                $this->store->saveContentSources($directory, is_array($body['content_sources'] ?? null) ? $body['content_sources'] : $body);
            } elseif ('content_sources_test' === $action && 'POST' === $request->getMethod()) {
                $kind = trim((string)($body['kind'] ?? ''));
                $result = $this->interventions->testContentSource($station, $directory, $kind);
                return $response->withJson($result)->withHeader('Cache-Control', 'no-store');
            } elseif ('bulletin_draft' === $action && 'POST' === $request->getMethod()) {
                $includeWeather = (bool)($body['include_weather'] ?? false);
                $includeTraffic = (bool)($body['include_traffic'] ?? false);
                if (!$includeWeather && !$includeTraffic) {
                    throw new InvalidArgumentException('Selecione pelo menos Tempo ou Trânsito.');
                }
                $parts = [];
                if ($includeWeather) {
                    $wRes = $this->interventions->testContentSource($station, $directory, 'weather');
                    if (!empty($wRes['ok']) && !empty($wRes['text'])) {
                        $parts[] = trim((string)$wRes['text']);
                    }
                }
                if ($includeTraffic) {
                    $tRes = $this->interventions->testContentSource($station, $directory, 'traffic');
                    if (!empty($tRes['ok']) && !empty($tRes['text'])) {
                        $parts[] = trim((string)$tRes['text']);
                    }
                }
                if ([] === $parts) {
                    throw new RuntimeException('Não foi possível obter dados de Tempo/Trânsito no momento.');
                }
                $rawText = implode(' ', $parts);
                $data = $this->store->read($directory);
                $announcers = is_array($data['announcers'] ?? null) ? $data['announcers'] : [];
                $profile = null;
                $resolvedNow = ScheduleResolver::resolve(
                    $timezone,
                    new DateTimeImmutable('now', new DateTimeZone($timezone ?: 'UTC')),
                    [],
                    is_array($data['schedules'] ?? null) ? $data['schedules'] : [],
                    is_array($data['program_assignments'] ?? null) ? $data['program_assignments'] : [],
                    $announcers,
                );
                $schedAnn = is_array($resolvedNow['announcer'] ?? null) ? $resolvedNow['announcer'] : null;
                if (null !== $schedAnn && ($schedAnn['enabled'] ?? true) && !empty($data['keys'][$schedAnn['provider'] ?? ''])) {
                    $profile = $schedAnn;
                }
                if (null === $profile) {
                    foreach ($announcers as $a) {
                        if (is_array($a) && ($a['enabled'] ?? true) && !empty($data['keys'][$a['provider'] ?? ''])) {
                            $profile = $a;
                            break;
                        }
                    }
                }
                if (null === $profile) {
                    throw new RuntimeException('Nenhum locutor IA ativo com chave de voz configurada.');
                }
                $stationLang = (string)($station->backend_config->station_language ?: 'pt-BR');
                $spokenLang = (string)($profile['language'] ?? $stationLang) ?: $stationLang;
                $langHuman = match (true) {
                    str_starts_with(strtolower($spokenLang), 'en') => 'English',
                    str_starts_with(strtolower($spokenLang), 'es') => 'Spanish',
                    default => 'português do Brasil',
                };
                $text = $rawText;
                $deepseekKey = trim((string)($data['keys']['deepseek'] ?? ''));
                if ('' !== $deepseekKey) {
                    $annName = (string)($profile['name'] ?? 'Locutor');
                    $annStyle = trim((string)($profile['style'] ?? ''));
                    $stationName = (string)($station->name ?? 'Rádio');
                    $sysPrompt = "Você é {$annName}, locutor de rádio FM da {$stationName} falando ao vivo do estúdio com carisma, calor humano e naturalidade. "
                        . ('' !== $annStyle ? "Seu estilo: {$annStyle}. " : '')
                        . "Transforme os dados brutos de Tempo/Trânsito abaixo em uma fala curta, solta, humana e envolvente de rádio em {$langHuman} (máx. 3 frases, ~280 caracteres). "
                        . "TOM DE ESTÚDIO AO VIVO: converse como um amigo no microfone, com ritmo natural, pausas leves de vírgula e um comentário breve e genuíno sobre o clima/horário — JAMAIS leia como lista seca, boletim robótico ou planilha. "
                        . "ABERTURA VARIADA E NATURAL: comece de forma leve, espontânea e conversacional, variando sempre a frase de abertura (nunca use fórmulas repetitivas nem comece seco com nome de cidade ou temperatura). "
                        . "REGRAS OBRIGATÓRIAS: fale SEMPRE no singular, diretamente para UMA pessoa ('você') — NUNCA use 'galera', 'pessoal', 'turma', 'gente' ou 'ouvintes'; use EXATAMENTE os nomes de cidades e estados fornecidos nos dados (sem repetir o nome do mesmo estado em toda cidade — ex.: cite 'Santa Catarina' apenas uma vez); traduza qualquer termo em inglês (ex: cloudy = tempo nublado, rain = chuva, clearsky = céu limpo) e termos técnicos (ex: Encerrado/a = trecho interditado); AGRUPE cidades com a mesma condição climática e NUNCA repita a mesma descrição de tempo (como 'parcialmente nublado à noite' ou 'céu limpo') para cada cidade; NUNCA invente sensações térmicas, vento, frio ou chuva que não estejam nos dados (jamais fale em 'frio' ou 'vento gelado' com 25 graus ou mais); NUNCA mencione 'ouvintes conectados', 'ouvintes sintonizados' ou 'usuários conectados'; use temperaturas inteiras (ex: 24 graus); termine SEMPRE com uma frase completa e ponto final (.). "
                        . "Retorne APENAS o texto falado, sem aspas, sem prefixos e sem markdown.";
                    $ch = curl_init('https://api.deepseek.com/chat/completions');
                    if (false !== $ch) {
                        curl_setopt_array($ch, [
                            CURLOPT_RETURNTRANSFER => true,
                            CURLOPT_POST => true,
                            CURLOPT_TIMEOUT => 12,
                            CURLOPT_HTTPHEADER => [
                                'Authorization: Bearer ' . $deepseekKey,
                                'Content-Type: application/json',
                            ],
                            CURLOPT_POSTFIELDS => json_encode([
                                'model' => 'deepseek-chat',
                                'messages' => [
                                    ['role' => 'system', 'content' => $sysPrompt],
                                    ['role' => 'user', 'content' => $rawText],
                                ],
                                'temperature' => 0.88,
                                'max_tokens' => 220,
                            ], JSON_UNESCAPED_UNICODE),
                        ]);
                        $resBody = curl_exec($ch);
                        $resCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
                        if (is_string($resBody) && $resCode >= 200 && $resCode < 300) {
                            $decoded = json_decode($resBody, true);
                            $rewritten = trim((string)($decoded['choices'][0]['message']['content'] ?? ''), "\"' \t\n\r");
                            if ('' !== $rewritten) {
                                $text = $rewritten;
                            }
                        }
                    }
                }
                $key = (string)$data['keys'][$profile['provider']];
                $spokenText = PronunciationApplier::apply($text, $data['pronunciations'] ?? [], (string)($profile['id'] ?? ''), (string)($profile['model'] ?? ''), $spokenLang);
                $audio = $this->generator->generate($profile, $spokenText, $key);
                $previewDir = $directory . '/mcast-ai-manual-previews';
                if (!is_dir($previewDir) && !mkdir($previewDir, 0700, true) && !is_dir($previewDir)) {
                    throw new RuntimeException('Could not save the bulletin preview.');
                }
                $newDraftId = bin2hex(random_bytes(8));
                $in = tempnam($previewDir, '.bul-in-');
                $out = tempnam($previewDir, '.bul-out-');
                if (false === $in || false === $out || false === file_put_contents($in, $audio['bytes'])) {
                    throw new RuntimeException('Could not save the bulletin preview.');
                }
                $revOn = !isset($profile['reverb_enabled']) || (bool)$profile['reverb_enabled'];
                $revInt = isset($profile['reverb_intensity']) ? (int)$profile['reverb_intensity'] : \App\Service\AiAnnouncers\AudioChain::DEFAULT_REVERB_INTENSITY;
                try {
                    $voiceGainDb = max(-12.0, min(12.0, (float)($profile['voice_gain_db'] ?? 0.0)));
                    $duration = \App\Service\AiAnnouncers\AudioChain::processToWav($in, $out, $revOn, $revInt, 121, $voiceGainDb);
                } finally {
                    @unlink($in);
                }
                chmod($out, 0600);
                rename($out, $previewDir . '/' . $newDraftId . '.wav');
                $labelParts = [];
                if ($includeWeather) {
                    $labelParts[] = 'Tempo';
                }
                if ($includeTraffic) {
                    $labelParts[] = 'Trânsito';
                }
                file_put_contents($previewDir . '/' . $newDraftId . '.json', json_encode([
                    'announcer_name' => (string)($profile['name'] ?? 'Locutor') . ' · ' . implode(' & ', $labelParts),
                    'duration' => $duration,
                    'text' => $text,
                ], JSON_THROW_ON_ERROR));
                chmod($previewDir . '/' . $newDraftId . '.json', 0600);
                return $response->withJson([
                    'draft_id' => $newDraftId,
                    'announcer_name' => (string)($profile['name'] ?? 'Locutor'),
                    'duration' => $duration,
                    'text' => $text,
                ])->withHeader('Cache-Control', 'no-store');
            } elseif ('intervention_regenerate' === $action && 'POST' === $request->getMethod()) {
                $intId = trim((string)($params['id'] ?? ''));
                if (!preg_match('/^[a-f0-9]{16}$/D', $intId)) {
                    throw new InvalidArgumentException('ID de intervenção inválido.');
                }
                $pendingPath = $directory . '/mcast-ai-interventions/pending.json';
                if (!is_file($pendingPath)) {
                    throw new RuntimeException('Intervenção não encontrada na fila pendente.');
                }
                $pending = json_decode((string)file_get_contents($pendingPath), true);
                if (!is_array($pending)) {
                    throw new RuntimeException('Arquivo de intervenções pendentes inválido.');
                }
                $foundKey = null;
                $entry = null;
                foreach ($pending as $k => $v) {
                    if (is_array($v) && (string)($v['id'] ?? '') === $intId) {
                        $foundKey = $k;
                        $entry = $v;
                        break;
                    }
                }
                if (null === $foundKey || !is_array($entry)) {
                    throw new RuntimeException('Esta locução já foi ao ar ou não está mais pendente.');
                }
                $text = trim((string)($entry['text'] ?? ''));
                $announcerId = trim((string)($entry['announcer_id'] ?? ''));
                $wavPath = (string)($entry['path'] ?? $foundKey);
                if ('' === $text || '' === $announcerId || '' === $wavPath) {
                    throw new RuntimeException('Dados insuficientes para regerar esta locução.');
                }
                $profile = $this->store->find($directory, $announcerId);
                $data = $this->store->read($directory);
                $key = (string)($data['keys'][$profile['provider'] ?? ''] ?? '');
                if ('' === $key) {
                    throw new RuntimeException('Chave de voz não configurada para este locutor.');
                }

                // Rewrite the script via DeepSeek so regeneration produces a fresh, cleaner take
                $deepseekKey = trim((string)($data['keys']['deepseek'] ?? ''));
                if ('' !== $deepseekKey) {
                    try {
                        $lang = (string)($profile['language'] ?? 'pt-BR');
                        $ch = curl_init('https://api.deepseek.com/chat/completions');
                        if (false !== $ch) {
                            $payload = json_encode([
                                'model' => 'deepseek-chat',
                                'temperature' => 0.85,
                                'max_tokens' => 260,
                                'messages' => [
                                    [
                                        'role' => 'system',
                                        'content' => "Você é um redator de rádio experiente ({$lang}). Reescreva a fala de locução abaixo com palavras novas, ritmo natural e fluido, mantendo exatamente o mesmo assunto, fatos, horário e artista/música citados. Responda APENAS com o texto final falado, sem aspas, sem explicações e sem marcações.",
                                    ],
                                    [
                                        'role' => 'user',
                                        'content' => $text,
                                    ],
                                ],
                            ], JSON_UNESCAPED_UNICODE);
                            curl_setopt_array($ch, [
                                CURLOPT_POST => true,
                                CURLOPT_RETURNTRANSFER => true,
                                CURLOPT_TIMEOUT => 12,
                                CURLOPT_HTTPHEADER => [
                                    'Content-Type: application/json',
                                    'Authorization: Bearer ' . $deepseekKey,
                                ],
                                CURLOPT_POSTFIELDS => $payload,
                            ]);
                            $respBody = curl_exec($ch);
                            $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
                            if (is_string($respBody) && $httpCode >= 200 && $httpCode < 300) {
                                $decoded = json_decode($respBody, true);
                                $rewritten = trim((string)($decoded['choices'][0]['message']['content'] ?? ''));
                                $rewritten = trim($rewritten, "\"' \n\r\t");
                                if ('' !== $rewritten && mb_strlen($rewritten) >= 12) {
                                    $text = $rewritten;
                                }
                            }
                        }
                    } catch (\Throwable) {
                        // Fallback to original text if rewrite call fails
                    }
                }

                $spokenText = PronunciationApplier::apply($text, $data['pronunciations'] ?? [], $announcerId, (string)($profile['model'] ?? ''));
                $audio = $this->generator->generate($profile, $spokenText, $key);
                $intDir = dirname($wavPath);
                $in = tempnam($intDir, '.reg-in-');
                $out = tempnam($intDir, '.reg-out-');
                if (false === $in || false === $out || false === file_put_contents($in, $audio['bytes'])) {
                    throw new RuntimeException('Não foi possível salvar o áudio regerado.');
                }
                $revOn = !isset($profile['reverb_enabled']) || (bool)$profile['reverb_enabled'];
                $revInt = isset($profile['reverb_intensity']) ? (int)$profile['reverb_intensity'] : \App\Service\AiAnnouncers\AudioChain::DEFAULT_REVERB_INTENSITY;
                try {
                    $voiceGainDb = max(-12.0, min(12.0, (float)($profile['voice_gain_db'] ?? 0.0)));
                    $duration = \App\Service\AiAnnouncers\AudioChain::processToWav($in, $out, $revOn, $revInt, 121, $voiceGainDb);
                } finally {
                    @unlink($in);
                }
                chmod($out, 0640);
                rename($out, $wavPath);

                // Preserve Music Bed if the original intervention had one
                $bedRel = trim((string)($entry['bed_file'] ?? ''));
                if ('' !== $bedRel) {
                    $mediaDir = rtrim((string)$station->media_storage_location->path, '/');
                    $bedFullPath = $mediaDir . '/' . ltrim($bedRel, '/');
                    if (is_file($bedFullPath)) {
                        $bedCfg = \App\Service\AiAnnouncers\Store::normalizeMusicBed(
                            is_array($profile['music_bed'] ?? null) ? $profile['music_bed'] : []
                        );
                        $mixedDur = \App\Service\AiAnnouncers\AudioChain::mixVoiceOverBed($wavPath, $bedFullPath, $wavPath, $bedCfg);
                        if (null !== $mixedDur) {
                            $duration = round((float)$mixedDur, 2);
                        }
                    }
                }

                $lockFp = @fopen($pendingPath . '.lock', 'c');
                if (is_resource($lockFp)) {
                    @flock($lockFp, LOCK_EX);
                }
                try {
                    $freshPending = is_file($pendingPath)
                        ? (json_decode((string)@file_get_contents($pendingPath), true) ?: [])
                        : [];
                    if (is_array($freshPending) && isset($freshPending[$foundKey])) {
                        $freshPending[$foundKey]['text'] = $text;
                        $freshPending[$foundKey]['duration'] = $duration;
                        $tmpPending = $pendingPath . '.tmp.' . getmypid();
                        if (false !== @file_put_contents($tmpPending, json_encode($freshPending, JSON_UNESCAPED_UNICODE))) {
                            @rename($tmpPending, $pendingPath);
                        }
                    }
                } finally {
                    if (is_resource($lockFp)) {
                        @flock($lockFp, LOCK_UN);
                        @fclose($lockFp);
                    }
                }
                return $response->withJson([
                    'ok' => true,
                    'id' => $intId,
                    'text' => $text,
                    'duration' => $duration,
                ])->withHeader('Cache-Control', 'no-store');
            } elseif ('terms_accept' === $action && 'POST' === $request->getMethod()) {
                $target = trim((string)($body['target'] ?? ''));
                $noticeVersion = trim((string)($body['notice_version'] ?? '2026-12-05'));
                $userName = 'admin';
                try {
                    $u = $request->getUser();
                    $userName = (string)($u->email ?? 'admin');
                } catch (\Throwable) {
                }
                $this->store->recordTermsAcceptance($directory, $target, $userName, $noticeVersion);
            } elseif ('test_and_clear_alert' === $action && 'POST' === $request->getMethod()) {
                $stationDir = $station->getRadioConfigDir();
                $data = $this->store->read($stationDir);
                $apiKey = trim((string)($data['keys']['deepseek'] ?? ''));
                if ('' !== $apiKey) {
                    $ch = curl_init('https://api.deepseek.com/chat/completions');
                    curl_setopt_array($ch, [
                        CURLOPT_RETURNTRANSFER => true,
                        CURLOPT_POST => true,
                        CURLOPT_TIMEOUT => 12,
                        CURLOPT_HTTPHEADER => [
                            'Authorization: Bearer ' . $apiKey,
                            'Content-Type: application/json',
                        ],
                        CURLOPT_POSTFIELDS => json_encode([
                            'model' => 'deepseek-chat',
                            'messages' => [['role' => 'user', 'content' => 'ok']],
                            'max_tokens' => 4,
                        ]),
                    ]);
                    $rawResp = (string)curl_exec($ch);
                    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
                    curl_close($ch);
                    if ($httpCode < 200 || $httpCode >= 300) {
                        $low = strtolower($rawResp);
                        if (402 === $httpCode || str_contains($low, 'insufficient') || str_contains($low, 'balance') || str_contains($low, 'quota')) {
                            $errMsg = 'Sem saldo ou créditos esgotados no DeepSeek (HTTP ' . $httpCode . '). Recarregue sua conta.';
                        } elseif (401 === $httpCode || 403 === $httpCode) {
                            $errMsg = 'Chave de API do DeepSeek inválida ou sem permissão (HTTP ' . $httpCode . ').';
                        } elseif (429 === $httpCode) {
                            $errMsg = 'Limite de requisições atingido no DeepSeek (HTTP 429).';
                        } else {
                            $errMsg = 'DeepSeek rejeitou a requisição (HTTP ' . $httpCode . ').';
                        }
                        return $response->withStatus(422)->withJson(['ok' => false, 'error' => $errMsg]);
                    }
                }
                $this->store->appendHistory($stationDir, [
                    'status' => 'played',
                    'type' => 'health_check',
                    'announcer_name' => 'Sistema',
                    'text' => 'Teste de conexão OK — alerta limpo manualmente.',
                    'created_at' => (new \DateTimeImmutable('now', $station->getTimezoneObject()))->format('Y-m-d H:i:s'),
                ]);
                return $response->withJson(['ok' => true, 'message' => __('AI connection verified and alert cleared!')]);
            } elseif ('editorial' === $action) {
                $itemId = is_string($params['item_id'] ?? null) ? $params['item_id'] : null;
                $httpMethod = $request->getMethod();
                if ('POST' === $httpMethod) {
                    $this->store->saveEditorialItem($directory, $body);
                } elseif ('PUT' === $httpMethod && null !== $itemId) {
                    $this->store->saveEditorialItem($directory, $body, $itemId);
                } elseif ('DELETE' === $httpMethod && null !== $itemId) {
                    $this->store->deleteEditorialItem($directory, $itemId);
                }
            } elseif ('pronunciation_test_audio' === $action) {
                $path = $this->previewAudioPath($directory, $request, 'pronunciation-test');
                if (!is_file($path)) {
                    return $response->withJson(['message' => __('Run a pronunciation test first.')], 404);
                }
                return $response->renderStringAsFile((string)file_get_contents($path), 'audio/wav')
                    ->withHeader('Cache-Control', 'no-store')
                    ->withHeader('X-Content-Type-Options', 'nosniff');
            } elseif ('automation' === $action) {
                $this->store->saveAutomation($directory, $body);
            } elseif ('mixed_preview' === $action && 'POST' === $request->getMethod()) {
                $mediaId = trim((string)($body['media_id'] ?? ''));
                $mediaRepo = $this->em->getRepository(\App\Entity\StationMedia::class);
                /** @var \App\Entity\StationMedia|null $media */
                $media = null;
                if ('' !== $mediaId) {
                    $media = $mediaRepo->findOneBy(['unique_id' => $mediaId, 'storage_location' => $station->media_storage_location]);
                    if (null === $media && ctype_digit($mediaId)) {
                        $media = $mediaRepo->findOneBy(['id' => (int)$mediaId, 'storage_location' => $station->media_storage_location]);
                    }
                } else {
                    // Auto-pick next real music track from station queue, falling back to first library track.
                    $qTrack = $this->em->createQuery(
                        'SELECT sq FROM App\Entity\StationQueue sq JOIN sq.media sm WHERE sq.station = :station AND sq.is_played = 0 ORDER BY sq.timestamp_cued ASC'
                    )->setParameter('station', $station)->setMaxResults(1)->getOneOrNullResult();
                    if ($qTrack instanceof \App\Entity\StationQueue && null !== $qTrack->media) {
                        $media = $qTrack->media;
                    } else {
                        $media = $mediaRepo->findOneBy(['storage_location' => $station->media_storage_location], ['id' => 'ASC']);
                    }
                }
                if (null === $media) {
                    throw new InvalidArgumentException('No music track was found in this station library.');
                }
                $fsMedia = $this->stationFilesystems->getMediaFilesystem($station);
                $localMusicPath = $fsMedia->getLocalPath($media->path);
                if (!is_file($localMusicPath)) {
                    throw new RuntimeException('Selected track file is unavailable on local storage.');
                }

                // Generate voice preview using current form values without altering queue, counters, or history.
                $requestedMode = in_array((string)($body['delivery_mode'] ?? 'separated'), Store::DELIVERY_MODES, true)
                    ? (string)$body['delivery_mode']
                    : 'separated';
                $duckPercent = max(5, min(50, (int)($body['mix_duck_percent'] ?? 20)));
                $mixDelay = round(max(0.0, min(30.0, (float)($body['mix_delay_seconds'] ?? 1.0))), 2);
                $cueIn = (float)($media->extra_metadata->cue_in ?? 0.0);
                $introSeconds = $media->extra_metadata->intro_seconds;

                $manualDraftId = is_string($body['manual_draft_id'] ?? null) ? trim($body['manual_draft_id']) : '';
                if ('' !== $manualDraftId) {
                    if (!preg_match('/^[a-f0-9]{16}$/D', $manualDraftId)) {
                        throw new InvalidArgumentException('Invalid voice draft.');
                    }
                    $voicePath = $directory . '/mcast-ai-manual-previews/' . $manualDraftId . '.wav';
                    $metaPath = $directory . '/mcast-ai-manual-previews/' . $manualDraftId . '.json';
                    if (!is_file($voicePath)) {
                        throw new InvalidArgumentException('This voice draft was already queued or expired.');
                    }
                    $metaData = is_file($metaPath) ? json_decode((string)file_get_contents($metaPath), true) : [];
                    $voiceDur = (float)($metaData['duration'] ?? 5.0);
                    $prev = ['duration' => $voiceDur, 'text' => ''];
                } else {
                    $voicePath = $this->previewAudioPath($directory, $request, 'preview');
                    $prev = $this->interventions->generatePreview(
                        $directory,
                        ($station->timezone ?? '') ?: 'UTC',
                        [],
                        ['artist' => (string)($media->artist ?? ''), 'title' => (string)($media->title ?? '')],
                        null,
                        false,
                        false,
                        $voicePath,
                        $station,
                    );
                    $voiceDur = (float)($prev['duration'] ?? 0.0);
                }
                $decision = InterventionService::resolveDeliveryMode($requestedMode, $introSeconds, $voiceDur, false, $mixDelay);

                $samplesDir = $directory . '/mcast-ai-samples';
                if (!is_dir($samplesDir) && !mkdir($samplesDir, 0700, true) && !is_dir($samplesDir)) {
                    throw new RuntimeException('Could not create preview directory.');
                }
                $outPath = $this->previewAudioPath($directory, $request, 'mix-preview');
                $tmpOut = tempnam($samplesDir, '.mix-');
                if (false === $tmpOut) {
                    throw new RuntimeException('Could not create temporary preview file.');
                }
                try {
                    $renderedDur = \App\Service\AiAnnouncers\AudioChain::renderMixedPreview(
                        $localMusicPath,
                        $voicePath,
                        $tmpOut,
                        $cueIn,
                        $mixDelay,
                        $voiceDur,
                        $duckPercent / 100.0,
                        'mixed_over_music' === $decision['effective_mode']
                    );
                    chmod($tmpOut, 0600);
                    rename($tmpOut, $outPath);
                } catch (\Throwable $e) {
                    @unlink($tmpOut);
                    throw $e;
                }

                return $response->withJson([
                    'requested_mode' => $requestedMode,
                    'effective_mode' => $decision['effective_mode'],
                    'fallback_reason' => $decision['fallback_reason'],
                    'warning' => $decision['warning'] ?? '',
                    'media_title' => (string)($media->title ?? ''),
                    'media_artist' => (string)($media->artist ?? ''),
                    'intro_seconds' => $introSeconds,
                    'cue_in' => $cueIn,
                    'mix_delay_seconds' => $mixDelay,
                    'voice_duration' => $voiceDur,
                    'preview_duration' => $renderedDur,
                    'text' => $prev['text'] ?? '',
                    'has_audio' => true,
                ])->withHeader('Cache-Control', 'no-store');
            } elseif ('mixed_preview_audio' === $action) {
                $path = $this->previewAudioPath($directory, $request, 'mix-preview');
                if (!is_file($path)) {
                    return $response->withJson(['message' => __('Generate a mixed preview first.')], 404);
                }
                return $response->renderStringAsFile((string)file_get_contents($path), 'audio/wav')
                    ->withHeader('Cache-Control', 'no-store')
                    ->withHeader('X-Content-Type-Options', 'nosniff');
            } elseif ('automation_preview' === $action) {
                $artist = trim((string)($body['artist'] ?? ''));
                $title = trim((string)($body['title'] ?? ''));
                $includeTime = !isset($body['include_time']) || (bool)$body['include_time'];
                $timeOnly = (bool)($body['time_only'] ?? false);
                if (!$timeOnly && '' === $title) {
                    throw new InvalidArgumentException('Inform a real song title to generate the preview.');
                }
                $activePrograms = [];
                $programId = isset($body['program_id']) && '' !== (string)$body['program_id'] ? (int)$body['program_id'] : null;
                if (null !== $programId && $programId > 0 && isset($programs[$programId])) {
                    $activePrograms[] = $programs[$programId];
                }
                return $response->withJson($this->interventions->generatePreview(
                    $directory,
                    $timezone,
                    $activePrograms,
                    ['artist' => $artist, 'title' => $title],
                    null,
                    $includeTime,
                    $timeOnly,
                    $this->previewAudioPath($directory, $request, 'preview'),
                    $station,
                ))->withHeader('Cache-Control', 'no-store');
            } elseif ('automation_preview_audio' === $action) {
                $path = $this->previewAudioPath($directory, $request, 'preview');
                if (!is_file($path)) {
                    return $response->withJson(['message' => __('Generate a preview first.')], 404);
                }
                $data = file_get_contents($path);
                if (false === $data) {
                    throw new RuntimeException('Could not read the preview audio.');
                }
                return $response->renderStringAsFile($data, 'audio/wav')
                    ->withHeader('Content-Length', (string)strlen($data))
                    ->withHeader('Accept-Ranges', 'bytes')
                    ->withHeader('Cache-Control', 'no-store')
                    ->withHeader('X-Content-Type-Options', 'nosniff');
            } elseif ('intervention_audio' === $action) {
                $intId = (string)($params['intervention_id'] ?? '');
                if (!preg_match('/^[a-zA-Z0-9_-]{8,48}$/D', $intId)) {
                    throw new InvalidArgumentException('Intervention audio not found.');
                }
                $path = $directory . '/mcast-ai-interventions/' . $intId . '.wav';
                if (!is_file($path)) {
                    return $response->withJson(['message' => __('Intervention audio not found.')], 404);
                }
                if ('mp3' === strtolower((string)($request->getQueryParams()['format'] ?? ''))) {
                    $proc = new \Symfony\Component\Process\Process([
                        'ffmpeg', '-nostdin', '-v', 'error', '-i', $path,
                        '-c:a', 'libmp3lame', '-b:a', '128k', '-f', 'mp3', '-',
                    ]);
                    $proc->setTimeout(15);
                    $proc->run();
                    $mp3 = $proc->getOutput();
                    if ($proc->isSuccessful() && strlen($mp3) > 512) {
                        return $response->renderStringAsFile($mp3, 'audio/mpeg')
                            ->withHeader('Content-Length', (string)strlen($mp3))
                            ->withHeader('Accept-Ranges', 'bytes')
                            ->withHeader('Cache-Control', 'no-store')
                            ->withHeader('X-Content-Type-Options', 'nosniff');
                    }
                }
                $data = file_get_contents($path);
                if (false === $data) {
                    throw new RuntimeException('Could not read the intervention audio.');
                }
                return $response->renderStringAsFile($data, 'audio/wav')
                    ->withHeader('Content-Length', (string)strlen($data))
                    ->withHeader('Accept-Ranges', 'bytes')
                    ->withHeader('Cache-Control', 'no-store')
                    ->withHeader('X-Content-Type-Options', 'nosniff');
            } elseif ('preview' === $action) {
                return $response->withJson($this->preview($directory, $timezone, $programs, $body))
                    ->withHeader('Cache-Control', 'no-store');
            } elseif ('clone_voice' === $action && 'POST' === $request->getMethod()) {
                $key = (string)($this->store->read($directory)['keys']['elevenlabs'] ?? '');
                if ('' === $key) {
                    throw new InvalidArgumentException('Configure a chave da API ElevenLabs em Serviços de API antes de clonar uma voz.');
                }
                $parsed = $request->getParsedBody();
                $formBody = is_array($parsed) ? $parsed : [];
                $voiceName = trim((string)($formBody['name'] ?? ''));
                $description = trim((string)($formBody['description'] ?? ''));
                $removeNoise = !isset($formBody['remove_background_noise']) || in_array((string)$formBody['remove_background_noise'], ['1', 'true', 'on'], true);
                if ('' === $voiceName || mb_strlen($voiceName) > 80) {
                    throw new InvalidArgumentException('Informe um nome para a voz clonada (1 a 80 caracteres).');
                }
                $uploaded = $request->getUploadedFiles();
                $rawFiles = $uploaded['files'] ?? $uploaded['files[]'] ?? [];
                if ($rawFiles instanceof \Psr\Http\Message\UploadedFileInterface) {
                    $rawFiles = [$rawFiles];
                }
                if (!is_array($rawFiles) || [] === $rawFiles) {
                    throw new InvalidArgumentException('Envie pelo menos 1 gravação ou arquivo de áudio (MP3, WAV, M4A, WEBM ou OGG).');
                }
                $multipart = [
                    ['name' => 'name', 'contents' => $voiceName],
                    ['name' => 'remove_background_noise', 'contents' => $removeNoise ? 'true' : 'false'],
                ];
                if ('' !== $description) {
                    $multipart[] = ['name' => 'description', 'contents' => mb_substr($description, 0, 300)];
                }
                $count = 0;
                foreach ($rawFiles as $file) {
                    if (!$file instanceof \Psr\Http\Message\UploadedFileInterface || UPLOAD_ERR_OK !== $file->getError()) {
                        continue;
                    }
                    $size = (int)($file->getSize() ?? 0);
                    if ($size <= 0 || $size > 25 * 1024 * 1024) {
                        throw new InvalidArgumentException('Cada arquivo de áudio deve ter entre 1 KB e 25 MB.');
                    }
                    $filename = trim((string)$file->getClientFilename()) ?: ('sample-' . ($count + 1) . '.webm');
                    $multipart[] = [
                        'name' => 'files',
                        'contents' => (string)$file->getStream(),
                        'filename' => $filename,
                    ];
                    $count++;
                    if ($count >= 10) {
                        break;
                    }
                }
                if (0 === $count) {
                    throw new InvalidArgumentException('Nenhum arquivo de áudio válido foi recebido.');
                }
                $client = new \GuzzleHttp\Client(['timeout' => 60, 'http_errors' => false]);
                $res = $client->post('https://api.elevenlabs.io/v1/voices/add', [
                    'headers' => ['xi-api-key' => $key, 'Accept' => 'application/json'],
                    'multipart' => $multipart,
                ]);
                $status = $res->getStatusCode();
                $json = json_decode((string)$res->getBody(), true);
                if ($status >= 400 || !is_array($json) || empty($json['voice_id'])) {
                    $detail = is_array($json['detail'] ?? null)
                        ? (string)($json['detail']['message'] ?? $json['detail']['status'] ?? '')
                        : (string)($json['detail'] ?? '');
                    $hint = in_array($status, [401, 402, 403, 422], true) || stripos($detail, 'subscription') !== false || stripos($detail, 'clone') !== false
                        ? 'A clonagem de voz na ElevenLabs exige uma conta paga (plano Starter ou superior) com permissão de Instant Voice Cloning na chave da API.'
                        : 'Não foi possível clonar a voz na ElevenLabs.';
                    throw new RuntimeException($hint . ('' !== $detail ? " (ElevenLabs: {$detail})" : ''), $status >= 400 ? $status : 502);
                }
                return $response->withJson([
                    'voice_id' => (string)$json['voice_id'],
                    'name' => $voiceName,
                ]);
            } elseif ('catalog' === $action) {
                $provider = $request->getQueryParam('provider');
                if (!is_string($provider) || !in_array($provider, Store::PROVIDERS, true)) {
                    throw new InvalidArgumentException('Invalid voice provider.');
                }
                $key = $this->store->read($directory)['keys'][$provider] ?? '';
                if ('elevenlabs' === $provider && '' === $key) {
                    throw new InvalidArgumentException('Configure this voice service before generating a sample.');
                }
                return $response->withJson(['voices' => $this->generator->catalog($provider, $key)])
                    ->withHeader('Cache-Control', 'no-store');
            } elseif ('generate' === $action) {
                $text = $body['text'] ?? null;
                if (!is_string($text) || '' === trim($text) || mb_strlen($text) > 600) {
                    throw new InvalidArgumentException('Enter sample text with 1 to 600 characters.');
                }
                return $response->withJson($this->generate($directory, (string)$id, trim($text)))
                    ->withHeader('Cache-Control', 'no-store');
            } elseif ('sample' === $action) {
                $this->store->find($directory, (string)$id);
                $path = $this->samplePath($directory, (string)$id);
                if (!is_file($path)) {
                    return $response->withJson(['message' => __('Generate a sample first.')], 404);
                }
                $data = file_get_contents($path);
                if (false === $data) {
                    throw new RuntimeException('Could not read the voice sample.');
                }
                return $response->renderStringAsFile($data, 'audio/wav')
                    ->withHeader('Content-Length', (string)strlen($data))
                    ->withHeader('Accept-Ranges', 'bytes')
                    ->withHeader('Cache-Control', 'no-store')
                    ->withHeader('X-Content-Type-Options', 'nosniff');
            } elseif ('DELETE' === $request->getMethod()) {
                $this->store->delete($directory, (string)$id);
            } elseif (in_array($request->getMethod(), ['POST', 'PUT'], true)) {
                $this->store->save($directory, $body, $id);
            }
            $state = $this->store->publicState($directory);
            $state['can_manage_keys'] = $canManageKeys;
            $state['timezone'] = $timezone;
            $state['programs'] = array_values($programs);
            foreach ($state['announcers'] as &$profile) {
                $profile['has_sample'] = is_file($this->samplePath($directory, $profile['id']));
            }
            unset($profile);
            return $response->withJson($state)->withHeader('Cache-Control', 'no-store');
        } catch (PermissionDeniedException $e) {
            throw $e;
        } catch (InvalidArgumentException $e) {
            return $response->withJson(['message' => __($e->getMessage())], 400);
        } catch (RuntimeException $e) {
            // All messages originate in this module, not from upstream error bodies.
            return $response->withJson(['message' => __($e->getMessage())], 409 === $e->getCode() ? 409 : 502);
        } catch (Throwable $e) {
            $this->logger->error('AI announcer action failed.', [
                'action' => $action,
                'station_id' => $station->id,
                'exception' => $e::class,
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);
            return $response->withJson(['message' => __('Could not complete the AI announcer request.')], 500);
        }
    }

    private function samplePath(string $directory, string $id): string
    {
        if (!preg_match('/^[a-f0-9]{24}$/D', $id)) {
            throw new InvalidArgumentException('AI announcer not found.');
        }
        return $directory . '/mcast-ai-samples/' . $id . '.wav';
    }

    /**
     * @return array<int, array{id: int, name: string, is_enabled: bool, mode: string}>
     */
    private function stationPrograms(object $station): array
    {
        $playlists = $station->playlists ?? null;
        if (!is_iterable($playlists)) {
            return [];
        }
        $programs = [];
        foreach ($playlists as $playlist) {
            $cfg = $playlist->program_config ?? null;
            if (!is_array($cfg) || [] === $cfg) {
                continue;
            }
            $pid = (int)($playlist->id ?? (method_exists($playlist, 'getId') ? $playlist->getId() : 0));
            if ($pid <= 0) {
                continue;
            }
            $programs[$pid] = [
                'id' => $pid,
                'name' => (string)($playlist->name ?? ''),
                'is_enabled' => (bool)($playlist->is_enabled ?? true),
                'mode' => (string)($cfg['mode'] ?? 'composed'),
            ];
        }
        uasort($programs, static fn(array $a, array $b): int => strcasecmp($a['name'], $b['name']) ?: ($a['id'] <=> $b['id']));
        return $programs;
    }

    /**
     * Preview files are per authenticated user so two admins (or two tabs of
     * different users) never overwrite each other's audio while one is fetching it.
     */
    private function previewAudioPath(string $directory, ServerRequest $request, string $base): string
    {
        try {
            $key = 'u' . (int)($request->getUser()->id ?? 0);
        } catch (\Throwable) {
            $key = 'guest';
        }

        $dir = $directory . '/mcast-ai-samples';
        if (!is_dir($dir)) {
            @mkdir($dir, 0700, true);
        }

        return $dir . '/' . $base . '-' . $key . '.wav';
    }

    private function preview(string $directory, string $timezone, array $programs, array $body): array
    {
        $tz = new DateTimeZone($timezone);
        $rawDatetime = is_string($body['datetime'] ?? null) ? trim($body['datetime']) : '';
        if ('' === $rawDatetime) {
            $moment = new DateTimeImmutable('now', $tz);
        } else {
            $normalized = str_replace('T', ' ', $rawDatetime);
            $moment = DateTimeImmutable::createFromFormat('!Y-m-d H:i', $normalized, $tz);
            if (false === $moment || $moment->format('Y-m-d H:i') !== $normalized) {
                throw new InvalidArgumentException('Invalid preview date/time. Use YYYY-MM-DD HH:MM.');
            }
        }

        $activePrograms = [];
        $programId = isset($body['program_id']) && '' !== (string)$body['program_id'] ? (int)$body['program_id'] : null;
        if (null !== $programId && $programId > 0) {
            if (!isset($programs[$programId])) {
                throw new InvalidArgumentException('Selected program was not found on this station.');
            }
            $activePrograms[] = $programs[$programId];
        }

        $data = $this->store->read($directory);
        return ScheduleResolver::resolve(
            $timezone,
            $moment,
            $activePrograms,
            $data['schedules'],
            $data['program_assignments'],
            $data['announcers'],
        );
    }

    private function generate(string $directory, string $id, string $text): array
    {
        $profile = $this->store->find($directory, $id);
        $key = $this->store->read($directory)['keys'][$profile['provider']] ?? '';
        if ('' === $key) {
            throw new InvalidArgumentException('Configure this voice service before generating a sample.');
        }
        $target = $this->samplePath($directory, $id);
        $sampleDirectory = dirname($target);
        if (!is_dir($sampleDirectory) && !mkdir($sampleDirectory, 0700, true) && !is_dir($sampleDirectory)) {
            throw new RuntimeException('Could not save the voice sample.');
        }
        $lockPath = $directory . '/.mcast-ai-generation.lock';
        $lock = fopen($lockPath, 'c');
        if (false === $lock) {
            throw new RuntimeException('Could not save the voice sample.');
        }
        chmod($lockPath, 0600);
        $input = null;
        $output = null;
        try {
            // One paid generation at a time per station, including concurrent browser tabs.
            if (!flock($lock, LOCK_EX | LOCK_NB)) {
                throw new RuntimeException('Another voice sample is being generated. Please wait.', 409);
            }
            $pronunciations = $this->store->read($directory)['pronunciations'] ?? [];
            $spokenText = PronunciationApplier::apply($text, $pronunciations, $id, (string)($profile['model'] ?? ''));
            $audio = $this->generator->generate($profile, $spokenText, $key);
            $input = tempnam($sampleDirectory, '.input-');
            $output = tempnam($sampleDirectory, '.output-');
            if (false === $input || false === $output || false === file_put_contents($input, $audio['bytes'])) {
                throw new RuntimeException('Could not save the voice sample.');
            }
            $revOn = !isset($profile['reverb_enabled']) || (bool)$profile['reverb_enabled'];
            $revInt = isset($profile['reverb_intensity']) ? (int)$profile['reverb_intensity'] : \App\Service\AiAnnouncers\AudioChain::DEFAULT_REVERB_INTENSITY;
            $voiceGainDb = max(-12.0, min(12.0, (float)($profile['voice_gain_db'] ?? 0.0)));
            $duration = \App\Service\AiAnnouncers\AudioChain::processToWav($input, $output, $revOn, $revInt, 121, $voiceGainDb);
            $this->store->publishSample($directory, $id, $profile, $output);
            $output = null;
            return ['id' => $id, 'duration' => round($duration, 2), 'has_sample' => true];
        } finally {
            foreach ([$input, $output] as $path) {
                if (is_string($path) && is_file($path)) {
                    unlink($path);
                }
            }
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}
