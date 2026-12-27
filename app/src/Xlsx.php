<?php
declare(strict_types=1);

namespace Gf;

/**
 * Leitor mínimo de arquivos .xlsx: devolve só os valores das células, sem fórmulas nem formatação.
 * O arquivo vem de fora, então tudo tem limite de tamanho e nenhuma entidade ou referência externa é aceita.
 */
final class Xlsx
{
    private const int MAX_FILE = 10_000_000;
    private const int MAX_PART = 30_000_000;
    private const int MAX_CELLS = 400_000;

    /** @var array<string,array{int,int,int,int}> nome => [método, tamanho comprimido, tamanho, posição] */
    private array $parts = [];
    /** @var list<string> */
    private array $strings = [];
    private int $cells = 0;
    /** Fórmulas sem o resultado gravado. */
    public int $uncalculated = 0;

    public function __construct(private readonly string $raw)
    {
        if (!extension_loaded('xmlreader') || !function_exists('gzinflate')) {
            throw new UserError('A hospedagem está sem a extensão xmlreader do PHP. Ative no cPanel, em Select PHP Version, para importar planilhas.');
        }
        Memory::raise();
        if (strlen($raw) > self::MAX_FILE) {
            throw new UserError('A planilha passa de 10 MB.');
        }
        $this->directory();
        if (!isset($this->parts['xl/workbook.xml'])) {
            throw self::bad();
        }
        if (isset($this->parts['xl/sharedStrings.xml'])) {
            $this->readStrings();
        }
    }

    private static function tooBig(): UserError
    {
        return new UserError('A planilha é grande demais para importar.');
    }

    private static function bad(): UserError
    {
        return new UserError('Não consegui ler este arquivo. Envie uma planilha .xlsx sem senha, salva pelo Excel ou pelo LibreOffice.');
    }

    /** Lê o índice do ZIP. */
    private function directory(): void
    {
        $end = strrpos($this->raw, "PK\5\6");
        if (!str_starts_with($this->raw, "PK\3\4") || $end === false || strlen($this->raw) < $end + 22) {
            throw self::bad();
        }
        $e = unpack('vcount/Vsize/Vpos', $this->raw, $end + 10);
        $p = $e['pos'];
        for ($i = 0; $i < $e['count']; $i++) {
            if (substr($this->raw, $p, 4) !== "PK\1\2" || strlen($this->raw) < $p + 46) {
                throw self::bad();
            }
            $h = unpack('vflags/vmethod/x8/Vpacked/Vsize/vname/vextra/vcomment/x8/Vpos', $this->raw, $p + 8);
            if ($h['flags'] & 1) {
                throw self::bad();
            }
            $this->parts[substr($this->raw, $p + 46, $h['name'])] = [$h['method'], $h['packed'], $h['size'], $h['pos']];
            $p += 46 + $h['name'] + $h['extra'] + $h['comment'];
        }
    }

    private function part(string $name): string
    {
        [$method, $packed, $size, $pos] = $this->parts[$name] ?? throw self::bad();
        $max = min(self::MAX_PART, intdiv(Memory::free(), 3));
        if ($size > $max) {
            throw self::tooBig();
        }
        if (substr($this->raw, $pos, 4) !== "PK\3\4" || strlen($this->raw) < $pos + 30) {
            throw self::bad();
        }
        $h = unpack('vname/vextra', $this->raw, $pos + 26);
        $data = substr($this->raw, $pos + 30 + $h['name'] + $h['extra'], $packed);
        if ($method === 8) {
            // O limite vale para o tamanho real, não para o declarado.
            $data = @gzinflate($data, $max);
        } elseif ($method !== 0) {
            $data = false;
        }
        if ($data === false || $data === '') {
            throw self::bad();
        }
        return $data;
    }

    /** Percorre os elementos de uma parte, recusando DOCTYPE. */
    private function walk(string $name, callable $fn): void
    {
        $x = new \XMLReader();
        $before = libxml_use_internal_errors(true);
        libxml_clear_errors();
        try {
            if (!$x->XML($this->part($name), null, LIBXML_NONET)) {
                throw self::bad();
            }
            for ($n = 1; $x->read(); $n++) {
                if ($n % 1000 === 0 && Memory::half()) {
                    throw self::tooBig();
                }
                if ($x->nodeType === \XMLReader::DOC_TYPE) {
                    throw self::bad();
                }
                $fn($x);
            }
            // Um arquivo cortado para no meio sem avisar, e a importação ficaria incompleta.
            foreach (libxml_get_errors() as $e) {
                if ($e->level >= LIBXML_ERR_ERROR) {
                    throw self::bad();
                }
            }
        } finally {
            $x->close();
            libxml_clear_errors();
            libxml_use_internal_errors($before);
        }
    }

