<?php
declare(strict_types=1);

namespace Gf;

/** PDF simples, em A4, com títulos, parágrafos e tabelas. */
final class Pdf extends \FPDF
{
    /** As mesmas cores das telas, no tema claro. */
    private const array TONES = ['receita' => [26, 80, 180], 'despesa' => [184, 38, 27], 'investimento' => [0, 112, 138],
        // Tons dos gráficos.
        'out' => [184, 38, 27], 'out2' => [209, 114, 107], 'out3' => [232, 183, 179], 'ink' => [27, 28, 31], 'grid' => [220, 222, 226], 'edge' => [125, 134, 156]];

    public function __construct(private readonly string $heading, private readonly string $space)
    {
        parent::__construct();
        $this->SetTitle($heading, true);
        $this->SetMargins(14, 14);
        $this->SetAutoPageBreak(true, 16);
        $this->AliasNbPages();
        $this->AddPage();
        $this->SetFont('Helvetica', 'B', 15);
        $this->MultiCell(0, 7, self::enc($heading));
        $this->SetFont('Helvetica', '', 9);
        $this->MultiCell(0, 5, self::enc("$space. " . t('Gerado em {data}.', ['data' => Lang::date(date('Y-m-d')) . date(' H:i')])));
    }

    /** As fontes do PDF usam Windows-1252, que cobre o português, o inglês e o espanhol. O que não existir nela vira "?". */
    private static function enc(string $s): string
    {
        // A troca por "?" é feita aqui porque a substituta da mbstring apagaria o que não existe na fonte.
        $s = (string) preg_replace('/[^\x00-\x7F\x{A0}-\x{FF}€‚ƒ„…†‡ˆ‰Š‹ŒŽ‘’“”•–—˜™š›œžŸ]/u', '?', $s);
        return mb_convert_encoding($s, 'Windows-1252', 'UTF-8');
    }

    public function Footer(): void
    {
        $this->SetY(-14);
        $this->SetFont('Helvetica', '', 8);
        $this->Cell(130, 5, $this->fit(self::enc("$this->heading, $this->space"), 130));
        $this->Cell(0, 5, self::enc(t('Página {n} de {total}', ['n' => $this->PageNo(), 'total' => '{nb}'])), 0, 1, 'R');
        $by = self::enc(t('Desenvolvido por {autor}', ['autor' => App::AUTHOR]));
        $this->Cell($this->GetStringWidth($by) + 2, 4, $by, 0, 0, 'L', false, App::AUTHOR_URL);
    }

    public function title(string $s): void
    {
        if ($this->GetY() > 255) {
            $this->AddPage();
        }
        $this->Ln(4);
        $this->SetFont('Helvetica', 'B', 11);
        $this->MultiCell(0, 6, self::enc(t($s)));
    }

    public function paragraph(string $s): void
    {
        $this->SetFont('Helvetica', '', 9);
        $this->MultiCell(0, 5, self::enc($s));
    }

    private function fit(string $s, float $w): string
    {
        if ($this->GetStringWidth($s) <= $w - 2) {
            return $s;
        }
        while ($s !== '' && $this->GetStringWidth($s . "\x85") > $w - 2) {
            $s = substr($s, 0, -1);
        }
        return $s . "\x85";
    }

    /** Quebra o texto nas palavras, ou no meio delas quando não couberem. @return non-empty-list<string> */
    private function lines(string $s, float $w): array
    {
        $out = [''];
        foreach (explode(' ', $s) as $word) {
            $last = array_key_last($out);
            $try = $out[$last] === '' ? $word : "$out[$last] $word";
            if ($this->GetStringWidth($try) <= $w) {
                $out[$last] = $try;
                continue;
            }
            if ($out[$last] !== '') {
                $out[++$last] = '';
            }
            foreach (str_split($word) as $ch) {
                if ($out[$last] !== '' && $this->GetStringWidth($out[$last] . $ch) > $w) {
                    $out[++$last] = '';
                }
                $out[$last] .= $ch;
            }
        }
        // Um registro não passa de uma página.
        return count($out) > 55 ? [...array_slice($out, 0, 55), "\x85"] : $out;
    }

    /** Gráficos em duas colunas. @param list<Chart> $charts */
    public function charts(array $charts): void
    {
        $w = 88;
        $k = $w / Chart::W;
        $h = Chart::H * $k;
        foreach (array_chunk($charts, 2) as $pair) {
            if ($this->GetY() + $h + 14 > 280) {
                $this->AddPage();
            }
            $top = $this->GetY() + 2;
            foreach ($pair as $i => $g) {
                $x = 14 + $i * ($w + 6);
                $this->SetFont('Helvetica', 'B', 9);
                $this->SetXY($x, $top);
                $this->Cell($w, 5, $this->fit(self::enc($g->title), $w));
                if (count($g->series) > 1) {
                    $this->SetFont('Helvetica', '', 7);
                    $at = $x + 1;
                    foreach (array_keys($g->series) as $n => $name) {
                        $this->SetFillColor(...self::TONES[$g->tones()[$n]]);
                        $this->Rect($at, $top + 6, 2.2, 2.2, 'F');
                        $this->Text($at + 3.2, $top + 8, self::enc($name));
                        $at += 7 + $this->GetStringWidth(self::enc($name));
                    }
                }
                $this->draw($g, $x, $top + 9, $k);
            }
            $this->SetXY(14, $top + $h + 11);
        }
        $this->SetLineWidth(0.2);
        $this->SetDrawColor(200);
    }

