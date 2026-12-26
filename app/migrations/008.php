<?php
declare(strict_types=1);

// Categorias padrão aparecem no idioma de cada pessoa. std guarda o nome padrão; vazio, a categoria é personalizada.
$sql = [
    'ALTER TABLE gf_categories ADD COLUMN IF NOT EXISTS std VARCHAR(60) NULL',
    'ALTER TABLE gf_categories ADD UNIQUE KEY IF NOT EXISTS std (workspace_id, type, std)',
];
// O nome em português vem primeiro. Se o espaço tiver o mesmo nome em dois idiomas, a segunda fica personalizada.
foreach (array_keys(Gf\Lang::NAMES) as $lang) {
    foreach (['receita', 'despesa'] as $type) {
        foreach (Gf\Categories::names($type) as $std) {
            $name = Gf\Lang::in($lang, $std);
            $sql[] = "UPDATE IGNORE gf_categories SET std = '$std' WHERE type = '$type' AND std IS NULL AND name = '$name'";
        }
    }
}

return $sql;
