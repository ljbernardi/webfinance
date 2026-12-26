<?php
declare(strict_types=1);

namespace Gf\Controllers;

use Gf\{Lang, Request};

/** Dados para instalar o sistema na tela inicial do celular ou do computador. */
final class AppController
{
    public function manifest(): void
    {
        $base = Request::basePath();
        header('Content-Type: application/manifest+json; charset=utf-8');
        echo json_encode([
            'id' => $base, 'start_url' => $base . 'index.php', 'scope' => $base, 'display' => 'standalone',
            'name' => t('Gerenciador Financeiro'), 'short_name' => t('Financeiro'), 'lang' => Lang::TAGS[Lang::now()],
            'background_color' => '#ffffff', 'theme_color' => '#22386f', 'categories' => ['finance'],
            'icons' => [
                ['src' => $base . 'assets/icone-192.png', 'sizes' => '192x192', 'type' => 'image/png'],
                ['src' => $base . 'assets/icone-512.png', 'sizes' => '512x512', 'type' => 'image/png'],
                ['src' => $base . 'assets/icone-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
            ],
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
