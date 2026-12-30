<?php
declare(strict_types=1);

namespace Gf\Controllers;

use Gf\{App, HttpError, Lang, Manual, Request, View};

final class AppController
{
    /** Mesma lista de LICENCAS.txt: nome, uso, licença e endereço. */
    private const array LIBRARIES = [
        ['PHPMailer', 'Envio de e-mails', 'LGPL-2.1', 'https://github.com/PHPMailer/PHPMailer'],
        ['chillerlan/php-qrcode', 'QR code da verificação em duas etapas', 'MIT, Apache-2.0', 'https://github.com/chillerlan/php-qrcode'],
        ['chillerlan/php-settings-container', 'Configuração do gerador de QR code', 'MIT', 'https://github.com/chillerlan/php-settings-container'],
        ['FPDF', 'Relatórios em PDF', 'MIT', 'https://github.com/Setasign/FPDF'],
        ['symfony/polyfill-mbstring', 'Textos com acentos em servidores sem a extensão mbstring', 'MIT', 'https://github.com/symfony/polyfill-mbstring'],
        ['Composer', 'Carregamento das bibliotecas', 'MIT', 'https://github.com/composer/composer'],
        ['Archivo', 'Fonte dos textos', 'OFL-1.1', 'https://github.com/Omnibus-Type/Archivo'],
    ];

    public function about(): void
    {
        View::show('sobre', t('Sobre'), ['libraries' => self::LIBRARIES]);
    }

    public function manual(): void
    {
        $m = Manual::read(Lang::now());
        View::show('manual', t('Manual'), $m['sections'] ? $m : throw HttpError::notFound());
    }

    /** Abre o manual no assunto da tela em que a pessoa clicou em Ajuda. */
    public function help(): void
    {
        $id = Manual::anchor(Request::query('de'), Lang::now());
        header('Location: ' . App::url('manual') . ($id === null ? '' : '#' . rawurlencode($id)), true, 303);
    }

    /** Dados para instalar o sistema na tela inicial do celular ou do computador. */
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
