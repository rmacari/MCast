<?php

declare(strict_types=1);

namespace App\Service\StationWebsite;

use App\Entity\Station;
use RuntimeException;

final class SiteBuilder
{
    private string $stationLang = 'pt-BR';
    private string $assetVersion = '1';

    public function __construct(
        private readonly SiteStore $store
    ) {
    }

    /** @return array{files: int, posts: int, pages: int, dist_dir: string} */
    public function build(Station $station, string $defaultApiOrigin = ''): array
    {
        $this->stationLang = (string)($station->backend_config->station_language ?: 'en');
        $config = $this->store->readConfig($station);
        $config['_station_lang'] = $this->stationLang;
        $pages = array_values(array_filter(
            $this->store->readPages($station),
            static fn (array $p): bool => (bool)($p['enabled'] ?? true)
        ));
        $posts = array_values(array_filter(
            $this->store->readPosts($station),
            static fn (array $p): bool => ($p['status'] ?? 'published') === 'published'
        ));
        usort($posts, static function (array $a, array $b): int {
            $fa = !empty($a['is_featured']) ? 1 : 0;
            $fb = !empty($b['is_featured']) ? 1 : 0;
            if ($fa !== $fb) {
                return $fb <=> $fa;
            }
            return strcmp((string)($b['published_at'] ?? ''), (string)($a['published_at'] ?? ''));
        });

        $baseDir = $this->store->getBaseDir($station);
        $distDir = $this->store->getDistDir($station);
        $tmpDir = $baseDir . '/dist.tmp.' . bin2hex(random_bytes(4));

        foreach (['assets', 'blog', 'programacao', 'chat', 'media'] as $sub) {
            if (!@mkdir($tmpDir . '/' . $sub, 0775, true) && !is_dir($tmpDir . '/' . $sub)) {
                throw new RuntimeException('Unable to create build directory: ' . $tmpDir . '/' . $sub);
            }
        }

        // Copy media directory into dist/media
        $this->copyDir($this->store->getMediaDir($station), $tmpDir . '/media');

        // Write static CSS and JS
        $css = SiteAssets::buildCss($config);
        $js = SiteAssets::buildJs();
        $this->assetVersion = substr(sha1($css . $js), 0, 10);
        file_put_contents($tmpDir . '/assets/site.css', $css);
        file_put_contents($tmpDir . '/assets/site.js', $js);

        $apiBase = rtrim((string)($config['hosting']['api_base_url'] ?? ''), '/');
        if ($apiBase === '' && $defaultApiOrigin !== '') {
            $apiBase = rtrim($defaultApiOrigin, '/');
        }
        $stationId = (int)$station->id;
        $config['enable_public_next_song'] = $station->enable_public_next_song;
        $publicUrl = rtrim((string)($config['hosting']['public_url'] ?? ''), '/');

        // 1. Home
        $homeHtml = $this->renderLayout(
            $config,
            $stationId,
            $apiBase,
            '',
            (string)($config['seo']['meta_title'] ?: $config['site_name']),
            (string)($config['seo']['meta_description'] ?: $config['slogan']),
            $this->renderHomeBody($config, $posts, $pages, $stationId, $apiBase),
            'home'
        );
        file_put_contents($tmpDir . '/index.html', $homeHtml);

        // 1b. Real HTML preview snapshots for all 12 themes in the admin selector
        $previewModes = [
            'studio' => 'dark', 'magazine' => 'light', 'cyber' => 'dark', 'brutalist' => 'light',
            'vinyl' => 'dark', 'air' => 'light', 'split' => 'dark', 'cinema' => 'dark',
            'bento' => 'dark', 'portal' => 'light', 'playerfirst' => 'dark', 'broadcast' => 'dark',
        ];
        foreach ($previewModes as $pTheme => $pMode) {
            $pCfg = $config;
            $pCfg['theme'] = $pTheme;
            $pCfg['color_mode'] = $pMode;
            file_put_contents(
                $tmpDir . '/preview-' . $pTheme . '.html',
                $this->renderLayout(
                    $pCfg,
                    $stationId,
                    $apiBase,
                    '',
                    (string)$config['site_name'],
                    (string)$config['slogan'],
                    $this->renderHomeBody($pCfg, $posts, $pages, $stationId, $apiBase),
                    'home'
                )
            );
        }

        // 2. Custom & system pages (sobre, contato, custom)
        $pagesBySlug = [];
        foreach ($pages as $p) {
            $pagesBySlug[(string)($p['slug'] ?? '')] = $p;
        }
        foreach ($pages as $page) {
            $slug = (string)$page['slug'];
            if (in_array($slug, ['programacao', 'chat', 'blog'], true)) {
                continue;
            }
            $pDir = $tmpDir . '/' . $slug;
            @mkdir($pDir, 0775, true);
            if ($slug === 'contato') {
                $body = $this->renderContactPage($config, $page);
            } else {
                $pageExcerpt = trim((string)($page['excerpt'] ?? '')) ?: (string)($config['slogan'] ?? '');
                $body = '<section class="section"><div class="program-hero"><div><h1>' . $this->e((string)$page['title']) . '</h1>'
                    . ($pageExcerpt !== '' ? '<p>' . $this->e($pageExcerpt) . '</p>' : '')
                    . '</div></div>'
                    . '<article class="article-wrap">'
                    . (!empty($page['cover_image']) ? '<img src="../' . $this->e(ltrim((string)$page['cover_image'], '/')) . '" alt="" style="width:100%;max-height:420px;object-fit:cover;border-radius:14px;margin:0 0 1.25rem;">' : '')
                    . '<div class="article-content">' . $this->sanitizeHtml((string)$page['content_html']) . '</div></article></section>';
            }
            file_put_contents(
                $pDir . '/index.html',
                $this->renderLayout($config, $stationId, $apiBase, '../', (string)$page['title'] . ' — ' . (string)$config['site_name'], (string)($page['excerpt'] ?: $config['slogan']), $body, $slug)
            );
        }

        // 3. Programação (SOMENTE Programas: category === 'program')
        $progPage = $pagesBySlug['programacao'] ?? ['title' => $this->t($stationLang, 'program_schedule'), 'excerpt' => 'Acompanhe nossos programas ao vivo e especiais durante toda a semana.'];
        $schedBody = $this->renderProgramsPage($station, $progPage);
        file_put_contents(
            $tmpDir . '/programacao/index.html',
            $this->renderLayout($config, $stationId, $apiBase, '../', (string)$progPage['title'] . ' — ' . (string)$config['site_name'], (string)($progPage['excerpt'] ?: $config['slogan']), $schedBody, 'programacao')
        );

        // 4. Chat ao Vivo (100% nativo, integrado ao tema Dia/Noite, sem iframe)
        $chatPage = $pagesBySlug['chat'] ?? ['title' => 'Bate-Papo & Pedidos Ao Vivo', 'excerpt' => $this->t($stationLang, 'req_sub')];
        $cta = $this->e((string)($config['hero_cta_label'] ?? 'Ouvir Ao Vivo'));
        $publicPlayerUrl = ($apiBase !== '' ? $apiBase : '') . '/public/' . $stationId;
        $publicPlayerLabel = $this->t($stationLang, 'web_player');
        $publicPlayerBtnDesktop = $station->enable_public_page
            ? '<div style="display:flex;gap:0.5rem;flex-wrap:wrap;"><a class="btn-ghost" href="' . $this->e($publicPlayerUrl) . '" target="_blank" rel="noopener">⛶ ' . $this->e($publicPlayerLabel) . '</a></div>'
            : '';
        $publicPlayerBtnMobile = $station->enable_public_page
            ? '<a class="btn-ghost mobile-webplayer-link" href="' . $this->e($publicPlayerUrl) . '" target="_blank" rel="noopener">⛶ ' . $this->e($publicPlayerLabel) . '</a>'
            : '';
        $chatBody = '<section class="section chat-page-section"><div class="program-hero chat-page-hero"><div><h1>' . $this->e((string)$chatPage['title']) . '</h1>'
            . '<p>' . $this->e((string)($chatPage['excerpt'] ?: $this->t($stationLang, 'req_sub_station'))) . '</p></div>'
            . $publicPlayerBtnDesktop . '</div>'
            . '<div class="chat-layout">'
            . '<div class="player-card"><div class="np-row"><div class="np-art-wrap"><img id="mcast-np-art" class="np-art" src="" alt="Cover"><button id="mcast-share-btn" type="button" class="share-float-btn" aria-label="' . $this->e($this->t($stationLang, 'share_song')) . '" title="' . $this->e($this->t($stationLang, 'share_song')) . '">↗</button><button id="mcast-play-btn" type="button" class="btn-primary play-circle-btn" aria-label="' . $cta . '">▶</button></div>'
            . '<div><div id="mcast-np-listeners" class="np-badge">● ' . $this->e($this->t($stationLang, 'live_badge')) . '</div>'
            . '<div id="mcast-np-title" class="np-title">' . $this->e($this->t($stationLang, 'loading')) . '</div>'
            . '<div id="mcast-np-artist" class="np-artist"></div></div></div>'
            . '<div class="vote-row"><button id="mcast-like-btn" type="button" class="vote-btn">👍 <span id="mcast-like-count">0</span></button><button id="mcast-dislike-btn" type="button" class="vote-btn">👎 <span id="mcast-dislike-count">0</span></button></div>'
            . '<div class="player-controls">'
            . '<button id="mcast-eq-btn" type="button" class="btn-ghost" title="' . $this->e($this->t($stationLang, 'eq_title')) . '">🎛️ EQ</button>'
            . '<button id="mcast-req-btn" type="button" class="btn-ghost">🎵 ' . $this->e($this->t($stationLang, 'req_title')) . '</button></div>'
            . '<button id="mcast-open-chat-mobile" type="button" class="btn-primary mobile-open-chat-btn">💬 ' . $this->e($this->t($stationLang, 'open_chat')) . '</button>'
            . '<div class="mobile-bottom-links">' . $publicPlayerBtnMobile . '<button id="mcast-install-btn-mobile" type="button" class="btn-ghost mobile-webplayer-link" onclick="window.__mcastOpenInstall && window.__mcastOpenInstall()">' . $this->e($this->t($stationLang, 'install_app')) . '</button></div>'
            . '<div class="player-controls chat-vol-row"><label style="font-size:0.82rem;color:var(--muted)">Volume <input id="mcast-vol" type="range" min="0" max="1" step="0.05" value="0.9"></label></div>'
            . '<audio id="mcast-live-audio" crossorigin="anonymous" preload="none" playsinline></audio></div>'
            . '<div id="mcast-chat-panel" class="chat-panel"><div class="chat-panel-head"><span>💬 ' . $this->e($this->t($stationLang, 'live_chat')) . '</span><div style="display:flex;align-items:center;gap:0.45rem;"><button id="mcast-chat-user-badge" type="button" class="mode-btn" style="margin:0;display:none;" title="Profile"></button><button id="mcast-chat-auth-btn" type="button" class="mode-btn" style="margin:0;">🔐 ' . $this->e($this->t($stationLang, 'login')) . '</button><button id="mcast-chat-mobile-close" type="button" class="mode-btn mobile-close-chat-btn" style="margin:0;" aria-label="Close">✕</button></div></div>'
            . '<div id="mcast-chat-messages" class="chat-messages"><p style="color:var(--muted);text-align:center;margin:2rem 0">' . $this->e($this->t($stationLang, 'loading_messages')) . '</p></div>'
            . '<form id="mcast-chat-form" class="chat-form">'
            . '<div id="mcast-chat-reply-bar" class="chat-reply-bar" style="display:none;"></div>'
            . '<input id="mcast-chat-name" class="chat-input" type="text" maxlength="40" placeholder="' . $this->e($this->t($stationLang, 'chat_nick_ph')) . '">'
            . '<div id="mcast-emoji-popover" style="display:none;flex-wrap:wrap;gap:0.3rem;padding:0.45rem;border-radius:10px;background:var(--surface);border:1px solid var(--border);">'
            . '<button type="button" class="mode-btn mcast-emoji-opt" style="margin:0;padding:0.25rem 0.45rem;">😀</button><button type="button" class="mode-btn mcast-emoji-opt" style="margin:0;padding:0.25rem 0.45rem;">😂</button><button type="button" class="mode-btn mcast-emoji-opt" style="margin:0;padding:0.25rem 0.45rem;">😍</button><button type="button" class="mode-btn mcast-emoji-opt" style="margin:0;padding:0.25rem 0.45rem;">🔥</button><button type="button" class="mode-btn mcast-emoji-opt" style="margin:0;padding:0.25rem 0.45rem;">❤️</button><button type="button" class="mode-btn mcast-emoji-opt" style="margin:0;padding:0.25rem 0.45rem;">👏</button><button type="button" class="mode-btn mcast-emoji-opt" style="margin:0;padding:0.25rem 0.45rem;">🎵</button><button type="button" class="mode-btn mcast-emoji-opt" style="margin:0;padding:0.25rem 0.45rem;">🎶</button><button type="button" class="mode-btn mcast-emoji-opt" style="margin:0;padding:0.25rem 0.45rem;">🎸</button><button type="button" class="mode-btn mcast-emoji-opt" style="margin:0;padding:0.25rem 0.45rem;">🎧</button><button type="button" class="mode-btn mcast-emoji-opt" style="margin:0;padding:0.25rem 0.45rem;">📻</button><button type="button" class="mode-btn mcast-emoji-opt" style="margin:0;padding:0.25rem 0.45rem;">🙌</button><button type="button" class="mode-btn mcast-emoji-opt" style="margin:0;padding:0.25rem 0.45rem;">🎉</button><button type="button" class="mode-btn mcast-emoji-opt" style="margin:0;padding:0.25rem 0.45rem;">😎</button><button type="button" class="mode-btn mcast-emoji-opt" style="margin:0;padding:0.25rem 0.45rem;">👍</button><button type="button" class="mode-btn mcast-emoji-opt" style="margin:0;padding:0.25rem 0.45rem;">💯</button></div>'
            . '<div class="chat-form-row"><button id="mcast-chat-emoji-btn" type="button" class="mode-btn" style="margin:0;" title="Emoji">😊</button><input id="mcast-chat-input" class="chat-input" type="text" maxlength="300" placeholder="' . $this->e($this->t($stationLang, 'chat_input_ph')) . '" required>'
            . '<button type="submit" class="btn-primary">' . $this->e($this->t($stationLang, 'send')) . '</button></div></form></div>'
            . '</div></section>';
        file_put_contents(
            $tmpDir . '/chat/index.html',
            $this->renderLayout($config, $stationId, $apiBase, '../', (string)$chatPage['title'] . ' — ' . (string)$config['site_name'], (string)($chatPage['excerpt'] ?: $config['slogan']), $chatBody, 'chat')
        );

        // 5. Política de Privacidade (obrigatória para App Store e Google Play)
        $privDir = $tmpDir . '/privacidade';
        @mkdir($privDir, 0775, true);
        $siteNameEsc = $this->e((string)$config['site_name']);
        $contactEmail = trim((string)($config['contact']['recipient_email'] ?? '')) ?: trim((string)($config['social']['email'] ?? '')) ?: '';
        $privTitle = $this->t($this->stationLang, 'priv_title');
        $privSub = sprintf($this->t($this->stationLang, 'priv_sub'), $siteNameEsc);
        $privBody = '<section class="section"><div class="program-hero"><div><h1>' . $this->e($privTitle) . '</h1><p>' . $privSub . '</p></div></div>'
            . '<article class="article-wrap"><div class="article-content">'
            . '<h2>' . $this->t($this->stationLang, 'priv_h1') . '</h2>'
            . '<p>' . sprintf($this->t($this->stationLang, 'priv_p1'), $siteNameEsc) . '</p>'
            . '<h2>' . $this->t($this->stationLang, 'priv_h2') . '</h2>'
            . '<p>' . $this->t($this->stationLang, 'priv_p2') . '</p>'
            . '<h2>' . $this->t($this->stationLang, 'priv_h3') . '</h2>'
            . '<p>' . $this->t($this->stationLang, 'priv_p3') . '</p>'
            . '<h2>' . $this->t($this->stationLang, 'priv_h4') . '</h2>'
            . '<p>' . sprintf($this->t($this->stationLang, 'priv_p4'), $this->e($contactEmail)) . '</p>'
            . '</div></article></section>';
        file_put_contents(
            $privDir . '/index.html',
            $this->renderLayout($config, $stationId, $apiBase, '../', $privTitle . ' — ' . (string)$config['site_name'], strip_tags($privSub), $privBody, 'privacidade')
        );

        // 5a-pwa. PWA manifest + lightweight Service Worker (installable on Mac/Windows/iOS/Android)
        $pwaIconRaw = trim((string)($config['favicon'] ?? '')) ?: trim((string)($config['logo'] ?? ''));
        $pwaIconSrc = $pwaIconRaw !== ''
            ? (preg_match('#^https?://#i', $pwaIconRaw) ? $pwaIconRaw : './' . ltrim($pwaIconRaw, '/'))
            : '';
        $pwaIcons = [];
        if ($pwaIconSrc !== '') {
            $pwaIcons[] = ['src' => $pwaIconSrc, 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'];
            $pwaIcons[] = ['src' => $pwaIconSrc, 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any maskable'];
        }
        $manifest = [
            'name' => (string)$config['site_name'],
            'short_name' => (string)$config['site_name'],
            'description' => (string)($config['slogan'] ?? ''),
            'start_url' => './',
            'scope' => './',
            'display' => 'standalone',
            'background_color' => '#141210',
            'theme_color' => '#ff4d2e',
            'icons' => $pwaIcons,
        ];
        file_put_contents($tmpDir . '/manifest.webmanifest', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        file_put_contents($tmpDir . '/sw.js', "self.addEventListener('install', () => self.skipWaiting());\nself.addEventListener('activate', (e) => e.waitUntil(self.clients.claim()));\nself.addEventListener('fetch', () => {});\n");

        // 5b. Blog index + individual posts
        $blogPage = $pagesBySlug['blog'] ?? ['title' => 'Blog', 'excerpt' => 'Artigos, reflexões e novidades da ' . (string)$config['site_name'] . '.'];
        file_put_contents(
            $tmpDir . '/blog/index.html',
            $this->renderLayout($config, $stationId, $apiBase, '../', (string)$blogPage['title'] . ' — ' . (string)$config['site_name'], (string)($blogPage['excerpt'] ?: $config['slogan']), $this->renderBlogIndex($posts, $blogPage, $config), 'blog')
        );
        foreach ($posts as $post) {
            $slug = (string)$post['slug'];
            $postDir = $tmpDir . '/blog/' . $slug;
            @mkdir($postDir, 0775, true);
            $cats = implode(', ', (array)($post['categories'] ?? []));
            $date = $this->formatPostDate((string)($post['published_at'] ?? ''));
            $cover = !empty($post['cover_image'])
                ? '<img src="' . $this->e($this->resolveMediaSrc((string)$post['cover_image'], '../../')) . '" alt="" style="width:100%;max-height:420px;object-fit:cover;border-radius:12px;margin:1rem 0;">'
                : '';
            $shareTitle = (string)$post['title'];
            $shareUrl = ($publicUrl !== '' ? $publicUrl . '/blog/' . $slug . '/' : '');
            $jsVoteSending = json_encode($this->t($this->stationLang, 'vote_sending'), JSON_UNESCAPED_UNICODE);
            $jsVoteSaved = json_encode($this->t($this->stationLang, 'vote_saved'), JSON_UNESCAPED_UNICODE);
            $jsVoteRemoved = json_encode($this->t($this->stationLang, 'vote_removed'), JSON_UNESCAPED_UNICODE);
            $jsVoteError = json_encode($this->t($this->stationLang, 'vote_error'), JSON_UNESCAPED_UNICODE);
            $jsLinkCopied = json_encode($this->t($this->stationLang, 'link_copied'), JSON_UNESCAPED_UNICODE);
            $jsApprovedSuffix = json_encode($this->t($this->stationLang, 'approved_suffix'), JSON_UNESCAPED_UNICODE);
            $jsVoteOne = json_encode($this->t($this->stationLang, 'vote_one'), JSON_UNESCAPED_UNICODE);
            $jsVoteMany = json_encode($this->t($this->stationLang, 'vote_many'), JSON_UNESCAPED_UNICODE);
            $engageHtml = '<section class="article-engage" data-post-slug="' . $this->e($slug) . '" data-api-base="' . $this->e($apiBase) . '" data-station-id="' . $stationId . '" data-share-title="' . $this->e($shareTitle) . '" data-share-url="' . $this->e($shareUrl) . '">'
                . '<h3 class="article-engage-title">' . $this->e($this->t($this->stationLang, 'blog_engage_title')) . '</h3>'
                . '<div class="article-vote-row">'
                . '<button type="button" class="vote-btn" data-vote="like">👍 ' . $this->t($this->stationLang, 'like') . ' · <span data-count="like">0</span></button>'
                . '<button type="button" class="vote-btn" data-vote="dislike">👎 ' . $this->t($this->stationLang, 'dislike') . ' · <span data-count="dislike">0</span></button>'
                . '</div>'
                . '<div class="approval-wrap" data-approval-wrap style="display:none;">'
                . '<div class="approval-bar"><div class="approval-fill" data-approval-fill></div></div>'
                . '<div class="approval-label" data-approval-label></div>'
                . '</div>'
                . '<div class="article-share-wrap">'
                . '<span class="article-share-label">' . $this->t($this->stationLang, 'share_article') . '</span>'
                . '<div class="article-share-row">'
                . '<a class="share-btn share-btn-wa" data-share="wa" target="_blank" rel="noopener">WhatsApp</a>'
                . '<button type="button" class="share-btn" data-share="native" style="display:none;">' . $this->e($this->t($this->stationLang, 'share_native')) . '</button>'
                . '<a class="share-btn" data-share="fb" target="_blank" rel="noopener">Facebook</a>'
                . '<a class="share-btn" data-share="x" target="_blank" rel="noopener">X</a>'
                . '<button type="button" class="share-btn" data-share="copy">' . $this->e($this->t($this->stationLang, 'copy_link')) . '</button>'
                . '</div></div>'
                . '<div class="article-engage-status" data-engage-status></div>'
                . '</section>'
                . '<script data-cfasync="false">(function(){'
                . 'var el=document.querySelector(".article-engage");if(!el)return;'
                . 'var slug=el.getAttribute("data-post-slug"),api=el.getAttribute("data-api-base"),sid=el.getAttribute("data-station-id");'
                . 'var url=el.getAttribute("data-share-url")||window.location.href,title=el.getAttribute("data-share-title")||document.title;'
                . 'var vidKey="mcast_vid_v1",vid="";try{vid=localStorage.getItem(vidKey)||"";if(!vid){vid="v"+Math.random().toString(36).slice(2)+Date.now().toString(36);localStorage.setItem(vidKey,vid);}}catch(e){}'
                . 'var endpoint=api+"/api/station/"+sid+"/blog/posts/"+encodeURIComponent(slug)+"/reactions";'
                . 'var st=el.querySelector("[data-engage-status]"),bLike=el.querySelector("[data-vote=like]"),bDis=el.querySelector("[data-vote=dislike]");'
                . 'function render(d){if(!d)return;el.querySelector("[data-count=like]").textContent=String(d.likes||0);el.querySelector("[data-count=dislike]").textContent=String(d.dislikes||0);'
                . 'bLike.classList.toggle("is-active-like",d.my_vote==="like");bDis.classList.toggle("is-active-dislike",d.my_vote==="dislike");'
                . 'var wrap=el.querySelector("[data-approval-wrap]");if((d.total||0)>0){wrap.style.display="flex";el.querySelector("[data-approval-fill]").style.width=(d.approval_pct||0)+"%";el.querySelector("[data-approval-label]").textContent=(d.approval_pct||0)+' . $jsApprovedSuffix . '+d.total+(d.total===1?' . $jsVoteOne . ':' . $jsVoteMany . ');}else{wrap.style.display="none";}}'
                . 'fetch(endpoint+"?vid="+encodeURIComponent(vid)).then(function(r){return r.ok?r.json():null;}).then(render).catch(function(){});'
                . 'function sendVote(v){bLike.disabled=bDis.disabled=true;st.textContent=' . $jsVoteSending . ';fetch(endpoint,{method:"POST",headers:{"Content-Type":"application/json"},body:JSON.stringify({vote:v,vid:vid})}).then(function(r){return r.json();}).then(function(d){render(d);st.textContent=d.my_vote?' . $jsVoteSaved . ':' . $jsVoteRemoved . ';}).catch(function(){st.textContent=' . $jsVoteError . ';}).finally(function(){bLike.disabled=bDis.disabled=false;});}'
                . 'bLike.addEventListener("click",function(){sendVote("like");});bDis.addEventListener("click",function(){sendVote("dislike");});'
                . 'el.querySelector("[data-share=wa]").href="https://wa.me/?text="+encodeURIComponent(title+" — "+url);'
                . 'el.querySelector("[data-share=fb]").href="https://www.facebook.com/sharer/sharer.php?u="+encodeURIComponent(url);'
                . 'el.querySelector("[data-share=x]").href="https://twitter.com/intent/tweet?text="+encodeURIComponent(title)+"&url="+encodeURIComponent(url);'
                . 'el.querySelector("[data-share=copy]").addEventListener("click",function(){if(navigator.clipboard&&navigator.clipboard.writeText){navigator.clipboard.writeText(url).then(function(){st.textContent=' . $jsLinkCopied . ';});}else{st.textContent=url;}});'
                . 'var nBtn=el.querySelector("[data-share=native]");if(navigator.share){nBtn.style.display="inline-flex";el.querySelector("[data-share=fb]").style.display="none";el.querySelector("[data-share=x]").style.display="none";nBtn.addEventListener("click",function(){navigator.share({title:title,url:url}).catch(function(){});});}'
                . '})();</script>';
            $postBody = '<article class="article-wrap"><p><a href="../">' . $this->e($this->t($this->stationLang, 'blog_back')) . '</a></p>'
                . '<div class="site-card-meta">' . ($cats !== '' ? '<span class="pill">' . $this->e($cats) . '</span>' : '') . ($date !== '' ? '<span>' . $this->e($date) . '</span>' : '') . '</div>'
                . '<h1 style="margin-top:0.5rem">' . $this->e((string)$post['title']) . '</h1>'
                . $cover
                . '<div class="article-content">' . $this->sanitizeHtml((string)$post['content_html']) . '</div>'
                . $engageHtml
                . '</article>';
            file_put_contents(
                $postDir . '/index.html',
                $this->renderLayout(
                    $config,
                    $stationId,
                    $apiBase,
                    '../../',
                    (string)($post['seo_title'] ?: $post['title']) . ' — ' . (string)$config['site_name'],
                    (string)($post['seo_description'] ?: $post['excerpt'] ?: $config['slogan']),
                    $postBody,
                    'blog',
                    (string)($post['cover_image'] ?? ''),
                    'article'
                )
            );
        }

        // 6. Sitemap, RSS, llms.txt (GEO / AI-Readiness) & robots.txt
        file_put_contents($tmpDir . '/sitemap.xml', $this->renderSitemap($publicUrl, $pages, $posts));
        file_put_contents($tmpDir . '/rss.xml', $this->renderRss($config, $publicUrl, $posts));
        file_put_contents($tmpDir . '/llms.txt', $this->renderLlmsTxt($config, $publicUrl, $pages, $posts));
        $allowIndex = (bool)($config['seo']['robots_index'] ?? true);
        $robots = $allowIndex
            ? "User-agent: *\nAllow: /\n\n"
                . "User-agent: GPTBot\nAllow: /\n\n"
                . "User-agent: OAI-SearchBot\nAllow: /\n\n"
                . "User-agent: ChatGPT-User\nAllow: /\n\n"
                . "User-agent: ClaudeBot\nAllow: /\n\n"
                . "User-agent: PerplexityBot\nAllow: /\n\n"
                . "User-agent: Google-Extended\nAllow: /\n\n"
                . ($publicUrl !== '' ? "Sitemap: {$publicUrl}/sitemap.xml\n# AI-readable summary: {$publicUrl}/llms.txt\n" : '')
            : "User-agent: *\nDisallow: /\n";
        file_put_contents($tmpDir . '/robots.txt', $robots);

        // Atomic swap dist.tmp -> dist
        $oldDir = $baseDir . '/dist.old.' . bin2hex(random_bytes(4));
        if (is_dir($distDir)) {
            @rename($distDir, $oldDir);
        }
        if (!@rename($tmpDir, $distDir)) {
            throw new RuntimeException('Failed to activate built site directory.');
        }
        if (is_dir($oldDir)) {
            $this->deleteDir($oldDir);
        }

        return [
            'files' => $this->countFiles($distDir),
            'posts' => count($posts),
            'pages' => count($pages),
            'dist_dir' => $distDir,
        ];
    }

    /** @param array<string, mixed> $config */
    private function renderLayout(
        array $config,
        int $stationId,
        string $apiBase,
        string $relPrefix,
        string $title,
        string $description,
        string $bodyHtml,
        string $activeNav,
        ?string $overrideOgImage = null,
        string $ogType = 'website'
    ): string {
        $lang = (string)($config['_station_lang'] ?? $this->stationLang);
        $tr = fn (string $k): string => $this->t($lang, $k);
        $tToggleTheme = $this->e($tr('toggle_theme'));
        $tOpenMenu = $this->e($tr('open_menu'));
        $tInstallApp = $this->e($tr('install_app'));
        $tInstallAppTitle = $this->e($tr('install_app_title'));
        $tPrivacy = $this->e($tr('privacy'));
        $tReqTitle = $this->e($tr('req_title'));
        $tReqSearchPh = $this->e($tr('req_search_ph'));
        $tReqSurprise = $this->e($tr('req_surprise'));
        $tReqSuggestions = $this->e($tr('req_suggestions'));
        $tReqRefresh = $this->e($tr('req_refresh'));
        $tChatAccount = $this->e($tr('chat_account'));
        $tLogin = $this->e($tr('login'));
        $tRegister = $this->e($tr('register'));
        $tChatNickPh = $this->e($tr('chat_nick_ph'));
        $tEmailPh = $this->e($tr('email_ph'));
        $tPassPh = $this->e($tr('pass_ph'));
        $tForgotPass = $this->e($tr('forgot_pass'));
        $tForgotHint = $this->e($tr('forgot_hint'));
        $tSendReset = $this->e($tr('send_reset'));
        $tBackLogin = $this->e($tr('back_login'));
        $tResetHint = $this->e($tr('reset_hint'));
        $tNewPassPh = $this->e($tr('new_pass_ph'));
        $tConfirmPassPh = $this->e($tr('confirm_pass_ph'));
        $tSaveNewPass = $this->e($tr('save_new_pass'));
        $tEqTitle = $this->e($tr('eq_title'));
        $tEqDrag = $this->e($tr('eq_drag'));
        $tEqClose = $this->e($tr('eq_close'));
        $tEqBass = $this->e($tr('eq_bass'));
        $tEqVocal = $this->e($tr('eq_vocal'));
        $tEqVshape = $tr('eq_vshape');
        $tEqCustom = $this->e($tr('eq_custom'));
        $tEqSave = $this->e($tr('eq_save'));
        $theme = (string)($config['theme'] ?? 'studio');
        $colorMode = (string)($config['color_mode'] ?? 'dark');
        $allowToggle = (bool)($config['allow_visitor_mode_toggle'] ?? true);
        $siteName = (string)($config['site_name'] ?? 'Rádio');
        $rawLogo = trim((string)($config['logo_dark'] ?? '')) ?: trim((string)($config['logo_light'] ?? ''));
        $logo = $rawLogo !== '' ? (preg_match('#^https?://#i', $rawLogo) ? $rawLogo : $relPrefix . ltrim($rawLogo, '/')) : '';
        $rawFavicon = trim((string)($config['favicon'] ?? '')) ?: $rawLogo;
        $faviconHref = $rawFavicon !== '' ? (preg_match('#^https?://#i', $rawFavicon) ? $rawFavicon : $relPrefix . ltrim($rawFavicon, '/')) : '';
        $favicon = $faviconHref !== ''
            ? '<link rel="icon" href="' . $this->e($faviconHref) . '">' . "\n  " . '<link rel="apple-touch-icon" sizes="180x180" href="' . $this->e($faviconHref) . '">'
            : '';
        $seo = is_array($config['seo'] ?? null) ? $config['seo'] : [];
        $headScripts = (string)($seo['head_scripts'] ?? '');
        $ga4 = trim((string)($seo['ga4_measurement_id'] ?? ''));
        $gtm = trim((string)($seo['gtm_container_id'] ?? ''));
        $gsc = trim((string)($seo['google_site_verification'] ?? ''));
        $keywords = trim((string)($seo['keywords'] ?? ''));
        $ogImage = ($overrideOgImage !== null && trim($overrideOgImage) !== '')
            ? trim($overrideOgImage)
            : trim((string)($seo['og_image'] ?? ''));
        $baseForOg = rtrim((string)($config['hosting']['mode'] === 'external' ? ($config['hosting']['public_url'] ?? '') : ''), '/');
        if ($baseForOg === '' && $apiBase !== '') {
            $baseForOg = $apiBase . '/public/' . $stationId . '/site';
        }
        if ($ogImage === '') {
            if ($rawLogo !== '') {
                $ogImage = preg_match('#^https?://#i', $rawLogo) ? $rawLogo : ($baseForOg !== '' ? $baseForOg . '/' . ltrim($rawLogo, '/') : '');
            } elseif ($baseForOg !== '') {
                $ogImage = $baseForOg . '/media/pages/sobre-hero.jpg';
            }
        } elseif (!preg_match('#^https?://#i', $ogImage) && $baseForOg !== '') {
            $ogImage = $baseForOg . '/' . ltrim($ogImage, '/');
        }
        $robotsMeta = (bool)($seo['robots_index'] ?? true) ? 'index, follow' : 'noindex, nofollow';

        $canonicalUrl = $baseForOg !== ''
            ? ($activeNav === 'home' ? $baseForOg . '/' : $baseForOg . '/' . ltrim($activeNav, '/') . '/')
            : '';
        $jsonLd = [
            '@context' => 'https://schema.org',
            '@type' => $ogType === 'article' ? 'BlogPosting' : 'RadioStation',
            'name' => $ogType === 'article' ? $title : $siteName,
            'headline' => $title,
            'description' => $description,
        ];
        if ($canonicalUrl !== '') {
            $jsonLd['url'] = $canonicalUrl;
        }
        if ($ogImage !== '') {
            $jsonLd['image'] = $ogImage;
        }
        if ($ogType === 'article') {
            $jsonLd['publisher'] = ['@type' => 'RadioStation', 'name' => $siteName];
        }
        $jsonLdJson = json_encode($jsonLd, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);

        $seoMetaHtml = '<meta name="robots" content="' . $robotsMeta . '">' . "\n"
            . ($canonicalUrl !== '' ? '  <link rel="canonical" href="' . $this->e($canonicalUrl) . '">' . "\n" : '')
            . ($keywords !== '' ? '  <meta name="keywords" content="' . $this->e($keywords) . '">' . "\n" : '')
            . ($gsc !== '' ? '  <meta name="google-site-verification" content="' . $this->e($gsc) . '">' . "\n" : '')
            . '  <meta property="og:site_name" content="' . $this->e($siteName) . '">' . "\n"
            . '  <meta property="og:type" content="' . $this->e($ogType) . '">' . "\n"
            . ($canonicalUrl !== '' ? '  <meta property="og:url" content="' . $this->e($canonicalUrl) . '">' . "\n" : '')
            . '  <meta property="og:title" content="' . $this->e($title) . '">' . "\n"
            . '  <meta property="og:description" content="' . $this->e($description) . '">' . "\n"
            . ($ogImage !== '' ? '  <meta property="og:image" content="' . $this->e($ogImage) . '">' . "\n" . '  <meta property="og:image:width" content="1200">' . "\n" . '  <meta property="og:image:height" content="630">' . "\n" . '  <meta name="twitter:image" content="' . $this->e($ogImage) . '">' . "\n" : '')
            . '  <meta name="twitter:card" content="summary_large_image">' . "\n"
            . ($jsonLdJson ? '  <script type="application/ld+json">' . $jsonLdJson . '</script>' : '');

        if ($ga4 !== '' && preg_match('/^G-[A-Z0-9]+$/i', $ga4)) {
            $eGa4 = $this->e($ga4);
            $headScripts = "\n  <script async src=\"https://www.googletagmanager.com/gtag/js?id={$eGa4}\"></script>\n"
                . "  <script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}gtag('js',new Date());gtag('config','{$eGa4}');</script>\n"
                . $headScripts;
        }
        if ($gtm !== '' && preg_match('/^GTM-[A-Z0-9]+$/i', $gtm)) {
            $eGtm = $this->e($gtm);
            $headScripts = "\n  <script>(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({'gtm.start':new Date().getTime(),event:'gtm.js'});var f=d.getElementsByTagName(s)[0],j=d.createElement(s),dl=l!='dataLayer'?'&l='+l:'';j.async=true;j.src='https://www.googletagmanager.com/gtm.js?id='+i+dl;f.parentNode.insertBefore(j,f);})(window,document,'script','dataLayer','{$eGtm}');</script>\n"
                . $headScripts;
        }

        $navHtml = '';
        foreach ((array)($config['menu'] ?? []) as $item) {
            if (!is_array($item) || !($item['enabled'] ?? true)) {
                continue;
            }
            $href = (string)($item['href'] ?? './');
            $isExt = (bool)($item['external'] ?? false) || str_starts_with($href, 'http');
            $fullHref = $isExt ? $href : ($href === './' ? ($relPrefix === '' ? './' : $relPrefix) : $relPrefix . ltrim($href, '/'));
            $isActive = ($activeNav === 'home' && $href === './') || ($activeNav !== 'home' && str_starts_with(trim($href, '/'), $activeNav));
            $target = $isExt ? ' target="_blank" rel="noopener"' : '';
            $navHtml .= '<a href="' . $this->e($fullHref) . '"' . ($isActive ? ' class="active"' : '') . $target . '>' . $this->e((string)($item['label'] ?? 'Link')) . '</a>';
        }
        $toggleBtn = $allowToggle ? '<button id="mcast-mode-toggle" type="button" class="mode-btn">☀️ Dia</button>' : '';

        $socialHtml = '';
        $socialLabels = ['instagram' => 'Instagram', 'whatsapp' => 'WhatsApp', 'youtube' => 'YouTube', 'facebook' => 'Facebook', 'x' => 'X', 'email' => 'E-mail'];
        foreach ($socialLabels as $k => $lbl) {
            $val = trim((string)($config['social'][$k] ?? ''));
            if ($val === '') {
                continue;
            }
            $url = ($k === 'email' && !str_starts_with($val, 'mailto:')) ? 'mailto:' . $val : $val;
            $socialHtml .= '<a class="btn-ghost" href="' . $this->e($url) . '" target="_blank" rel="noopener">' . $lbl . '</a>';
        }

        $jsCfg = json_encode([
            'stationId' => $stationId,
            'theme' => $theme,
            'colorMode' => $colorMode,
            'ctaLabel' => (string)($config['hero_cta_label'] ?? 'Ouvir Ao Vivo'),
            'stationAvatar' => (static function () use ($config, $logo, $relPrefix): string {
                $mode = (string)($config['chat_station_avatar_mode'] ?? 'logo');
                if ('custom' === $mode) {
                    $raw = trim((string)($config['chat_station_avatar'] ?? ''));
                    if ('' !== $raw) {
                        return preg_match('#^https?://#i', $raw) ? $raw : $relPrefix . ltrim($raw, '/');
                    }
                }
                return $logo;
            })(),
            'nowPlayingUrl' => ($apiBase !== '' ? $apiBase : '') . '/api/nowplaying/' . $stationId,
            'chatApiUrl' => ($apiBase !== '' ? $apiBase : '') . '/api/station/' . $stationId . '/chat',
            'contactApiUrl' => ($apiBase !== '' ? $apiBase : '') . '/api/station/' . $stationId . '/website/contact',
            'requestsApiUrl' => ($apiBase !== '' ? $apiBase : '') . '/api/station/' . $stationId . '/requests',
            'requestSubmitBase' => ($apiBase !== '' ? $apiBase : '') . '/api/station/' . $stationId . '/request',
            'feedbackApiBase' => ($apiBase !== '' ? $apiBase : '') . '/api/station/' . $stationId . '/feedback',
            'publicPlayerUrl' => ($apiBase !== '' ? $apiBase : '') . '/public/' . $stationId,
            'scheduleUrl' => ($apiBase !== '' ? $apiBase : '') . '/api/station/' . $stationId . '/schedule?rows=12',
            'extraListeners' => max(0, (int)($config['extra_listeners'] ?? 10)),
            'showNextSong' => (bool)($config['enable_public_next_song'] ?? false),
            'streamUrl' => '',
        ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        $logoHeaderH = max(20, min(96, (int)($config['logo_header_height'] ?? 38) ?: 38));
        $brandImg = $logo !== '' ? '<img src="' . $this->e($logo) . '" alt="' . $this->e($siteName) . '" style="height:' . $logoHeaderH . 'px;width:auto;">' : '📻';
        $mainClass = $activeNav === 'chat' ? 'container chat-wide' : 'container';

        $footerAlign = in_array((string)($config['footer_align'] ?? 'left'), ['left', 'center', 'right'], true) ? (string)$config['footer_align'] : 'left';
        $appsJson = (string)json_encode(
            [
                'android' => trim((string)($config['android_app_url'] ?? '')),
                'ios' => trim((string)($config['ios_app_url'] ?? '')),
                'name' => (string)$siteName,
            ],
            JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        );

        return <<<HTML
<!DOCTYPE html>
<html lang="{$this->e($this->stationLang)}" data-theme="{$this->e($theme)}" data-color-mode="{$this->e($colorMode === 'auto' ? 'dark' : $colorMode)}">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>{$this->e($title)}</title>
  <meta name="description" content="{$this->e($description)}">
  {$seoMetaHtml}
  {$favicon}
  <link rel="manifest" href="{$this->e($relPrefix)}manifest.webmanifest">
  <meta name="theme-color" content="#ff4d2e">
  <meta name="apple-mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
  <meta name="apple-mobile-web-app-title" content="{$this->e($siteName)}">
  <link rel="stylesheet" href="{$this->e($relPrefix)}assets/site.css?v={$this->assetVersion}">
  <script data-cfasync="false">if('serviceWorker' in navigator){navigator.serviceWorker.register('{$this->e($relPrefix)}sw.js').catch(function(){});}
  (function(){var dp=null;var cfgApps={$appsJson};var isStandalone=window.matchMedia('(display-mode: standalone)').matches||window.navigator.standalone===true;window.addEventListener('beforeinstallprompt',function(e){e.preventDefault();dp=e;var b=document.getElementById('mcast-install-btn');if(b)b.style.display='';});var openHelp=function(isIos,isAndroid){var old=document.getElementById('mcast-install-help');if(old)old.remove();var d=document.createElement('div');d.id='mcast-install-help';d.style.cssText='position:fixed;inset:0;z-index:9999;background:rgba(0,0,0,0.68);display:flex;align-items:center;justify-content:center;padding:1.25rem;';var msg='';if(isAndroid&&cfgApps.android){msg='<p style="margin:0 0 0.85rem;line-height:1.5;">Baixe o aplicativo oficial de <strong>'+cfgApps.name+'</strong> para Android:</p><a href="'+cfgApps.android+'" target="_blank" rel="noopener" style="display:block;text-align:center;width:100%;padding:0.75rem;margin-bottom:0.6rem;border-radius:12px;background:var(--accent,#ff4d2e);color:#fff;font-weight:800;text-decoration:none;">⬇️ Baixar App Android</a>';}else if(isIos&&cfgApps.ios){msg='<p style="margin:0 0 0.85rem;line-height:1.5;">Baixe o aplicativo oficial de <strong>'+cfgApps.name+'</strong> na App Store:</p><a href="'+cfgApps.ios+'" target="_blank" rel="noopener" style="display:block;text-align:center;width:100%;padding:0.75rem;margin-bottom:0.6rem;border-radius:12px;background:var(--accent,#ff4d2e);color:#fff;font-weight:800;text-decoration:none;">⬇️ Abrir na App Store</a>';}else if(isIos){msg='<p style="margin:0 0 0.75rem;line-height:1.5;">1. Toque no botão <strong>Compartilhar</strong> (quadrado com seta) na barra inferior do Safari.<br>2. Role e toque em <strong>Adicionar à Tela de Início</strong>.</p>';}else{msg='<p style="margin:0 0 0.75rem;line-height:1.5;">• <strong>Safari (Mac):</strong> menu Arquivo → Adicionar ao Dock<br>• <strong>Chrome / Edge:</strong> menu (⋮) → Salvar e compartilhar → Instalar app</p>';}var hasBtn=(isAndroid&&cfgApps.android)||(isIos&&cfgApps.ios);var closeStyle=hasBtn?'width:100%;padding:0.6rem;border-radius:12px;border:1px solid var(--border,rgba(255,255,255,0.2));background:transparent;color:var(--text,#fff);font-weight:700;cursor:pointer;':'width:100%;padding:0.65rem;border-radius:12px;border:none;background:var(--accent,#ff4d2e);color:#fff;font-weight:700;cursor:pointer;';d.innerHTML='<div style="background:var(--surface,#1c1f29);color:var(--text,#fff);border:1px solid var(--border,rgba(255,255,255,0.15));border-radius:18px;max-width:360px;width:100%;padding:1.25rem;box-shadow:0 18px 48px rgba(0,0,0,0.5);"><h3 style="margin:0 0 0.65rem;font-size:1.1rem;">📲 Instalar '+cfgApps.name+'</h3>'+msg+'<button type="button" style="'+closeStyle+'">'+(hasBtn?'Fechar':'Entendi')+'</button></div>';d.addEventListener('click',function(ev){if(ev.target===d||ev.target.tagName==='BUTTON')d.remove();});document.body.appendChild(d);};window.__mcastOpenInstall=function(){var ua=navigator.userAgent||'';var isIos=/iPhone|iPad|iPod/i.test(ua);var isAndroid=/Android/i.test(ua);if(isAndroid&&cfgApps.android){openHelp(false,true);}else if(isIos&&cfgApps.ios){openHelp(true,false);}else if(dp){dp.prompt();dp.userChoice.finally(function(){dp=null;});}else{openHelp(isIos,false);}};var initInstall=function(){if(isStandalone){['mcast-install-btn','mcast-install-btn-mobile'].forEach(function(id){var b=document.getElementById(id);if(b)b.style.display='none';});return;}var ua=navigator.userAgent||'';var isIos=/iPhone|iPad|iPod/i.test(ua);var isAndroid=/Android/i.test(ua);var isSafari=/Safari/i.test(ua)&&!/Chrome|CriOS|Edg/i.test(ua);if(isIos||isAndroid||isSafari){var b0=document.getElementById('mcast-install-btn');if(b0)b0.style.display='';}};if(document.readyState==='loading'){window.addEventListener('DOMContentLoaded',initInstall);}else{initInstall();}})();</script>
  {$headScripts}
</head>
<body>
  <header class="site-header">
    <div class="container header-inner">
      <a class="brand" href="{$this->e($relPrefix === '' ? './' : $relPrefix)}">{$brandImg}<span>{$this->e($siteName)}</span></a>
      <div class="header-actions-mobile">
        <button id="mcast-mode-toggle-mobile" type="button" class="nav-toggle mode-toggle-mobile" aria-label="{$tToggleTheme}">☀️</button>
        <button id="mcast-menu-btn" type="button" class="nav-toggle" aria-label="{$tOpenMenu}" aria-expanded="false">☰</button>
      </div>
      <nav id="mcast-nav" class="nav">{$navHtml}<button id="mcast-install-btn" type="button" class="mode-toggle" style="display:none" title="{$tInstallAppTitle}" onclick="window.__mcastOpenInstall && window.__mcastOpenInstall()">{$tInstallApp}</button>{$toggleBtn}</nav>
    </div>
  </header>
  <main class="{$mainClass}">{$bodyHtml}</main>
  <footer class="site-footer">
    <div class="container footer-inner footer-align-{$footerAlign}">
      <div>{$this->e((string)($config['footer_text'] ?? ''))} &middot; <a href="{$this->e($relPrefix)}privacidade/" style="color:inherit;text-decoration:underline;opacity:0.8;">{$tPrivacy}</a></div>
      <div class="social-links">{$socialHtml}</div>
    </div>
  </footer>
  <div id="mcast-req-backdrop" class="req-backdrop">
    <div class="req-modal">
      <div class="req-modal-head"><span>{$tReqTitle}</span><button id="mcast-req-close" type="button" class="mode-btn">✕</button></div>
      <div class="req-modal-body">
        <input id="mcast-req-search" class="chat-input" type="search" placeholder="{$tReqSearchPh}">
        <button id="mcast-req-surprise" type="button" class="req-surprise-btn">{$tReqSurprise}</button>
        <div id="mcast-req-surprise-box" style="display:none;padding:0.8rem;border-radius:12px;border:1px solid color-mix(in srgb, var(--accent) 45%, var(--border));background:color-mix(in srgb, var(--accent) 10%, var(--bg-2));"></div>
        <div class="req-subhead"><span>{$tReqSuggestions}</span><button id="mcast-req-refresh" type="button" class="req-refresh-link">{$tReqRefresh}</button></div>
        <div id="mcast-req-status" class="contact-status"></div>
        <div id="mcast-req-list" class="req-list"></div>
      </div>
    </div>
  </div>
  <div id="mcast-auth-backdrop" class="req-backdrop">
    <div class="req-modal mcast-auth-modal" style="max-width:420px;">
      <div class="req-modal-head"><span>{$tChatAccount}</span><button id="mcast-auth-close" type="button" class="mode-btn">✕</button></div>
      <div class="req-modal-body">
        <div id="mcast-auth-tabs" class="mcast-auth-tabs">
          <button id="mcast-auth-tab-login" type="button" class="mcast-auth-tab is-active">{$tLogin}</button>
          <button id="mcast-auth-tab-reg" type="button" class="mcast-auth-tab">{$tRegister}</button>
        </div>
        <div id="mcast-auth-status" class="contact-status"></div>
        <form id="mcast-auth-form" class="mcast-auth-form">
          <input id="mcast-auth-nick" class="chat-input" type="text" placeholder="{$tChatNickPh}" autocomplete="nickname" style="display:none;">
          <input id="mcast-auth-email" class="chat-input" type="email" placeholder="{$tEmailPh}" autocomplete="email" required>
          <input id="mcast-auth-pass" class="chat-input" type="password" placeholder="{$tPassPh}" autocomplete="current-password" required>
          <button id="mcast-auth-submit" type="submit" class="btn-primary mcast-auth-submit">{$tLogin}</button>
          <button id="mcast-auth-forgot" type="button" class="mcast-auth-link">{$tForgotPass}</button>
        </form>
        <div id="mcast-auth-forgot-panel" class="mcast-auth-panel" style="display:none;">
          <p class="mcast-auth-hint">{$tForgotHint}</p>
          <input id="mcast-auth-forgot-email" class="chat-input" type="email" placeholder="{$tEmailPh}" autocomplete="email">
          <button id="mcast-auth-forgot-submit" type="button" class="btn-primary mcast-auth-submit">{$tSendReset}</button>
          <button id="mcast-auth-forgot-back" type="button" class="mcast-auth-link">{$tBackLogin}</button>
        </div>
        <div id="mcast-auth-reset-panel" class="mcast-auth-panel" style="display:none;">
          <p class="mcast-auth-hint">{$tResetHint}</p>
          <input id="mcast-auth-reset-pass" class="chat-input" type="password" placeholder="{$tNewPassPh}" autocomplete="new-password">
          <input id="mcast-auth-reset-confirm" class="chat-input" type="password" placeholder="{$tConfirmPassPh}" autocomplete="new-password">
          <button id="mcast-auth-reset-submit" type="button" class="btn-primary mcast-auth-submit">{$tSaveNewPass}</button>
          <button id="mcast-auth-reset-back" type="button" class="mcast-auth-link">{$tBackLogin}</button>
        </div>
      </div>
    </div>
  </div>
  <div id="mcast-eq-backdrop" class="req-backdrop">
    <div id="mcast-eq-modal-box" class="radio-eq-panel eq-theme-a">
      <div id="mcast-eq-drag" class="radio-eq-header">
        <div class="radio-eq-grip" aria-hidden="true"><span></span><span></span><span></span><span></span><span></span><span></span></div>
        <strong class="radio-eq-title">{$tEqTitle}</strong>
        <span class="radio-eq-drag-note">{$tEqDrag}</span>
        <button id="mcast-eq-close" type="button" class="radio-eq-close" aria-label="{$tEqClose}" title="{$tEqClose}">&times;</button>
      </div>
      <div class="radio-eq-toolbar">
        <div class="radio-eq-presets">
          <button type="button" class="radio-eq-chip" data-eq-preset="flat">Flat</button>
          <button type="button" class="radio-eq-chip" data-eq-preset="bass">{$tEqBass}</button>
          <button type="button" class="radio-eq-chip" data-eq-preset="vocal">{$tEqVocal}</button>
          <button type="button" class="radio-eq-chip" data-eq-preset="rock">Rock</button>
          <button type="button" class="radio-eq-chip" data-eq-preset="dance">Dance</button>
          <button type="button" class="radio-eq-chip" data-eq-preset="podcast">Podcast</button>
          <button type="button" class="radio-eq-chip" data-eq-preset="vshape">{$tEqVshape}</button>
          <button type="button" class="radio-eq-chip" data-eq-preset="custom" id="mcast-eq-custom-chip">{$tEqCustom}</button>
        </div>
        <div class="radio-eq-actions">
          <button id="mcast-eq-save" type="button" class="radio-eq-btn radio-eq-save">{$tEqSave}</button>
          <button id="mcast-eq-reset" type="button" class="radio-eq-btn">Reset</button>
        </div>
      </div>
      <div class="radio-eq-bands">
        <div class="radio-eq-band" style="padding-right:8px;margin-right:4px;border-right:1px solid rgba(148,163,184,0.28);"><span id="mcast-eq-db-pre" class="radio-eq-value">-4</span><div class="radio-eq-fader" data-eq-preamp="1"><div class="radio-eq-rail"><div id="mcast-eq-fill-pre" class="radio-eq-fill" style="height:33%"></div><div id="mcast-eq-cap-pre" class="radio-eq-cap" style="top:67%"></div></div><input id="mcast-eq-pre" class="radio-eq-native" type="range" min="-12" max="12" step="1" value="-4" aria-label="Pre-Amp"></div><span class="radio-eq-label" style="font-weight:800;">PRE</span></div>
        <div class="radio-eq-band"><span id="mcast-eq-db-0" class="radio-eq-value">0</span><div class="radio-eq-fader" data-eq-band="0"><div class="radio-eq-rail"><div id="mcast-eq-fill-0" class="radio-eq-fill" style="height:50%"></div><div id="mcast-eq-cap-0" class="radio-eq-cap" style="top:50%"></div></div><input id="mcast-eq-b-0" class="radio-eq-native" type="range" min="-12" max="12" step="1" value="0" aria-label="31 Hz"></div><span class="radio-eq-label">31</span></div>
        <div class="radio-eq-band"><span id="mcast-eq-db-1" class="radio-eq-value">0</span><div class="radio-eq-fader" data-eq-band="1"><div class="radio-eq-rail"><div id="mcast-eq-fill-1" class="radio-eq-fill" style="height:50%"></div><div id="mcast-eq-cap-1" class="radio-eq-cap" style="top:50%"></div></div><input id="mcast-eq-b-1" class="radio-eq-native" type="range" min="-12" max="12" step="1" value="0" aria-label="62 Hz"></div><span class="radio-eq-label">62</span></div>
        <div class="radio-eq-band"><span id="mcast-eq-db-2" class="radio-eq-value">0</span><div class="radio-eq-fader" data-eq-band="2"><div class="radio-eq-rail"><div id="mcast-eq-fill-2" class="radio-eq-fill" style="height:50%"></div><div id="mcast-eq-cap-2" class="radio-eq-cap" style="top:50%"></div></div><input id="mcast-eq-b-2" class="radio-eq-native" type="range" min="-12" max="12" step="1" value="0" aria-label="125 Hz"></div><span class="radio-eq-label">125</span></div>
        <div class="radio-eq-band"><span id="mcast-eq-db-3" class="radio-eq-value">0</span><div class="radio-eq-fader" data-eq-band="3"><div class="radio-eq-rail"><div id="mcast-eq-fill-3" class="radio-eq-fill" style="height:50%"></div><div id="mcast-eq-cap-3" class="radio-eq-cap" style="top:50%"></div></div><input id="mcast-eq-b-3" class="radio-eq-native" type="range" min="-12" max="12" step="1" value="0" aria-label="250 Hz"></div><span class="radio-eq-label">250</span></div>
        <div class="radio-eq-band"><span id="mcast-eq-db-4" class="radio-eq-value">0</span><div class="radio-eq-fader" data-eq-band="4"><div class="radio-eq-rail"><div id="mcast-eq-fill-4" class="radio-eq-fill" style="height:50%"></div><div id="mcast-eq-cap-4" class="radio-eq-cap" style="top:50%"></div></div><input id="mcast-eq-b-4" class="radio-eq-native" type="range" min="-12" max="12" step="1" value="0" aria-label="500 Hz"></div><span class="radio-eq-label">500</span></div>
        <div class="radio-eq-band"><span id="mcast-eq-db-5" class="radio-eq-value">0</span><div class="radio-eq-fader" data-eq-band="5"><div class="radio-eq-rail"><div id="mcast-eq-fill-5" class="radio-eq-fill" style="height:50%"></div><div id="mcast-eq-cap-5" class="radio-eq-cap" style="top:50%"></div></div><input id="mcast-eq-b-5" class="radio-eq-native" type="range" min="-12" max="12" step="1" value="0" aria-label="1000 Hz"></div><span class="radio-eq-label">1k</span></div>
        <div class="radio-eq-band"><span id="mcast-eq-db-6" class="radio-eq-value">0</span><div class="radio-eq-fader" data-eq-band="6"><div class="radio-eq-rail"><div id="mcast-eq-fill-6" class="radio-eq-fill" style="height:50%"></div><div id="mcast-eq-cap-6" class="radio-eq-cap" style="top:50%"></div></div><input id="mcast-eq-b-6" class="radio-eq-native" type="range" min="-12" max="12" step="1" value="0" aria-label="2000 Hz"></div><span class="radio-eq-label">2k</span></div>
        <div class="radio-eq-band"><span id="mcast-eq-db-7" class="radio-eq-value">0</span><div class="radio-eq-fader" data-eq-band="7"><div class="radio-eq-rail"><div id="mcast-eq-fill-7" class="radio-eq-fill" style="height:50%"></div><div id="mcast-eq-cap-7" class="radio-eq-cap" style="top:50%"></div></div><input id="mcast-eq-b-7" class="radio-eq-native" type="range" min="-12" max="12" step="1" value="0" aria-label="4000 Hz"></div><span class="radio-eq-label">4k</span></div>
        <div class="radio-eq-band"><span id="mcast-eq-db-8" class="radio-eq-value">0</span><div class="radio-eq-fader" data-eq-band="8"><div class="radio-eq-rail"><div id="mcast-eq-fill-8" class="radio-eq-fill" style="height:50%"></div><div id="mcast-eq-cap-8" class="radio-eq-cap" style="top:50%"></div></div><input id="mcast-eq-b-8" class="radio-eq-native" type="range" min="-12" max="12" step="1" value="0" aria-label="8000 Hz"></div><span class="radio-eq-label">8k</span></div>
        <div class="radio-eq-band"><span id="mcast-eq-db-9" class="radio-eq-value">0</span><div class="radio-eq-fader" data-eq-band="9"><div class="radio-eq-rail"><div id="mcast-eq-fill-9" class="radio-eq-fill" style="height:50%"></div><div id="mcast-eq-cap-9" class="radio-eq-cap" style="top:50%"></div></div><input id="mcast-eq-b-9" class="radio-eq-native" type="range" min="-12" max="12" step="1" value="0" aria-label="16000 Hz"></div><span class="radio-eq-label">16k</span></div>
      </div>
      <div class="radio-eq-footer">
        <label class="radio-eq-active"><input id="mcast-eq-enabled" type="checkbox" checked><span>Ativo &middot; 10 bandas</span></label>
        <div class="radio-eq-theme-group" role="group" aria-label="Tema do equalizador">
          <button type="button" class="radio-eq-theme-btn is-active" data-eq-theme-btn="a">Console</button>
          <button type="button" class="radio-eq-theme-btn" data-eq-theme-btn="b">Neon</button>
          <button type="button" class="radio-eq-theme-btn" data-eq-theme-btn="c">Rack</button>
        </div>
      </div>
    </div>
  </div>
  <div id="mcast-profile-backdrop" class="req-backdrop">
    <div class="req-modal" style="max-width:480px;">
      <div class="req-modal-head"><span>🎨 Configurações do Perfil</span><button id="mcast-profile-close" type="button" class="mode-btn" style="margin:0;">✕</button></div>
      <div class="req-modal-body">
        <div id="mcast-profile-status" class="contact-status"></div>
        <div style="display:flex;align-items:center;gap:0.85rem;">
          <img id="mcast-profile-avatar-img" src="" alt="" style="width:56px;height:56px;border-radius:50%;object-fit:cover;border:2px solid var(--border);display:none;">
          <label class="btn-ghost" style="cursor:pointer;font-size:0.84rem;">📷 Trocar Foto<input id="mcast-profile-avatar-file" type="file" accept="image/*" style="display:none;"></label>
        </div>
        <div class="contact-field" style="margin-bottom:0;"><label for="mcast-profile-nick">Apelido no chat</label><input id="mcast-profile-nick" class="chat-input" type="text" maxlength="40"></div>
        <div class="contact-field" style="margin-bottom:0;"><label>Cor do nome</label><div id="mcast-profile-colors" style="display:flex;flex-wrap:wrap;gap:0.4rem;"></div></div>
        <div class="contact-field" style="margin-bottom:0;"><label>Emoji do perfil</label><div id="mcast-profile-emojis" style="display:flex;flex-wrap:wrap;gap:0.35rem;"></div></div>
        <button id="mcast-profile-save" type="button" class="btn-primary" style="justify-content:center;">Salvar Perfil</button>
        <hr style="border:0;border-top:1px solid var(--border);margin:0.25rem 0;">
        <div style="font-weight:700;font-size:0.88rem;">📧 Alterar E-mail</div>
        <div style="display:flex;gap:0.5rem;">
          <input id="mcast-email-new" class="chat-input" type="email" placeholder="Novo e-mail">
          <input id="mcast-email-pass" class="chat-input" type="password" placeholder="Senha atual">
        </div>
        <button id="mcast-email-save" type="button" class="btn-ghost" style="justify-content:center;">📧 Atualizar E-mail</button>
        <hr style="border:0;border-top:1px solid var(--border);margin:0.25rem 0;">
        <div style="font-weight:700;font-size:0.88rem;">🔒 Alterar Senha</div>
        <div class="contact-field" style="margin-bottom:0;"><input id="mcast-pass-cur" class="chat-input" type="password" placeholder="Senha atual"></div>
        <div style="display:flex;gap:0.5rem;">
          <input id="mcast-pass-new" class="chat-input" type="password" placeholder="Nova senha">
          <input id="mcast-pass-cfm" class="chat-input" type="password" placeholder="Confirmar senha">
        </div>
        <button id="mcast-pass-save" type="button" class="btn-ghost" style="justify-content:center;">🔒 Atualizar Senha</button>
      </div>
    </div>
  </div>
  <div id="mcast-mobile-backdrop" class="req-backdrop">
    <div class="req-modal" style="max-width:360px;text-align:center;">
      <div class="req-modal-head"><span>📱 Abrir no Celular</span><button id="mcast-mobile-close" type="button" class="mode-btn">✕</button></div>
      <div class="req-modal-body" style="align-items:center;">
        <p style="margin:0;font-size:0.88rem;color:var(--muted)">Aponte a câmera do celular para o QR Code ou abra direto:</p>
        <img id="mcast-mobile-qr" src="" alt="QR Code Player Móvel" style="width:220px;height:220px;border-radius:12px;background:#fff;padding:8px;">
        <a id="mcast-mobile-link" href="#" target="_blank" rel="noopener" class="btn-primary">Abrir Player Móvel ↗</a>
      </div>
    </div>
  </div>
  <script>window.MCAST_SITE_CONFIG = {$jsCfg};</script>
  <script src="{$this->e($relPrefix)}assets/site.js?v={$this->assetVersion}" defer></script>
</body>
</html>
HTML;
    }

    /**
     * @param array<string, mixed> $config
     * @param list<array<string, mixed>> $posts
     * @param list<array<string, mixed>> $pages
     */
    private function renderHomeBody(array $config, array $posts, array $pages, int $stationId, string $apiBase): string
    {
        $lang = (string)($config['_station_lang'] ?? $this->stationLang);
        $tr = fn (string $k): string => $this->t($lang, $k);
        $tToggleTheme = $this->e($tr('toggle_theme'));
        $tOpenMenu = $this->e($tr('open_menu'));
        $tInstallApp = $this->e($tr('install_app'));
        $tInstallAppTitle = $this->e($tr('install_app_title'));
        $tPrivacy = $this->e($tr('privacy'));
        $tReqTitle = $this->e($tr('req_title'));
        $tReqSearchPh = $this->e($tr('req_search_ph'));
        $tReqSurprise = $this->e($tr('req_surprise'));
        $tReqSuggestions = $this->e($tr('req_suggestions'));
        $tReqRefresh = $this->e($tr('req_refresh'));
        $tChatAccount = $this->e($tr('chat_account'));
        $tLogin = $this->e($tr('login'));
        $tRegister = $this->e($tr('register'));
        $tChatNickPh = $this->e($tr('chat_nick_ph'));
        $tEmailPh = $this->e($tr('email_ph'));
        $tPassPh = $this->e($tr('pass_ph'));
        $tForgotPass = $this->e($tr('forgot_pass'));
        $tForgotHint = $this->e($tr('forgot_hint'));
        $tSendReset = $this->e($tr('send_reset'));
        $tBackLogin = $this->e($tr('back_login'));
        $tResetHint = $this->e($tr('reset_hint'));
        $tNewPassPh = $this->e($tr('new_pass_ph'));
        $tConfirmPassPh = $this->e($tr('confirm_pass_ph'));
        $tSaveNewPass = $this->e($tr('save_new_pass'));
        $tEqTitle = $this->e($tr('eq_title'));
        $tEqDrag = $this->e($tr('eq_drag'));
        $tEqClose = $this->e($tr('eq_close'));
        $tEqBass = $this->e($tr('eq_bass'));
        $tEqVocal = $this->e($tr('eq_vocal'));
        $tEqVshape = $tr('eq_vshape');
        $tEqCustom = $this->e($tr('eq_custom'));
        $tEqSave = $this->e($tr('eq_save'));
        $theme = (string)($config['theme'] ?? 'studio');
        $isStructural = in_array($theme, ['split', 'cinema', 'bento', 'portal', 'playerfirst', 'broadcast'], true);
        $out = $isStructural ? $this->renderStructuralHome($theme, $config, $posts) : '';
        $blocks = (array)($config['home_blocks'] ?? []);
        if ($blocks === []) {
            $blocks = [
                ['id' => 'hero', 'enabled' => true],
                ['id' => 'blog', 'enabled' => true],
                ['id' => 'team', 'enabled' => true],
            ];
        }

        foreach ($blocks as $block) {
            if (!is_array($block) || !($block['enabled'] ?? true)) {
                continue;
            }
            $id = (string)($block['id'] ?? '');
            if ($isStructural && in_array($id, ['hero', 'blog'], true)) {
                continue;
            }
            if ($id === 'hero') {
                $cta = $this->e((string)($config['hero_cta_label'] ?? 'Ouvir Ao Vivo'));
                $rawHeroLogo = trim((string)($config['logo_dark'] ?? '')) ?: trim((string)($config['logo_light'] ?? ''));
                $heroLogoSrc = $rawHeroLogo !== '' ? (preg_match('#^https?://#i', $rawHeroLogo) ? $rawHeroLogo : ltrim($rawHeroLogo, '/')) : '';
                $logoHeroH = max(32, min(180, (int)($config['logo_hero_height'] ?? 64) ?: 64));
                $heroLogoHtml = $heroLogoSrc !== ''
                    ? '<img class="hero-logo" src="' . $this->e($heroLogoSrc) . '" alt="' . $this->e((string)$config['site_name']) . '" style="height:' . $logoHeroH . 'px;width:auto;max-width:none;object-fit:contain;border-radius:12px;flex-shrink:0;">'
                    : '';
                $out .= '<section class="hero"><div class="hero-grid">'
                    . '<div style="display:flex;align-items:center;gap:1rem;">' . $heroLogoHtml
                    . '<div><h1>' . $this->e((string)($config['hero_title'] ?: $config['site_name'])) . '</h1>'
                    . '<p style="margin-bottom:0;">' . $this->e((string)($config['hero_subtitle'] ?: $config['slogan'])) . '</p></div></div>'
                    . '<div class="player-card"><div class="np-row" style="justify-content:space-between;"><div style="display:flex;align-items:center;gap:0.85rem;min-width:0;flex:1;"><img id="mcast-np-art" class="np-art" src="" alt="Capa">'
                    . '<div style="min-width:0;"><div id="mcast-np-listeners" class="np-badge">● AO VIVO</div>'
                    . '<div id="mcast-np-title" class="np-title" style="white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">Carregando...</div>'
                    . '<div id="mcast-np-artist" class="np-artist" style="white-space:nowrap;overflow:hidden;text-overflow:ellipsis;"></div></div></div>'
                    . '<a class="btn-primary" href="chat/" style="flex-shrink:0;white-space:nowrap;">▶ ' . $cta . '</a></div>'
                    . '<audio id="mcast-live-audio" crossorigin="anonymous" preload="none" playsinline></audio></div>'
                    . '</div></section>';
            } elseif ($id === 'blog' && $posts !== []) {
                $cards = '';
                foreach (array_slice($posts, 0, 3) as $post) {
                    $href = 'blog/' . $this->e((string)$post['slug']) . '/';
                    $img = !empty($post['cover_image'])
                        ? '<a href="' . $href . '" style="display:block;"><img class="site-card-img" src="' . $this->e($this->resolveMediaSrc((string)$post['cover_image'], '')) . '" alt=""></a>'
                        : '<a href="' . $href . '" class="site-card-placeholder" style="display:flex;text-decoration:none;">📻</a>';
                    $cats = implode(', ', (array)($post['categories'] ?? []));
                    $date = $this->formatPostDate((string)($post['published_at'] ?? ''));
                    $cards .= '<article class="site-card">' . $img . '<div class="site-card-body">'
                        . '<div class="site-card-meta">' . ($cats !== '' ? '<span class="pill">' . $this->e($cats) . '</span>' : '') . '<span>' . $this->e($date) . '</span></div>'
                        . '<h3 style="margin:0.2rem 0"><a href="' . $href . '">' . $this->e((string)$post['title']) . '</a></h3>'
                        . '<p style="margin:0;color:var(--muted);font-size:0.9rem">' . $this->e(mb_substr(strip_tags((string)($post['excerpt'] ?? '')), 0, 140)) . '</p>'
                        . '</div></article>';
                }
                $out .= '<section class="section"><div class="section-head"><h2>' . $this->t($this->stationLang, 'latest_blog') . '</h2><a href="blog/">' . $this->t($this->stationLang, 'see_all_posts') . ' →</a></div><div class="grid-3">' . $cards . '</div></section>';
            } elseif ($id === 'team') {
                $team = is_array($config['team'] ?? null) ? $config['team'] : [];
                $members = is_array($team['members'] ?? null) ? $team['members'] : [];
                if (!empty($team['enabled']) && $members !== []) {
                    $memberCards = '';
                    foreach ($members as $m) {
                        if (!is_array($m) || ($m['enabled'] ?? true) === false) {
                            continue;
                        }
                        $photo = trim((string)($m['photo'] ?? ''));
                        $imgSrc = $photo !== '' ? (str_starts_with($photo, 'http') ? $photo : ltrim($photo, '/')) : '';
                        $avatarHtml = $imgSrc !== ''
                            ? '<img class="team-avatar" src="' . $this->e($imgSrc) . '" alt="' . $this->e((string)($m['name'] ?? '')) . '">'
                            : '<div class="team-avatar" style="display:grid;place-items:center;font-size:2rem;">🎙️</div>';
                        $memberCards .= '<div class="team-card">' . $avatarHtml
                            . '<h3 class="team-name">' . $this->e((string)($m['name'] ?? '')) . '</h3>'
                            . '<div class="team-role">' . $this->e((string)($m['role'] ?? '')) . '</div>'
                            . '<p class="team-bio">' . $this->e((string)($m['bio'] ?? '')) . '</p>'
                            . '</div>';
                    }
                    $out .= '<section class="team-section">'
                        . (!empty($team['eyebrow']) ? '<div class="team-eyebrow">' . $this->e((string)$team['eyebrow']) . '</div>' : '')
                        . '<h2>' . $this->e((string)($team['title'] ?? 'Nossa Equipe')) . '</h2>'
                        . (!empty($team['subtitle']) ? '<p class="team-subtitle">' . $this->e((string)$team['subtitle']) . '</p>' : '')
                        . '<div class="team-grid">' . $memberCards . '</div></section>';
                }
            }
        }
        return $out;
    }

    /**
     * Dedicated structural HTML templates for the 6 distinct layout architectures.
     *
     * @param array<string, mixed> $config
     * @param list<array<string, mixed>> $posts
     */
    private function renderStructuralHome(string $theme, array $config, array $posts): string
    {
        $cta = $this->e((string)($config['hero_cta_label'] ?? 'Ouvir Ao Vivo'));
        $siteTitle = $this->e((string)($config['hero_title'] ?: $config['site_name']));
        $siteSub = $this->e((string)($config['hero_subtitle'] ?: $config['slogan']));
        $topPosts = array_slice($posts, 0, 4);

        $postImg = function (array $p): string {
            $href = 'blog/' . $this->e((string)$p['slug']) . '/';
            return !empty($p['cover_image'])
                ? '<a href="' . $href . '" style="display:block;flex-shrink:0;"><img class="site-card-img" src="' . $this->e($this->resolveMediaSrc((string)$p['cover_image'], '')) . '" alt=""></a>'
                : '<a href="' . $href . '" class="site-card-placeholder" style="display:flex;text-decoration:none;flex-shrink:0;">📻</a>';
        };
        $postCard = function (array $p, string $extraClass = '') use ($postImg): string {
            $href = 'blog/' . $this->e((string)$p['slug']) . '/';
            $cats = implode(', ', (array)($p['categories'] ?? []));
            $date = $this->formatPostDate((string)($p['published_at'] ?? ''));
            return '<article class="site-card ' . $extraClass . '">' . $postImg($p) . '<div class="site-card-body">'
                . '<div class="site-card-meta">' . ($cats !== '' ? '<span class="pill">' . $this->e($cats) . '</span>' : '') . '<span>' . $this->e($date) . '</span></div>'
                . '<h3 style="margin:0.2rem 0"><a href="' . $href . '">' . $this->e((string)$p['title']) . '</a></h3>'
                . '<p style="margin:0;color:var(--muted);font-size:0.88rem">' . $this->e(mb_substr(strip_tags((string)($p['excerpt'] ?? '')), 0, 120)) . '</p>'
                . '</div></article>';
        };

        $audioTag = '<audio id="mcast-live-audio" crossorigin="anonymous" preload="none" playsinline></audio>';

        if ($theme === 'split') {
            $feed = '';
            foreach (array_slice($topPosts, 0, 4) as $p) {
                $feed .= $postCard($p);
            }
            return '<div class="tpl-split">'
                . '<aside class="tpl-split-rail">'
                . '<div class="np-badge" id="mcast-np-listeners">● AO VIVO</div>'
                . '<img id="mcast-np-art" class="tpl-split-art" src="" alt="Capa">'
                . '<div id="mcast-np-title" class="np-title" style="font-size:1.15rem;text-align:center;">Carregando...</div>'
                . '<div id="mcast-np-artist" class="np-artist" style="text-align:center;"></div>'
                . '<a class="btn-primary" href="chat/" style="width:100%;justify-content:center;">▶ ' . $cta . '</a>'
                . '<div class="tpl-split-links"><a href="programacao/">📅 Programação</a><a href="chat/">💬 Bate-Papo</a><a href="blog/">✍️ Blog</a></div>'
                . $audioTag . '</aside>'
                . '<div class="tpl-split-main"><div class="section-head" style="margin-top:0;"><h1>' . $siteTitle . '</h1><a href="blog/">Ver todos →</a></div>'
                . '<div class="tpl-split-grid">' . $feed . '</div></div></div>';
        }

        if ($theme === 'bento') {
            $b1 = isset($topPosts[0]) ? $postCard($topPosts[0], 'bento-post-1') : '';
            $b2 = isset($topPosts[1]) ? $postCard($topPosts[1], 'bento-post-2') : '';
            $b3 = isset($topPosts[2]) ? $postCard($topPosts[2], 'bento-post-3') : '';
            return '<div class="tpl-bento">'
                . '<div class="bento-tile bento-player">'
                . '<div id="mcast-np-listeners" class="np-badge">● AO VIVO</div>'
                . '<div style="display:flex;align-items:center;gap:1.1rem;margin:0.85rem 0;">'
                . '<img id="mcast-np-art" class="np-art" style="width:108px;height:108px;border-radius:16px;" src="" alt="Capa">'
                . '<div style="min-width:0;"><div style="font-size:0.82rem;color:var(--muted);">' . $siteTitle . '</div>'
                . '<div id="mcast-np-title" class="np-title" style="font-size:1.3rem;">Carregando...</div>'
                . '<div id="mcast-np-artist" class="np-artist"></div></div></div>'
                . '<div style="display:flex;gap:0.65rem;flex-wrap:wrap;"><a class="btn-primary" href="chat/">▶ ' . $cta . '</a><a class="btn-ghost" href="programacao/">📅 Grade</a></div>'
                . $audioTag . '</div>'
                . '<div class="bento-tile bento-cta"><span class="pill">COMUNIDADE</span><h2 style="margin:0.5rem 0 0.35rem;">Bate-Papo &amp; Pedidos</h2><p style="margin:0 0 1rem;color:var(--muted);font-size:0.9rem;">Peça sua música e converse ao vivo com os locutores.</p><a class="btn-primary" href="chat/">💬 Entrar no Chat</a></div>'
                . $b1 . $b2 . $b3
                . '</div>';
        }

        if ($theme === 'portal') {
            $headlines = '';
            foreach (array_slice($topPosts, 1, 3) as $p) {
                $href = 'blog/' . $this->e((string)$p['slug']) . '/';
                $headlines .= '<div class="portal-hl"><span class="pill">' . $this->e(implode(', ', (array)($p['categories'] ?? ['Blog']))) . '</span><h4><a href="' . $href . '">' . $this->e((string)$p['title']) . '</a></h4></div>';
            }
            $mainPost = isset($topPosts[0]) ? $postCard($topPosts[0], 'portal-main-card') : '';
            return '<div class="tpl-portal">'
                . '<div class="portal-col-left"><h3 class="portal-col-title">Manchetes</h3>' . $headlines . '</div>'
                . '<div class="portal-col-center">' . $mainPost . '</div>'
                . '<aside class="portal-col-right"><h3 class="portal-col-title">Rádio Ao Vivo</h3>'
                . '<div class="player-card" style="padding:1rem;"><img id="mcast-np-art" class="np-art" style="width:100%;height:160px;object-fit:cover;border-radius:6px;margin-bottom:0.75rem;" src="" alt="Capa">'
                . '<div id="mcast-np-listeners" class="np-badge">● AO VIVO</div>'
                . '<div id="mcast-np-title" class="np-title" style="margin-top:0.35rem;">Carregando...</div>'
                . '<div id="mcast-np-artist" class="np-artist" style="margin-bottom:0.75rem;"></div>'
                . '<a class="btn-primary" href="chat/" style="width:100%;justify-content:center;">▶ ' . $cta . '</a>' . $audioTag . '</div></aside>'
                . '</div>';
        }

        if ($theme === 'playerfirst') {
            $rows = '';
            foreach (array_slice($topPosts, 0, 3) as $p) {
                $rows .= $postCard($p, 'pf-row-card');
            }
            return '<section class="tpl-pf-hero">'
                . '<div id="mcast-np-listeners" class="np-badge">● AO VIVO</div>'
                . '<img id="mcast-np-art" class="tpl-pf-art" src="" alt="Capa">'
                . '<h1 id="mcast-np-title" style="margin:0.75rem 0 0.25rem;font-size:1.75rem;">Carregando...</h1>'
                . '<div id="mcast-np-artist" style="color:var(--muted);margin-bottom:1.1rem;">' . $siteTitle . '</div>'
                . '<div style="display:flex;gap:0.75rem;justify-content:center;flex-wrap:wrap;"><a class="btn-primary" href="chat/">▶ ' . $cta . '</a><a class="btn-ghost" href="chat/">🎵 Pedir Música</a></div>'
                . $audioTag . '</section>'
                . '<section class="tpl-pf-list"><div class="section-head"><h2>Últimas do Blog</h2><a href="blog/">Ver todos →</a></div>' . $rows . '</section>';
        }

        if ($theme === 'broadcast') {
            $rows = '';
            foreach (array_slice($topPosts, 0, 3) as $p) {
                $rows .= $postCard($p, 'bc-row-card');
            }
            return '<section class="tpl-bc-hero">'
                . '<div class="tpl-bc-deck">'
                . '<div class="tpl-bc-vinyl"><img id="mcast-np-art" class="tpl-bc-art" src="" alt="Capa"><span class="tpl-bc-disc"></span></div>'
                . '<div style="min-width:0;flex:1;"><div id="mcast-np-listeners" class="np-badge">● NO AR AGORA</div>'
                . '<h1 id="mcast-np-title" style="margin:0.4rem 0 0.2rem;font-size:1.6rem;">Carregando...</h1>'
                . '<div id="mcast-np-artist" style="color:var(--muted);margin-bottom:1rem;">' . $siteTitle . '</div>'
                . '<div style="display:flex;gap:0.6rem;flex-wrap:wrap;"><a class="btn-primary" href="chat/">▶ ' . $cta . '</a><a class="btn-ghost" href="chat/">🎵 Pedir Música</a></div></div>'
                . $audioTag . '</div>'
                . '<aside class="tpl-bc-side"><h3 style="margin:0 0 0.65rem;font-size:0.95rem;">Estúdio &amp; Interação</h3>'
                . '<p style="margin:0 0 0.85rem;color:var(--muted);font-size:0.86rem;">' . $siteSub . '</p>'
                . '<a class="btn-primary" href="chat/" style="width:100%;justify-content:center;">💬 Abrir Bate-Papo</a>'
                . '<a class="btn-ghost" href="programacao/" style="width:100%;justify-content:center;margin-top:0.5rem;">📅 Ver Programação</a></aside>'
                . '</section>'
                . '<section class="section"><div class="section-head"><h2>Últimas do Blog</h2><a href="blog/">Ver todos →</a></div><div class="tpl-bc-list">' . $rows . '</div></section>';
        }

        // cinema (Full-Bleed Cinema + Dock)
        $c1 = isset($topPosts[0]) ? $postCard($topPosts[0], 'cinema-big') : '';
        $c2 = isset($topPosts[1]) ? $postCard($topPosts[1]) : '';
        $c3 = isset($topPosts[2]) ? $postCard($topPosts[2]) : '';
        return '<section class="tpl-cinema-hero">'
            . '<span class="pill" style="background:var(--accent);color:#fff;">● TRANSMISSÃO AO VIVO</span>'
            . '<h1>' . $siteTitle . '</h1><p>' . $siteSub . '</p>'
            . '<div class="tpl-cinema-dock"><img id="mcast-np-art" class="np-art" style="width:52px;height:52px;border-radius:10px;" src="" alt="Capa">'
            . '<div style="min-width:0;flex:1;text-align:left;"><div id="mcast-np-listeners" class="np-badge" style="font-size:0.68rem;">● AO VIVO</div><div id="mcast-np-title" class="np-title">Carregando...</div><div id="mcast-np-artist" class="np-artist"></div></div>'
            . '<a class="btn-primary" href="chat/">▶ ' . $cta . '</a>' . $audioTag . '</div></section>'
            . '<section class="section"><div class="section-head"><h2>' . $this->t($this->stationLang, 'blog_highlights') . '</h2><a href="blog/">' . $this->t($this->stationLang, 'see_all') . ' →</a></div><div class="tpl-cinema-grid">' . $c1 . $c2 . $c3 . '</div></section>';
    }

    /** @param array<string, mixed> $progPage */
    private function renderProgramsPage(Station $station, array $progPage = []): string
    {
        $dayLabels = [1 => 'Seg', 2 => 'Ter', 3 => 'Qua', 4 => 'Qui', 5 => 'Sex', 6 => 'Sáb', 7 => 'Dom'];
        $programs = [];

        foreach ($station->playlists as $pl) {
            if (!$pl->is_enabled || $pl->category !== 'program') {
                continue;
            }
            $slots = [];
            $firstStart = 9999;
            foreach ($pl->schedule_items as $item) {
                $start = (int)$item->start_time;
                $end = (int)$item->end_time;
                if ($start < $firstStart) {
                    $firstStart = $start;
                }
                $fmt = static fn (int $t): string => sprintf('%02d:%02d', intdiv($t, 100), $t % 100);
                $days = array_map('intval', (array)($item->days ?? []));
                $daysText = ($days === [] || count($days) === 7)
                    ? 'Todos os dias'
                    : implode(', ', array_map(static fn (int $d): string => $dayLabels[$d] ?? '', $days));
                $slots[] = ['time' => $fmt($start) . ' – ' . $fmt($end), 'days' => $daysText];
            }
            $programs[] = [
                'name' => (string)$pl->name,
                'sort' => $firstStart,
                'slots' => $slots,
            ];
        }

        usort($programs, static fn (array $a, array $b): int => $a['sort'] <=> $b['sort'] ?: strcmp($a['name'], $b['name']));

        if ($programs === []) {
            return '<section class="section"><div class="section-head"><h1>' . $this->e($this->t((string)($station->backend_config->station_language ?: 'en'), 'schedule_title')) . '</h1></div>'
                . '<p style="color:var(--muted)">' . $this->e($this->t((string)($station->backend_config->station_language ?: 'en'), 'empty_schedule')) . '</p></section>';
        }

        $sLang = (string)($station->backend_config->station_language ?: 'en');
        $schedLayout = (string)($cfg['schedule_layout'] ?? 'daily_tabs');
        if (!in_array($schedLayout, ['daily_tabs', 'sections', 'timeline_sidebar'], true)) {
            $schedLayout = 'daily_tabs';
        }
        $iconStyle = (string)($cfg['schedule_icon_style'] ?? 'minimal_line');
        if (!in_array($iconStyle, ['minimal_line', 'broadcast_led', 'duotone_glass'], true)) {
            $iconStyle = 'minimal_line';
        }
        $clockIcon = $this->renderScheduleIcon($iconStyle, 'clock');

        $mainCards = '';
        $specialCards = '';
        $segmentCards = '';
        $allCards = '';

        foreach ($programs as $prog) {
            $sort = (int)$prog['sort'];
            if ($sort < 500) {
                [$periodKey, $periodName, $periodColor] = ['dawn', $this->t($sLang, 'dawn'), '#6366f1'];
            } elseif ($sort < 1200) {
                [$periodKey, $periodName, $periodColor] = ['morning', $this->t($sLang, 'morning'), '#f59e0b'];
            } elseif ($sort < 1800) {
                [$periodKey, $periodName, $periodColor] = ['afternoon', $this->t($sLang, 'afternoon'), '#ff5a1f'];
            } else {
                [$periodKey, $periodName, $periodColor] = ['night', $this->t($sLang, 'night'), '#a855f7'];
            }
            $periodHtml = $this->renderScheduleIcon($iconStyle, $periodKey) . '<span>' . $periodName . '</span>';

            $daysSummary = $prog['slots'][0]['days'] ?? $this->t($sLang, 'special_rotation');
            if ($daysSummary === 'Todos os dias') {
                $daysSummary = $this->t($sLang, 'every_day');
            } elseif ($daysSummary === 'Seg, Ter, Qua, Qui, Sex') {
                $daysSummary = $this->t($sLang, 'mon_fri');
            } elseif ($daysSummary === 'Sáb, Dom') {
                $daysSummary = $this->t($sLang, 'sat_sun');
            }

            // Classify days for daily_tabs filter (all | weekday | weekend | sat | sun)
            $dLow = mb_strtolower($daysSummary, 'UTF-8');
            $dayFilter = 'all';
            if (str_contains($dLow, 'seg a sex') || (str_contains($dLow, 'seg') && !str_contains($dLow, 'sáb') && !str_contains($dLow, 'dom'))) {
                $dayFilter = 'weekday';
            } elseif (str_contains($dLow, 'sáb e dom') || (str_contains($dLow, 'sáb') && str_contains($dLow, 'dom') && !str_contains($dLow, 'seg'))) {
                $dayFilter = 'weekend';
            } elseif (str_contains($dLow, 'sáb') && !str_contains($dLow, 'dom') && !str_contains($dLow, 'seg')) {
                $dayFilter = 'sat';
            } elseif (str_contains($dLow, 'dom') && !str_contains($dLow, 'sáb') && !str_contains($dLow, 'seg')) {
                $dayFilter = 'sun';
            }

            $slotCount = count($prog['slots']);
            $shortDuration = false;
            if ($slotCount === 0) {
                $timeHtml = $clockIcon . '<span>Horário livre</span>';
                $freq = 'Especial';
            } elseif ($slotCount === 1) {
                $slotTime = (string)$prog['slots'][0]['time'];
                $timeHtml = $clockIcon . '<span>' . $this->e($slotTime) . '</span>';
                $freq = $this->t($sLang, 'daily');
                if (preg_match('/^(\d{2}):(\d{2})\s*[–-]\s*(\d{2}):(\d{2})$/', $slotTime, $tm)) {
                    $m1 = ((int)$tm[1] * 60) + (int)$tm[2];
                    $m2 = ((int)$tm[3] * 60) + (int)$tm[4];
                    $dur = $m2 > $m1 ? ($m2 - $m1) : ((1440 - $m1) + $m2);
                    if ($dur > 0 && $dur <= 30) {
                        $shortDuration = true;
                    }
                }
            } else {
                $firstTime = explode(' – ', $prog['slots'][0]['time'])[0];
                $lastParts = explode(' – ', $prog['slots'][$slotCount - 1]['time']);
                $lastTime = $lastParts[1] ?? $lastParts[0];
                $timeHtml = $clockIcon . '<span>' . $this->e($firstTime . ' – ' . $lastTime) . '</span>';
                $freq = $slotCount >= 4 ? 'De hora em hora' : $slotCount . 'x/dia';
            }

            // Classify program bucket: segment (programete), special (fim de semana/especial), or main (grade 24h)
            if ($slotCount > 1 || $shortDuration) {
                $bucket = 'segment';
                $kindTag = $this->t($sLang, 'tag_segment');
            } elseif ($dayFilter === 'weekend' || $dayFilter === 'sat' || $dayFilter === 'sun' || $slotCount === 0) {
                $bucket = 'special';
                $kindTag = $this->t($sLang, 'tag_special');
            } else {
                $bucket = 'main';
                $kindTag = $this->t($sLang, 'tag_show');
            }

            $tagHtml = $schedLayout === 'daily_tabs'
                ? '<span class="sched-kind-tag sched-kind-' . $bucket . '">' . $kindTag . '</span>'
                : '';

            $cardHtml = '<article class="program-card sched-bucket-' . $bucket . '" data-days="' . $dayFilter . '" style="--prog-accent:' . $periodColor . ';">'
                . '<div><div class="program-card-top"><span class="program-period">' . $periodHtml . '</span>'
                . '<span class="program-days-badge">' . $this->e($daysSummary) . '</span>' . $tagHtml . '</div>'
                . '<h3 class="program-title">' . $this->e($prog['name']) . '</h3></div>'
                . '<div class="program-time-box"><span class="program-time-main">' . $timeHtml . '</span>'
                . '<span class="program-freq">' . $this->e($freq) . '</span></div>'
                . '</article>';

            $allCards .= $cardHtml;
            if ($bucket === 'segment') {
                $segmentCards .= $cardHtml;
            } elseif ($bucket === 'special') {
                $specialCards .= $cardHtml;
            } else {
                $mainCards .= $cardHtml;
            }
        }

        if ($schedLayout === 'sections') {
            $body = '';
            if ($mainCards !== '') {
                $body .= '<div class="sched-section-block"><h2 class="sched-section-heading">' . $this->t($sLang, 'sec_main') . '</h2><div class="program-grid">' . $mainCards . '</div></div>';
            }
            if ($specialCards !== '') {
                $body .= '<div class="sched-section-block"><h2 class="sched-section-heading">' . $this->t($sLang, 'sec_specials') . '</h2><div class="program-grid">' . $specialCards . '</div></div>';
            }
            if ($segmentCards !== '') {
                $body .= '<div class="sched-section-block"><h2 class="sched-section-heading">' . $this->t($sLang, 'sec_segments') . '</h2><div class="program-grid">' . $segmentCards . '</div></div>';
            }
        } elseif ($schedLayout === 'timeline_sidebar') {
            $side = '';
            if ($specialCards !== '') {
                $side .= '<div class="sched-side-box"><h2 class="sched-section-heading">' . $this->t($sLang, 'tag_special') . '</h2><div class="sched-side-stack">' . $specialCards . '</div></div>';
            }
            if ($segmentCards !== '') {
                $side .= '<div class="sched-side-box"><h2 class="sched-section-heading">' . $this->t($sLang, 'sec_segments') . '</h2><div class="sched-side-stack">' . $segmentCards . '</div></div>';
            }
            $body = '<div class="sched-timeline-layout">'
                . '<div class="sched-timeline-main"><h2 class="sched-section-heading">' . $this->t($sLang, 'sec_main') . '</h2><div class="sched-timeline-list">' . ($mainCards ?: $allCards) . '</div></div>'
                . ($side !== '' ? '<aside class="sched-timeline-side">' . $side . '</aside>' : '')
                . '</div>';
        } else {
            // Default: daily_tabs (Hoje | Seg a Sex | Sábado | Domingo)
            $body = '<div class="sched-tabs" role="tablist" aria-label="Filtrar por dia">'
                . '<button type="button" class="sched-tab is-active" data-sched-tab="today">' . $this->t($sLang, 'tab_today') . '</button>'
                . '<button type="button" class="sched-tab" data-sched-tab="weekday">' . $this->t($sLang, 'mon_fri') . '</button>'
                . '<button type="button" class="sched-tab" data-sched-tab="sat">' . $this->t($sLang, 'tab_sat') . '</button>'
                . '<button type="button" class="sched-tab" data-sched-tab="sun">' . $this->t($sLang, 'tab_sun') . '</button>'
                . '</div>'
                . '<div class="program-grid" id="sched-daily-grid">' . $allCards . '</div>'
                . '<script>(function(){var tabs=document.querySelectorAll("[data-sched-tab]");var cards=document.querySelectorAll("#sched-daily-grid .program-card");if(!tabs.length||!cards.length)return;var dow=(new Date()).getDay();var todayKey=(dow===0?"sun":(dow===6?"sat":"weekday"));function apply(tab){var key=tab==="today"?todayKey:tab;tabs.forEach(function(b){b.classList.toggle("is-active",b.getAttribute("data-sched-tab")===tab);});cards.forEach(function(c){var d=c.getAttribute("data-days")||"all";var show=(d==="all")||(d===key)||(d==="weekend"&&(key==="sat"||key==="sun"));c.style.display=show?"":"none";});}tabs.forEach(function(b){b.addEventListener("click",function(){apply(b.getAttribute("data-sched-tab"));});});apply("today");})();</script>';
        }

        return '<section class="section"><div class="program-hero"><div><h1>' . $this->e((string)($progPage['title'] ?? $this->t($sLang, 'program_schedule'))) . '</h1>'
            . '<p>' . $this->e((string)($progPage['excerpt'] ?? 'Acompanhe nossos programas ao vivo e especiais durante toda a semana.')) . '</p></div>'
            . '<span class="pill" style="font-size:0.82rem;padding:0.3rem 0.85rem;">' . count($programs) . ' programas na grade</span></div>'
            . $body . '</section>';
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, mixed> $page
     */
    private function renderContactPage(array $config, array $page): string
    {
        $lang = (string)($config['_station_lang'] ?? $this->stationLang);
        $siteKey = trim((string)($config['contact']['turnstile_site_key'] ?? ''));
        $turnstileHtml = $siteKey !== ''
            ? '<div class="cf-turnstile" data-sitekey="' . $this->e($siteKey) . '" style="margin-bottom:1rem;"></div>'
                . '<script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>'
            : '';

        return '<section class="section"><div class="program-hero"><div><h1>' . $this->e((string)($page['title'] ?: $this->t($lang, 'contact_title'))) . '</h1>'
            . '<p>' . $this->e((string)($page['excerpt'] ?: $this->t($lang, 'contact_sub'))) . '</p></div></div>'
            . '<div class="contact-grid">'
            . '<div class="contact-info-card"><h3 style="margin:0">' . $this->e(sprintf($this->t($lang, 'contact_talk'), (string)$config['site_name'])) . '</h3>'
            . '<p style="margin:0;color:var(--muted)">' . $this->e($this->t($lang, 'contact_intro')) . '</p>'
            . '<div><a class="btn-ghost" href="../chat/">' . $this->e($this->t($lang, 'contact_chat_btn')) . '</a></div></div>'
            . '<div class="contact-form-card"><div id="mcast-contact-status" class="contact-status"></div>'
            . '<form id="mcast-contact-form">'
            . '<input type="text" name="website" tabindex="-1" autocomplete="off" style="position:absolute;left:-9999px;opacity:0;" aria-hidden="true">'
            . '<div class="contact-row">'
            . '<div class="contact-field"><label for="c-name">' . $this->e($this->t($lang, 'contact_name')) . '</label><input id="c-name" name="name" type="text" required placeholder="' . $this->e($this->t($lang, 'contact_name_ph')) . '"></div>'
            . '<div class="contact-field"><label for="c-email">' . $this->e($this->t($lang, 'contact_email')) . '</label><input id="c-email" name="email" type="email" required placeholder="' . $this->e($this->t($lang, 'contact_email_ph')) . '"></div>'
            . '</div>'
            . '<div class="contact-field"><label for="c-subject">' . $this->e($this->t($lang, 'contact_subject')) . '</label><input id="c-subject" name="subject" type="text" placeholder="' . $this->e($this->t($lang, 'contact_subject_ph')) . '"></div>'
            . '<div class="contact-field"><label for="c-msg">' . $this->e($this->t($lang, 'contact_msg')) . '</label><textarea id="c-msg" name="message" rows="5" required placeholder="' . $this->e($this->t($lang, 'contact_msg_ph')) . '"></textarea></div>'
            . $turnstileHtml
            . '<button type="submit" class="btn-primary">' . $this->e($this->t($lang, 'contact_send')) . '</button>'
            . '</form></div></div></section>';
    }

    /**
     * @param list<array<string, mixed>> $posts
     * @param array<string, mixed> $blogPage
     * @param array<string, mixed> $config
     */
    private function renderBlogIndex(array $posts, array $blogPage = [], array $config = []): string
    {
        if ($posts === []) {
            return '<section class="section"><h1>' . $this->e($this->t((string)($config['_station_lang'] ?? 'en'), 'blog_title')) . '</h1><p style="color:var(--muted)">' . $this->e($this->t((string)($config['_station_lang'] ?? 'en'), 'empty_blog')) . '</p></section>';
        }

        $heroMode = (string)($config['blog_hero_mode'] ?? 'auto');
        $heroCount = max(1, min(6, (int)($config['blog_hero_count'] ?? 1)));

        $heroPosts = [];
        $rest = [];
        if ($heroMode === 'manual') {
            foreach ($posts as $p) {
                if (!empty($p['is_featured'])) {
                    $heroPosts[] = $p;
                } else {
                    $rest[] = $p;
                }
            }
            if ($heroPosts === []) {
                $heroPosts = [$posts[0]];
                $rest = array_slice($posts, 1);
            }
        } else {
            $heroPosts = array_slice($posts, 0, $heroCount);
            $rest = array_slice($posts, $heroCount);
        }

        $heroHtml = '';
        foreach ($heroPosts as $first) {
            $firstHref = $this->e((string)$first['slug']) . '/';
            $firstImg = !empty($first['cover_image'])
                ? '<a href="' . $firstHref . '" style="display:block;height:100%;"><img class="blog-hero-img" src="' . $this->e($this->resolveMediaSrc((string)$first['cover_image'], '../')) . '" alt=""></a>'
                : '<a href="' . $firstHref . '" class="site-card-placeholder" style="display:flex;height:100%;min-height:280px;text-decoration:none;">📻</a>';
            $firstCats = implode(', ', (array)($first['categories'] ?? []));
            $firstDate = $this->formatPostDate((string)($first['published_at'] ?? ''));
            $featuredPill = !empty($first['is_featured']) ? '<span class="pill" style="background:var(--accent);color:#fff;">📌 Destaque</span>' : '';

            $heroHtml .= '<article class="blog-hero-card" style="margin-bottom:1.25rem;">' . $firstImg . '<div class="blog-hero-body">'
                . '<div class="site-card-meta">' . $featuredPill . ($firstCats !== '' ? '<span class="pill">' . $this->e($firstCats) . '</span>' : '') . '<span>' . $this->e($firstDate) . '</span></div>'
                . '<h2><a href="' . $firstHref . '">' . $this->e((string)$first['title']) . '</a></h2>'
                . '<p class="blog-excerpt">' . $this->e(strip_tags((string)($first['excerpt'] ?? ''))) . '</p>'
                . '<div><a class="btn-primary" href="' . $firstHref . '">Ler artigo →</a></div>'
                . '</div></article>';
        }

        $cards = '';
        foreach ($rest as $post) {
            $postHref = $this->e((string)$post['slug']) . '/';
            $img = !empty($post['cover_image'])
                ? '<a href="' . $postHref . '" style="display:block;"><img class="site-card-img" src="' . $this->e($this->resolveMediaSrc((string)$post['cover_image'], '../')) . '" alt=""></a>'
                : '<a href="' . $postHref . '" class="site-card-placeholder" style="display:flex;text-decoration:none;">📻</a>';
            $cats = implode(', ', (array)($post['categories'] ?? []));
            $date = $this->formatPostDate((string)($post['published_at'] ?? ''));
            $cards .= '<article class="site-card">' . $img . '<div class="site-card-body">'
                . '<div class="site-card-meta">' . ($cats !== '' ? '<span class="pill">' . $this->e($cats) . '</span>' : '') . '<span>' . $this->e($date) . '</span></div>'
                . '<h3 class="blog-card-title"><a href="' . $this->e((string)$post['slug']) . '/">' . $this->e((string)$post['title']) . '</a></h3>'
                . '<p class="blog-excerpt">' . $this->e(strip_tags((string)($post['excerpt'] ?? ''))) . '</p>'
                . '<div class="blog-card-foot"><a href="' . $this->e((string)$post['slug']) . '/">Ler mais →</a></div>'
                . '</div></article>';
        }

        return '<section class="section"><div class="program-hero"><div><h1>' . $this->e((string)($blogPage['title'] ?? 'Blog')) . '</h1>'
            . '<p>' . $this->e((string)($blogPage['excerpt'] ?? 'Artigos, reflexões e a história das rádios livres no Brasil.')) . '</p></div>'
            . '<span class="pill" style="font-size:0.82rem;padding:0.3rem 0.85rem;">' . count($posts) . ' artigos publicados</span></div>'
            . $heroHtml
            . ($cards !== '' ? '<div class="blog-grid-2">' . $cards . '</div>' : '')
            . '</section>';
    }

    private function resolveMediaSrc(string $path, string $prefix): string
    {
        $p = trim($path);
        if (preg_match('#^https?://#i', $p)) {
            return $p;
        }
        return $prefix . ltrim($p, '/');
    }

    private function formatPostDate(string $raw): string
    {
        $s = trim($raw);
        if ($s === '') {
            return '';
        }
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})(?:[T ](\d{2}):(\d{2}))?/', $s, $m)) {
            $dmy = $m[3] . '/' . $m[2] . '/' . $m[1];
            return (!empty($m[4]) && !empty($m[5])) ? ($m[4] . ':' . $m[5] . ' - ' . $dmy) : $dmy;
        }
        return substr($s, 0, 16);
    }

    /**
     * @param list<array<string, mixed>> $pages
     * @param list<array<string, mixed>> $posts
     */
    private function renderSitemap(string $baseUrl, array $pages, array $posts): string
    {
        $prefix = $baseUrl !== '' ? $baseUrl . '/' : '/';
        $urls = [$prefix, $prefix . 'blog/', $prefix . 'programacao/', $prefix . 'chat/'];
        foreach ($pages as $p) {
            $urls[] = $prefix . $p['slug'] . '/';
        }
        foreach ($posts as $p) {
            $urls[] = $prefix . 'blog/' . $p['slug'] . '/';
        }
        $xml = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<urlset xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\">\n";
        foreach ($urls as $u) {
            $xml .= '  <url><loc>' . $this->e($u) . "</loc></url>\n";
        }
        return $xml . "</urlset>\n";
    }

    /**
     * @param array<string, mixed> $config
     * @param list<array<string, mixed>> $posts
     */
    public static function sanitizeSvg(string $raw): ?string
    {
        $trimmed = trim($raw);
        if ('' === $trimmed || strlen($trimmed) > 5 * 1024 * 1024) {
            return null;
        }
        // Block DOCTYPE / ENTITY / XXE outright before parsing.
        if (preg_match('/<!\s*(DOCTYPE|ENTITY)\b/i', $trimmed)) {
            return null;
        }

        $allowedTags = [
            'svg', 'g', 'path', 'circle', 'ellipse', 'rect', 'line', 'polyline', 'polygon',
            'defs', 'lineargradient', 'radialgradient', 'stop', 'text', 'tspan', 'title',
            'desc', 'use', 'clippath', 'mask', 'pattern', 'symbol',
        ];

        $prev = libxml_use_internal_errors(true);
        $dom = new \DOMDocument('1.0', 'UTF-8');
        $loaded = $dom->loadXML($trimmed, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);

        if (!$loaded || !$dom->documentElement || strtolower($dom->documentElement->localName) !== 'svg') {
            return null;
        }

        $removeNodes = [];
        $xpath = new \DOMXPath($dom);
        foreach ($xpath->query('//*') ?: [] as $node) {
            if (!$node instanceof \DOMElement) {
                continue;
            }
            $tag = strtolower($node->localName);
            if (!in_array($tag, $allowedTags, true)) {
                $removeNodes[] = $node;
                continue;
            }
            $attrsToRemove = [];
            foreach ($node->attributes as $attr) {
                $name = strtolower($attr->name);
                $local = strtolower($attr->localName);
                $val = (string)$attr->value;
                $normVal = preg_replace('/[\x00-\x20\x7F]+/', '', $val) ?? '';

                if (str_starts_with($local, 'on') || str_starts_with($name, 'on')) {
                    $attrsToRemove[] = $attr;
                    continue;
                }
                if ($local === 'href' || $name === 'xlink:href' || $name === 'href') {
                    $isLocalRef = str_starts_with(trim($val), '#') && !preg_match('/[\x00-\x1F\x7F]/', $val);
                    $isSafeDataImg = (bool)preg_match('/^data:image\/(png|jpeg|jpg|webp|gif);base64,[a-z0-9+\/=]+$/i', $normVal);
                    if (!$isLocalRef && !$isSafeDataImg) {
                        $attrsToRemove[] = $attr;
                        continue;
                    }
                }
                if ($local === 'style') {
                    if (
                        preg_match('/[\x00-\x1F\x7F]/', $val)
                        || preg_match('/url\s*\(|@import|expression\s*\(|javascript\s*:/i', $val)
                    ) {
                        $attrsToRemove[] = $attr;
                        continue;
                    }
                }
                if (preg_match('/(javascript|vbscript):|data:text\/html|data:image\/svg/i', $normVal)) {
                    $attrsToRemove[] = $attr;
                }
            }
            foreach ($attrsToRemove as $badAttr) {
                $node->removeAttributeNode($badAttr);
            }
        }
        foreach ($removeNodes as $bad) {
            $bad->parentNode?->removeChild($bad);
        }

        $out = $dom->saveXML($dom->documentElement);
        return is_string($out) && '' !== trim($out) ? $out : null;
    }

    public static function sanitizeHtml(string $html): string
    {
        if (trim($html) === '') {
            return '';
        }

        $allowedTags = [
            'p', 'br', 'strong', 'b', 'em', 'i', 'u', 's', 'blockquote', 'code', 'pre',
            'ul', 'ol', 'li', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'a', 'img', 'figure',
            'figcaption', 'hr', 'table', 'thead', 'tbody', 'tr', 'th', 'td', 'div', 'span',
            'iframe',
        ];
        $allowedAttrs = [
            'a' => ['href', 'title', 'target', 'rel'],
            'img' => ['src', 'alt', 'title', 'width', 'height', 'loading'],
            'iframe' => ['src', 'title', 'width', 'height', 'loading', 'allow', 'allowfullscreen', 'frameborder'],
            '*' => ['class'],
        ];

        $prev = libxml_use_internal_errors(true);
        $dom = new \DOMDocument('1.0', 'UTF-8');
        $dom->loadHTML('<?xml encoding="UTF-8"><div id="__mcast_root__">' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);

        $root = $dom->getElementById('__mcast_root__');
        if (!$root) {
            return htmlspecialchars(strip_tags($html), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        }

        $removeNodes = [];
        $xpath = new \DOMXPath($dom);
        foreach ($xpath->query('.//*', $root) ?: [] as $node) {
            if (!$node instanceof \DOMElement) {
                continue;
            }
            $tag = strtolower($node->tagName);
            if (!in_array($tag, $allowedTags, true)) {
                $removeNodes[] = $node;
                continue;
            }
            $tagAllowed = array_merge($allowedAttrs['*'], $allowedAttrs[$tag] ?? []);
            $attrsToRemove = [];
            foreach ($node->attributes as $attr) {
                $name = strtolower($attr->name);
                $val = trim($attr->value);
                if (str_starts_with($name, 'on') || !in_array($name, $tagAllowed, true)) {
                    $attrsToRemove[] = $attr->name;
                    continue;
                }
                if ($name === 'href' || $name === 'src') {
                    if (preg_match('/[\x00-\x1F\x7F]/', $attr->value)) {
                        $attrsToRemove[] = $attr->name;
                        continue;
                    }
                    $normalizedUrl = preg_replace('/[\x00-\x20\x7F]+/', '', $val) ?? '';
                    if (preg_match('/^(javascript|vbscript|data):/i', $normalizedUrl)) {
                        $attrsToRemove[] = $attr->name;
                    }
                }
            }
            foreach ($attrsToRemove as $attrName) {
                $node->removeAttribute($attrName);
            }
            if ($tag === 'iframe') {
                $iframeSrc = trim($node->getAttribute('src'));
                if (!preg_match('#^https://(?:www\.)?(?:youtube\.com/embed/|youtube-nocookie\.com/embed/|player\.vimeo\.com/video/)[A-Za-z0-9_\-/?=&.%]+$#i', $iframeSrc)) {
                    $removeNodes[] = $node;
                    continue;
                }
            }
            if ($tag === 'a' && strtolower($node->getAttribute('target')) === '_blank') {
                $node->setAttribute('rel', 'noopener noreferrer');
            }
        }
        foreach ($removeNodes as $bad) {
            $bad->parentNode?->removeChild($bad);
        }

        $out = '';
        foreach ($root->childNodes as $child) {
            $out .= $dom->saveHTML($child);
        }
        return $out;
    }

    private function renderLlmsTxt(array $config, string $baseUrl, array $pages, array $posts): string
    {
        $siteName = trim((string)($config['site_name'] ?? 'Web Radio'));
        $tagline = trim((string)($config['tagline'] ?? ''));
        $description = trim((string)($config['seo']['meta_description'] ?? $tagline));
        $base = rtrim($baseUrl, '/');

        $lines = ["# {$siteName}"];
        if ($description !== '') {
            $lines[] = '';
            $lines[] = "> {$description}";
        }
        $lines[] = '';
        $lines[] = '## Main Links';
        if ($base !== '') {
            $lines[] = "- Home & Live Player: {$base}/";
            $lines[] = "- Schedule: {$base}/programacao/";
            $lines[] = "- Blog: {$base}/blog/";
            $lines[] = "- RSS Feed: {$base}/rss.xml";
            $lines[] = "- Sitemap: {$base}/sitemap.xml";
        }

        if (!empty($pages)) {
            $lines[] = '';
            $lines[] = '## Pages';
            foreach ($pages as $p) {
                if (!is_array($p) || !($p['enabled'] ?? true)) {
                    continue;
                }
                $slug = trim((string)($p['slug'] ?? ''), '/');
                $pTitle = trim((string)($p['title'] ?? $slug));
                if ($slug !== '') {
                    $url = $base !== '' ? "{$base}/{$slug}/" : "/{$slug}/";
                    $lines[] = "- {$pTitle}: {$url}";
                }
            }
        }

        if (!empty($posts)) {
            $lines[] = '';
            $lines[] = '## Latest Blog Articles';
            foreach (array_slice($posts, 0, 25) as $post) {
                if (!is_array($post)) {
                    continue;
                }
                $slug = trim((string)($post['slug'] ?? ''), '/');
                $pTitle = trim((string)($post['title'] ?? $slug));
                $excerpt = trim(strip_tags((string)($post['excerpt'] ?? '')));
                if ($slug !== '') {
                    $url = $base !== '' ? "{$base}/blog/{$slug}/" : "/blog/{$slug}/";
                    $lines[] = $excerpt !== '' ? "- {$pTitle} ({$url}): {$excerpt}" : "- {$pTitle}: {$url}";
                }
            }
        }

        return implode("\n", $lines) . "\n";
    }

    private function renderRss(array $config, string $baseUrl, array $posts): string
    {
        $prefix = $baseUrl !== '' ? $baseUrl . '/' : '/';
        $xml = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<rss version=\"2.0\"><channel>\n"
            . '<title>' . $this->e((string)$config['site_name']) . "</title>\n"
            . '<link>' . $this->e($prefix) . "</link>\n"
            . '<description>' . $this->e((string)$config['slogan']) . "</description>\n";
        foreach (array_slice($posts, 0, 20) as $p) {
            $xml .= '<item><title>' . $this->e((string)$p['title']) . '</title>'
                . '<link>' . $this->e($prefix . 'blog/' . $p['slug'] . '/') . '</link>'
                . '<description>' . $this->e(strip_tags((string)($p['excerpt'] ?? ''))) . "</description></item>\n";
        }
        return $xml . "</channel></rss>\n";
    }

    private function e(string $s): string
    {
        return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private function copyDir(string $src, string $dst): void
    {
        if (!is_dir($src)) {
            return;
        }
        if (!is_dir($dst)) {
            @mkdir($dst, 0775, true);
        }
        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($src, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST
        );
        foreach ($it as $item) {
            $target = $dst . '/' . $it->getSubPathName();
            if ($item->isDir()) {
                @mkdir($target, 0775, true);
            } else {
                @copy($item->getPathname(), $target);
            }
        }
    }

    private function deleteDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($it as $item) {
            $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
        }
        @rmdir($dir);
    }

    private function countFiles(string $dir): int
    {
        $count = 0;
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $item) {
            if ($item->isFile()) {
                $count++;
            }
        }
        return $count;
    }

    private function renderScheduleIcon(string $style, string $kind): string
    {
        if ($style === 'broadcast_led' && $kind !== 'clock') {
            return '<span class="program-led" aria-hidden="true"></span>';
        }

        if ($style === 'duotone_glass') {
            return match ($kind) {
                'dawn' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" fill-opacity="0.22" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg>',
                'morning' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" fill-opacity="0.22" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" d="M12 2v4m-7.07 4.93 2.83 2.83M2 18h20m-4.24-6.24 2.83-2.83M16 18a4 4 0 0 0-8 0"/></svg>',
                'afternoon' => '<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="4.5" fill="currentColor" fill-opacity="0.24" stroke="currentColor" stroke-width="1.8"/><path stroke="currentColor" stroke-width="1.8" stroke-linecap="round" d="M12 2v2.5M12 19.5V22M4.93 4.93l1.77 1.77M17.3 17.3l1.77 1.77M2 12h2.5M19.5 12H22M4.93 19.07l1.77-1.77M17.3 6.7l1.77-1.77"/></svg>',
                'night' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" fill-opacity="0.24" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" d="M20.354 15.354A9 9 0 0 1 8.646 3.646 9.003 9.003 0 0 0 12 21a9.003 9.003 0 0 0 8.354-5.646z"/><path stroke="currentColor" stroke-width="1.8" stroke-linecap="round" d="M18 4v3m-1.5-1.5h3"/></svg>',
                default => '<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9" fill="currentColor" fill-opacity="0.16" stroke="currentColor" stroke-width="1.8"/><path stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" d="M12 7v5l3 2"/></svg>',
            };
        }

        // Default: minimal_line (Lucide-style thin monochrome stroke)
        return match ($kind) {
            'dawn' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3a6 6 0 0 0 9 9 9 9 0 1 1-9-9Z"/></svg>',
            'morning' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 2v4"/><path d="m4.93 10.93 2.83 2.83"/><path d="M2 18h20"/><path d="m19.07 10.93-2.83 2.83"/><path d="M16 18a4 4 0 0 0-8 0"/></svg>',
            'afternoon' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2"/><path d="M12 20v2"/><path d="m4.93 4.93 1.41 1.41"/><path d="m17.66 17.66 1.41 1.41"/><path d="M2 12h2"/><path d="M20 12h2"/><path d="m6.34 17.66-1.41 1.41"/><path d="m19.07 4.93-1.41 1.41"/></svg>',
            'night' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3a6 6 0 0 0 9 9 9 9 0 1 1-9-9Z"/><path d="M19 3v4"/><path d="M21 5h-4"/></svg>',
            default => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><polyline points="12 7 12 12 15 14"/></svg>',
        };
    }

    private function t(?string $lang, string $key): string
    {
        $l = strtolower(trim((string)($lang ?? 'pt-BR')));
        $code = str_starts_with($l, 'pt') ? 'pt' : (str_starts_with($l, 'es') ? 'es' : 'en');
        static $dict = [
            'pt' => [
                'html_lang' => 'pt-BR',
                'dawn' => 'Madrugada', 'morning' => 'Manhã', 'afternoon' => 'Tarde', 'night' => 'Noite',
                'every_day' => 'Todos os dias', 'mon_fri' => 'Seg a Sex', 'sat_sun' => 'Sáb e Dom', 'special_rotation' => 'Rotação especial',
                'tab_today' => 'Hoje', 'tab_sat' => 'Sábado', 'tab_sun' => 'Domingo',
                'tag_show' => 'Programa', 'tag_special' => 'Especial', 'tag_segment' => 'Quadro',
                'sec_main' => 'Grade Principal (24h)', 'sec_specials' => 'Especiais &amp; Fim de Semana', 'sec_segments' => 'Quadros &amp; Programetes',
                'like' => 'Gostei', 'dislike' => 'Não gostei', 'share_article' => 'Compartilhar matéria',
                'latest_blog' => 'Últimas do Blog', 'blog_highlights' => 'Destaques do Blog', 'see_all' => 'Ver todos', 'see_all_posts' => 'Ver todos os artigos',
                'schedule_title' => 'Programação', 'program_schedule' => 'Grade de Programação', 'empty_schedule' => 'Nenhum programa cadastrado na grade no momento.',
                'blog_title' => 'Blog', 'empty_blog' => 'Nenhum artigo publicado ainda.', 'daily' => 'Diário',
                'req_sub' => 'Peça sua música e interaja ao vivo.', 'req_sub_station' => 'Peça sua música e interaja ao vivo com a rádio.',
                'contact_sub' => 'Fale com a nossa equipe, envie sugestões e participe da programação.',
                'privacy' => 'Privacidade', 'priv_title' => 'Política de Privacidade',
                'priv_sub' => 'Transparência sobre o uso de dados no site e nos aplicativos oficiais de %s.',
                'priv_h1' => '1. Dados coletados',
                'priv_p1' => 'O aplicativo e o site de <strong>%s</strong> podem ser utilizados para ouvir a programação ao vivo, consultar a grade e pedir músicas sem necessidade de cadastro. Caso o ouvinte opte por criar uma conta para participar do Chat ao Vivo, coletamos apenas o <strong>e-mail</strong>, o <strong>apelido</strong> e a <strong>senha criptografada</strong> necessários para autenticação.',
                'priv_h2' => '2. Uso das informações',
                'priv_p2' => 'Os dados informados são utilizados exclusivamente para identificar o usuário no Chat ao Vivo, personalizar o perfil (foto, cor e emoji) e garantir a moderação e segurança da comunidade. Não vendemos nem compartilhamos dados pessoais com terceiros para fins publicitários.',
                'priv_h3' => '3. Áudio em segundo plano e permissões',
                'priv_p3' => 'Nos aplicativos iOS e Android, a permissão de reprodução de áudio em segundo plano é usada unicamente para manter a transmissão da rádio tocando com a tela bloqueada ou ao alternar de aplicativo.',
                'priv_h4' => '4. Exclusão de conta e contato',
                'priv_p4' => 'O usuário pode solicitar a alteração ou exclusão definitiva da sua conta e dos seus dados a qualquer momento enviando uma mensagem pela página de <a href="../contato/">Contato</a> ou pelo e-mail <strong>%s</strong>.',
                'contact_title' => 'Contato', 'contact_talk' => 'Fale com %s',
                'contact_intro' => 'Quer mandar um recado, sugerir músicas ou falar com a nossa equipe? Preencha o formulário ao lado ou participe ao vivo no nosso bate-papo.',
                'contact_chat_btn' => '💬 Ir para o Bate-Papo Ao Vivo',
                'contact_name' => 'Seu nome *', 'contact_name_ph' => 'Como podemos te chamar?',
                'contact_email' => 'Seu e-mail *', 'contact_email_ph' => 'voce@exemplo.com',
                'contact_subject' => 'Assunto', 'contact_subject_ph' => 'Sugestão, parceria, recado...',
                'contact_msg' => 'Sua mensagem *', 'contact_msg_ph' => 'Escreva sua mensagem aqui...',
                'contact_send' => '✉️ Enviar Mensagem',
                'blog_back' => '← Voltar ao Blog', 'blog_engage_title' => 'O que você achou desta matéria?',
                'share_native' => '↗ Compartilhar', 'copy_link' => '🔗 Copiar link',
                'vote_sending' => 'Registrando voto...', 'vote_saved' => '✅ Voto registrado!', 'vote_removed' => 'Voto removido.',
                'vote_error' => 'Não foi possível registrar seu voto agora.', 'link_copied' => '✅ Link copiado!',
                'approved_suffix' => '% aprovaram (', 'vote_one' => ' voto)', 'vote_many' => ' votos)',
                'install_app' => '📲 Instalar App', 'install_app_title' => 'Instalar aplicativo da rádio',
                'toggle_theme' => 'Alternar tema claro/escuro', 'open_menu' => 'Abrir menu',
                'req_title' => 'Pedir Música', 'req_search_ph' => '🔍 Buscar música ou artista...',
                'req_surprise' => '🎲 Me surpreenda — sortear uma música agora', 'req_suggestions' => 'Sugestões pra você', 'req_refresh' => '↻ Outras sugestões',
                'chat_account' => '🔐 Conta do Chat', 'login' => 'Entrar', 'register' => 'Criar Conta',
                'chat_nick_ph' => 'Seu apelido no chat', 'email_ph' => 'Seu e-mail', 'pass_ph' => 'Sua senha',
                'forgot_pass' => 'Esqueci minha senha', 'forgot_hint' => 'Informe o e-mail cadastrado. Enviaremos um link válido por 1 hora.',
                'send_reset' => 'Enviar link de redefinição', 'back_login' => '← Voltar para entrar',
                'reset_hint' => 'Crie uma nova senha para sua conta.', 'new_pass_ph' => 'Nova senha (mínimo 6)',
                'confirm_pass_ph' => 'Confirme a nova senha', 'save_new_pass' => 'Salvar nova senha',
                'eq_title' => 'Equalizador', 'eq_drag' => 'arraste', 'eq_close' => 'Fechar equalizador',
                'eq_bass' => 'Grave', 'eq_vocal' => 'Voz', 'eq_vshape' => 'Graves &amp; Agudos', 'eq_custom' => 'Personalizado', 'eq_save' => 'Salvar',
                'web_player' => 'Player Web', 'share_song' => 'Compartilhar música', 'live_badge' => 'AO VIVO', 'loading' => 'Carregando...',
                'open_chat' => 'Ver Chat', 'live_chat' => 'Chat ao Vivo', 'loading_messages' => 'Carregando mensagens...',
                'chat_input_ph' => 'Escreva no chat ou peça uma música...', 'send' => 'Enviar',
            ],
            'en' => [
                'html_lang' => 'en',
                'dawn' => 'Overnight', 'morning' => 'Morning', 'afternoon' => 'Afternoon', 'night' => 'Night',
                'every_day' => 'Every day', 'mon_fri' => 'Mon–Fri', 'sat_sun' => 'Sat & Sun', 'special_rotation' => 'Special rotation',
                'tab_today' => 'Today', 'tab_sat' => 'Saturday', 'tab_sun' => 'Sunday',
                'tag_show' => 'Show', 'tag_special' => 'Special', 'tag_segment' => 'Segment',
                'sec_main' => 'Main Schedule (24h)', 'sec_specials' => 'Specials &amp; Weekend', 'sec_segments' => 'Segments &amp; Shorts',
                'like' => 'Like', 'dislike' => 'Dislike', 'share_article' => 'Share article',
                'latest_blog' => 'Latest from the Blog', 'blog_highlights' => 'Blog Highlights', 'see_all' => 'View all', 'see_all_posts' => 'View all articles',
                'schedule_title' => 'Schedule', 'program_schedule' => 'Program Schedule', 'empty_schedule' => 'No shows scheduled at the moment.',
                'blog_title' => 'Blog', 'empty_blog' => 'No articles published yet.', 'daily' => 'Daily',
                'req_sub' => 'Request your song and interact live.', 'req_sub_station' => 'Request your song and interact live with the station.',
                'contact_sub' => 'Contact our team, send suggestions, and join the broadcast.',
                'privacy' => 'Privacy', 'priv_title' => 'Privacy Policy',
                'priv_sub' => 'Transparency about how data is used on the website and official apps of %s.',
                'priv_h1' => '1. Data Collected',
                'priv_p1' => 'The website and apps of <strong>%s</strong> can be used to listen live, check the schedule, and request songs without creating an account. If a listener chooses to create an account for Live Chat, we collect only the <strong>email</strong>, <strong>nickname</strong>, and <strong>encrypted password</strong> required for authentication.',
                'priv_h2' => '2. Use of Information',
                'priv_p2' => 'The information provided is used solely to identify the user in Live Chat, customize their profile (photo, color, and emoji), and ensure community moderation and safety. We never sell or share personal data with third parties for advertising.',
                'priv_h3' => '3. Background Audio &amp; Permissions',
                'priv_p3' => 'In the iOS and Android apps, background audio playback permission is used solely to keep the radio stream playing while the screen is locked or when switching apps.',
                'priv_h4' => '4. Account Deletion &amp; Contact',
                'priv_p4' => 'You can request modification or permanent deletion of your account and data at any time by sending a message through our <a href="../contato/">Contact</a> page or emailing <strong>%s</strong>.',
                'contact_title' => 'Contact', 'contact_talk' => 'Contact %s',
                'contact_intro' => 'Want to send a message, suggest songs, or reach our team? Fill out the form or join our live chat.',
                'contact_chat_btn' => '💬 Go to Live Chat',
                'contact_name' => 'Your name *', 'contact_name_ph' => 'What should we call you?',
                'contact_email' => 'Your email *', 'contact_email_ph' => 'you@example.com',
                'contact_subject' => 'Subject', 'contact_subject_ph' => 'Suggestion, partnership, message...',
                'contact_msg' => 'Your message *', 'contact_msg_ph' => 'Write your message here...',
                'contact_send' => '✉️ Send Message',
                'blog_back' => '← Back to Blog', 'blog_engage_title' => 'What did you think of this article?',
                'share_native' => '↗ Share', 'copy_link' => '🔗 Copy link',
                'vote_sending' => 'Submitting vote...', 'vote_saved' => '✅ Vote recorded!', 'vote_removed' => 'Vote removed.',
                'vote_error' => 'Could not record your vote right now.', 'link_copied' => '✅ Link copied!',
                'approved_suffix' => '% approved (', 'vote_one' => ' vote)', 'vote_many' => ' votes)',
                'install_app' => '📲 Install App', 'install_app_title' => 'Install station app',
                'toggle_theme' => 'Toggle light/dark theme', 'open_menu' => 'Open menu',
                'req_title' => 'Request a Song', 'req_search_ph' => '🔍 Search song or artist...',
                'req_surprise' => '🎲 Surprise me — pick a random song now', 'req_suggestions' => 'Suggestions for you', 'req_refresh' => '↻ More suggestions',
                'chat_account' => '🔐 Chat Account', 'login' => 'Sign In', 'register' => 'Create Account',
                'chat_nick_ph' => 'Your chat nickname', 'email_ph' => 'Your email', 'pass_ph' => 'Your password',
                'forgot_pass' => 'Forgot my password', 'forgot_hint' => 'Enter your registered email. We will send a reset link valid for 1 hour.',
                'send_reset' => 'Send reset link', 'back_login' => '← Back to sign in',
                'reset_hint' => 'Create a new password for your account.', 'new_pass_ph' => 'New password (min 6)',
                'confirm_pass_ph' => 'Confirm new password', 'save_new_pass' => 'Save new password',
                'eq_title' => 'Equalizer', 'eq_drag' => 'drag', 'eq_close' => 'Close equalizer',
                'eq_bass' => 'Bass', 'eq_vocal' => 'Vocal', 'eq_vshape' => 'Bass &amp; Treble', 'eq_custom' => 'Custom', 'eq_save' => 'Save',
                'web_player' => 'Web Player', 'share_song' => 'Share song', 'live_badge' => 'LIVE', 'loading' => 'Loading...',
                'open_chat' => 'Open Chat', 'live_chat' => 'Live Chat', 'loading_messages' => 'Loading messages...',
                'chat_input_ph' => 'Write in the chat or request a song...', 'send' => 'Send',
            ],
            'es' => [
                'html_lang' => 'es',
                'dawn' => 'Madrugada', 'morning' => 'Mañana', 'afternoon' => 'Tarde', 'night' => 'Noche',
                'every_day' => 'Todos los días', 'mon_fri' => 'Lun–Vie', 'sat_sun' => 'Sáb y Dom', 'special_rotation' => 'Rotación especial',
                'tab_today' => 'Hoy', 'tab_sat' => 'Sábado', 'tab_sun' => 'Domingo',
                'tag_show' => 'Programa', 'tag_special' => 'Especial', 'tag_segment' => 'Sección',
                'sec_main' => 'Parrilla Principal (24h)', 'sec_specials' => 'Especiales y Fin de Semana', 'sec_segments' => 'Microprogramas',
                'like' => 'Me gusta', 'dislike' => 'No me gusta', 'share_article' => 'Compartir artículo',
                'latest_blog' => 'Últimas del Blog', 'blog_highlights' => 'Destacados del Blog', 'see_all' => 'Ver todos', 'see_all_posts' => 'Ver todos los artículos',
                'schedule_title' => 'Programación', 'program_schedule' => 'Programación', 'empty_schedule' => 'No hay programas registrados en la programación por el momento.',
                'blog_title' => 'Blog', 'empty_blog' => 'Aún no hay artículos publicados.', 'daily' => 'Diario',
                'req_sub' => 'Pide tu canción e interactúa en vivo.', 'req_sub_station' => 'Pide tu canción e interactúa en vivo con la emisora.',
                'contact_sub' => 'Contacta a nuestro equipo, envía sugerencias y participa en la programación.',
                'privacy' => 'Privacidad', 'priv_title' => 'Política de Privacidad',
                'priv_sub' => 'Transparencia sobre el uso de datos en el sitio y las aplicaciones oficiales de %s.',
                'priv_h1' => '1. Datos recopilados',
                'priv_p1' => 'El sitio y las aplicaciones de <strong>%s</strong> se pueden usar para escuchar en vivo, consultar la programación y pedir canciones sin necesidad de registrarse. Si el oyente decide crear una cuenta para el Chat en Vivo, recopilamos solo el <strong>correo electrónico</strong>, el <strong>apodo</strong> y la <strong>contraseña cifrada</strong> necesarios para la autenticación.',
                'priv_h2' => '2. Uso de la información',
                'priv_p2' => 'Los datos proporcionados se utilizan exclusivamente para identificar al usuario en el Chat en Vivo, personalizar el perfil (foto, color y emoji) y garantizar la moderación y seguridad de la comunidad. Nunca vendemos ni compartimos datos personales con terceros con fines publicitarios.',
                'priv_h3' => '3. Audio en segundo plano y permisos',
                'priv_p3' => 'En las aplicaciones de iOS y Android, el permiso de reproducción de audio en segundo plano se utiliza únicamente para mantener la radio sonando con la pantalla bloqueada o al cambiar de aplicación.',
                'priv_h4' => '4. Eliminación de cuenta y contacto',
                'priv_p4' => 'Puedes solicitar la modificación o eliminación definitiva de tu cuenta y tus datos en cualquier momento enviando un mensaje desde la página de <a href="../contato/">Contacto</a> o al correo <strong>%s</strong>.',
                'contact_title' => 'Contacto', 'contact_talk' => 'Habla con %s',
                'contact_intro' => '¿Quieres enviar un mensaje, sugerir canciones o hablar con nuestro equipo? Completa el formulario o únete a nuestro chat en vivo.',
                'contact_chat_btn' => '💬 Ir al Chat en Vivo',
                'contact_name' => 'Tu nombre *', 'contact_name_ph' => '¿Cómo podemos llamarte?',
                'contact_email' => 'Tu correo *', 'contact_email_ph' => 'tu@ejemplo.com',
                'contact_subject' => 'Asunto', 'contact_subject_ph' => 'Sugerencia, alianza, mensaje...',
                'contact_msg' => 'Tu mensaje *', 'contact_msg_ph' => 'Escribe tu mensaje aquí...',
                'contact_send' => '✉️ Enviar Mensaje',
                'blog_back' => '← Volver al Blog', 'blog_engage_title' => '¿Qué te pareció este artículo?',
                'share_native' => '↗ Compartir', 'copy_link' => '🔗 Copiar enlace',
                'vote_sending' => 'Registrando voto...', 'vote_saved' => '✅ ¡Voto registrado!', 'vote_removed' => 'Voto eliminado.',
                'vote_error' => 'No se pudo registrar tu voto ahora.', 'link_copied' => '✅ ¡Enlace copiado!',
                'approved_suffix' => '% aprobaron (', 'vote_one' => ' voto)', 'vote_many' => ' votos)',
                'install_app' => '📲 Instalar App', 'install_app_title' => 'Instalar app de la emisora',
                'toggle_theme' => 'Cambiar tema claro/oscuro', 'open_menu' => 'Abrir menú',
                'req_title' => 'Pedir Canción', 'req_search_ph' => '🔍 Buscar canción o artista...',
                'req_surprise' => '🎲 Sorpréndeme — elegir una canción ahora', 'req_suggestions' => 'Sugerencias para ti', 'req_refresh' => '↻ Más sugerencias',
                'chat_account' => '🔐 Cuenta del Chat', 'login' => 'Iniciar sesión', 'register' => 'Crear cuenta',
                'chat_nick_ph' => 'Tu apodo en el chat', 'email_ph' => 'Tu correo', 'pass_ph' => 'Tu contraseña',
                'forgot_pass' => 'Olvidé mi contraseña', 'forgot_hint' => 'Ingresa tu correo registrado. Enviaremos un enlace válido por 1 hora.',
                'send_reset' => 'Enviar enlace de restablecimiento', 'back_login' => '← Volver a iniciar sesión',
                'reset_hint' => 'Crea una nueva contraseña para tu cuenta.', 'new_pass_ph' => 'Nueva contraseña (mín. 6)',
                'confirm_pass_ph' => 'Confirma la nueva contraseña', 'save_new_pass' => 'Guardar nueva contraseña',
                'eq_title' => 'Ecualizador', 'eq_drag' => 'arrastrar', 'eq_close' => 'Cerrar ecualizador',
                'eq_bass' => 'Graves', 'eq_vocal' => 'Voz', 'eq_vshape' => 'Graves y Agudos', 'eq_custom' => 'Personalizado', 'eq_save' => 'Guardar',
                'web_player' => 'Reproductor Web', 'share_song' => 'Compartir canción', 'live_badge' => 'EN VIVO', 'loading' => 'Cargando...',
                'open_chat' => 'Ver Chat', 'live_chat' => 'Chat en Vivo', 'loading_messages' => 'Cargando mensajes...',
                'chat_input_ph' => 'Escribe en el chat o pide una canción...', 'send' => 'Enviar',
            ],
        ];
        return $dict[$code][$key] ?? $dict['en'][$key] ?? $key;
    }
}
