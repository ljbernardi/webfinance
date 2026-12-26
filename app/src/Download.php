<?php
declare(strict_types=1);

namespace Gf;

/** Envio de arquivos gerados na hora. Nada fica gravado no servidor. */
final class Download
{
    public static function send(string $name, string $type, string $body): void
    {
        $name = trim((string) preg_replace('/[^A-Za-z0-9.\-]+/', '-', $name), '-.');
        header("Content-Type: $type");
        header("Content-Disposition: attachment; filename=\"$name\"");
        header('Content-Length: ' . strlen($body));
        echo $body;
    }

    /** CSV no formato que o Excel abre direto: vírgula entre as colunas em inglês, ponto e vírgula nos outros idiomas. @param list<list<string>> $rows */
    public static function csv(array $rows): string
    {
        $out = "\u{FEFF}";
        foreach ($rows as $r) {
            $out .= implode(Lang::now() === 'en' ? ',' : ';', array_map(static fn (string $v): string => '"' . str_replace('"', '""', $v) . '"', $r)) . "\r\n";
        }
        return $out;
    }

    /** Texto digitado por alguém. O apóstrofo impede o Excel de executar como fórmula. */
    public static function text(?string $v): string
    {
        $v ??= '';
        return preg_match('/^\s*[=+\-@\t\r]/u', $v) ? "'$v" : $v;
    }
}
