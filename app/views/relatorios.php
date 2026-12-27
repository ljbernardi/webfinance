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
<nav class="tabs small" aria-label="<?= h('Tipo de relatório') ?>"><a href="<?= u('relatorios', ['e' => $w['id']]) ?>" aria-current="page"><?= h('Receitas e despesas') ?></a><a href="<?= u('irpf', ['e' => $w['id']]) ?>"><?= h('Resumo para o IRPF') ?></a></nav>
<h1><?= h('Relatórios') ?></h1>
<?php if ($error): ?><p class="note bad" role="alert"><?= e($error) ?></p><?php endif ?>
<?php if (count($currencies) > 1): ?><nav class="tabs small" aria-label="<?= h('Moeda') ?>"><?php foreach ($currencies as $c): ?><a href="<?= $link(['moeda' => $c, 'where' => '', 'pagina' => '']) ?>"<?= $c === $cur ? ' aria-current="page"' : '' ?> title="<?= e(Gf\Currency::label($c)) ?>"><?= e($c) ?></a><?php endforeach ?></nav>
<p class="hint"><?= h('O relatório é de uma moeda por vez, porque o sistema não converte valores.') ?></p><?php endif ?>
<p class="quick"><a href="<?= $link(['periodo' => 'mes', 'mes' => substr($now, 0, 7)]) ?>"><?= h('Este mês') ?></a><a href="<?= $link(['periodo' => 'mes', 'mes' => substr(Month::add($now, -1), 0, 7)]) ?>"><?= h('Mês passado') ?></a><a href="<?= $dates("$y-01-01", "$y-12-31") ?>"><?= h('Este ano') ?></a><a href="<?= $dates($y - 1 . '-01-01', $y - 1 . '-12-31') ?>"><?= h('Ano passado') ?></a><a href="<?= $dates($first, Month::today()) ?>"><?= h('Do início até hoje') ?></a></p>
<form method="get" action="index.php" class="form" id="relatorio"><?= hidden('r', 'relatorios') ?><?= hidden('e', $w['id']) ?><?= $q['moeda'] !== '' ? hidden('moeda', $q['moeda']) : '' ?>
<div class="pair"><?= select('periodo', 'Período', array_map(t(...), ['mes' => 'Um mês', 'datas' => 'Entre duas datas']), $q['periodo']) ?>
<div data-periodo="mes"><?= field('mes', 'Mês', 'month', 'placeholder="' . t('AAAA-MM') . '"', '', $q['mes']) ?></div>
<div data-periodo="datas"><?= field('de', 'De', 'date', '', '', $q['de']) ?></div><div data-periodo="datas"><?= field('ate', 'Até', 'date', '', '', $q['ate']) ?></div></div>
<div class="pair"><?= select('tipo', 'Tipo', array_map(t(...), ['' => 'Despesas e receitas', 'despesa' => 'Só despesas', 'receita' => 'Só receitas']), $q['tipo']) ?>
<div class="field"><label for="s-categoria"><?= h('Categoria') ?></label><select id="s-categoria" name="categoria"><option value=""><?= h('Todas') ?></option><?php foreach ($groups as $label => $k): ?><optgroup label="<?= h($label) ?>"><?php foreach ($categoryList as $c): if ($c['type'] === $k): ?><option value="<?= $c['id'] ?>"<?= $c['id'] === $q['categoria'] ? ' selected' : '' ?>><?= e($c['name']) ?></option><?php endif; endforeach ?></optgroup><?php endforeach ?></select></div>
<?= field('texto', 'Descrição contém', 'text', 'maxlength="120"', '', $q['texto']) ?></div>
<div class="pair"><?= where($accounts, $cards, $q['where'], 'Todos', '') ?><?= select('pessoa', 'Pessoa', options($people, 'Todas'), (string) $q['pessoa']) ?>
<?= select('cartao', 'Compras no cartão contam', array_map(t(...), ['fatura' => 'No vencimento da fatura', 'compra' => 'Na data da compra']), $q['cartao']) ?></div>
<p class="row"><button class="btn"><?= h('Ver relatório') ?></button> <a class="btn alt" href="<?= u('relatorios', ['e' => $w['id']]) ?>"><?= h('Limpar filtros') ?></a></p></form>