    private function draw(Chart $g, float $x, float $y, float $k): void
    {
        $this->SetFont('Helvetica', '', 6.5);
        foreach ($g->shapes() as $s) {
            [$a, $b] = [$x + $s[1] * $k, $y + $s[2] * $k];
            switch ($s[0]) {
                case 'line':
                    $this->SetDrawColor(...self::TONES[$s[5]]);
                    $this->SetLineWidth($s[6] * ($s[6] > 1 ? 0.22 : 0.15));
                    $this->Line($a, $b, $x + $s[3] * $k, $y + $s[4] * $k);
                    break;
                case 'rect':
                    $this->SetFillColor(...self::TONES[$s[5]]);
                    $this->Rect($a, $b, $s[3] * $k, $s[4] * $k, 'F');
                    break;
                case 'dot':
                    // A FPDF não desenha círculo. Um quadradinho serve de marcador.
                    $this->SetFillColor(...self::TONES[$s[4]]);
                    $r = $s[3] * $k * 0.8;
                    $this->Rect($a - $r, $b - $r, 2 * $r, 2 * $r, 'F');
                    break;
                default:
                    $text = self::enc($s[4]);
                    $w = $this->GetStringWidth($text);
                    $this->Text($a - ($s[3] === 'end' ? $w : $w / 2), $b, $text);
            }
        }
    }

    /**
     * Títulos em português, traduzidos aqui. Larguras em milímetros, 182 no total. Largura negativa alinha à direita.
     *
     * @param array<string,int> $cols título => largura
     * @param list<list<string|array{string,string}>> $rows uma célula pode vir com o tom dela
     * @param array<string,string> $tones título => receita, despesa ou investimento, ou sinal para decidir pelo + ou - de cada valor
     * @param bool $wrap quebra em linhas o que não couber, em vez de cortar
     */
    public function table(array $cols, array $rows, bool $lastBold = false, array $tones = [], bool $wrap = false): void
    {
        $head = array_map(t(...), array_keys($cols));
        $line = function (array $cells, string $style, bool $isHead = false) use ($cols, $tones, $wrap, $head, &$line): void {
            $this->SetFont('Helvetica', $style, 8);
            $own = array_map(static fn (string|array $c): string => is_array($c) ? $c[1] : '', $cells);
            $cells = array_map(static fn (string|array $c): string => is_array($c) ? $c[0] : $c, $cells);
            if ($wrap) {
                $split = [];
                foreach (array_values($cols) as $i => $w) {
                    $split[$i] = $this->lines(self::enc($cells[$i]), abs($w) - 2);
                }
                $n = max(array_map(count(...), $split));
                if (!$isHead && $this->GetY() + 1.5 + 4 * $n > 280 && $this->GetY() > 40) {
                    $this->AddPage();
                    $line($head, 'B', true);
                    $this->SetFont('Helvetica', $style, 8);
                }
                foreach (range(0, $n - 1) as $k) {
                    foreach (array_values($cols) as $i => $w) {
                        $this->SetTextColor(...self::TONES[$isHead ? '' : ($own[$i] ?: $tones[array_keys($cols)[$i]] ?? '')] ?? [0, 0, 0]);
                        $this->Cell(abs($w), $n === 1 ? 5.5 : ($k === $n - 1 ? 4.75 : 4), $split[$i][$k] ?? '', $k === $n - 1 ? 'B' : 0, 0, $w < 0 ? 'R' : 'L');
                    }
                    $this->Ln();
                }
                $this->SetTextColor(0);
                return;
            }
            foreach (array_values($cols) as $i => $w) {
                $tone = $isHead ? '' : ($own[$i] ?: $tones[array_keys($cols)[$i]] ?? '');
                $tone = $tone === 'sinal' ? (str_starts_with($cells[$i], '+') ? 'receita' : 'despesa') : $tone;
                $this->SetTextColor(...self::TONES[$tone] ?? [0, 0, 0]);
                $this->Cell(abs($w), 5.5, $this->fit(self::enc($cells[$i]), abs($w)), 'B', 0, $w < 0 ? 'R' : 'L');
            }
            $this->SetTextColor(0);
            $this->Ln();
        };
        $this->SetDrawColor(200);
        $line($head, 'B', true);
        foreach ($rows as $n => $r) {
            if (!$wrap && $this->GetY() > 274) {
                $this->AddPage();
                $line($head, 'B', true);
            }
            $line($r, $lastBold && $n === array_key_last($rows) ? 'B' : '');
        }
    }
}
