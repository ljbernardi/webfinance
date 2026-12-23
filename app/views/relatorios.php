<?php
use Gf\{Month, Report};
$link = static fn (array $x, string $route = 'relatorios'): string => u($route, ['e' => $w['id']] + array_filter($x + $q, static fn (mixed $v): bool => $v !== '' && $v !== 0));
$dates = static fn (string $from, string $to): string => $link(['periodo' => 'datas', 'de' => $from, 'ate' => $to]);
$now = Month::current();
$y = (int) substr($now, 0, 4);
$pages = (int) ceil($totals['n'] / Report::PAGE);
$result = $totals['inflow'] - $totals['outflow'];
$groups = ['Despesas' => 'despesa', 'Receitas' => 'receita'];
?>
<?php place($w, 'relatorios') ?>
<nav class="tabs small" aria-label="Tipo de relatório"><a href="<?= u('relatorios', ['e' => $w['id']]) ?>" aria-current="page">Receitas e despesas</a><a href="<?= u('irpf', ['e' => $w['id']]) ?>">Resumo para o IRPF</a></nav>
<h1>Relatórios</h1>
<?php if ($error): ?><p class="note bad" role="alert"><?= e($error) ?></p><?php endif ?>
<p class="quick"><a href="<?= $link(['periodo' => 'mes', 'mes' => substr($now, 0, 7)]) ?>">Este mês</a><a href="<?= $link(['periodo' => 'mes', 'mes' => substr(Month::add($now, -1), 0, 7)]) ?>">Mês passado</a><a href="<?= $dates("$y-01-01", "$y-12-31") ?>">Este ano</a><a href="<?= $dates($y - 1 . '-01-01', $y - 1 . '-12-31') ?>">Ano passado</a><a href="<?= $dates($first, Month::today()) ?>">Do início até hoje</a></p>
<form method="get" action="index.php" class="form" id="relatorio"><?= hidden('r', 'relatorios') ?><?= hidden('e', $w['id']) ?>
<div class="pair"><?= select('periodo', 'Período', ['mes' => 'Um mês', 'datas' => 'Entre duas datas'], $q['periodo']) ?>
<div data-periodo="mes"><?= field('mes', 'Mês', 'month', 'placeholder="AAAA-MM"', '', $q['mes']) ?></div>
<div data-periodo="datas"><?= field('de', 'De', 'date', '', '', $q['de']) ?></div><div data-periodo="datas"><?= field('ate', 'Até', 'date', '', '', $q['ate']) ?></div></div>
<div class="pair"><?= select('tipo', 'Tipo', ['' => 'Despesas e receitas', 'despesa' => 'Só despesas', 'receita' => 'Só receitas'], $q['tipo']) ?>
<div class="field"><label for="s-categoria">Categoria</label><select id="s-categoria" name="categoria"><option value="">Todas</option><?php foreach ($groups as $label => $k): ?><optgroup label="<?= $label ?>"><?php foreach ($categoryList as $c): if ($c['type'] === $k): ?><option value="<?= $c['id'] ?>"<?= $c['id'] === $q['categoria'] ? ' selected' : '' ?>><?= e($c['name']) ?></option><?php endif; endforeach ?></optgroup><?php endforeach ?></select></div>
<?= field('texto', 'Descrição contém', 'text', 'maxlength="120"', '', $q['texto']) ?></div>
<div class="pair"><?= where($accounts, $cards, $q['where'], 'Todos', '') ?><?= select('pessoa', 'Pessoa', options($people, 'Todas'), (string) $q['pessoa']) ?>
<?= select('cartao', 'Compras no cartão contam', ['fatura' => 'No vencimento da fatura', 'compra' => 'Na data da compra'], $q['cartao']) ?></div>
<p class="row"><button class="btn">Ver relatório</button> <a class="btn alt" href="<?= u('relatorios', ['e' => $w['id']]) ?>">Limpar filtros</a></p></form>

