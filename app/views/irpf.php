<?php $sum = static fn (array $l): int => array_sum(array_column($l, 'cents')); ?>
<?php place($w, 'relatorios') ?>
<nav class="tabs small" aria-label="<?= h('Tipo de relatório') ?>"><a href="<?= u('relatorios', ['e' => $w['id']]) ?>"><?= h('Receitas e despesas') ?></a><a href="<?= u('irpf', ['e' => $w['id']]) ?>" aria-current="page"><?= h('Resumo para o IRPF') ?></a></nav>
<h1><?= h('Resumo de {ano} para o IRPF', ['ano' => $y]) ?></h1>
<p class="note"><?= h('É um apoio para preencher a declaração. Valem os informes de rendimentos e os recibos: o salário lançado aqui costuma ser o líquido.') ?></p>
<form method="get" action="index.php" class="filters"><?= hidden('r', 'irpf') ?><?= hidden('e', $w['id']) ?><?= select('ano', 'Ano', array_combine($years, $years), (string) $y) ?><button class="btn alt"><?= h('Ver ano') ?></button><a class="btn alt" href="<?= u('irpf.pdf', ['e' => $w['id'], 'ano' => $y]) ?>"><?= h('Baixar PDF') ?></a></form>
<p class="hint"><?= h('Só entra o que foi marcado como pago ou recebido. Compras no cartão contam no vencimento da fatura, depois que ela foi paga por inteiro.') ?></p>
<?php if ($waiting): ?><p class="note"><?= h('Gastos com saúde e educação em faturas do cartão com valor em aberto: {valor}. Eles ficam fora até a fatura ser paga por inteiro.', ['valor' => money($waiting, 'BRL')]) ?></p><?php endif ?>
<?php if ($foreign): ?><p class="note"><?= h('Receitas e gastos em outras moedas não entram aqui, e os bens e as dívidas nelas aparecem sem conversão. Converta para reais pela regra da Receita Federal. As criptomoedas têm uma tabela própria, com o custo em reais.') ?></p><?php endif ?>
<?php if ($voucher): ?><p class="note"><?= h(Gf\Tax::VOUCHER, ['valor' => money($voucher, 'BRL')]) ?></p><?php endif ?>

<h2><?= h('Recebido por mês') ?></h2>
<?php if ($income): ?><div class="scroll"><table class="stack"><thead><tr><th><?= h('Mês') ?></th><?php foreach ($cats as $c): ?><th class="num"><?= e($c) ?></th><?php endforeach ?><th class="num"><?= h('Total') ?></th></tr></thead><tbody>
<?php for ($n = 1; $n <= 12; $n++): ?><tr><td><?= e(ucfirst(Gf\Lang::monthName($n))) ?></td><?php foreach ($cats as $c): ?><td class="num in"><?= money($months[$n][$c] ?? 0, 'BRL') ?></td><?php endforeach ?><td class="num in"><?= money(array_sum($months[$n] ?? []), 'BRL') ?></td></tr><?php endfor ?>
<tr><td><strong><?= h('Total') ?></strong></td><?php foreach ($cats as $c): ?><td class="num in"><strong><?= money($sum(array_filter($income, static fn (array $x): bool => $x['category'] === $c)), 'BRL') ?></strong></td><?php endforeach ?><td class="num in"><strong><?= money($sum($income), 'BRL') ?></strong></td></tr></tbody></table></div>
<?php else: ?><p><?= h('Nenhuma receita em {ano}.', ['ano' => $y]) ?></p><?php endif ?>

<?php foreach (['Receitas por origem' => $income, 'Gastos com saúde e educação' => $deduct] as $title => $l): if ($l): ?>
<h2><?= h($title) ?></h2>
<div class="scroll"><table class="stack"><thead><tr><th><?= h('Categoria') ?></th><th><?= h('Descrição') ?></th><th class="num"><?= h('Vezes') ?></th><th class="num"><?= h('Total') ?></th></tr></thead><tbody>
<?php foreach ($l as $x): ?><tr><td><?= e($x['category']) ?></td><td><?= e($x['name']) ?></td><td class="num"><?= $x['n'] ?></td><td class="num <?= $l === $deduct ? 'out' : 'in' ?>"><?= money($x['cents'], 'BRL') ?></td></tr><?php endforeach ?>
<tr><td><strong><?= h('Total') ?></strong></td><td></td><td></td><td class="num <?= $l === $deduct ? 'out' : 'in' ?>"><strong><?= money($sum($l), 'BRL') ?></strong></td></tr></tbody></table></div>
<?php if ($l === $deduct): ?><p class="hint"><?= h('Nem todo gasto daqui pode ser deduzido. Remédio de farmácia e curso livre, por exemplo, ficam fora.') ?></p><?php endif ?>
<?php endif; endforeach ?>