<h2><?= $q['periodo'] === 'mes' ? e(ucfirst(Month::label($q['de']))) : h('De {de} a {ate}', ['de' => day($q['de']), 'ate' => day($q['ate'])]) ?><?= $q['moeda'] !== '' ? ', ' . e(Gf\Currency::label($cur)) : '' ?></h2>
<dl class="figures">
<?php if ($q['tipo'] !== 'despesa'): ?><div<?= $q['tipo'] ? ' class="main"' : '' ?>><dt><?= h('Receitas') ?></dt><dd class="in"><?= money($totals['inflow'], $cur) ?></dd></div><?php endif ?>
<?php if ($q['tipo'] !== 'receita'): ?><div<?= $q['tipo'] ? ' class="main"' : '' ?>><dt><?= h('Despesas') ?></dt><dd class="out"><?= money($totals['outflow'], $cur) ?></dd></div><?php endif ?>
<?php if ($q['tipo'] === ''): ?><div class="main"><dt><?= h('Receitas menos despesas') ?></dt><dd><?= money($result, $cur) ?></dd></div><?php endif ?>
<div><dt><?= h('Lançamentos') ?></dt><dd><?= $totals['n'] ?></dd></div></dl>
<?php if ($totals['pending_in'] || $totals['pending_out']): ?><p class="hint"><?= h('Inclui valores ainda pendentes:') ?> <?= implode(', ', array_filter([$totals['pending_in'] ? h('{valor} a receber', ['valor' => '<span class="in">' . money($totals['pending_in'], $cur) . '</span>']) : '', $totals['pending_out'] ? h('{valor} a pagar', ['valor' => '<span class="out">' . money($totals['pending_out'], $cur) . '</span>']) : ''])) ?>.</p><?php endif ?>
<?php if ($totals['voucher_in'] || $totals['voucher_out']): ?><p class="hint"><?= h('Inclui o vale-alimentação: {entrou} de depósitos e {saiu} de compras.', ['entrou' => money($totals['voucher_in'], $cur), 'saiu' => money($totals['voucher_out'], $cur)]) ?> <?= h('Na tela do mês ele fica separado.') ?></p><?php endif ?>

<?php if ($totals['n']): ?><p class="row"><a class="btn alt" href="<?= $link([], 'relatorios.csv') ?>"><?= h('Baixar CSV') ?></a><a class="btn alt" href="<?= $link([], 'relatorios.pdf') ?>"><?= h('Baixar PDF') ?></a></p><?php endif ?>
<?php if (!$totals['n']): ?><p><?= h('Nenhum lançamento com estes filtros.') ?></p><?php else: ?>
<?php $sums = static function (string $title, array $list, callable $name) use ($q, $cur): void { ?>
<h2><?= h($title) ?></h2>
<div class="scroll"><table class="tight"><thead><tr><th><?= h('Nome') ?></th><th class="num extra"><?= h('Lançamentos') ?></th><?php if ($q['tipo'] !== 'despesa'): ?><th class="num"><?= h('Receitas') ?></th><?php endif ?><?php if ($q['tipo'] !== 'receita'): ?><th class="num"><?= h('Despesas') ?></th><?php endif ?></tr></thead><tbody>
<?php foreach ($list as $x): ?><tr><td><?= $name($x) ?></td><td class="num extra"><?= $x['n'] ?></td><?php if ($q['tipo'] !== 'despesa'): ?><td class="num in"><?= money($x['inflow'], $cur) ?></td><?php endif ?><?php if ($q['tipo'] !== 'receita'): ?><td class="num out"><?= money($x['outflow'], $cur) ?></td><?php endif ?></tr><?php endforeach ?></tbody></table></div>
<?php }; ?>
<?php if (count($years) > 1) { $sums('Por ano', $years, static fn (array $x): string => '<a href="' . $dates($x['year'] . '-01-01', $x['year'] . '-12-31') . '">' . $x['year'] . '</a>'); } ?>
<?php if (count($months) > 1): ?><?php $top = (int) max(array_map(static fn (array $x): int => max((int) $x['inflow'], (int) $x['outflow']), $months)); ?><h2><?= h('Por mês') ?></h2>
<div class="scroll"><table class="tight"><thead><tr><th><?= h('Mês') ?></th><th class="wide-bar"><span class="sr"><?= h('Comparação') ?></span></th><?php if ($q['tipo'] !== 'despesa'): ?><th class="num"><?= h('Receitas') ?></th><?php endif ?><?php if ($q['tipo'] !== 'receita'): ?><th class="num"><?= h('Despesas') ?></th><?php endif ?><?php if ($q['tipo'] === ''): ?><th class="num"><?= h('Diferença') ?></th><?php endif ?></tr></thead><tbody>
<?php foreach ($months as $x): ?><tr><td><a href="<?= $link(['periodo' => 'mes', 'mes' => substr($x['month'], 0, 7)]) ?>"><?= e(Month::label($x['month'])) ?></a></td><td class="wide-bar"><?= $q['tipo'] !== 'despesa' ? bar((int) $x['inflow'], $top, 'in') : '' ?><?= $q['tipo'] !== 'receita' ? bar((int) $x['outflow'], $top, 'out') : '' ?></td><?php if ($q['tipo'] !== 'despesa'): ?><td class="num in"><?= money($x['inflow'], $cur) ?></td><?php endif ?><?php if ($q['tipo'] !== 'receita'): ?><td class="num out"><?= money($x['outflow'], $cur) ?></td><?php endif ?><?php if ($q['tipo'] === ''): ?><td class="num"><?= money($x['inflow'] - $x['outflow'], $cur) ?></td><?php endif ?></tr><?php endforeach ?></tbody></table></div><?php endif ?>