<h2><?= $q['periodo'] === 'mes' ? e(ucfirst(Month::label($q['de']))) : 'De ' . day($q['de']) . ' a ' . day($q['ate']) ?></h2>
<dl class="figures">
<?php if ($q['tipo'] !== 'despesa'): ?><div<?= $q['tipo'] ? ' class="main"' : '' ?>><dt>Receitas</dt><dd class="in"><?= money($totals['inflow']) ?></dd></div><?php endif ?>
<?php if ($q['tipo'] !== 'receita'): ?><div<?= $q['tipo'] ? ' class="main"' : '' ?>><dt>Despesas</dt><dd class="out"><?= money($totals['outflow']) ?></dd></div><?php endif ?>
<?php if ($q['tipo'] === ''): ?><div class="main"><dt>Receitas menos despesas</dt><dd><?= money($result) ?></dd></div><?php endif ?>
<div><dt>Lançamentos</dt><dd><?= $totals['n'] ?></dd></div></dl>
<?php if ($totals['pending_in'] || $totals['pending_out']): ?><p class="hint">Inclui valores ainda pendentes: <?= implode(' e ', array_filter([$totals['pending_in'] ? '<span class="in">' . money($totals['pending_in']) . '</span> a receber' : '', $totals['pending_out'] ? '<span class="out">' . money($totals['pending_out']) . '</span> a pagar' : ''])) ?>.</p><?php endif ?>

<?php if ($totals['n']): ?><p class="row"><a class="btn alt" href="<?= $link([], 'relatorios.csv') ?>">Baixar CSV</a><a class="btn alt" href="<?= $link([], 'relatorios.pdf') ?>">Baixar PDF</a></p><?php endif ?>
<?php if (!$totals['n']): ?><p>Nenhum lançamento com estes filtros.</p><?php else: ?>
<?php $sums = static function (string $title, array $list, callable $name) use ($q): void { ?>
<h2><?= $title ?></h2>
<div class="scroll"><table><thead><tr><th>Nome</th><th class="num">Lançamentos</th><?php if ($q['tipo'] !== 'despesa'): ?><th class="num">Receitas</th><?php endif ?><?php if ($q['tipo'] !== 'receita'): ?><th class="num">Despesas</th><?php endif ?></tr></thead><tbody>
<?php foreach ($list as $x): ?><tr><td><?= $name($x) ?></td><td class="num"><?= $x['n'] ?></td><?php if ($q['tipo'] !== 'despesa'): ?><td class="num in"><?= money($x['inflow']) ?></td><?php endif ?><?php if ($q['tipo'] !== 'receita'): ?><td class="num out"><?= money($x['outflow']) ?></td><?php endif ?></tr><?php endforeach ?></tbody></table></div>
<?php }; ?>
<?php if (count($years) > 1) { $sums('Por ano', $years, static fn (array $x): string => '<a href="' . $dates($x['year'] . '-01-01', $x['year'] . '-12-31') . '">' . $x['year'] . '</a>'); } ?>
<?php if (count($months) > 1): ?><?php $top = (int) max(array_map(static fn (array $x): int => max((int) $x['inflow'], (int) $x['outflow']), $months)); ?><h2>Por mês</h2>
<div class="scroll"><table><thead><tr><th>Mês</th><th class="wide-bar"><span class="sr">Comparação</span></th><?php if ($q['tipo'] !== 'despesa'): ?><th class="num">Receitas</th><?php endif ?><?php if ($q['tipo'] !== 'receita'): ?><th class="num">Despesas</th><?php endif ?><?php if ($q['tipo'] === ''): ?><th class="num">Diferença</th><?php endif ?></tr></thead><tbody>
<?php foreach ($months as $x): ?><tr><td><a href="<?= $link(['periodo' => 'mes', 'mes' => substr($x['month'], 0, 7)]) ?>"><?= e(Month::label($x['month'])) ?></a></td><td class="wide-bar"><?= $q['tipo'] !== 'despesa' ? bar((int) $x['inflow'], $top, 'in') : '' ?><?= $q['tipo'] !== 'receita' ? bar((int) $x['outflow'], $top, 'out') : '' ?></td><?php if ($q['tipo'] !== 'despesa'): ?><td class="num in"><?= money($x['inflow']) ?></td><?php endif ?><?php if ($q['tipo'] !== 'receita'): ?><td class="num out"><?= money($x['outflow']) ?></td><?php endif ?><?php if ($q['tipo'] === ''): ?><td class="num"><?= money($x['inflow'] - $x['outflow']) ?></td><?php endif ?></tr><?php endforeach ?></tbody></table></div><?php endif ?>