    private function readStrings(): void
    {
        $now = '';
        $in = $phonetic = false;
        $this->walk('xl/sharedStrings.xml', function (\XMLReader $x) use (&$now, &$in, &$phonetic): void {
            if ($x->nodeType === \XMLReader::ELEMENT) {
                match ($x->localName) {
                    'si' => $now = '',
                    't' => $in = !$phonetic && !$x->isEmptyElement,
                    'rPh' => $phonetic = true,
                    default => null,
                };
                if ($x->localName === 'si' && $x->isEmptyElement) {
                    $this->strings[] = '';
                }
            } elseif ($x->nodeType === \XMLReader::END_ELEMENT) {
                match ($x->localName) {
                    'si' => $this->strings[] = $now,
                    't' => $in = false,
                    'rPh' => $phonetic = false,
                    default => null,
                };
            } elseif ($in) {
                $now .= $x->value;
            }
        });
    }

    /** @return array<string,string> nome da aba => arquivo dela dentro da planilha */
    public function sheets(): array
    {
        $files = [];
        $this->walk('xl/_rels/workbook.xml.rels', static function (\XMLReader $x) use (&$files): void {
            if ($x->nodeType === \XMLReader::ELEMENT && $x->localName === 'Relationship') {
                $t = (string) $x->getAttribute('Target');
                $files[(string) $x->getAttribute('Id')] = str_starts_with($t, '/') ? substr($t, 1) : "xl/$t";
            }
        });
        $out = [];
        $this->walk('xl/workbook.xml', static function (\XMLReader $x) use (&$out, $files): void {
            if ($x->nodeType === \XMLReader::ELEMENT && $x->localName === 'sheet') {
                $id = $x->getAttributeNs('id', 'http://schemas.openxmlformats.org/officeDocument/2006/relationships');
                if (isset($files[$id])) {
                    $out[(string) $x->getAttribute('name')] = $files[$id];
                }
            }
        });
        return $out;
    }

    /** @return array<int,array<int,string|float>> linha => coluna (a partir de 1) => valor */
    public function cells(string $file): array
    {
        $out = [];
        $row = $col = 0;
        $type = $value = '';
        $in = $formula = false;
        $this->walk($file, function (\XMLReader $x) use (&$out, &$row, &$col, &$type, &$value, &$in, &$formula): void {
            if ($x->nodeType === \XMLReader::ELEMENT) {
                if ($x->localName === 'row') {
                    $row = (int) $x->getAttribute('r') ?: $row + 1;
                    $col = 0;
                } elseif ($x->localName === 'c') {
                    $ref = (string) $x->getAttribute('r');
                    if (preg_match('/^([A-Z]{1,3})\d+$/', $ref, $m)) {
                        $col = 0;
                        foreach (str_split($m[1]) as $l) {
                            $col = $col * 26 + ord($l) - 64;
                        }
                    } else {
                        $col++;
                    }
                    $type = (string) $x->getAttribute('t');
                    $value = '';
                    $formula = false;
                } elseif ($x->localName === 'v' || $x->localName === 't') {
                    $in = !$x->isEmptyElement;
                } elseif ($x->localName === 'f') {
                    $formula = true;
                }
            } elseif ($x->nodeType === \XMLReader::END_ELEMENT) {
                if ($x->localName === 'v' || $x->localName === 't') {
                    $in = false;
                } elseif ($x->localName === 'c') {
                    if ($value === '') {
                        $this->uncalculated += (int) ($formula && $type !== 'str');
                        return;
                    }
                    if (++$this->cells > self::MAX_CELLS) {
                        throw self::tooBig();
                    }
                    $v = match ($type) {
                        's' => $this->strings[(int) $value] ?? '',
                        'str', 'inlineStr' => $value,
                        'e', 'b' => '',
                        default => is_numeric($value) ? (float) $value : '',
                    };
                    if (is_string($v)) {
                        $v = trim((string) preg_replace('/[\p{Cc}\p{Zs}\x{202A}-\x{202E}\x{2066}-\x{2069}]+/u', ' ', $v));
                    }
                    if ($v !== '') {
                        $out[$row][$col] = $v;
                    }
                }
            } elseif ($in) {
                $value .= $x->value;
            }
        });
        return $out;
    }

    /** Data de uma célula, guardada pelo Excel como número de dias. */
    public static function date(mixed $v): ?string
    {
        return is_float($v) && $v >= 36526 && $v < 73051 ? new \DateTimeImmutable('1899-12-30')->modify('+' . (int) $v . ' days')->format('Y-m-d') : null;
    }
}
