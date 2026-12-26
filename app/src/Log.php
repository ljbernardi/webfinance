<?php
declare(strict_types=1);

namespace Gf;

final class Log
{
    /** Registra sem os argumentos das funções, que poderiam conter senhas. */
    public static function error(\Throwable $e): string
    {
        $id = strtoupper(bin2hex(random_bytes(4)));
        $line = sprintf("[%s] %s %s: %s em %s:%d\n", gmdate('c'), $id, $e::class,
            str_replace(["\r", "\n", '<?'], ' ', $e->getMessage()), basename($e->getFile()), $e->getLine());
        $f = dirname(__DIR__) . '/storage/logs/erros-' . gmdate('Y-m') . '.php';
        if (!is_dir(dirname($f))) {
            @mkdir(dirname($f), 0700, true);
        }
        // O início em PHP impede a leitura pelo navegador mesmo sem o .htaccess.
        @file_put_contents($f, (is_file($f) ? '' : "<?php http_response_code(404); exit; ?>\n") . $line, FILE_APPEND | LOCK_EX);
        return $id;
    }
}
