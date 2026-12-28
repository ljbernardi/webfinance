<?php
declare(strict_types=1);

namespace Gf;

/** PDF simples, em A4, com títulos, parágrafos e tabelas. */
final class Pdf extends \FPDF
{
    /** As mesmas cores das telas, no tema claro. */
    private const array TONES = ['receita' => [26, 80, 180], 'despesa' => [184, 38, 27], 'investimento' => [0, 112, 138]];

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

    /**
     * Títulos em português, traduzidos aqui. Larguras em milímetros, 182 no total. Largura negativa alinha à direita.
     *
     * @param array<string,int> $cols título => largura
     * @param list<list<string>> $rows
     * @param array<string,string> $tones título => receita, despesa ou investimento, ou sinal para decidir pelo + ou - de cada valor
     */
    public function table(array $cols, array $rows, bool $lastBold = false, array $tones = []): void
    {
        $line = function (array $cells, string $style, bool $head = false) use ($cols, $tones): void {
            $this->SetFont('Helvetica', $style, 8);
            foreach (array_values($cols) as $i => $w) {
                $tone = $head ? '' : $tones[array_keys($cols)[$i]] ?? '';
                $tone = $tone === 'sinal' ? (str_starts_with($cells[$i], '+') ? 'receita' : 'despesa') : $tone;
                $this->SetTextColor(...self::TONES[$tone] ?? [0, 0, 0]);
                $this->Cell(abs($w), 5.5, $this->fit(self::enc($cells[$i]), abs($w)), 'B', 0, $w < 0 ? 'R' : 'L');
            }
            $this->SetTextColor(0);
            $this->Ln();
        };
        $this->SetDrawColor(200);
        $line(array_map(t(...), array_keys($cols)), 'B', true);
        foreach ($rows as $n => $r) {
            if ($this->GetY() > 274) {
                $this->AddPage();
                $line(array_map(t(...), array_keys($cols)), 'B', true);
            }
            $line($r, $lastBold && $n === array_key_last($rows) ? 'B' : '');
        }
    }
}
