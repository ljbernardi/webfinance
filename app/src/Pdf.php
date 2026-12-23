<?php
declare(strict_types=1);

namespace Gf;

/** PDF simples, em A4, com títulos, parágrafos e tabelas. */
final class Pdf extends \FPDF
{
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
        $this->MultiCell(0, 5, self::enc("$space. Gerado em " . date('d/m/Y H:i') . '.'));
    }

    /** As fontes do PDF usam Windows-1252, que cobre o português. O que não existir nela vira "?". */
    private static function enc(string $s): string
    {
        return mb_convert_encoding($s, 'Windows-1252', 'UTF-8');
    }

    public function Footer(): void
    {
        $this->SetY(-11);
        $this->SetFont('Helvetica', '', 8);
        $this->Cell(130, 5, $this->fit(self::enc("$this->heading, $this->space"), 130));
        $this->Cell(0, 5, self::enc('Página ' . $this->PageNo() . ' de ') . '{nb}', 0, 0, 'R');
    }

    public function title(string $s): void
    {
        if ($this->GetY() > 255) {
            $this->AddPage();
        }
        $this->Ln(4);
        $this->SetFont('Helvetica', 'B', 11);
        $this->MultiCell(0, 6, self::enc($s));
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
     * Larguras em milímetros, 182 no total. Largura negativa alinha à direita.
     *
     * @param array<string,int> $cols título => largura
     * @param list<list<string>> $rows
     */
    public function table(array $cols, array $rows, bool $lastBold = false): void
    {
        $line = function (array $cells, string $style) use ($cols): void {
            $this->SetFont('Helvetica', $style, 8);
            foreach (array_values($cols) as $i => $w) {
                $this->Cell(abs($w), 5.5, $this->fit(self::enc($cells[$i]), abs($w)), 'B', 0, $w < 0 ? 'R' : 'L');
            }
            $this->Ln();
        };
        $this->SetDrawColor(200);
        $line(array_keys($cols), 'B');
        foreach ($rows as $n => $r) {
            if ($this->GetY() > 274) {
                $this->AddPage();
                $line(array_keys($cols), 'B');
            }
            $line($r, $lastBold && $n === array_key_last($rows) ? 'B' : '');
        }
    }
}
