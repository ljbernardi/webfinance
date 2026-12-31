<?php place($w, 'carteiras') ?>
<p><a href="<?= u('carteiras', ['e' => $w['id']]) ?>">‹ <?= h('Carteiras') ?></a></p>
<h1><?= h('Vendas de criptomoedas em {ano}', ['ano' => $y]) ?></h1>
<p><?= h('Soma, em reais, o que saiu por venda, troca ou pagamento, para acompanhar o limite de isenção do ganho de capital: {valor} por mês, juntando todas as criptomoedas.', ['valor' => money(Gf\CoinCost::EXEMPT, 'BRL')]) ?></p>
<form method="get" action="index.php" class="filters"><?= hidden('r', 'vendas') ?><?= hidden('e', $w['id']) ?><?= select('ano', 'Ano', array_combine($years, $years), (string) $y) ?><button class="btn alt"><?= h('Ver ano') ?></button></form>
<?php if ($months): ?>
<?= pdfButton() ?>
<div class="scroll"><table class="stack"><thead><tr><th><?= h('Mês') ?></th><th class="num"><?= h('Total vendido') ?></th><th><?= h('Situação') ?></th></tr></thead><tbody>
<?php foreach ($months as $m => $x): ?><tr><td><?= e(ucfirst(Gf\Month::label($m))) ?></td><td class="num"><?= money($x['cents'], 'BRL') ?></td><td><?= saleStatus($x) ?></td></tr><?php endforeach ?></tbody></table></div>
<h2><?= h('Saídas') ?></h2>
<div class="scroll"><table class="stack"><thead><tr><th><?= h('Data') ?></th><th><?= h('Descrição') ?></th><th class="num"><?= h('Quantidade') ?></th><th class="num"><?= h('Valor em reais') ?></th><th><span class="sr"><?= h('Ações') ?></span></th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr><td><?= day($r['date']) ?></td><td><?= e($r['description']) ?><?= $r['value'] === null ? ' <span class="tag">' . h('sem valor') . '</span>' : '' ?></td><td class="num"><?= money($r['amount_cents'], $r['currency']) ?></td><td class="num"><?= $r['value'] === null ? '' : money($r['value'], 'BRL') ?></td>
<td class="acts"><?php if ($canEdit): ?><a href="<?= u('cripto', ['e' => $w['id'], 'moeda' => Gf\CoinCost::accepts($r) ? $r['to_currency'] : $r['currency'], 'custo' => $r['id']]) ?>"><?= h($r['value'] === null ? 'Informar valor' : 'Mudar valor') ?></a><?php endif ?></td></tr><?php endforeach ?></tbody></table></div>
<?php else: ?><p><?= h('Nenhuma venda em {ano}.', ['ano' => $y]) ?></p><?php endif ?>
<p class="hint"><?= h('Venda para conta em reais usa o valor que entrou. Troca entre criptomoedas usa o custo informado da que entrou. Nas outras saídas, informe o valor do dia. Se não foi venda nem pagamento, como uma taxa de rede, informe zero.') ?></p>
<p class="hint"><?= h('O limite é por pessoa, e a soma aqui é do espaço inteiro. Ele vale para criptomoeda guardada por você ou em corretora no Brasil. Em corretora no exterior não há essa isenção.') ?></p>
<p class="hint"><?= h('O sistema não apura imposto sobre ganho na venda ou na troca de criptomoedas.') ?></p>
