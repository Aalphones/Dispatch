<?php

declare(strict_types=1);

use Dispatch\Util\Env;

return [
    'base_url' => Env::get('DISPATCH_BASE_URL'),
    'app_dir' => __DIR__,
    'storage_dir' => __DIR__ . '/storage',
    'web_root' => Env::get('DISPATCH_WEB_ROOT') ?: dirname(__DIR__),
    // Namen der obersten Ebene, die der Builder nie beschreibt (ADR-001).
    'reserved_top_level' => ['card', 'api', 'backend', 'scanner', 'garage', 'garage-app', 'tresor', 'tresor-app', 'dispatch', 'dispatch-app', '.htaccess', '.well-known'],
    // ADR-014: der Builder schreibt und löscht nur unter diesen Namen der obersten Ebene.
    'builder_top_level' => [
        'index.html', '404.html', 'feed.xml', 'sitemap.xml', 'robots.txt', 'favicon.ico', 'seite', 'artikel', 'kategorie',
        'kategorien', 'tag', 'suche', 'vorschau', 'anmelden', 'ueber', 'impressum', 'datenschutz', 'assets', 'media',
    ],
    // Formvorgaben und Betriebsmodi: nur hier änderbar, nie per Service (SettingService → not_changeable).
    'form_rules' => [
        'min_sources' => 3,
        'min_sources_deep' => 5,
        'min_words' => 600,
        'min_words_deep' => 1200,
        'require_cover' => true,
        'require_image_license' => true,
        // Bilder im Text ohne Titelbild, gestaffelt nach Wörtern: bis 500 → 1, bis 1200 → 3, darüber 5.
        'min_inline_images' => [
            ['up_to_words' => 500, 'images' => 1],
            ['up_to_words' => 1200, 'images' => 3],
            ['up_to_words' => null, 'images' => 5],
        ],
        'min_cover_width' => 1600,
    ],
    'media' => [
        'max_bytes' => 50 * 1024 * 1024,
        'max_megapixels' => 50,
        'variant_widths' => [480, 800, 1200, 1600, 2000],
        'jpeg_quality' => 82,
        'webp_quality' => 80,
    ],
    // allow_private nur lokal (dev.env.example), auf Strato nie gesetzt.
    'http' => [
        'connect_timeout' => 5,
        'timeout' => 20,
        'max_redirects' => 4,
        'allow_private' => Env::get('DISPATCH_ALLOW_PRIVATE_IPS') === '1',
    ],
    // OAuth 2.1 für KI-Apps (ADR-024, jede App per CIMD: ADR-025).
    'oauth' => [
        'cimd_max_bytes' => 65536,
        'cimd_cache_seconds' => 86400,
        // Eigener HttpClient für CIMD; Claude wartet höchstens 10 s.
        'http' => ['connect_timeout' => 3, 'timeout' => 4, 'max_redirects' => 0],
        'request_seconds' => 600,               // Anfrage bis zur Zustimmung
        'code_seconds' => 300,
        'access_seconds' => 3600,
        'refresh_seconds' => 5184000,           // 60 Tage, bei jeder Erneuerung neu
        'grace_seconds' => 30,
        'default_scopes' => ['blog:read', 'blog:write'],
        'manual_redirect_uris' => ['https://claude.ai/api/mcp/auth_callback'],
    ],
    // Redaktionsquote (ADR-037): gerechnet auf der Hauptkategorie der primären Kategorie, in jedem Fenster aufeinanderfolgender Artikel.
    'quota' => [
        'window' => 4,
        'capped_main' => 'gaming-sammelkarten',
        'capped_max' => 1,
        'required_main' => 'geschichte',
        'required_min' => 1,
    ],
    'publish_mode' => 'review',
    'stats_enabled' => true,
    // Anfragen, die zu diesem User-Agent-Muster passen (oder keinen haben), zählen nicht.
    'stats_bot_pattern' => '/bot|crawl|spider|slurp|preview|headless|lighthouse|curl|wget|python|httpclient|java\//i',
];