<?php foreach ($groups as $label => $k): $list = array_filter($categories, static fn (array $c): bool => $c['kind'] === $k); if ($list): $all = $totals[$k === 'receita' ? 'inflow' : 'outflow']; $top = (int) max(array_column($list, 'cents')); ?>
<h2><?= $label ?> por categoria</h2>
<div class="scroll"><table><thead><tr><th>Categoria</th><th class="num">Lançamentos</th><th class="num">Total</th><th class="wide-bar"><span class="sr">Proporção</span></th><th class="num">Parte do total</th></tr></thead><tbody>
<?php foreach ($list as $c): ?><tr><td><?php if ($c['category_id']): ?><a href="<?= $link(['categoria' => $c['category_id']]) ?>"><?= e($c['category']) ?></a><?php else: ?><?= e($c['category']) ?><?php endif ?></td><td class="num"><?= $c['n'] ?></td><td class="num <?= $k === 'receita' ? 'in' : 'out' ?>"><?= money($c['cents']) ?></td><td class="wide-bar"><?= bar((int) $c['cents'], $top, $k === 'receita' ? 'in' : 'out') ?></td><td class="num"><?= $all > 0 && $c['cents'] >= 0 ? number_format($c['cents'] * 100 / $all, 1, ',', '.') . '%' : '' ?></td></tr><?php endforeach ?></tbody></table></div>
<?php endif; endforeach ?>

<?php $sums('Por conta e cartão', $places, static fn (array $x): string => e(($x['is_card'] ? 'Cartão ' : '') . $x['name'])); ?>
<?php if (count($persons) > 1) { $sums('Por pessoa', $persons, static fn (array $x): string => e($x['name'])); } ?>

<h2>Lançamentos</h2>
<div class="scroll"><table class="entries"><thead><tr><th>Data</th><th>Descrição</th><th>Categoria</th><th>Onde</th><th>Pessoa</th><th class="num">Valor</th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr><td><?= dayIn($r['day'], substr($q['de'], 0, 4) === substr($q['ate'], 0, 4) ? substr($q['ate'], 0, 4) : '-') ?></td>
<td><?php if ($r['loan_id']): ?><a href="<?= u('emprestimo', ['e' => $w['id'], 'id' => $r['loan_id']]) ?>">Juros: <?= e($r['description']) ?></a><?php elseif ($canEdit): ?><a href="<?= u('lancamento', ['e' => $w['id'], 'id' => $r['id']]) ?>"><?= e($r['description']) ?></a><?php else: ?><?= e($r['description']) ?><?php endif ?><?= $r['parts'] ? ' <span class="tag">' . e($r['part']) . '/' . e($r['parts']) . '</span>' : '' ?><?= $r['paid'] ? '' : ' <span class="tag">pendente</span>' ?><?= $r['cents'] < 0 ? ' <span class="tag">estorno</span>' : '' ?></td>
<td><?= e($r['category'] ?? '') ?></td><td><?= e($r['account'] ?? $r['card']) ?></td><td><?= e($r['person'] ?? '') ?></td>
<td class="num"><span class="<?= $r['kind'] === 'receita' || $r['cents'] < 0 ? 'in' : 'out' ?>"><?= $r['kind'] === 'receita' || $r['cents'] < 0 ? '+ ' : '− ' ?><?= money(abs((int) $r['cents'])) ?></span></td></tr><?php endforeach ?></tbody></table></div>
<?php if ($pages > 1): ?><p class="row"><?php if ($page > 1): ?><a href="<?= $link(['pagina' => $page - 1]) ?>">Página anterior</a><?php endif ?><span>Página <?= $page ?> de <?= $pages ?></span><?php if ($page < $pages): ?><a href="<?= $link(['pagina' => $page + 1]) ?>">Próxima página</a><?php endif ?></p><?php endif ?>
<?php endif ?>
<p class="hint">Transferências, pagamentos de fatura, investimentos e o valor principal de empréstimos não entram, porque não são receita nem despesa.</p>
