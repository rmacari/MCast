<?php

declare(strict_types=1);

namespace App\Controller\Api\Stations;

use App\Http\Response;
use App\Http\ServerRequest;
use App\Service\StationWebsite\SiteBuilder;
use App\Service\StationWebsite\SitePublisher;
use App\Service\StationWebsite\SiteStore;
use App\Service\StationWebsite\WordPressImporter;
use Psr\Http\Message\ResponseInterface;

final readonly class WebsiteController
{
    public function __construct(
        private SiteStore $store,
        private SiteBuilder $builder,
        private WordPressImporter $wpImporter,
        private SitePublisher $publisher
    ) {
    }

    public function getAction(ServerRequest $request, Response $response): ResponseInterface
    {
        $station = $request->getStation();
        $config = $this->store->maskSecrets($this->store->readConfig($station));
        $pages = $this->store->readPages($station);
        $posts = $this->store->readPosts($station);

        return $response->withJson([
            'config' => $config,
            'pages' => $pages,
            'posts' => $posts,
            'local_url' => '/public/' . $station->id . '/site/',
        ]);
    }

    public function saveConfigAction(ServerRequest $request, Response $response): ResponseInterface
    {
        $station = $request->getStation();
        $body = $request->getParsedBody();
        if (!is_array($body)) {
            return $response->withStatus(400)->withJson(['error' => __('Invalid payload.')]);
        }

        $saved = $this->store->saveConfig($station, $body);
        $origin = $this->resolveRequestOrigin($request);
        $this->builder->build($station, $origin);

        return $response->withJson([
            'config' => $this->store->maskSecrets($saved),
            'local_url' => '/public/' . $station->id . '/site/',
        ]);
    }

    public function savePagesAction(ServerRequest $request, Response $response): ResponseInterface
    {
        $station = $request->getStation();
        $body = $request->getParsedBody();
        $pages = is_array($body) && isset($body['pages']) && is_array($body['pages']) ? $body['pages'] : [];
        $saved = $this->store->savePages($station, $pages);
        $this->builder->build($station, $this->resolveRequestOrigin($request));

        return $response->withJson(['pages' => $saved]);
    }

    public function savePostAction(ServerRequest $request, Response $response): ResponseInterface
    {
        $station = $request->getStation();
        $body = $request->getParsedBody();
        if (!is_array($body)) {
            return $response->withStatus(400)->withJson(['error' => __('Invalid post.')]);
        }

        $posts = $this->store->readPosts($station);
        $id = trim((string)($body['id'] ?? ''));
        $title = trim((string)($body['title'] ?? 'Sem título'));
        $slug = SiteStore::slugify(trim((string)($body['slug'] ?? '')) ?: $title);

        $cats = $body['categories'] ?? [];
        if (is_string($cats)) {
            $cats = array_values(array_filter(array_map('trim', explode(',', $cats))));
        }

        $isFeatured = !empty($body['is_featured']);

        $postData = [
            'id' => $id !== '' ? $id : ('post_' . bin2hex(random_bytes(4))),
            'slug' => $slug,
            'title' => $title,
            'excerpt' => trim((string)($body['excerpt'] ?? '')),
            'content_html' => (string)($body['content_html'] ?? ''),
            'cover_image' => trim((string)($body['cover_image'] ?? '')),
            'categories' => is_array($cats) ? array_values($cats) : [],
            'status' => ($body['status'] ?? 'published') === 'draft' ? 'draft' : 'published',
            'is_featured' => $isFeatured,
            'published_at' => trim((string)($body['published_at'] ?? '')) ?: date('c'),
            'updated_at' => date('c'),
            'author_name' => trim((string)($body['author_name'] ?? '')),
            'seo_title' => trim((string)($body['seo_title'] ?? '')),
            'seo_description' => trim((string)($body['seo_description'] ?? '')),
        ];

        $replaced = false;
        foreach ($posts as $i => $existing) {
            if (($existing['id'] ?? '') === $postData['id']) {
                $posts[$i] = $postData;
                $replaced = true;
                break;
            }
        }
        if (!$replaced) {
            $posts[] = $postData;
        }

        $saved = $this->store->savePosts($station, $posts);
        $this->builder->build($station, $this->resolveRequestOrigin($request));

        return $response->withJson(['post' => $postData, 'posts' => $saved]);
    }

    public function deletePostAction(ServerRequest $request, Response $response, array $params): ResponseInterface
    {
        $station = $request->getStation();
        $id = (string)($params['id'] ?? '');
        $posts = array_values(array_filter(
            $this->store->readPosts($station),
            static fn (array $p): bool => (string)($p['id'] ?? '') !== $id
        ));
        $saved = $this->store->savePosts($station, $posts);
        $this->builder->build($station, $this->resolveRequestOrigin($request));

        return $response->withJson(['posts' => $saved]);
    }

    public function importWordPressAction(ServerRequest $request, Response $response): ResponseInterface
    {
        $station = $request->getStation();
        $body = $request->getParsedBody();
        $url = is_array($body) ? trim((string)($body['url'] ?? '')) : '';
        $importPages = !is_array($body) || (bool)($body['import_pages'] ?? true);

        if ($url === '') {
            return $response->withStatus(400)->withJson(['error' => 'Informe a URL do site WordPress.']);
        }

        try {
            $summary = $this->wpImporter->importFromUrl($station, $url, $importPages);
            $this->builder->build($station, $this->resolveRequestOrigin($request));
            return $response->withJson([
                'summary' => $summary,
                'posts' => $this->store->readPosts($station),
                'pages' => $this->store->readPages($station),
            ]);
        } catch (\Throwable $e) {
            return $response->withStatus(422)->withJson(['error' => $e->getMessage()]);
        }
    }

    public function testConnectionAction(ServerRequest $request, Response $response): ResponseInterface
    {
        $station = $request->getStation();
        try {
            return $response->withJson($this->publisher->testConnection($station));
        } catch (\Throwable $e) {
            return $response->withJson(['ok' => false, 'message' => $e->getMessage()]);
        }
    }

    public function publishAction(ServerRequest $request, Response $response): ResponseInterface
    {
        $station = $request->getStation();
        try {
            $result = $this->publisher->publish($station, $this->resolveRequestOrigin($request));
            return $response->withJson($result);
        } catch (\Throwable $e) {
            return $response->withStatus(422)->withJson(['error' => $e->getMessage()]);
        }
    }

    public function downloadZipAction(ServerRequest $request, Response $response): ResponseInterface
    {
        $station = $request->getStation();
        $zipPath = $this->publisher->buildZip($station, $this->resolveRequestOrigin($request));
        $data = file_get_contents($zipPath) ?: '';
        return $response
            ->withHeader('Content-Type', 'application/zip')
            ->withHeader('Content-Disposition', 'attachment; filename="mcast-site-' . $station->id . '.zip"')
            ->write($data);
    }

    public function uploadMediaAction(ServerRequest $request, Response $response): ResponseInterface
    {
        $station = $request->getStation();
        $files = $request->getUploadedFiles();
        $file = $files['file'] ?? null;
        if (null === $file || $file->getError() !== UPLOAD_ERR_OK) {
            return $response->withStatus(400)->withJson(['error' => __('Please select a valid image.')]);
        }
        $origName = (string)$file->getClientFilename();
        $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif', 'svg'], true)) {
            return $response->withStatus(422)->withJson(['error' => __('Unsupported format. Use JPG, PNG, WebP, GIF, or SVG.')]);
        }
        $body = (array)$request->getParsedBody();
        $folder = preg_replace('/[^a-z0-9_-]/', '', strtolower((string)($body['folder'] ?? 'team'))) ?: 'team';
        $targetDir = $this->store->getMediaDir($station) . '/' . $folder;
        if (!is_dir($targetDir)) {
            @mkdir($targetDir, 0775, true);
        }
        $filename = SiteStore::slugify(pathinfo($origName, PATHINFO_FILENAME)) . '-' . substr(bin2hex(random_bytes(3)), 0, 6) . '.' . $ext;
        $targetPath = $targetDir . '/' . $filename;
        $file->moveTo($targetPath);
        if ($ext === 'svg') {
            $sanitizedSvg = SiteBuilder::sanitizeSvg((string)@file_get_contents($targetPath));
            if (null === $sanitizedSvg) {
                @unlink($targetPath);
                return $response->withStatus(422)->withJson(['error' => __('Invalid SVG file or contains disallowed content.')]);
            }
            @file_put_contents($targetPath, $sanitizedSvg);
        }
        @chmod($targetPath, 0664);

        $relPath = 'media/' . $folder . '/' . $filename;
        $this->builder->build($station, $this->resolveRequestOrigin($request));

        return $response->withJson(['ok' => true, 'path' => $relPath]);
    }

    public function submitContactAction(ServerRequest $request, Response $response): ResponseInterface
    {
        $station = $request->getStation();
        $siteCfg = $this->store->readConfig($station);
        $sitePublicUrl = trim((string)($siteCfg['hosting']['public_url'] ?? ''));
        if (!$this->isTrustedPublicOrigin($request, $sitePublicUrl)) {
            return $response->withStatus(403)->withJson(['ok' => false, 'error' => __('Unauthorized origin.')]);
        }
        $body = $request->getParsedBody();
        if (!is_array($body)) {
            $raw = (string)$request->getBody();
            $body = json_decode($raw, true);
        }
        if (!is_array($body)) {
            return $response->withStatus(400)->withJson(['ok' => false, 'error' => __('Invalid data.')]);
        }

        // Honeypot anti-spam
        if (trim((string)($body['website'] ?? '')) !== '') {
            return $response->withJson(['ok' => true, 'message' => 'Mensagem enviada com sucesso!']);
        }

        $name = trim((string)($body['name'] ?? ''));
        $email = trim((string)($body['email'] ?? ''));
        $subject = trim((string)($body['subject'] ?? 'Contato pelo site'));
        $message = trim((string)($body['message'] ?? ''));

        if ($name === '' || $email === '' || $message === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return $response->withStatus(422)->withJson(['ok' => false, 'error' => __('Please fill in your name, a valid email, and a message.')]);
        }
        if (
            mb_strlen($name, 'UTF-8') > 120
            || mb_strlen($email, 'UTF-8') > 254
            || mb_strlen($subject, 'UTF-8') > 200
            || mb_strlen($message, 'UTF-8') > 5000
        ) {
            return $response->withStatus(422)->withJson(['ok' => false, 'error' => __('One or more fields exceed the maximum allowed length.')]);
        }

        $config = $this->store->readConfig($station);
        $secret = trim((string)($config['contact']['turnstile_secret_key'] ?? ''));
        if ($secret !== '') {
            $token = trim((string)($body['turnstile_token'] ?? ''));
            if ($token === '') {
                return $response->withStatus(422)->withJson(['ok' => false, 'error' => __('Please complete the Cloudflare anti-spam check before submitting.')]);
            }
            $ctx = stream_context_create([
                'http' => [
                    'method' => 'POST',
                    'header' => "Content-Type: application/x-www-form-urlencoded\r\n",
                    'content' => http_build_query([
                        'secret' => $secret,
                        'response' => $token,
                        'remoteip' => $request->getIp(),
                    ]),
                    'timeout' => 10,
                ],
            ]);
            $verifyRaw = @file_get_contents('https://challenges.cloudflare.com/turnstile/v0/siteverify', false, $ctx);
            $verify = is_string($verifyRaw) ? json_decode($verifyRaw, true) : null;
            if (!is_array($verify) || empty($verify['success'])) {
                return $response->withStatus(422)->withJson(['ok' => false, 'error' => __('Cloudflare anti-spam verification failed. Please try again.')]);
            }
        }

        $msgFile = $this->store->getBaseDir($station) . '/contact-messages.json';
        $list = is_file($msgFile) ? (json_decode((string)file_get_contents($msgFile), true) ?: []) : [];
        array_unshift($list, [
            'id' => 'msg_' . bin2hex(random_bytes(4)),
            'created_at' => date('c'),
            'name' => $name,
            'email' => $email,
            'subject' => $subject,
            'message' => $message,
            'ip' => $request->getIp(),
        ]);
        file_put_contents($msgFile, json_encode(array_slice($list, 0, 200), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

        return $response->withJson(['ok' => true, 'message' => 'Mensagem enviada com sucesso! Obrigado pelo contato.']);
    }

    public function importPostFromUrlAction(ServerRequest $request, Response $response): ResponseInterface
    {
        $station = $request->getStation();
        $body = (array)$request->getParsedBody();
        $url = trim((string)($body['url'] ?? ''));
        if (!preg_match('#^https?://#i', $url) || !filter_var($url, FILTER_VALIDATE_URL)) {
            return $response->withStatus(400)->withJson(['error' => __('Please enter a valid URL (http:// or https://).')]);
        }
        $host = strtolower((string)(parse_url($url, PHP_URL_HOST) ?? ''));
        $ip = gethostbyname($host);
        if ('' === $host || in_array($host, ['localhost', '127.0.0.1', '::1'], true)
            || !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return $response->withStatus(400)->withJson(['error' => __('URL blocked for security reasons.')]);
        }

        // Fetch target URL HTML with safe redirect re-validation, DNS pinning, and streaming byte cap (anti-SSRF)
        $currentUrl = $url;
        $html = '';
        $httpCode = 0;
        $curlErr = '';
        $maxHtmlBytes = 5 * 1024 * 1024;
        for ($hop = 0; $hop <= 4; $hop++) {
            $hopHost = strtolower((string)(parse_url($currentUrl, PHP_URL_HOST) ?? ''));
            $hopScheme = strtolower((string)(parse_url($currentUrl, PHP_URL_SCHEME) ?? 'https'));
            $hopPort = (int)(parse_url($currentUrl, PHP_URL_PORT) ?? ($hopScheme === 'https' ? 443 : 80));
            if (!in_array($hopPort, [80, 443], true)) {
                return $response->withStatus(400)->withJson(['error' => __('Port blocked for security reasons (80/443 only).')]);
            }
            $hopIp = $hopHost !== '' ? gethostbyname($hopHost) : '';
            if ('' === $hopHost || in_array($hopHost, ['localhost', '127.0.0.1', '::1'], true)
                || !filter_var($hopIp, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                return $response->withStatus(400)->withJson(['error' => __('URL blocked for security reasons.')]);
            }
            $buffer = '';
            $exceeded = false;
            $ch = curl_init($currentUrl);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => false,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
                CURLOPT_RESOLVE => ["{$hopHost}:{$hopPort}:{$hopIp}"],
                CURLOPT_TIMEOUT => 18,
                CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; MCastBlogBot/1.0)',
                CURLOPT_WRITEFUNCTION => static function ($chHandle, string $chunk) use (&$buffer, &$exceeded, $maxHtmlBytes): int {
                    if (strlen($buffer) + strlen($chunk) > $maxHtmlBytes) {
                        $exceeded = true;
                        return 0;
                    }
                    $buffer .= $chunk;
                    return strlen($chunk);
                },
            ]);
            curl_exec($ch);
            $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $redirectUrl = (string)curl_getinfo($ch, CURLINFO_REDIRECT_URL);
            $curlErr = trim(curl_error($ch));
            curl_close($ch);
            if ($exceeded) {
                return $response->withStatus(422)->withJson(['error' => __('The page exceeded the maximum allowed size (5 MB).')]);
            }
            $html = $buffer;
            if ($httpCode >= 300 && $httpCode < 400 && '' !== $redirectUrl && preg_match('#^https?://#i', $redirectUrl)) {
                $currentUrl = $redirectUrl;
                continue;
            }
            break;
        }
        if ($httpCode < 200 || $httpCode >= 400 || '' === trim($html)) {
            $detail = '' !== $curlErr ? $curlErr : ('HTTP ' . $httpCode);
            return $response->withStatus(422)->withJson(['error' => __('Could not access this URL (') . $detail . ').']);
        }

        // Extract og:image, title and clean body text
        $ogImage = '';
        if (preg_match('#<meta[^>]+property=["\']og:image["\'][^>]+content=["\']([^"\']+)["\']#i', $html, $m)
            || preg_match('#<meta[^>]+content=["\']([^"\']+)["\'][^>]+property=["\']og:image["\']#i', $html, $m)) {
            $ogImage = html_entity_decode(trim($m[1]), ENT_QUOTES, 'UTF-8');
        }
        $rawTitle = '';
        if (preg_match('#<title[^>]*>(.*?)</title>#is', $html, $m)) {
            $rawTitle = trim(html_entity_decode(strip_tags($m[1]), ENT_QUOTES, 'UTF-8'));
        }
        $origDate = '';
        if (preg_match('#<meta[^>]+(?:property|name)=["\'](?:article:published_time|og:updated_time|pubdate|publishdate|date|DC\.date\.issued)["\'][^>]+content=["\']([^"\']+)["\']#i', $html, $dm)
            || preg_match('#<meta[^>]+content=["\']([^"\']+)["\'][^>]+(?:property|name)=["\'](?:article:published_time|og:updated_time|pubdate|publishdate|date|DC\.date\.issued)["\']#i', $html, $dm)
            || preg_match('#"datePublished"\s*:\s*"([^"]+)"#i', $html, $dm)
            || preg_match('#<time[^>]+datetime=["\']([^"\']+)["\']#i', $html, $dm)) {
            $origDate = trim($dm[1]);
        }
        // Extract YouTube video/trailer IDs from the original article HTML before stripping tags
        $videoScopeHtml = $html;
        if (preg_match('#<article\b[^>]*>.*?</article>#is', $html, $artMatch)) {
            $videoScopeHtml = $artMatch[0];
        } elseif (preg_match('#<main\b[^>]*>.*?</main>#is', $html, $mainMatch)) {
            $videoScopeHtml = $mainMatch[0];
        }
        $youtubeIds = [];
        if (preg_match_all(
            '#(?:youtube(?:-nocookie)?\.com/(?:embed/|watch\?(?:[^"\'\s&]*&amp;|[^"\'\s&]*&)*v=|shorts/)|youtu\.be/)([A-Za-z0-9_-]{11})#i',
            $videoScopeHtml,
            $ytMatches
        )) {
            foreach ($ytMatches[1] as $ytId) {
                if (!in_array($ytId, $youtubeIds, true)) {
                    $youtubeIds[] = $ytId;
                    if (count($youtubeIds) >= 2) {
                        break;
                    }
                }
            }
        }

        $cleanHtml = preg_replace('#<(script|style|noscript|svg|nav|footer|header|aside)[^>]*>.*?</\1>#is', ' ', $html) ?? $html;
        $plainText = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($cleanHtml), ENT_QUOTES, 'UTF-8')) ?? '');
        $plainText = mb_substr($plainText, 0, 9000, 'UTF-8');
        if (mb_strlen($plainText, 'UTF-8') < 120) {
            return $response->withStatus(422)->withJson(['error' => __('Insufficient content extracted from this page.')]);
        }

        // Load station DeepSeek API key from AI Announcers config
        $aiFile = $station->getRadioConfigDir() . '/mcast-ai-announcers.json';
        $aiCfg = is_file($aiFile) ? json_decode((string)file_get_contents($aiFile), true) : [];
        $deepseekKey = trim((string)($aiCfg['keys']['deepseek'] ?? ''));
        if ('' === $deepseekKey) {
            return $response->withStatus(400)->withJson(['error' => 'Configure a chave DeepSeek em Locutores IA para reescrever artigos com IA.']);
        }

        try {
            $tz = new \DateTimeZone($station->timezone ?: 'UTC');
        } catch (\Throwable) {
            $tz = new \DateTimeZone('UTC');
        }
        $nowLocalObj = new \DateTimeImmutable('now', $tz);
        $todayStr = $nowLocalObj->format('d/m/Y');
        $localNow = $nowLocalObj->format('Y-m-d\TH:i:s');

        $siteCfg = $this->store->readConfig($station);
        $siteName = trim((string)($siteCfg['site_name'] ?? $station->name));
        $slogan = trim((string)($siteCfg['slogan'] ?? ''));
        $sysPrompt = "Você é editor-chefe do blog oficial da emissora \"{$siteName}\"" . ('' !== $slogan ? " ({$slogan})" : '') . ". "
            . "A DATA DE HOJE É {$todayStr}. "
            . "Se o artigo original estiver em inglês ou qualquer outro idioma, TRADUZA e adapte integralmente para português do Brasil natural, envolvente, original e bem estruturado para o público da rádio (inclusive título, subtítulos, resumo, categorias e citações — nunca copie texto literalmente). "
            . "ATENÇÃO TEMPORAL OBRIGATÓRIA: compare a data original do artigo com a data de hoje ({$todayStr}). Se o artigo foi escrito dias, semanas ou meses atrás, NUNCA mantenha referências relativas defasadas como 'hoje', 'ontem', 'nesta semana', 'neste mês', 'amanhã' ou 'na próxima sexta' como se fossem atuais — converta sempre para o tempo real de hoje (ex.: 'recentemente', 'no início do mês', 'em outubro', ou citando a data/mês real do ocorrido). "
            . "Responda APENAS com um JSON válido no formato: "
            . "{\"title\":\"Título chamativo em PT-BR\",\"excerpt\":\"Resumo de 1 a 2 frases em PT-BR (máx 180 caracteres)\",\"categories\":[\"Categoria\"],\"content\":\"<p>...</p><h2>...</h2><p>...</p>\"}. "
            . "Use HTML limpo (<p>, <h2>, <h3>, <ul>, <li>, <blockquote>, <strong>) no campo content e inclua ao final um parágrafo discreto citando a fonte original.";

        $payload = json_encode([
            'model' => 'deepseek-chat',
            'temperature' => 0.65,
            'response_format' => ['type' => 'json_object'],
            'messages' => [
                ['role' => 'system', 'content' => $sysPrompt],
                ['role' => 'user', 'content' => "Data de hoje: {$todayStr}\nData original publicada na página: " . ($origDate !== '' ? $origDate : 'não informada nos metadados — verifique no texto') . "\nURL original: {$url}\nTítulo original: {$rawTitle}\n\nTexto extraído:\n{$plainText}"],
            ],
        ], JSON_UNESCAPED_UNICODE);

        $chAi = curl_init('https://api.deepseek.com/chat/completions');
        curl_setopt_array($chAi, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_TIMEOUT => 45,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $deepseekKey,
            ],
        ]);
        $aiRaw = (string)curl_exec($chAi);
        $aiCode = (int)curl_getinfo($chAi, CURLINFO_HTTP_CODE);
        $aiCurlErr = trim(curl_error($chAi));
        curl_close($chAi);

        $aiJson = json_decode($aiRaw, true);
        $contentStr = (string)($aiJson['choices'][0]['message']['content'] ?? '');
        $parsed = json_decode($contentStr, true);
        if ($aiCode < 200 || $aiCode >= 300 || !is_array($parsed) || empty($parsed['title']) || empty($parsed['content'])) {
            $aiDetail = '' !== $aiCurlErr
                ? $aiCurlErr
                : (string)($aiJson['error']['message'] ?? ('HTTP ' . $aiCode . ' / resposta inválida da IA'));
            return $response->withStatus(502)->withJson(['error' => __('AI could not generate the article (') . $aiDetail . ').']);
        }

        try {
            $tz = new \DateTimeZone($station->timezone ?: 'UTC');
        } catch (\Throwable) {
            $tz = new \DateTimeZone('UTC');
        }
        $localNow = (new \DateTimeImmutable('now', $tz))->format('Y-m-d\TH:i:s');

        $generatedContent = trim((string)$parsed['content']);
        if (!empty($youtubeIds)) {
            $embedBlocks = '';
            foreach ($youtubeIds as $ytId) {
                if (!str_contains($generatedContent, $ytId)) {
                    $safeId = htmlspecialchars($ytId, ENT_QUOTES, 'UTF-8');
                    $embedBlocks .= "\n<div class=\"mcast-video-embed\" style=\"position:relative;padding-bottom:56.25%;height:0;overflow:hidden;border-radius:12px;margin:20px 0;\">"
                        . "<iframe src=\"https://www.youtube.com/embed/{$safeId}\" title=\"Vídeo\" loading=\"lazy\" allow=\"accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share\" allowfullscreen style=\"position:absolute;top:0;left:0;width:100%;height:100%;border:0;\"></iframe>"
                        . "</div>";
                }
            }
            if ($embedBlocks !== '') {
                $generatedContent .= $embedBlocks;
            }
        }

        return $response->withJson([
            'ok' => true,
            'draft' => [
                'title' => trim((string)$parsed['title']),
                'excerpt' => trim((string)($parsed['excerpt'] ?? '')),
                'categories' => is_array($parsed['categories'] ?? null) ? array_values(array_filter(array_map('strval', $parsed['categories']))) : ['Blog'],
                'content' => $generatedContent,
                'cover_image' => $ogImage,
                'published_at' => $localNow,
            ],
        ]);
    }

    public function generatePostCoverAction(ServerRequest $request, Response $response): ResponseInterface
    {
        $station = $request->getStation();
        $body = (array)$request->getParsedBody();
        $title = trim((string)($body['title'] ?? ''));
        $excerpt = trim((string)($body['excerpt'] ?? ''));
        $customPrompt = trim((string)($body['prompt'] ?? ''));
        if ($title === '' && $excerpt === '' && $customPrompt === '') {
            return $response->withStatus(400)->withJson(['error' => __('Please enter at least the article title or summary before generating the cover.')]);
        }

        $aiFile = $station->getRadioConfigDir() . '/mcast-ai-announcers.json';
        $aiCfg = is_file($aiFile) ? json_decode((string)file_get_contents($aiFile), true) : [];
        $googleKey = trim((string)($aiCfg['keys']['google'] ?? ''));
        if ($googleKey === '') {
            return $response->withStatus(400)->withJson(['error' => 'Configure a chave Google (Gemini) em Locutores IA para gerar capas com IA.']);
        }

        $prompt = 'Create a clean, modern, high-resolution 16:9 widescreen editorial cover illustration inspired by the theme of a radio station blog article. '
            . 'Do NOT include any text, words, letters, watermarks, logos, real celebrity likenesses, or copyrighted characters; use original symbolic, cinematic, or abstract visual metaphors instead. '
            . ($customPrompt !== '' ? ('Visual direction: ' . $customPrompt . '. ') : '')
            . ($title !== '' ? ('Article topic: ' . $title . '. ') : '')
            . ($excerpt !== '' ? ('Context: ' . $excerpt . '.') : '');

        $payload = json_encode([
            'contents' => [['parts' => [['text' => $prompt]]]],
            'generationConfig' => [
                'responseModalities' => ['IMAGE', 'TEXT'],
            ],
        ], JSON_UNESCAPED_UNICODE);

        $models = ['gemini-2.5-flash-image', 'gemini-3.1-flash-image'];
        $imgBytes = null;
        $ext = 'png';
        $lastErr = 'Resposta sem imagem.';

        foreach ($models as $model) {
            $ch = curl_init('https://generativelanguage.googleapis.com/v1beta/models/' . $model . ':generateContent?key=' . urlencode($googleKey));
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $payload,
                CURLOPT_TIMEOUT => 55,
                CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            ]);
            $raw = (string)curl_exec($ch);
            $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $curlErr = trim(curl_error($ch));
            curl_close($ch);

            $json = json_decode($raw, true);
            if ($code >= 200 && $code < 300 && is_array($json)) {
                $parts = $json['candidates'][0]['content']['parts'] ?? [];
                foreach ($parts as $part) {
                    $inline = $part['inlineData'] ?? $part['inline_data'] ?? null;
                    if (is_array($inline) && !empty($inline['data'])) {
                        $decoded = base64_decode((string)$inline['data'], true);
                        if (is_string($decoded) && strlen($decoded) > 512) {
                            $imgBytes = $decoded;
                            $mime = strtolower((string)($inline['mimeType'] ?? $inline['mime_type'] ?? 'image/png'));
                            $ext = str_contains($mime, 'jpeg') || str_contains($mime, 'jpg') ? 'jpg' : (str_contains($mime, 'webp') ? 'webp' : 'png');
                            break 2;
                        }
                    }
                }
            }
            $finishReason = (string)($json['candidates'][0]['finishReason'] ?? $json['promptFeedback']['blockReason'] ?? '');
            $textReply = '';
            foreach (($json['candidates'][0]['content']['parts'] ?? []) as $p) {
                if (!empty($p['text'])) {
                    $textReply = trim((string)$p['text']);
                    break;
                }
            }
            if ($curlErr !== '') {
                $lastErr = $curlErr;
            } elseif (!empty($json['error']['message'])) {
                $lastErr = (string)$json['error']['message'];
            } elseif ($finishReason !== '' && $finishReason !== 'STOP') {
                $lastErr = $finishReason;
            } elseif ($textReply !== '') {
                $lastErr = mb_substr($textReply, 0, 140);
            } else {
                $lastErr = 'HTTP ' . $code;
            }
        }

        if ($imgBytes === null) {
            return $response->withStatus(502)->withJson(['error' => __('Could not generate the AI image (') . $lastErr . ').']);
        }

        $blogDir = $this->store->getBaseDir($station) . '/media/blog';
        @mkdir($blogDir, 0775, true);
        $fileName = 'ai_' . bin2hex(random_bytes(6)) . '.' . $ext;
        $fullPath = $blogDir . '/' . $fileName;
        if (@file_put_contents($fullPath, $imgBytes) === false) {
            return $response->withStatus(500)->withJson(['error' => 'Falha ao salvar a imagem gerada no disco.']);
        }

        return $response->withJson([
            'ok' => true,
            'path' => 'media/blog/' . $fileName,
        ]);
    }

    public function publicPostsAction(ServerRequest $request, Response $response): ResponseInterface
    {
        $station = $request->getStation();
        $cfg = $this->store->readConfig($station);
        $posts = $this->store->readPosts($station);
        $baseUrl = rtrim((string)($cfg['hosting']['mode'] === 'external' ? ($cfg['hosting']['public_url'] ?? '') : ''), '/');
        if ($baseUrl === '') {
            $origin = $this->resolveRequestOrigin($request);
            if ($origin !== '') {
                $baseUrl = $origin . '/public/' . $station->id . '/site';
            }
        }
        $published = [];
        foreach ($posts as $p) {
            if (($p['status'] ?? 'published') === 'draft') {
                continue;
            }
            $cover = trim((string)($p['cover_image'] ?? ''));
            if ($cover !== '' && !preg_match('#^https?://#i', $cover) && $baseUrl !== '') {
                $cover = $baseUrl . '/' . ltrim($cover, '/');
            }
            $slug = (string)($p['slug'] ?? '');
            $published[] = [
                'id' => (string)($p['id'] ?? ''),
                'slug' => $slug,
                'title' => (string)($p['title'] ?? ''),
                'excerpt' => (string)($p['excerpt'] ?? ''),
                'content_html' => SiteBuilder::sanitizeHtml((string)($p['content_html'] ?? '')),
                'cover_image' => $cover,
                'categories' => array_values((array)($p['categories'] ?? [])),
                'is_featured' => !empty($p['is_featured']),
                'published_at' => (string)($p['published_at'] ?? ''),
                'url' => ($baseUrl !== '' && $slug !== '') ? ($baseUrl . '/blog/' . $slug . '/') : '',
            ];
        }
        return $response->withJson([
            'site_url' => $baseUrl,
            'blog_hero_mode' => (string)($cfg['blog_hero_mode'] ?? 'auto'),
            'blog_hero_count' => (int)($cfg['blog_hero_count'] ?? 1),
            'posts' => $published,
        ]);
    }

    public function getPostReactionsAction(ServerRequest $request, Response $response, array $args = []): ResponseInterface
    {
        $station = $request->getStation();
        $cleanSlug = preg_replace('/[^a-z0-9_-]/i', '', trim((string)($args['slug'] ?? ''))) ?: '';
        if ($cleanSlug === '' || strlen($cleanSlug) > 160) {
            return $response->withStatus(400)->withJson(['error' => __('Invalid article.')]);
        }
        $postExists = false;
        foreach ($this->store->readPosts($station) as $p) {
            if (is_array($p) && (string)($p['slug'] ?? '') === $cleanSlug && (string)($p['status'] ?? 'draft') === 'published') {
                $postExists = true;
                break;
            }
        }
        if (!$postExists) {
            return $response->withStatus(404)->withJson(['error' => __('Article not found.')]);
        }
        $visitorKey = $this->resolveVisitorKey($request, (string)($request->getQueryParam('vid') ?? ''));
        $data = $this->readPostReactions($station);
        $entry = is_array($data[$cleanSlug] ?? null) ? $data[$cleanSlug] : [];
        return $response->withJson($this->summarizeReactions($entry, $visitorKey));
    }

    public function votePostReactionAction(ServerRequest $request, Response $response, array $args = []): ResponseInterface
    {
        $station = $request->getStation();
        $siteCfg = $this->store->readConfig($station);
        $sitePublicUrl = trim((string)($siteCfg['hosting']['public_url'] ?? ''));
        if (!$this->isTrustedPublicOrigin($request, $sitePublicUrl)) {
            return $response->withStatus(403)->withJson(['error' => __('Unauthorized origin.')]);
        }
        $cleanSlug = preg_replace('/[^a-z0-9_-]/i', '', trim((string)($args['slug'] ?? ''))) ?: '';
        if ($cleanSlug === '' || strlen($cleanSlug) > 160) {
            return $response->withStatus(400)->withJson(['error' => __('Invalid article.')]);
        }
        $postExists = false;
        foreach ($this->store->readPosts($station) as $p) {
            if (is_array($p) && (string)($p['slug'] ?? '') === $cleanSlug && (string)($p['status'] ?? 'draft') === 'published') {
                $postExists = true;
                break;
            }
        }
        if (!$postExists) {
            return $response->withStatus(404)->withJson(['error' => __('Article not found.')]);
        }
        $body = (array)$request->getParsedBody();
        $vote = strtolower(trim((string)($body['vote'] ?? '')));
        if (!in_array($vote, ['like', 'dislike'], true)) {
            return $response->withStatus(400)->withJson(['error' => __('Invalid vote.')]);
        }
        $visitorKey = $this->resolveVisitorKey($request, (string)($body['vid'] ?? ''));

        $file = $this->store->getBaseDir($station) . '/post-reactions.json';
        @mkdir(dirname($file), 0775, true);
        $fp = @fopen($file . '.lock', 'c');
        if (is_resource($fp)) {
            @flock($fp, LOCK_EX);
        }
        try {
            $data = $this->readPostReactions($station);
            $entry = is_array($data[$cleanSlug] ?? null) ? $data[$cleanSlug] : [];
            $current = (string)($entry[$visitorKey] ?? '');
            if ($current === $vote) {
                unset($entry[$visitorKey]);
            } else {
                $entry[$visitorKey] = $vote;
            }
            if (count($entry) > 5000) {
                $entry = array_slice($entry, -5000, null, true);
            }
            $data[$cleanSlug] = $entry;
            if (count($data) > 500) {
                $data = array_slice($data, -500, null, true);
            }
            @file_put_contents($file, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            $summary = $this->summarizeReactions($entry, $visitorKey);
        } finally {
            if (is_resource($fp)) {
                @flock($fp, LOCK_UN);
                @fclose($fp);
            }
        }
        return $response->withJson($summary);
    }

    private function isTrustedPublicOrigin(ServerRequest $request, ?string $sitePublicUrl = null): bool
    {
        $origin = trim($request->getHeaderLine('Origin'));
        if ('' === $origin) {
            return true;
        }
        $norm = static function (string $url): ?string {
            $u = trim($url);
            if ('' === $u || 'null' === strtolower($u)) {
                return null;
            }
            if (!str_contains($u, '://')) {
                $u = 'https://' . ltrim($u, '/');
            }
            $p = @parse_url($u);
            if (!is_array($p) || empty($p['scheme']) || empty($p['host'])) {
                return null;
            }
            $scheme = strtolower((string)$p['scheme']);
            $host = strtolower((string)$p['host']);
            $port = isset($p['port']) ? (int)$p['port'] : null;
            if (null === $port || ('http' === $scheme && 80 === $port) || ('https' === $scheme && 443 === $port)) {
                return $scheme . '://' . $host;
            }
            return $scheme . '://' . $host . ':' . $port;
        };

        $normOrigin = $norm($origin);
        if (null === $normOrigin) {
            return false;
        }

        $allowed = [];
        if (null !== $sitePublicUrl && '' !== trim($sitePublicUrl)) {
            if (null !== ($n = $norm($sitePublicUrl))) {
                $allowed[] = $n;
            }
        }
        try {
            $baseUrl = trim((string)($request->getSettings()->base_url ?? ''));
            if ('' !== $baseUrl) {
                if (str_contains($baseUrl, '://')) {
                    if (null !== ($n = $norm($baseUrl))) {
                        $allowed[] = $n;
                    }
                } else {
                    foreach (['https://', 'http://'] as $sch) {
                        if (null !== ($n = $norm($sch . ltrim($baseUrl, '/')))) {
                            $allowed[] = $n;
                        }
                    }
                }
            }
        } catch (\Throwable) {
        }

        $uri = $request->getUri();
        $reqHost = strtolower(trim($uri->getHost()));
        $reqScheme = strtolower(trim($uri->getScheme())) ?: 'http';
        $reqPort = $uri->getPort();
        if ('' !== $reqHost) {
            $reqOrigin = $reqScheme . '://' . $reqHost . (null !== $reqPort ? ':' . $reqPort : '');
            if (null !== ($n = $norm($reqOrigin))) {
                $allowed[] = $n;
            }
        }

        return in_array($normOrigin, $allowed, true);
    }

    private function resolveVisitorKey(ServerRequest $request, string $clientVid): string
    {
        $ip = trim((string)$request->getSettings()->getIp($request));
        if ('' === $ip) {
            $ip = trim((string)($request->getServerParams()['REMOTE_ADDR'] ?? ''));
        }
        return 'ip_' . hash('sha256', $ip);
    }

    /** @return array<string, array<string, string>> */
    private function readPostReactions(\App\Entity\Station $station): array
    {
        $file = $this->store->getBaseDir($station) . '/post-reactions.json';
        if (!is_file($file)) {
            return [];
        }
        $decoded = json_decode((string)@file_get_contents($file), true);
        return is_array($decoded) ? $decoded : [];
    }

    /** @param array<string, string> $entry */
    private function summarizeReactions(array $entry, string $visitorKey): array
    {
        $likes = 0;
        $dislikes = 0;
        foreach ($entry as $v) {
            if ($v === 'like') {
                $likes++;
            } elseif ($v === 'dislike') {
                $dislikes++;
            }
        }
        $total = $likes + $dislikes;
        $pct = $total > 0 ? (int)round(($likes / $total) * 100) : 0;
        return [
            'likes' => $likes,
            'dislikes' => $dislikes,
            'total' => $total,
            'approval_pct' => $pct,
            'my_vote' => (string)($entry[$visitorKey] ?? ''),
        ];
    }

    private function resolveRequestOrigin(ServerRequest $request): string
    {
        $uri = $request->getUri();
        $scheme = $uri->getScheme() ?: 'https';
        $host = $uri->getHost();
        if ($host === '') {
            return '';
        }
        $port = $uri->getPort();
        $portPart = ($port !== null && !in_array($port, [80, 443], true)) ? ':' . $port : '';
        return $scheme . '://' . $host . $portPart;
    }
}
