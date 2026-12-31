<?php
declare(strict_types=1);

namespace Gf;

/**
 * Gráficos simples ao longo do tempo, em barras empilhadas ou em linha. O desenho é uma lista de formas em unidades
 * próprias, que vira SVG na tela e a mesma figura no PDF.
 */
final class Chart
{
    public const int W = 360;
    public const int H = 180;
    private const int LEFT = 44;
    private const int RIGHT = 6;
    private const int TOP = 8;
    private const int BOTTOM = 22;

    /**
     * @param string $title já no idioma da pessoa
     * @param list<string> $labels um por período, no eixo
     * @param list<string> $names o período por extenso
     * @param array<string,list<float|null>> $series legenda => um valor por período; nulo é sem dado
     * @param \Closure(float):string $format valor por extenso, com a unidade
     */
    public function __construct(public readonly string $title, private readonly array $labels, public readonly array $names, public readonly array $series,
        public readonly \Closure $format, private readonly bool $line = false, private readonly string $tone = 'out')
    {
    }

    /** Cor de cada série, da mais forte para a mais fraca. @return list<string> */
    public function tones(): array
    {
        return $this->line ? [$this->tone] : array_slice(['out', 'out2', 'out3'], 0, count($this->series));
    }

    /** Fundo, topo e passo do eixo, em números redondos. @return array{float,float,float} */
    private function scale(): array
    {
        $all = $this->line ? array_filter(array_merge(...array_values($this->series)), static fn (?float $v): bool => $v !== null) : array_map(fn (int $i): float => $this->total($i), array_keys($this->labels));
        $max = max($all);
        // A linha mostra variação, então não precisa começar do zero. A barra precisa.
        $min = $this->line ? min($all) : 0.0;
        $span = $max - $min ?: ($max ?: 1.0);
        $raw = $span / 3;
        $mag = 10 ** floor(log10($raw));
        $step = $mag * array_find([1, 2, 2.5, 5, 10], static fn (int|float $s): bool => $s * $mag >= $raw * 0.9999);
        $low = $this->line ? max(0.0, floor($min / $step) * $step) : 0.0;
        $top = ceil($max / $step - 1e-9) * $step;
        return [$low, $top > $low ? $top : $low + $step, $step];
    }

    private function total(int $i): float
    {
        return array_sum(array_map(static fn (array $s): float => $s[$i] ?? 0.0, $this->series));
    }

    /** O período por extenso com os valores dele. */
    public function read(int $i): string
    {
        $parts = [];
        foreach ($this->series as $name => $s) {
            if (($s[$i] ?? null) !== null) {
                $parts[] = (count($this->series) > 1 ? "$name " : '') . ($this->format)($s[$i]);
            }
        }
        if (count($parts) > 1) {
            $parts[] = t('Total') . ' ' . ($this->format)($this->total($i));
        }
        return $this->names[$i] . ': ' . ($parts ? implode(', ', $parts) : t('sem dados'));
    }

    /** O período mais novo com algum valor. */
    public function last(): int
    {
        return array_find(array_reverse(array_keys($this->labels)), fn (int $i): bool => array_any($this->series, static fn (array $s): bool => ($s[$i] ?? null) !== null)) ?? 0;
    }

    /** Faixa de cada período, para a leitura do valor. @return list<array{float,float}> x e largura */
    public function bands(): array
    {
        $w = (self::W - self::LEFT - self::RIGHT) / count($this->labels);
        return array_map(static fn (int $i): array => [self::LEFT + $i * $w, $w], array_keys($this->labels));
    }

    /** @return list<array{string,mixed...}> line x1 y1 x2 y2 cor largura; rect x y w h cor; dot x y raio cor; text x y âncora texto */
    public function shapes(): array
    {
        [$low, $top, $step] = $this->scale();
        $base = self::H - self::BOTTOM;
        $y = static fn (float $v): float => $base - ($v - $low) / ($top - $low) * ($base - self::TOP);
        $out = [];
        $decimals = $step >= 1 && fmod($step, 1.0) === 0.0 ? 0 : max(1, (int) -floor(log10($step)) + (int) (fmod($step / 10 ** floor(log10($step)), 1.0) > 0.01));
        for ($v = $low; $v <= $top + $step / 100; $v += $step) {
            $out[] = ['line', self::LEFT, $y($v), self::W - self::RIGHT, $y($v), $v <= $low ? 'edge' : 'grid', 1];
            $out[] = ['text', self::LEFT - 5, $y($v) + 3.5, 'end', Lang::number($v, $decimals)];
        }
        $n = count($this->labels);
        $each = (int) ceil($n / 12);
        $last = null;
        foreach ($this->bands() as $i => [$x, $w]) {
            $mid = $x + $w / 2;
            // Conta a partir do fim, para o período mais novo ter sempre o nome.
            if (($n - 1 - $i) % $each === 0) {
                $out[] = ['text', $mid, self::H - 7, 'middle', $this->labels[$i]];
            }
            if ($this->line) {
                $v = array_values($this->series)[0][$i];
                if ($v === null) {
                    continue;
                }
                if ($last) {
                    $out[] = ['line', $last[0], $last[1], $mid, $y($v), $this->tone, 2];
                }
                $last = [$mid, $y($v)];
                $out[] = ['dot', $mid, $y($v), $n > 24 ? 2 : 3.5, $this->tone];
                continue;
            }
            $at = $base;
            $bar = min(24, $w * 0.68);
            foreach (array_values($this->series) as $k => $s) {
                $h = $base - $y($s[$i] ?? 0.0);
                if ($h > 0) {
                    // O vão separa os pedaços empilhados.
                    $gap = $at < $base ? min(1.5, $h / 2) : 0;
                    $out[] = ['rect', $mid - $bar / 2, $at - $h, $bar, $h - $gap, $this->tones()[$k]];
                    $at -= $h;
                }
            }
        }
        return $out;
    }

    public function svg(): string
    {
        $n = static fn (int|float $v): string => rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.');
        $e = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
        $out = '';
        foreach ($this->shapes() as $s) {
            $out .= match ($s[0]) {
                'line' => "<line x1=\"{$n($s[1])}\" y1=\"{$n($s[2])}\" x2=\"{$n($s[3])}\" y2=\"{$n($s[4])}\" class=\"s-$s[5]\" stroke-width=\"$s[6]\"/>",
                'rect' => "<rect x=\"{$n($s[1])}\" y=\"{$n($s[2])}\" width=\"{$n($s[3])}\" height=\"{$n($s[4])}\" class=\"f-$s[5]\"/>",
                'dot' => "<circle cx=\"{$n($s[1])}\" cy=\"{$n($s[2])}\" r=\"$s[3]\" class=\"f-$s[4]\"/>",
                'text' => "<text x=\"{$n($s[1])}\" y=\"{$n($s[2])}\" text-anchor=\"$s[3]\">{$e($s[4])}</text>",
            };
        }
        foreach ($this->bands() as $i => [$x, $w]) {
            $out .= "<rect x=\"{$n($x)}\" y=\"0\" width=\"{$n($w)}\" height=\"" . self::H . "\" class=\"hit\" data-t=\"{$e($this->read($i))}\"/>";
        }
        return '<svg class="chart" viewBox="0 0 ' . self::W . ' ' . self::H . '" role="img" aria-label="' . $e($this->title) . '">' . $out . '</svg>';
    }
}
