<?php

declare(strict_types=1);

namespace App\Controller\Frontend\PublicPages;

use App\Controller\SingleActionInterface;
use App\Http\Response;
use App\Http\ServerRequest;
use App\Service\StationWebsite\SiteBuilder;
use App\Service\StationWebsite\SiteStore;
use Psr\Http\Message\ResponseInterface;

final readonly class WebsiteAction implements SingleActionInterface
{
    public function __construct(
        private SiteStore $store,
        private SiteBuilder $builder
    ) {
    }

    public function __invoke(
        ServerRequest $request,
        Response $response,
        array $params
    ): ResponseInterface {
        $station = $request->getStation();
        $distDir = $this->store->getDistDir($station);

        if (!is_file($distDir . '/index.html')) {
            $uri = $request->getUri();
            $host = $uri->getHost();
            $port = $uri->getPort();
            $portPart = ($port !== null && !in_array($port, [80, 443], true)) ? ':' . $port : '';
            $origin = $host !== '' ? (($uri->getScheme() ?: 'https') . '://' . $host . $portPart) : '';
            $this->builder->build($station, $origin);
        }

        $rel = trim((string)($params['path'] ?? ''), '/');
        if (str_contains($rel, '..')) {
            return $response->withStatus(400)->write('Invalid path.');
        }

        $candidate = $rel === '' ? $distDir . '/index.html' : $distDir . '/' . $rel;
        if (is_dir($candidate)) {
            $candidate = rtrim($candidate, '/') . '/index.html';
        }

        $realDist = realpath($distDir);
        $realFile = realpath($candidate);
        if (false === $realDist || false === $realFile || !str_starts_with($realFile, $realDist) || !is_file($realFile)) {
            return $response->withStatus(404)->write('Página não encontrada.');
        }

        $ext = strtolower(pathinfo($realFile, PATHINFO_EXTENSION));
        $mime = match ($ext) {
            'html', 'htm' => 'text/html; charset=utf-8',
            'css' => 'text/css; charset=utf-8',
            'js' => 'application/javascript; charset=utf-8',
            'json' => 'application/json; charset=utf-8',
            'xml' => 'application/xml; charset=utf-8',
            'svg' => 'image/svg+xml',
            'png' => 'image/png',
            'jpg', 'jpeg' => 'image/jpeg',
            'webp' => 'image/webp',
            'gif' => 'image/gif',
            'ico' => 'image/x-icon',
            default => 'application/octet-stream',
        };

        $body = file_get_contents($realFile);
        $content = is_string($body) ? $body : '';
        if ($ext === 'html' && $content !== '') {
            $subDir = $rel === '' ? '' : (str_ends_with($candidate, '/index.html') ? $rel . '/' : (dirname($rel) === '.' ? '' : dirname($rel) . '/'));
            $baseHref = '/public/' . $station->id . '/site/' . $subDir;
            $content = preg_replace('/<head>/i', '<head><base href="' . htmlspecialchars($baseHref, ENT_QUOTES, 'UTF-8') . '">', $content, 1) ?? $content;
        }
        if ($ext === 'svg' && $content !== '') {
            $sanitized = \App\Service\StationWebsite\SiteBuilder::sanitizeSvg($content);
            $content = $sanitized ?? '';
        }
        $resp = $response
            ->withHeader('Content-Type', $mime)
            ->withHeader('X-Content-Type-Options', 'nosniff')
            ->withHeader('X-Frame-Options', '*')
            ->withHeader('Cache-Control', $ext === 'html' ? 'no-cache' : 'public, max-age=3600');
        if ($ext === 'svg') {
            $resp = $resp->withHeader('Content-Security-Policy', "default-src 'none'; img-src 'self' data:; style-src 'unsafe-inline'; script-src 'none'; sandbox");
        }
        return $resp->write($content);
    }
}
