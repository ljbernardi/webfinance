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
    exit('Arquivos incompletos. Falta a pasta app/vendor. Envie o ZIP inteiro ou, se usa o Git do cPanel, clique em Update from Remote.');
}
require __DIR__ . '/app/vendor/autoload.php';

// Cada versão do PHP tem a sua lista de extensões, então trocar de versão pode desligar alguma.
if ($missing = Gf\App::missingExtensions()) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Faltam extensões do PHP: ' . implode(', ', $missing) . '. Ative no painel da hospedagem, na lista da versão do PHP em uso (no cPanel, "Selecionar versão do PHP"). Se o painel já mostra como ativa, o PHP não está carregando a extensão: avise o suporte da hospedagem.');
}

Gf\App::run();
