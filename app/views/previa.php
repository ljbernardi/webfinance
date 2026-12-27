<?php
use Gf\Month;
$targets = ['' => 'Entrada ou saída comum', 'previdencia' => 'Investimento: previdência', 'consorcio' => 'Investimento: consórcio', 'renda_fixa' => 'Investimento: renda fixa', 'acoes' => 'Investimento: ações', 'fundo' => 'Investimento: fundo', 'outro' => 'Investimento: outro', 'emprestimo' => 'Empréstimo', 'ajuste' => 'Ajuste de saldo'];
$diff = array_filter($plan['months'], static fn (array $x): bool => abs($x['got'] - $x['extra'] - $x['sheet']) > 5);
$total = count($plan['months']);
?>
<?php place($w, 'espaco') ?>
<h1><?= h('Prévia da importação') ?></h1>
<p><?= h('Nada foi gravado ainda. São <strong>{n}</strong> lançamentos, de {de} a {ate}.', ['n' => count($plan['entries']), 'de' => e(Month::label(array_key_first($plan['months']))), 'ate' => e(Month::label(array_key_last($plan['months'])))]) ?> <?= $plan['loans'] ? h('Há também {n} empréstimos.', ['n' => count($plan['loans'])]) . ' ' : '' ?><?= h('O saldo final confere em <strong>{certos} de {total}</strong> meses.', ['certos' => $total - count($diff), 'total' => $total]) ?></p>
<?php if ($error): ?><p class="note bad" role="alert"><?= e($error) ?></p><?php endif ?>
<?php if ($used): ?><p class="note bad"><?= h('Este espaço já tem {n} lançamentos. O que também estiver na planilha vai ficar repetido.', ['n' => $used]) ?></p><?php endif ?>
<?php if ($diff): ?><p class="note bad"><?= h('Meses com diferença:') ?> <?= e(implode(', ', array_map(Month::label(...), array_keys($diff)))) ?>.</p><?php endif ?>
<div class="scroll"><table class="stack"><thead><tr><th><?= h('Ano') ?></th><th class="num"><?= h('Lançamentos') ?></th><th class="num"><?= h('Entradas') ?></th><th class="num"><?= h('Saídas') ?></th><th class="num"><?= h('Investido menos resgates') ?></th></tr></thead><tbody>
<?php foreach ($plan['years'] as $y => $x): ?><tr><td><?= e($y) ?></td><td class="num"><?= $x['n'] ?></td><td class="num in"><?= money($x['in'], 'BRL') ?></td><td class="num out"><?= money($x['out'], 'BRL') ?></td><td class="num inv"><?= money($x['invested'], 'BRL') ?></td></tr><?php endforeach ?></tbody></table></div>
<p class="hint"><?= h('Anos depois de {ano} mostram só as parcelas do cartão que ainda faltam.', ['ano' => substr(Month::current(), 0, 4)]) ?></p>

<form method="post" action="<?= u('importar.gravar') ?>"><?= csrf() ?><?= hidden('e', $w['id']) ?><?= hidden('id', $i['id']) ?>
<h2><?= h('Conta e cartões') ?></h2>
<div class="form"><?= field('account', 'Nome da conta', 'text', 'required maxlength="60"', '', $account) ?>
<?php $n = 0; foreach ($cards as $c): ?><div class="pair"><?= field("cn$n", 'Nome do cartão', 'text', 'required maxlength="60"', '', $c['name']) ?><?= field("cf$n", 'Dia em que fecha', 'number', 'required min="1" max="31"', '', (string) $c['closing']) ?><?= field("cv$n", 'Dia em que vence', 'number', 'required min="1" max="31"', '', (string) $c['due']) ?></div><?php $n++; endforeach ?>
<?php if ($cards): ?><p class="hint"><?= h('A planilha não informa os dias do cartão. Troque os valores acima pelos da sua fatura.') ?></p><?php endif ?></div>

<?php $doubts = array_filter($data['months'], static fn (array $m): bool => (bool) $m['doubts']); if ($doubts): ?>
<h2><?= h('Linhas em dúvida') ?></h2>
<p><?= h('Estas linhas têm valor, mas não entraram no saldo da planilha. Marque só as que aconteceram de verdade. Se marcar, um ajuste no mês seguinte mantém o saldo igual ao da planilha.') ?></p>
<div class="scroll"><table class="stack"><thead><tr><th><?= h('Incluir') ?></th><th><?= h('Mês') ?></th><th><?= h('Descrição') ?></th><th class="num"><?= h('Crédito') ?></th><th class="num"><?= h('Débito') ?></th></tr></thead><tbody>
<?php foreach ($doubts as $m => $x): foreach ($x['doubts'] as $j => $r): $f = 'd' . str_replace('-', '', $m) . "_$j"; ?><tr><td><input type="checkbox" name="<?= $f ?>" value="1" aria-label="<?= h('Incluir {linha}', ['linha' => e($r['desc'] ?: t('sem descrição'))]) ?>"<?= in_array("$m:$j", $accepted, true) ? ' checked' : '' ?>></td><td><?= e(Month::label($m)) ?></td><td><?= e($r['desc'] ?: ($r['cat'] ?: t('sem descrição'))) ?></td><td class="num in"><?= $r['in'] ? money($r['in'], 'BRL') : '' ?></td><td class="num out"><?= $r['out'] ? money($r['out'], 'BRL') : '' ?></td></tr><?php endforeach; endforeach ?></tbody></table></div><?php endif ?>

