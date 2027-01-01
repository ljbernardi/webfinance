<?php
declare(strict_types=1);

namespace Gf;

/**
 * Registros de uma tabela de um backup grande, abertos um por vez. Abrir o JSON inteiro gastaria várias vezes o tamanho
 * dele em memória, e um espaço com muitos lançamentos não poderia ser restaurado na hospedagem que o gravou.
 *
 * Só lê o formato exato que Backup::pack() grava. Como o arquivo pode ter sido alterado, cada registro tem limite de tamanho.
 *
 * @implements \IteratorAggregate<int,array<string,mixed>>
 */
final class BackupRows implements \IteratorAggregate, \Countable
{
    private const string TABLES = ',"tables":{';
    /** Objeto sem outros dentro, com qualquer texto entre aspas. */
    private const string ROW = '/\{(?:[^{}"]++|"(?:[^"\\\\]++|\\\\.)*+")*+\}/As';
    private const int MAX_ROW = 65_536;

    private function __construct(private readonly string $json, private readonly int $start, private readonly int $count)
    {
    }

    /**
     * O conteúdo do backup, com as tabelas prontas para percorrer, ou nulo se o formato é outro.
     *
     * @return array<string,mixed>|null
     */
    public static function split(string $json, int $max): ?array
    {
        $p = strpos($json, self::TABLES);
        $d = $p === false || $p > 5_000_000 || !Memory::fitsJson($head = substr($json, 0, $p) . '}') ? null : json_decode($head, true, 8);
        if (!is_array($d)) {
            return null;
        }
        $d['tables'] = [];
        $p += strlen(self::TABLES);
        do {
            if (!preg_match('/"(gf_[a-z_]{1,40})":\[/A', $json, $m, 0, $p) || isset($d['tables'][$m[1]])) {
                return null;
            }
            $start = $p += strlen($m[0]);
            $n = 0;
            while (($json[$p] ?? '') !== ']') {
                $size = self::size($json, $p);
                if ($size === null || --$max < 0) {
                    return null;
                }
                $n++;
                $p += $size;
                if (($json[$p] ?? '') === ',' && ($json[$p + 1] ?? '') === '{') {
                    $p++;
                } elseif (($json[$p] ?? '') !== ']') {
                    return null;
                }
            }
            $d['tables'][$m[1]] = new self($json, $start, $n);
            $p++;
        } while (($json[$p++] ?? '') === ',');
        return substr($json, $p - 1) === '}}' ? $d : null;
    }

    /** Tamanho do registro que começa neste ponto, ou nulo se não há um válido. */
    private static function size(string $json, int $at): ?int
    {
        return preg_match(self::ROW, $json, $m, 0, $at) === 1 && strlen($m[0]) <= self::MAX_ROW ? strlen($m[0]) : null;
    }

    public function count(): int
    {
        return $this->count;
    }

    public function getIterator(): \Generator
    {
        for ($i = 0, $p = $this->start; $i < $this->count; $i++) {
            $size = (int) self::size($this->json, $p);
            yield json_decode(substr($this->json, $p, $size), true, 3);
            $p += $size + 1;
        }
    }
}