<?php foreach ($groups as $label => $k): $list = array_filter($categories, static fn (array $c): bool => $c['kind'] === $k); if ($list): $all = $totals[$k === 'receita' ? 'inflow' : 'outflow']; $top = (int) max(array_column($list, 'cents')); ?>
<h2><?= h("$label por categoria") ?></h2>
<div class="scroll"><table class="tight"><thead><tr><th><?= h('Categoria') ?></th><th class="num extra"><?= h('Lançamentos') ?></th><th class="num"><?= h('Total') ?></th><th class="wide-bar"><span class="sr"><?= h('Proporção') ?></span></th><th class="num"><?= h('Parte do total') ?></th></tr></thead><tbody>
<?php foreach ($list as $c): ?><tr><td><?php if ($c['category_id']): ?><a href="<?= $link(['categoria' => $c['category_id']]) ?>"><?= e($c['category']) ?></a><?php else: ?><?= e($c['category']) ?><?php endif ?></td><td class="num extra"><?= $c['n'] ?></td><td class="num <?= $k === 'receita' ? 'in' : 'out' ?>"><?= money($c['cents'], $cur) ?></td><td class="wide-bar"><?= bar((int) $c['cents'], $top, $k === 'receita' ? 'in' : 'out') ?></td><td class="num"><?= $all > 0 && $c['cents'] >= 0 ? Gf\Lang::number($c['cents'] * 100 / $all, 1) . '%' : '' ?></td></tr><?php endforeach ?></tbody></table></div>
<?php endif; endforeach ?>

<?php $sums('Por conta e cartão', $places, static fn (array $x): string => e($x['is_card'] ? t('Cartão {nome}', ['nome' => $x['name']]) : $x['name'])); ?>
<?php if (count($persons) > 1) { $sums('Por pessoa', $persons, static fn (array $x): string => e($x['name'])); } ?>

<h2><?= h('Lançamentos') ?></h2>
<div class="scroll"><table class="entries"><thead><tr><th><?= h('Data') ?></th><th><?= h('Descrição') ?></th><th><?= h('Categoria') ?></th><th><?= h('Onde') ?></th><th><?= h('Pessoa') ?></th><th class="num"><?= h('Valor') ?></th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr><td><?= dayIn($r['day'], substr($q['de'], 0, 4) === substr($q['ate'], 0, 4) ? substr($q['ate'], 0, 4) : '-') ?></td>
<td><?php if ($r['loan_id']): ?><a href="<?= u('emprestimo', ['e' => $w['id'], 'id' => $r['loan_id']]) ?>"><?= h('Juros:') ?> <?= e($r['description']) ?></a><?php elseif ($canEdit): ?><a href="<?= u('lancamento', ['e' => $w['id'], 'id' => $r['id']]) ?>"><?= e($r['description']) ?></a><?php else: ?><?= e($r['description']) ?><?php endif ?><?= $r['parts'] ? ' <span class="tag">' . e($r['part']) . '/' . e($r['parts']) . '</span>' : '' ?><?= $r['paid'] ? '' : ' <span class="tag">' . h('pendente') . '</span>' ?><?= $r['cents'] < 0 ? ' <span class="tag">' . h('estorno') . '</span>' : '' ?></td>
<td><?= e($r['category'] ?? '') ?></td><td><?= e($r['account'] ?? $r['card']) ?></td><td><?= e($r['person'] ?? '') ?></td>
<td class="num"><span class="<?= $r['kind'] === 'receita' || $r['cents'] < 0 ? 'in' : 'out' ?>"><?= $r['kind'] === 'receita' || $r['cents'] < 0 ? '+ ' : '− ' ?><?= money(abs((int) $r['cents']), $cur) ?></span></td></tr><?php endforeach ?></tbody></table></div>
<?php if ($pages > 1): ?><p class="row"><?php if ($page > 1): ?><a href="<?= $link(['pagina' => $page - 1]) ?>"><?= h('Página anterior') ?></a><?php endif ?><span><?= h('Página {n} de {total}', ['n' => $page, 'total' => $pages]) ?></span><?php if ($page < $pages): ?><a href="<?= $link(['pagina' => $page + 1]) ?>"><?= h('Próxima página') ?></a><?php endif ?></p><?php endif ?>
<?php endif ?>
<p class="hint"><?= h('Transferências, pagamentos de fatura, investimentos e o valor principal de empréstimos não entram, porque não são receita nem despesa.') ?></p>
