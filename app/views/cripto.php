<?php place($w, 'carteiras') ?>
<p><a href="<?= u('carteiras', ['e' => $w['id']]) ?>">‹ <?= h('Carteiras') ?></a></p>
<h1><?= h('Custo de {cripto}', ['cripto' => e(Gf\Currency::label($cur))]) ?></h1>
<p><?= h('Custo de aquisição em reais, para o IRPF. É o custo médio de todas as carteiras desta criptomoeda no espaço.') ?></p>
<?php if ($all > 1): ?><nav class="tabs small" aria-label="<?= h('Criptomoeda') ?>"><?php foreach ($coins as $c): ?><a href="<?= u('cripto', ['e' => $w['id'], 'moeda' => $c]) ?>"<?= $c === $cur ? ' aria-current="page"' : '' ?>><?= e($c) ?></a><?php endforeach ?></nav><?php endif ?>
<?php if ($h['missing']): ?><p class="note bad"><?= h('Entradas sem custo informado: {n}. Elas contam como zero, então o custo está menor que o real.', ['n' => $h['missing']]) ?></p><?php endif ?>
<?php if ($form): ?>
<h2><?= h('Informar custo') ?></h2>
<form method="post" action="<?= u('custo.salvar') ?>" class="form"><?= csrf() ?><?= hidden('e', $w['id']) ?><?= hidden('id', $form['id']) ?><?= hidden('version', $form['version']) ?>
<p><?= e(Gf\Ledger::describe(['cost_cents' => null] + $form)) ?></p>
<?= field('cost', 'Custo de aquisição em reais', 'text', 'inputmode="decimal" maxlength="80" autocomplete="off" autofocus', $form['currency'] === 'BRL' ? COST_HINTS['transferencia'] : COST_HINTS['receita'], $form['cost_cents'] === null ? '' : Gf\Money::plain($form['cost_cents'], 'BRL')) ?>
<p class="row"><button class="btn"><?= h('Salvar custo') ?></button> <a class="btn alt" href="<?= u('cripto', ['e' => $w['id'], 'moeda' => $cur]) ?>"><?= h('Cancelar') ?></a></p></form>
<?php endif ?>
<div class="scroll"><table class="stack"><thead><tr><th><?= h('Situação de hoje') ?></th><th class="num"><?= h('Quantidade') ?></th><th class="num"><?= h('Custo de aquisição') ?></th></tr></thead><tbody>
<?php foreach ($h['held'] as $k => $x): if ($x['qty'] === 0) { continue; } ?><tr><td><?= e($names[$k] ?? '') ?></td><td class="num<?= $x['qty'] < 0 ? ' neg' : '' ?>"><?= money($x['qty'], $cur) ?></td><td class="num"><?= money($x['cost'], 'BRL') ?></td></tr><?php endforeach ?>
<tr><td><strong><?= h('Total') ?></strong><?php if (($avg = Gf\CoinCost::average($h['cost'], $h['qty'])) !== null): ?> <span class="hint"><?= h('custo médio de {valor} por {moeda}', ['valor' => money($avg, 'BRL'), 'moeda' => e($cur)]) ?></span><?php endif ?></td><td class="num"><strong><?= money($h['qty'], $cur) ?></strong></td><td class="num"><strong><?= money($h['cost'], 'BRL') ?></strong></td></tr></tbody></table></div>
<h2><?= h('Movimentos') ?></h2>
<?php if ($h['moves']): ?><div class="scroll"><table class="stack"><thead><tr><th><?= h('Data') ?></th><th><?= h('Descrição') ?></th><th class="num"><?= h('Quantidade') ?></th><th class="num"><?= h('Custo') ?></th><th class="num"><?= h('Saldo') ?></th><th class="num"><?= h('Custo do saldo') ?></th><th><span class="sr"><?= h('Ações') ?></span></th></tr></thead><tbody>
<?php foreach (array_reverse($h['moves']) as $m): ?><tr><td><?= day($m['date']) ?></td><td><?= e($m['description']) ?><?= $m['lacks'] ? ' <span class="tag">' . h('sem custo') . '</span>' : '' ?></td><td class="num"><?= $m['delta'] < 0 ? '− ' : '+ ' ?><?= money(abs($m['delta']), $cur) ?></td><td class="num"><?= $m['lacks'] ? '' : ($m['delta'] < 0 ? '− ' : '+ ') . money(abs($m['change']), 'BRL') ?></td><td class="num<?= $m['qty'] < 0 ? ' neg' : '' ?>"><?= money($m['qty'], $cur) ?></td><td class="num"><?= money($m['total'], 'BRL') ?></td>
<td class="acts"><?php if ($canEdit && $m['delta'] > 0): ?><a href="<?= $m['entry'] ? u('cripto', ['e' => $w['id'], 'moeda' => $cur, 'custo' => $m['entry']]) : u('carteiras', ['e' => $w['id'], 'editar' => $m['account']]) ?>"><?= h($m['lacks'] ? 'Informar custo' : 'Mudar custo') ?></a><?php endif ?></td></tr><?php endforeach ?></tbody></table></div>
<?php else: ?><p><?= h('Nenhum movimento.') ?></p><?php endif ?>
<p class="hint"><?= h('A saída leva o custo médio do momento. Passar entre carteiras da mesma criptomoeda não muda o custo e não aparece aqui. Lançamentos pendentes ficam de fora.') ?></p>
<p class="hint"><?= h('O sistema não apura imposto sobre ganho na venda ou na troca de criptomoedas.') ?></p>
