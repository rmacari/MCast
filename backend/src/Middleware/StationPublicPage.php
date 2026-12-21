<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Exception\NotFoundException;
use App\Http\ServerRequest;
use Exception;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Server\RequestHandlerInterface;
use GuzzleHttp\Psr7\Response;

/**
 * Require that the user be logged in to view non-public station page.
 */
final class StationPublicPage extends RequireLogin
{
    public function __invoke(ServerRequest $request, RequestHandlerInterface $handler): ResponseInterface
    {
        try {
            $station = $request->getStation();

            $reqPath = $request->getUri()->getPath();
            if (str_contains($reqPath, '/site/') || str_ends_with($reqPath, '/site')) {
                return $handler->handle($request);
            }

            if (!$station->enable_public_page) {
                try {
                    return parent::__invoke($request, $handler);
                } catch (Exception) {
                    $response = new Response(404);
                    $html = <<<'HTML'
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Página Pública Indisponível · MCast</title>
<style>
  *{box-sizing:border-box}
  body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;padding:1.5rem;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif;color:#f1f5f9;background:radial-gradient(circle at 20% 20%,rgba(255,77,46,0.16),transparent 45%),radial-gradient(circle at 80% 80%,rgba(37,99,235,0.18),transparent 50%),#0d1321}
  .card{max-width:460px;width:100%;text-align:center;padding:2.4rem 2rem;border-radius:20px;background:rgba(18,26,43,0.9);border:1px solid rgba(255,255,255,0.1);box-shadow:0 24px 60px rgba(0,0,0,0.45)}
  .brand{display:inline-flex;align-items:center;gap:0.65rem;margin-bottom:1.4rem;font-weight:800;font-size:1.35rem;letter-spacing:-0.02em;color:#fff}
  .mark{width:40px;height:40px;border-radius:12px;background:linear-gradient(135deg,#ff5a1f,#e11d48);display:inline-flex;align-items:center;justify-content:center;box-shadow:0 6px 18px rgba(255,90,31,0.35)}
  h1{margin:0 0 0.65rem;font-size:1.35rem;font-weight:800;color:#fff}
  p{margin:0;color:#94a3b8;font-size:0.98rem;line-height:1.55}
</style>
</head>
<body>
  <div class="card">
    <div class="brand">
      <span class="mark" aria-hidden="true">
        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M4.9 19.1C1 15.2 1 8.8 4.9 4.9"/><path d="M7.8 16.2c-2.3-2.3-2.3-6.1 0-8.5"/><circle cx="12" cy="12" r="2" fill="#fff"/><path d="M16.2 7.8c2.3 2.3 2.3 6.1 0 8.5"/><path d="M19.1 4.9C23 8.8 23 15.1 19.1 19"/></svg>
      </span>
      <span>MCast</span>
    </div>
    <h1>Página pública indisponível</h1>
    <p>Esta estação não possui página pública ativa no momento.</p>
  </div>
</body>
</html>
HTML;
                    $response->getBody()->write($html);
                    return $response->withHeader('Content-Type', 'text/html; charset=utf-8');
                }
            }
        } catch (Exception) {
            throw NotFoundException::station();
        }

        return $handler->handle($request);
    }
}
