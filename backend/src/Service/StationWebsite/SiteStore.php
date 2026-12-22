<?php

declare(strict_types=1);

namespace App\Service\StationWebsite;

use App\Entity\Station;
use RuntimeException;

final class SiteStore
{
    public const array ALLOWED_THEMES = ['studio', 'split', 'cinema', 'bento', 'portal', 'playerfirst', 'broadcast', 'magazine', 'cyber', 'brutalist', 'vinyl', 'air', 'editorial', 'minimal'];
    public const array ALLOWED_COLOR_MODES = ['auto', 'light', 'dark'];
    public const array ALLOWED_HOSTING_MODES = ['local', 'external'];
    public const array ALLOWED_PROTOCOLS = ['ftp', 'ftps', 'sftp', 'rsync'];

    public function getBaseDir(Station $station): string
    {
        $dir = rtrim($station->getRadioConfigDir(), '/') . '/mcast-site';
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new RuntimeException('Unable to create mcast-site directory: ' . $dir);
        }
        foreach (['dist', 'media', 'media/blog'] as $sub) {
            $subDir = $dir . '/' . $sub;
            if (!is_dir($subDir)) {
                @mkdir($subDir, 0775, true);
            }
        }
        return $dir;
    }

    public function getDistDir(Station $station): string
    {
        return $this->getBaseDir($station) . '/dist';
    }

    public function getMediaDir(Station $station): string
    {
        return $this->getBaseDir($station) . '/media';
    }

    private function resolveSiteLang(Station $station): string
    {
        $raw = strtolower(trim((string)($station->backend_config->station_language ?? '')));
        if (str_starts_with($raw, 'en')) {
            return 'en';
        }
        if (str_starts_with($raw, 'es')) {
            return 'es';
        }
        if (str_starts_with($raw, 'pt')) {
            return 'pt';
        }
        return 'en';
    }

    private function tr(Station $station, string $en, string $pt, string $es): string
    {
        return match ($this->resolveSiteLang($station)) {
            'pt' => $pt,
            'es' => $es,
            default => $en,
        };
    }

    /** @return array<string, mixed> */
    public function getDefaultConfig(Station $station): array
    {
        $name = trim((string)$station->name) ?: __('My Radio');
        $desc = trim((string)$station->getLocalizedDescription()) ?: __('Music, information, and live company 24/7.');

        return [
            'site_name' => $name,
            'slogan' => $desc,
            'theme' => 'studio',
            'color_mode' => 'dark',
            'allow_visitor_mode_toggle' => true,
            'accent_color' => '#ff5a1f',
            'secondary_color' => '#3b82f6',
            'bg_dark' => '#070b14',
            'bg_light' => '#f6f7fb',
            'logo_light' => '',
            'logo_dark' => '',
            'favicon' => '',
            'logo_header_height' => 38,
            'logo_hero_height' => 64,
            'hero_image' => '',
            'hero_title' => $name,
            'hero_subtitle' => $desc,
            'hero_cta_label' => __('Listen Live'),
            'footer_text' => sprintf(__('© %s %s. All rights reserved.'), date('Y'), $name),
            'footer_align' => 'left',
            'extra_listeners' => 10,
            'android_app_url' => '',
            'ios_app_url' => '',
            'chat_station_avatar_mode' => 'logo',
            'chat_station_avatar' => '',
            'blog_hero_mode' => 'auto',
            'blog_hero_count' => 1,
            'schedule_icon_style' => 'minimal_line',
            'schedule_layout' => 'daily_tabs',
            'social' => [
                'instagram' => '',
                'whatsapp' => '',
                'youtube' => '',
                'facebook' => '',
                'x' => '',
                'email' => '',
            ],
            'home_blocks' => [
                ['id' => 'hero', 'label' => $this->tr($station, 'Hero / Live Player', 'Hero / Player Ao Vivo', 'Hero / Reproductor en Vivo'), 'enabled' => true],
                ['id' => 'blog', 'label' => $this->tr($station, 'Latest from the Blog', 'Últimas do Blog', 'Últimas del Blog'), 'enabled' => true],
                ['id' => 'team', 'label' => $this->tr($station, 'Station Team', 'Equipe da Rádio', 'Equipo de la Emisora'), 'enabled' => true],
            ],
            'menu' => [
                ['label' => $this->tr($station, 'Home', 'Início', 'Inicio'), 'href' => './', 'external' => false, 'enabled' => true],
                ['label' => $this->tr($station, 'About', 'Sobre', 'Acerca de'), 'href' => 'sobre/', 'external' => false, 'enabled' => true],
                ['label' => $this->tr($station, 'Schedule', 'Programação', 'Programación'), 'href' => 'programacao/', 'external' => false, 'enabled' => true],
                ['label' => $this->tr($station, 'Live Chat', 'Chat ao Vivo', 'Chat en Vivo'), 'href' => 'chat/', 'external' => false, 'enabled' => true],
                ['label' => 'Blog', 'href' => 'blog/', 'external' => false, 'enabled' => true],
                ['label' => $this->tr($station, 'Contact', 'Contato', 'Contacto'), 'href' => 'contato/', 'external' => false, 'enabled' => true],
            ],
            'seo' => [
                'meta_title' => $name,
                'meta_description' => $desc,
                'keywords' => '',
                'og_image' => '',
                'robots_index' => true,
                'ga4_measurement_id' => '',
                'gtm_container_id' => '',
                'google_site_verification' => '',
                'head_scripts' => '',
            ],
            'team' => [
                'enabled' => false,
                'eyebrow' => sprintf($this->tr($station, 'Who makes %s today', 'Quem faz hoje a %s', 'Quién hace hoy %s'), $name),
                'title' => $this->tr($station, 'Our Team', 'Nossa Equipe', 'Nuestro Equipo'),
                'subtitle' => $this->tr($station, 'People like you, passionate about radio and communication.', 'Gente como você, apaixonados por rádio e comunicação.', 'Personas como tú, apasionadas por la radio y la comunicación.'),
                'members' => [],
            ],
            'contact' => [
                'recipient_email' => '',
                'turnstile_site_key' => '',
                'turnstile_secret_key' => '',
            ],
            'hosting' => [
                'mode' => 'local',
                'public_url' => '',
                'api_base_url' => '',
                'protocol' => 'ftp',
                'host' => '',
                'port' => 21,
                'username' => '',
                'password' => '',
                'ssh_key' => '',
                'remote_dir' => '/public_html',
                'passive' => true,
                'auto_publish' => false,
                'last_published_at' => null,
                'last_publish_status' => null,
                'last_publish_message' => null,
            ],
        ];
    }

    /** @return list<array<string, mixed>> */
    public function getDefaultPages(Station $station): array
    {
        $name = trim((string)$station->name) ?: $this->tr($station, 'My Radio', 'Minha Rádio', 'Mi Radio');
        $escapedName = htmlspecialchars($name, ENT_QUOTES, 'UTF-8');
        return [
            [
                'id' => 'sobre',
                'slug' => 'sobre',
                'title' => sprintf($this->tr($station, 'About %s', 'A %s', 'Acerca de %s'), $name),
                'excerpt' => $this->tr($station, 'Learn about the story and purpose of our station.', 'Conheça a história e a proposta da nossa rádio.', 'Conoce la historia y el propósito de nuestra emisora.'),
                'content_html' => sprintf(
                    $this->tr(
                        $station,
                        '<p>Welcome to <strong>%s</strong>. Edit this text in the <em>Pages &amp; Menu</em> tab of the MCast panel.</p>',
                        '<p>Bem-vindo à <strong>%s</strong>. Edite este texto na aba <em>Páginas &amp; Menu</em> do painel MCast.</p>',
                        '<p>Bienvenido a <strong>%s</strong>. Edita este texto en la pestaña <em>Páginas y Menú</em> del panel MCast.</p>'
                    ),
                    $escapedName
                ),
                'cover_image' => '',
                'system' => true,
                'enabled' => true,
            ],
            [
                'id' => 'programacao',
                'slug' => 'programacao',
                'title' => $this->tr($station, 'Program Schedule', 'Grade de Programação', 'Programación'),
                'excerpt' => $this->tr($station, 'Follow our live shows and specials throughout the week.', 'Acompanhe nossos programas ao vivo e especiais durante toda a semana.', 'Sigue nuestros programas en vivo y especiales durante toda la semana.'),
                'content_html' => '',
                'cover_image' => '',
                'system' => true,
                'enabled' => true,
            ],
            [
                'id' => 'chat',
                'slug' => 'chat',
                'title' => $this->tr($station, 'Live Chat & Song Requests', 'Bate-Papo & Pedidos Ao Vivo', 'Chat en Vivo y Pedidos Musicales'),
                'excerpt' => $this->tr($station, 'Request your song, chat with the host, and interact with other listeners.', 'Peça sua música, converse com o locutor e interaja com outros ouvintes.', 'Pide tu canción, conversa con el locutor e interactúa con otros oyentes.'),
                'content_html' => '',
                'cover_image' => '',
                'system' => true,
                'enabled' => true,
            ],
            [
                'id' => 'blog',
                'slug' => 'blog',
                'title' => 'Blog',
                'excerpt' => sprintf($this->tr($station, 'Articles, stories, and news from %s.', 'Artigos, reflexões e novidades da %s.', 'Artículos, historias y novedades de %s.'), $name),
                'content_html' => '',
                'cover_image' => '',
                'system' => true,
                'enabled' => true,
            ],
            [
                'id' => 'contato',
                'slug' => 'contato',
                'title' => $this->tr($station, 'Contact', 'Contato', 'Contacto'),
                'excerpt' => $this->tr($station, 'Get in touch with our team, send suggestions, and join the show.', 'Fale com a nossa equipe, envie sugestões e participe da programação.', 'Ponte en contacto con nuestro equipo, envía sugerencias y participa en la programación.'),
                'content_html' => sprintf(
                    $this->tr(
                        $station,
                        '<p>Contact the <strong>%s</strong> team through our social networks or live chat.</p>',
                        '<p>Entre em contato com a equipe da <strong>%s</strong> pelas nossas redes sociais ou pelo bate-papo ao vivo.</p>',
                        '<p>Ponte en contacto con el equipo de <strong>%s</strong> a través de nuestras redes sociales o el chat en vivo.</p>'
                    ),
                    $escapedName
                ),
                'cover_image' => '',
                'system' => true,
                'enabled' => true,
            ],
        ];
    }

    /** @return array<string, mixed> */
    public function readConfig(Station $station): array
    {
        $defaults = $this->getDefaultConfig($station);
        $path = $this->getBaseDir($station) . '/config.json';
        if (!is_file($path)) {
            return $defaults;
        }
        $raw = @file_get_contents($path);
        $decoded = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($decoded)) {
            return $defaults;
        }
        return $this->mergeConfig($defaults, $decoded);
    }

    /**
     * @param array<string, mixed> $defaults
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private function mergeConfig(array $defaults, array $input): array
    {
        $merged = $defaults;
        foreach ($defaults as $k => $v) {
            if (!array_key_exists($k, $input)) {
                continue;
            }
            if (is_array($v) && in_array($k, ['social', 'seo', 'hosting', 'team', 'contact'], true) && is_array($input[$k])) {
                $merged[$k] = array_merge($v, $input[$k]);
            } elseif (in_array($k, ['home_blocks', 'menu'], true) && is_array($input[$k])) {
                $merged[$k] = array_values($input[$k]);
            } else {
                $merged[$k] = $input[$k];
            }
        }
        if (!in_array($merged['theme'] ?? '', self::ALLOWED_THEMES, true)) {
            $merged['theme'] = 'studio';
        }
        if (!in_array($merged['color_mode'] ?? '', self::ALLOWED_COLOR_MODES, true)) {
            $merged['color_mode'] = 'dark';
        }
        if (!in_array($merged['hosting']['mode'] ?? '', self::ALLOWED_HOSTING_MODES, true)) {
            $merged['hosting']['mode'] = 'local';
        }
        if (!in_array($merged['hosting']['protocol'] ?? '', self::ALLOWED_PROTOCOLS, true)) {
            $merged['hosting']['protocol'] = 'ftp';
        }
        $merged['hosting']['port'] = max(1, min(65535, (int)($merged['hosting']['port'] ?? 21)));
        $merged['hosting']['passive'] = (bool)($merged['hosting']['passive'] ?? true);
        $merged['hosting']['auto_publish'] = (bool)($merged['hosting']['auto_publish'] ?? false);
        $merged['allow_visitor_mode_toggle'] = (bool)($merged['allow_visitor_mode_toggle'] ?? true);
        // Keep only real multi-page Home blocks (hero, blog, team)
        $validHomeIds = ['hero', 'blog', 'team'];
        $cleanBlocks = [];
        $seen = [];
        foreach ((array)($merged['home_blocks'] ?? []) as $blk) {
            if (!is_array($blk)) {
                continue;
            }
            $bid = (string)($blk['id'] ?? '');
            if (in_array($bid, $validHomeIds, true) && !isset($seen[$bid])) {
                $cleanBlocks[] = $blk;
                $seen[$bid] = true;
            }
        }
        foreach ($defaults['home_blocks'] as $defBlk) {
            if (!isset($seen[$defBlk['id']])) {
                $cleanBlocks[] = $defBlk;
            }
        }
        $merged['home_blocks'] = $cleanBlocks;
        return $merged;
    }

    /** @param array<string, mixed> $config */
    public function saveConfig(Station $station, array $config): array
    {
        $current = $this->readConfig($station);
        // Preserve stored secrets if masked/empty in payload
        if (isset($config['hosting']) && is_array($config['hosting'])) {
            if (($config['hosting']['password'] ?? null) === '********') {
                $config['hosting']['password'] = $current['hosting']['password'] ?? '';
            }
            if (($config['hosting']['ssh_key'] ?? null) === '********') {
                $config['hosting']['ssh_key'] = $current['hosting']['ssh_key'] ?? '';
            }
        }
        if (isset($config['contact']) && is_array($config['contact'])) {
            if (($config['contact']['turnstile_secret_key'] ?? null) === '********') {
                $config['contact']['turnstile_secret_key'] = $current['contact']['turnstile_secret_key'] ?? '';
            }
        }
        $oldName = (string)($current['site_name'] ?? '');
        $oldSlogan = (string)($current['slogan'] ?? '');
        $merged = $this->mergeConfig($current, $config);
        if (isset($config['site_name']) && (string)$merged['site_name'] !== $oldName) {
            if (($merged['hero_title'] ?? '') === '' || ($merged['hero_title'] ?? '') === $oldName) {
                $merged['hero_title'] = $merged['site_name'];
            }
        }
        if (isset($config['slogan']) && (string)$merged['slogan'] !== $oldSlogan) {
            if (($merged['hero_subtitle'] ?? '') === '' || ($merged['hero_subtitle'] ?? '') === $oldSlogan) {
                $merged['hero_subtitle'] = $merged['slogan'];
            }
        }
        $this->writeJsonAtomic($this->getBaseDir($station) . '/config.json', $merged);
        // Keep only real multi-page Home blocks (hero, blog, team)
        $validHomeIds = ['hero', 'blog', 'team'];
        $cleanBlocks = [];
        $seen = [];
        foreach ((array)($merged['home_blocks'] ?? []) as $blk) {
            if (!is_array($blk)) {
                continue;
            }
            $bid = (string)($blk['id'] ?? '');
            if (in_array($bid, $validHomeIds, true) && !isset($seen[$bid])) {
                $cleanBlocks[] = $blk;
                $seen[$bid] = true;
            }
        }
        foreach ($defaults['home_blocks'] as $defBlk) {
            if (!isset($seen[$defBlk['id']])) {
                $cleanBlocks[] = $defBlk;
            }
        }
        $merged['home_blocks'] = $cleanBlocks;
        return $merged;
    }

    /** @return array<string, mixed> */
    public function maskSecrets(array $config): array
    {
        if (!empty($config['hosting']['password'])) {
            $config['hosting']['has_password'] = true;
            $config['hosting']['password'] = '********';
        } else {
            $config['hosting']['has_password'] = false;
        }
        if (!empty($config['hosting']['ssh_key'])) {
            $config['hosting']['has_ssh_key'] = true;
            $config['hosting']['ssh_key'] = '********';
        } else {
            $config['hosting']['has_ssh_key'] = false;
        }
        if (!empty($config['contact']['turnstile_secret_key'])) {
            $config['contact']['has_turnstile_secret'] = true;
            $config['contact']['turnstile_secret_key'] = '********';
        } else {
            $config['contact']['has_turnstile_secret'] = false;
        }
        return $config;
    }

    /** @return list<array<string, mixed>> */
    public function readPages(Station $station): array
    {
        $defaults = $this->getDefaultPages($station);
        $path = $this->getBaseDir($station) . '/pages.json';
        if (!is_file($path)) {
            return $defaults;
        }
        $raw = @file_get_contents($path);
        $decoded = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($decoded) || $decoded === []) {
            return $defaults;
        }
        $existingSlugs = [];
        foreach ($decoded as $p) {
            if (is_array($p) && !empty($p['slug'])) {
                $existingSlugs[(string)$p['slug']] = true;
            }
        }
        foreach ($defaults as $def) {
            if (!isset($existingSlugs[$def['slug']])) {
                $decoded[] = $def;
            }
        }
        return array_values($decoded);
    }

    /** @param list<array<string, mixed>> $pages */
    public function savePages(Station $station, array $pages): array
    {
        $clean = [];
        foreach ($pages as $p) {
            if (!is_array($p)) {
                continue;
            }
            $slug = self::slugify((string)($p['slug'] ?? $p['title'] ?? 'pagina'));
            $clean[] = [
                'id' => (string)($p['id'] ?? $slug),
                'slug' => $slug,
                'title' => trim((string)($p['title'] ?? 'Página')),
                'excerpt' => trim((string)($p['excerpt'] ?? '')),
                'content_html' => (string)($p['content_html'] ?? ''),
                'cover_image' => trim((string)($p['cover_image'] ?? '')),
                'system' => (bool)($p['system'] ?? false),
                'enabled' => (bool)($p['enabled'] ?? true),
            ];
        }
        $this->writeJsonAtomic($this->getBaseDir($station) . '/pages.json', $clean);
        return $clean;
    }

    /** @return list<array<string, mixed>> */
    public function readPosts(Station $station): array
    {
        $path = $this->getBaseDir($station) . '/posts.json';
        if (!is_file($path)) {
            return [];
        }
        $raw = @file_get_contents($path);
        $decoded = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($decoded)) {
            return [];
        }
        usort($decoded, static fn (array $a, array $b): int => strcmp((string)($b['published_at'] ?? ''), (string)($a['published_at'] ?? '')));
        return array_values($decoded);
    }

    /** @param list<array<string, mixed>> $posts */
    public function savePosts(Station $station, array $posts): array
    {
        usort($posts, static function (array $a, array $b): int {
            $fa = !empty($a['is_featured']) ? 1 : 0;
            $fb = !empty($b['is_featured']) ? 1 : 0;
            if ($fa !== $fb) {
                return $fb <=> $fa;
            }
            return strcmp((string)($b['published_at'] ?? ''), (string)($a['published_at'] ?? ''));
        });
        $this->writeJsonAtomic($this->getBaseDir($station) . '/posts.json', array_values($posts));
        return array_values($posts);
    }

    /** @return array<string, string> */
    public function readDeployManifest(Station $station): array
    {
        $path = $this->getBaseDir($station) . '/deploy-manifest.json';
        if (!is_file($path)) {
            return [];
        }
        $raw = @file_get_contents($path);
        $decoded = is_string($raw) ? json_decode($raw, true) : null;
        return is_array($decoded) ? $decoded : [];
    }

    /** @param array<string, string> $manifest */
    public function saveDeployManifest(Station $station, array $manifest): void
    {
        $this->writeJsonAtomic($this->getBaseDir($station) . '/deploy-manifest.json', $manifest);
    }

    public static function slugify(string $text): string
    {
        $text = rawurldecode(trim($text));
        $trans = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text);
        if (is_string($trans) && $trans !== '') {
            $text = $trans;
        }
        $text = strtolower($text);
        $text = (string)preg_replace('/[^a-z0-9]+/', '-', $text);
        $text = trim($text, '-');
        return $text !== '' ? substr($text, 0, 120) : 'item-' . substr(md5((string)microtime(true)), 0, 8);
    }

    private function writeJsonAtomic(string $path, mixed $data): void
    {
        $dir = dirname($path);
        $tmp = tempnam($dir, '.site-');
        if (false === $tmp) {
            throw new RuntimeException('Unable to create temp file in ' . $dir);
        }
        $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (false === $json || false === file_put_contents($tmp, $json) || !@rename($tmp, $path)) {
            @unlink($tmp);
            throw new RuntimeException('Unable to write ' . $path);
        }
        @chmod($path, 0600);
    }
}
