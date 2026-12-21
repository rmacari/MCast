<?php

declare(strict_types=1);

namespace App\Service\AiAnnouncers;

use GuzzleHttp\Client;
use RuntimeException;
use Throwable;

final readonly class VoiceGenerator
{
    public function __construct(private Client $httpClient)
    {
    }

    public function catalog(string $provider, string $key): array
    {
        if ('google' === $provider) {
            return [
                ['id' => 'Achernar', 'name' => 'Achernar — Feminina · Suave'],
                ['id' => 'Achird', 'name' => 'Achird — Masculina · Amigável'],
                ['id' => 'Algenib', 'name' => 'Algenib — Masculina · Grave / Rouca'],
                ['id' => 'Algieba', 'name' => 'Algieba — Masculina · Fluida'],
                ['id' => 'Alnilam', 'name' => 'Alnilam — Masculina · Firme'],
                ['id' => 'Aoede', 'name' => 'Aoede — Feminina · Leve / Descontraída'],
                ['id' => 'Autonoe', 'name' => 'Autonoe — Feminina · Brilhante'],
                ['id' => 'Callirrhoe', 'name' => 'Callirrhoe — Feminina · Tranquila'],
                ['id' => 'Charon', 'name' => 'Charon — Masculina · Informativa'],
                ['id' => 'Despina', 'name' => 'Despina — Feminina · Suave / Fluida'],
                ['id' => 'Enceladus', 'name' => 'Enceladus — Masculina · Suave / Aveludada'],
                ['id' => 'Erinome', 'name' => 'Erinome — Feminina · Clara'],
                ['id' => 'Fenrir', 'name' => 'Fenrir — Masculina · Enérgica / Animada'],
                ['id' => 'Gacrux', 'name' => 'Gacrux — Feminina · Madura'],
                ['id' => 'Iapetus', 'name' => 'Iapetus — Masculina · Clara'],
                ['id' => 'Kore', 'name' => 'Kore — Feminina · Firme'],
                ['id' => 'Laomedeia', 'name' => 'Laomedeia — Feminina · Alto-astral'],
                ['id' => 'Leda', 'name' => 'Leda — Feminina · Jovem'],
                ['id' => 'Orus', 'name' => 'Orus — Masculina · Firme'],
                ['id' => 'Puck', 'name' => 'Puck — Masculina · Animada / Alto-astral'],
                ['id' => 'Pulcherrima', 'name' => 'Pulcherrima — Feminina · Direta / Expressiva'],
                ['id' => 'Rasalgethi', 'name' => 'Rasalgethi — Masculina · Informativa'],
                ['id' => 'Sadachbia', 'name' => 'Sadachbia — Masculina · Vibrante'],
                ['id' => 'Sadaltager', 'name' => 'Sadaltager — Masculina · Confiante / Experiente'],
                ['id' => 'Schedar', 'name' => 'Schedar — Masculina · Equilibrada'],
                ['id' => 'Sulafat', 'name' => 'Sulafat — Feminina · Calorosa'],
                ['id' => 'Umbriel', 'name' => 'Umbriel — Masculina · Tranquila'],
                ['id' => 'Vindemiatrix', 'name' => 'Vindemiatrix — Feminina · Gentil'],
                ['id' => 'Zephyr', 'name' => 'Zephyr — Feminina · Brilhante'],
                ['id' => 'Zubenelgenubi', 'name' => 'Zubenelgenubi — Masculina · Casual'],
            ];
        }

        $voices = match ($provider) {
            'openai' => ['alloy', 'ash', 'ballad', 'coral', 'echo', 'fable', 'nova', 'onyx', 'sage', 'shimmer', 'verse', 'marin', 'cedar'],
            default => [],
        };
        if ('elevenlabs' === $provider) {
            $json = json_decode($this->request('GET', 'https://api.elevenlabs.io/v1/voices', [
                'headers' => ['xi-api-key' => $key],
            ]), true, 64, JSON_THROW_ON_ERROR);
            $list = [];
            foreach (array_slice($json['voices'] ?? [], 0, 2000) as $voice) {
                if (is_string($voice['voice_id'] ?? null) && is_string($voice['name'] ?? null)) {
                    $list[] = ['id' => $voice['voice_id'], 'name' => $voice['name']];
                }
            }
            return $list;
        }
        return array_map(static fn(string $voice): array => ['id' => $voice, 'name' => $voice], $voices);
    }

    /** @return array{bytes: string, format: string} */
    public function generate(array $profile, string $text, string $key): array
    {
        $language = $profile['language'];
        $codeSwitch = "Speak in natural conversational {$language} with FM radio flow, subtle pauses and intonation, and pronounce foreign artist names and song titles naturally in their original language (e.g. English) without a heavy local accent.";
        $style = trim($codeSwitch . ' ' . $profile['style']);
        if ('elevenlabs' === $profile['provider']) {
            $payload = ['text' => $text, 'model_id' => $profile['model']];
            // Multilingual v2 does not accept language_code; it infers from the text.
            if ('eleven_multilingual_v2' !== $profile['model']) {
                $payload['language_code'] = substr($language, 0, 2);
            }
            return [
                'bytes' => $this->request('POST', 'https://api.elevenlabs.io/v1/text-to-speech/' . rawurlencode($profile['voice']), [
                    'headers' => ['xi-api-key' => $key],
                    'query' => ['output_format' => 'mp3_44100_128'],
                    'json' => $payload,
                ]),
                'format' => 'mp3',
            ];
        }
        if ('openai' === $profile['provider']) {
            $payload = ['model' => $profile['model'], 'voice' => $profile['voice'], 'input' => $text, 'response_format' => 'wav'];
            if (!in_array($profile['model'], ['tts-1', 'tts-1-hd'], true)) {
                $payload['instructions'] = $style;
            }
            return [
                'bytes' => $this->request('POST', 'https://api.openai.com/v1/audio/speech', [
                    'headers' => ['Authorization' => 'Bearer ' . $key],
                    'json' => $payload,
                ]),
                'format' => 'wav',
            ];
        }
        if ('google' !== $profile['provider']) {
            throw new RuntimeException('Invalid voice provider.');
        }
        // Match the CRM's interactions integration, independently implemented here.
        $json = json_decode($this->request('POST', 'https://generativelanguage.googleapis.com/v1beta/interactions', [
            'headers' => ['x-goog-api-key' => $key],
            'json' => [
                'model' => $profile['model'],
                'input' => 'Read only the following text aloud. ' . $style . "\n\n" . $text,
                'response_format' => ['type' => 'audio'],
                'generation_config' => ['speech_config' => [['voice' => $profile['voice']]]],
            ],
        ]), true, 64, JSON_THROW_ON_ERROR);
        $audio = $this->googleAudio($json);
        // The interactions service may return raw signed little-endian PCM at 24 kHz.
        if (!str_starts_with($audio, 'RIFF')) {
            $length = strlen($audio);
            $audio = 'RIFF' . pack('V', 36 + $length) . 'WAVEfmt ' . pack('VvvVVvv', 16, 1, 1, 24000, 48000, 2, 16)
                . 'data' . pack('V', $length) . $audio;
        }
        return ['bytes' => $audio, 'format' => 'wav'];
    }

    private function googleAudio(array $json): string
    {
        $stack = [$json];
        while ([] !== $stack) {
            $item = array_pop($stack);
            foreach (['output_audio', 'outputAudio'] as $field) {
                if (isset($item[$field]['data'])) {
                    $item = $item[$field];
                    $item['type'] = 'audio';
                    break;
                }
            }
            $mime = (string)($item['mime_type'] ?? $item['mimeType'] ?? '');
            if (isset($item['data']) && is_string($item['data'])
                && ('audio' === ($item['type'] ?? '') || str_starts_with($mime, 'audio/'))) {
                $bytes = base64_decode($item['data'], true);
                if (false !== $bytes && '' !== $bytes) {
                    return $bytes;
                }
            }
            foreach ($item as $value) {
                if (is_array($value)) {
                    $stack[] = $value;
                }
            }
        }
        throw new RuntimeException('The voice service returned no audio.');
    }

    private function request(string $method, string $url, array $options): string
    {
        try {
            $response = $this->httpClient->request($method, $url, $options + [
                'connect_timeout' => 10, 'timeout' => 45, 'http_errors' => false,
                'allow_redirects' => false, 'stream' => true, 'read_timeout' => 10,
            ]);
            $status = $response->getStatusCode();
            if ($status < 200 || $status >= 300) {
                $response->getBody()->close();
                $message = match ($status) {
                    401, 403 => 'The voice service rejected the API key or access to this voice.',
                    429 => 'The voice service limit was reached. Check your balance and retry later.',
                    400, 404, 422 => 'The voice service rejected the model, voice, language or sample text.',
                    default => 'The voice service is temporarily unavailable.',
                };
                throw new RuntimeException($message);
            }
            // Bound memory for untrusted responses, including base64 JSON audio.
            $body = $response->getBody();
            $result = '';
            $started = microtime(true);
            try {
                while (!$body->eof()) {
                    $chunk = $body->read(65536);
                    if (microtime(true) - $started > 45 || ('' === $chunk && !$body->eof())) {
                        throw new RuntimeException('Could not contact the voice service.');
                    }
                    $result .= $chunk;
                    if (strlen($result) > 24 * 1024 * 1024) {
                        throw new RuntimeException('The voice service response is too large.');
                    }
                }
            } finally {
                $body->close();
            }
            if ('' === $result) {
                throw new RuntimeException('The voice service returned no audio.');
            }
            return $result;
        } catch (RuntimeException $e) {
            // Only our fixed messages are allowed out; SDK exceptions can embed credentials.
            if (in_array($e->getMessage(), self::ERRORS, true)) {
                throw $e;
            }
            throw new RuntimeException('Could not contact the voice service.');
        } catch (Throwable) {
            throw new RuntimeException('Could not contact the voice service.');
        }
    }

    private const array ERRORS = [
        'The voice service rejected the API key or access to this voice.',
        'The voice service limit was reached. Check your balance and retry later.',
        'The voice service rejected the model, voice, language or sample text.',
        'The voice service is temporarily unavailable.',
        'The voice service response is too large.',
        'The voice service returned no audio.',
    ];
}
