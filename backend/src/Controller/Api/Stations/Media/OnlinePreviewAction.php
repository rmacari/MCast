<?php

declare(strict_types=1);

namespace App\Controller\Api\Stations\Media;

use App\Controller\SingleActionInterface;
use App\Http\Response;
use App\Http\ServerRequest;
use App\Media\Online\OnlineConfigStore;
use Psr\Http\Message\ResponseInterface;
use Symfony\Component\Process\Process;

/**
 * Short-lived audio preview for online search rows that have no direct audio URL.
 * Currently used by YouTube, whose search results only expose the video id.
 */
final class OnlinePreviewAction implements SingleActionInterface
{
    private const int MAX_BYTES = 30 * 1024 * 1024;

    public function __construct(
        private readonly OnlineConfigStore $store,
    ) {
    }

    public function __invoke(
        ServerRequest $request,
        Response $response,
        array $params
    ): ResponseInterface {
        $source = strtolower(trim((string)$request->getQueryParam('source')));
        $id = trim((string)$request->getQueryParam('id'));

        if ('youtube' !== $source || !preg_match('/^[A-Za-z0-9_-]{6,20}$/D', $id)) {
            return $response->withStatus(422)->withJson(['message' => 'Prévia inválida.']);
        }

        $station = $request->getStation();
        $cookies = $this->store->youtubeCookiesPath($station->getRadioConfigDir());

        $args = [
            'yt-dlp',
            '--no-playlist',
            '--no-warnings',
            '--quiet',
            '--no-progress',
            '-f',
            'bestaudio[ext=m4a]/bestaudio',
            '-o',
            '-',
            'https://www.youtube.com/watch?v=' . $id,
        ];
        if (is_file($cookies)) {
            $args[] = '--cookies';
            $args[] = $cookies;
        }

        $process = new Process($args);
        $process->setTimeout(90);
        $process->run();

        $bytes = $process->getOutput();
        if (!$process->isSuccessful() || '' === $bytes) {
            return $response->withStatus(422)->withJson(['message' => 'Não foi possível obter a prévia do YouTube.']);
        }
        if (strlen($bytes) > self::MAX_BYTES) {
            return $response->withStatus(413)->withJson(['message' => 'Prévia grande demais.']);
        }

        $mime = 'audio/mp4';
        if (function_exists('finfo_open')) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            if (false !== $finfo) {
                $detected = finfo_buffer($finfo, $bytes);
                finfo_close($finfo);
                if (is_string($detected) && str_starts_with($detected, 'audio/')) {
                    $mime = $detected;
                }
            }
        }

        $response->getBody()->write($bytes);
        return $response
            ->withHeader('Content-Type', $mime)
            ->withHeader('Content-Length', (string)strlen($bytes))
            ->withHeader('Content-Disposition', 'inline')
            ->withHeader('Cache-Control', 'private, max-age=300');
    }
}