<?php if ($groups): ?><h2><?= h('Investimentos, empréstimos e ajustes') ?></h2>
<p><?= h('Estes itens não contam como entrada nem saída. Confira o destino. Para juntar linhas no mesmo investimento, use o mesmo nome.') ?></p>
<div class="scroll"><table class="stack"><thead><tr><th><?= h('Na planilha') ?></th><th class="num"><?= h('Linhas') ?></th><th class="num"><?= h('Crédito') ?></th><th class="num"><?= h('Débito') ?></th><th><?= h('Tratar como') ?></th><th><?= h('Nome do investimento') ?></th></tr></thead><tbody>
<?php foreach ($groups as $n => $g): ?><tr><td><?= e($g['desc']) ?></td><td class="num"><?= $g['n'] ?></td><td class="num"><?= money($g['in'], 'BRL') ?></td><td class="num"><?= money($g['out'], 'BRL') ?></td>
<td><select name="g<?= $n ?>" class="wide" aria-label="<?= h('Destino de {linha}', ['linha' => e($g['desc'])]) ?>"><?php foreach ($targets as $k => $t): ?><option value="<?= $k ?>"<?= $k === $g['to'] ? ' selected' : '' ?>><?= e(t($t)) ?></option><?php endforeach ?></select></td>
<td><input name="n<?= $n ?>" class="wide" value="<?= e($g['name']) ?>" maxlength="60" aria-label="<?= h('Nome do investimento de {linha}', ['linha' => e($g['desc'])]) ?>"></td></tr><?php endforeach ?></tbody></table></div><?php endif ?>

<h2><?= h('Categorias') ?></h2>
<p><?= h('Linhas sem categoria receberam a de outra linha com a mesma descrição ou uma sugestão pela descrição.') ?></p>
<div class="scroll"><table class="stack"><thead><tr><th><?= h('Na planilha') ?></th><th><?= h('Tipo') ?></th><th class="num"><?= h('Linhas') ?></th><th class="num"><?= h('Total') ?></th><th><?= h('No sistema') ?></th></tr></thead><tbody>
<?php foreach ($plan['labels'] as $k => $l): ?><tr><td><?= e($l['label']) ?></td><td><?= h($l['type'] === 'receita' ? 'Receita' : 'Despesa') ?></td><td class="num"><?= $l['n'] ?></td><td class="num <?= $l['type'] === 'receita' ? 'in' : 'out' ?>"><?= money($l['cents'], 'BRL') ?></td>
<td><select name="<?= $l['field'] ?>" class="wide" aria-label="<?= h('Categoria para {linha}', ['linha' => e($l['label'])]) ?>"><option value="0"><?= h('Criar esta categoria') ?></option><?php foreach ($all as $c): if ($c['type'] === $l['type']): ?><option value="<?= $c['id'] ?>"<?= $c['id'] === $categories[$k] ? ' selected' : '' ?>><?= e($c['name']) ?></option><?php endif; endforeach ?></select></td></tr><?php endforeach ?></tbody></table></div>

<?php if ($plan['notes']): ?><details><summary><?= h('{n} problemas encontrados na planilha e como serão tratados', ['n' => count($plan['notes'])]) ?></summary><ul><?php foreach ($plan['notes'] as $t): ?><li><?= e($t) ?></li><?php endforeach ?></ul></details><?php endif ?>
<p class="hint"><?= h('A planilha não tem o dia das compras, então os lançamentos entram no dia 1º de cada mês. Os do mês atual entram como pendentes.') ?></p>
<p class="row"><button class="btn"><?= h('Importar') ?></button> <button class="btn alt" name="recalc" value="1" formnovalidate><?= h('Recalcular prévia') ?></button></p></form>
<form method="post" action="<?= u('importar.cancelar') ?>" data-confirm="<?= h('Descartar esta prévia?') ?>"><?= csrf() ?><?= hidden('e', $w['id']) ?><button class="link danger"><?= h('Descartar prévia') ?></button></form>
