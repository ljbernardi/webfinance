<?php place($w, 'carteiras');
$now = static fn (int $qty): string => ($v = Gf\Quotes::value($quotes, $cur, $qty)) === null ? '' : money($v, $quotes['currency']) ?>
<p><a href="<?= u('carteiras', ['e' => $w['id']]) ?>">‹ <?= h('Carteiras') ?></a></p>
<h1><?= h('Custo de {cripto}', ['cripto' => e(Gf\Currency::label($cur))]) ?></h1>
<p><?= h('Custo de aquisição em reais, para o IRPF. É o custo médio de todas as carteiras desta criptomoeda no espaço.') ?></p>
<?php if ($all > 1): ?><nav class="tabs small" aria-label="<?= h('Criptomoeda') ?>"><?php foreach ($coins as $c): ?><a href="<?= u('cripto', ['e' => $w['id'], 'moeda' => $c]) ?>"<?= $c === $cur ? ' aria-current="page"' : '' ?>><?= e($c) ?></a><?php endforeach ?></nav><?php endif ?>
<?php if ($h['missing']): ?><p class="note bad"><?= h('Entradas sem custo informado: {n}. Elas contam como zero, então o custo está menor que o real.', ['n' => $h['missing']]) ?></p><?php endif ?>
<?php if ($form): ?>
<h2><?= h(($sale = Gf\CoinCost::column($form) === 'sale_cents') ? 'Informar valor da venda' : 'Informar custo') ?></h2>
<form method="post" action="<?= u('custo.salvar') ?>" class="form"><?= csrf() ?><?= hidden('e', $w['id']) ?><?= hidden('id', $form['id']) ?><?= hidden('version', $form['version']) ?>
<p><?= e(Gf\Ledger::describe(['cost_cents' => null, 'sale_cents' => null] + $form)) ?></p>
<?= field('cost', $sale ? 'Valor da venda em reais' : 'Custo de aquisição em reais', 'text', 'inputmode="decimal" maxlength="80" autocomplete="off" autofocus', $sale ? SALE_HINTS[$form['type']] : COST_HINTS[$form['currency'] === 'BRL' ? 'transferencia' : 'receita'], ($v = $form[$sale ? 'sale_cents' : 'cost_cents']) === null ? '' : Gf\Money::plain($v, 'BRL')) ?>
<p class="row"><button class="btn"><?= h('Salvar valor') ?></button> <a class="btn alt" href="<?= u('cripto', ['e' => $w['id'], 'moeda' => $cur]) ?>"><?= h('Cancelar') ?></a></p></form>
<?php endif ?>
<?= pdfButton() ?>
<div class="scroll"><table class="stack"><thead><tr><th><?= h('Situação de hoje') ?></th><th class="num"><?= h('Quantidade') ?></th><th class="num"><?= h('Custo de aquisição') ?></th><th class="num"><?= h('Valor atual') ?></th></tr></thead><tbody>
<?php foreach ($h['held'] as $k => $x): if ($x['qty'] === 0) { continue; } ?><tr><td><?= e($names[$k] ?? '') ?></td><td class="num<?= $x['qty'] < 0 ? ' neg' : '' ?>"><?= money($x['qty'], $cur) ?></td><td class="num"><?= money($x['cost'], 'BRL') ?></td><td class="num"><?= $now($x['qty']) ?></td></tr><?php endforeach ?>
<tr><td><strong><?= h('Total') ?></strong><?php if (($avg = Gf\CoinCost::average($h['cost'], $h['qty'])) !== null): ?> <span class="hint"><?= h('custo médio de {valor} por {moeda}', ['valor' => money($avg, 'BRL'), 'moeda' => e($cur)]) ?></span><?php endif ?></td><td class="num"><strong><?= money($h['qty'], $cur) ?></strong></td><td class="num"><strong><?= money($h['cost'], 'BRL') ?></strong></td><td class="num"><strong><?= $now($h['qty']) ?></strong></td></tr></tbody></table></div>
<?= quoteNote($quotes, [$cur]) ?>
<p><a href="<?= u('vendas', ['e' => $w['id']]) ?>"><?= h('Ver vendas por mês') ?></a></p>
<h2><?= h('Movimentos') ?></h2>
<?php if ($h['moves']): ?><div class="scroll"><table class="stack"><thead><tr><th><?= h('Data') ?></th><th><?= h('Descrição') ?></th><th class="num"><?= h('Quantidade') ?></th><th class="num"><?= h('Custo') ?></th><th class="num"><?= h('Saldo') ?></th><th class="num"><?= h('Custo do saldo') ?></th><th><span class="sr"><?= h('Ações') ?></span></th></tr></thead><tbody>
<?php foreach (array_reverse($h['moves']) as $m): ?><tr><td><?= day($m['date']) ?></td><td><?= e($m['description']) ?><?= $m['lacks'] ? ' <span class="tag">' . h('sem custo') . '</span>' : '' ?></td><td class="num"><?= $m['delta'] < 0 ? '− ' : '+ ' ?><?= money(abs($m['delta']), $cur) ?></td><td class="num"><?= $m['lacks'] ? '' : ($m['delta'] < 0 ? '− ' : '+ ') . money(abs($m['change']), 'BRL') ?></td><td class="num<?= $m['qty'] < 0 ? ' neg' : '' ?>"><?= money($m['qty'], $cur) ?></td><td class="num"><?= money($m['total'], 'BRL') ?></td>
<td class="acts"><?php if ($canEdit && $m['delta'] > 0): ?><a href="<?= $m['entry'] ? u('cripto', ['e' => $w['id'], 'moeda' => $cur, 'custo' => $m['entry']]) : u('carteiras', ['e' => $w['id'], 'editar' => $m['account']]) ?>"><?= h($m['lacks'] ? 'Informar custo' : 'Mudar custo') ?></a><?php elseif ($canEdit && $m['sale']): ?><a href="<?= u('cripto', ['e' => $w['id'], 'moeda' => $cur, 'custo' => $m['entry']]) ?>"><?= h('Valor da venda') ?></a><?php endif ?></td></tr><?php endforeach ?></tbody></table></div>
<?php else: ?><p><?= h('Nenhum movimento.') ?></p><?php endif ?>
<p class="hint"><?= h('A saída leva o custo médio do momento. Passar entre carteiras da mesma criptomoeda não muda o custo e não aparece aqui. Lançamentos pendentes ficam de fora.') ?></p>
<p class="hint"><?= h('O sistema não apura imposto sobre ganho na venda ou na troca de criptomoedas.') ?></p>
