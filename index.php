<?php
declare(strict_types=1);

if (PHP_VERSION_ID < 80400) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Este sistema precisa do PHP 8.4 ou mais novo. No cPanel, altere em "Selecionar versão do PHP" ou "MultiPHP Manager".');
}
if (!is_file(__DIR__ . '/app/vendor/autoload.php')) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Arquivos incompletos. Envie o ZIP de instalação inteiro, e não só o código-fonte.');
}
require __DIR__ . '/app/vendor/autoload.php';

Gf\App::run();