<?php foreach (['Bens e direitos' => $assets, 'Dívidas' => $debts] as $title => $l): if ($l): ?>
<h2><?= h($title) ?></h2>
<div class="scroll"><table class="stack"><thead><tr><th><?= h('Tipo') ?></th><th><?= h('Nome') ?></th><th class="num"><?= h('Em {data}', ['data' => day($y - 1 . '-12-31')]) ?></th><th class="num"><?= h('Em {data}', ['data' => day("$y-12-31")]) ?></th><th><?= h('Observação') ?></th></tr></thead><tbody>
<?php foreach ($l as $x): ?><tr><td><?= e($x['group']) ?></td><td><?= e($x['name']) ?></td><td class="num<?= isset($x['invested']) ? ' inv' : '' ?>"><?= money($x['before'], $x['currency']) ?></td><td class="num<?= isset($x['invested']) ? ' inv' : '' ?>"><?= money($x['now'], $x['currency']) ?></td><td><?= e($x['note']) ?></td></tr><?php endforeach ?></tbody></table></div>
<?php endif; endforeach ?>
<?php if ($crypto): ?>
<h2><?= h('Criptomoedas') ?></h2>
<?php if ($missing): ?><p class="note bad"><?= h('Entradas sem custo informado: {n}. Elas contam como zero, então o custo está menor que o real.', ['n' => $missing]) ?> <a href="<?= u('carteiras', ['e' => $w['id']]) ?>"><?= h('Ver carteiras') ?></a></p><?php endif ?>
<div class="scroll"><table class="stack"><thead><tr><th><?= h('Código') ?></th><th><?= h('Carteira') ?></th><th class="num"><?= h('Quantidade em {data}', ['data' => day("$y-12-31")]) ?></th><th class="num"><?= h('Custo em {data}', ['data' => day($y - 1 . '-12-31')]) ?></th><th class="num"><?= h('Custo em {data}', ['data' => day("$y-12-31")]) ?></th></tr></thead><tbody>
<?php foreach ($crypto as $c => $x): foreach ($x['rows'] as $id => $r): ?><tr><td><?= e($x['code']) ?></td><td><?= e($names[$id]) ?></td><td class="num"><?= money($r['now']['qty'], $c) ?></td><td class="num"><?= money($r['before']['cost'], 'BRL') ?></td><td class="num"><?= money($r['now']['cost'], 'BRL') ?></td></tr><?php endforeach ?>
<tr><td><?= e($x['code']) ?></td><td><a href="<?= u('cripto', ['e' => $w['id'], 'moeda' => $c]) ?>"><strong><?= h('Total de {cripto}', ['cripto' => e(Gf\Currency::label($c))]) ?></strong></a></td><td class="num"><strong><?= money(array_sum(array_map(static fn (array $r): int => $r['now']['qty'], $x['rows'])), $c) ?></strong></td><td class="num"><strong><?= money($x['before'], 'BRL') ?></strong></td><td class="num"><strong><?= money($x['now'], 'BRL') ?></strong></td></tr><?php endforeach ?></tbody></table></div>
<p class="hint"><?= h('Os códigos são do grupo 08 da ficha Bens e Direitos, e o valor é o custo de aquisição, não a cotação. Pela regra de 2026, declara-se a criptomoeda com custo de R$ 5.000,00 ou mais. Confira a regra do ano da declaração.') ?></p>
<p class="hint"><?= h('O custo médio junta todas as carteiras de cada criptomoeda no espaço. Quem declara em separado deve ter as suas em um espaço próprio.') ?></p>
<p class="hint"><?= h('O sistema não apura imposto sobre ganho na venda ou na troca de criptomoedas.') ?> <a href="<?= u('vendas', ['e' => $w['id'], 'ano' => $y]) ?>"><?= h('Ver vendas por mês') ?></a></p>
<?php endif ?>
<?php if ($assets): ?><p class="hint"><?= h('Investimentos aparecem pelo custo, sem o rendimento. O resgate leva a parte proporcional dele, pelo último valor informado. Sem valor informado, o resgate inteiro sai do custo.') ?></p><?php endif ?>
