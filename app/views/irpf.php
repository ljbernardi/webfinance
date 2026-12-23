<?php use Gf\Month; $sum = static fn (array $l): int => array_sum(array_column($l, 'cents')); ?>
<?php place($w, 'relatorios') ?>
<nav class="tabs small" aria-label="Tipo de relatório"><a href="<?= u('relatorios', ['e' => $w['id']]) ?>">Receitas e despesas</a><a href="<?= u('irpf', ['e' => $w['id']]) ?>" aria-current="page">Resumo para o IRPF</a></nav>
<h1>Resumo de <?= $y ?> para o IRPF</h1>
<p class="note">É um apoio para preencher a declaração. Valem os informes de rendimentos e os recibos: o salário lançado aqui costuma ser o líquido.</p>
<form method="get" action="index.php" class="filters"><?= hidden('r', 'irpf') ?><?= hidden('e', $w['id']) ?><?= select('ano', 'Ano', array_combine($years, $years), (string) $y) ?><button class="btn alt">Ver ano</button><a class="btn alt" href="<?= u('irpf.pdf', ['e' => $w['id'], 'ano' => $y]) ?>">Baixar PDF</a></form>
<p class="hint">Só entra o que foi marcado como pago ou recebido. Compras no cartão contam no vencimento da fatura.</p>

<h2>Recebido por mês</h2>
<?php if ($income): ?><div class="scroll"><table><thead><tr><th>Mês</th><?php foreach ($cats as $c): ?><th class="num"><?= e($c) ?></th><?php endforeach ?><th class="num">Total</th></tr></thead><tbody>
<?php for ($n = 1; $n <= 12; $n++): ?><tr><td><?= e(explode(' ', ucfirst(Month::label(sprintf('%d-%02d-01', $y, $n))))[0]) ?></td><?php foreach ($cats as $c): ?><td class="num in"><?= money($months[$n][$c] ?? 0) ?></td><?php endforeach ?><td class="num in"><?= money(array_sum($months[$n] ?? [])) ?></td></tr><?php endfor ?>
<tr><td><strong>Total</strong></td><?php foreach ($cats as $c): ?><td class="num in"><strong><?= money($sum(array_filter($income, static fn (array $x): bool => $x['category'] === $c))) ?></strong></td><?php endforeach ?><td class="num in"><strong><?= money($sum($income)) ?></strong></td></tr></tbody></table></div>
<?php else: ?><p>Nenhuma receita em <?= $y ?>.</p><?php endif ?>

<?php foreach (['Receitas por origem' => $income, 'Gastos com saúde e educação' => $deduct] as $title => $l): if ($l): ?>
<h2><?= $title ?></h2>
<div class="scroll"><table><thead><tr><th>Categoria</th><th>Descrição</th><th class="num">Vezes</th><th class="num">Total</th></tr></thead><tbody>
<?php foreach ($l as $x): ?><tr><td><?= e($x['category']) ?></td><td><?= e($x['name']) ?></td><td class="num"><?= $x['n'] ?></td><td class="num <?= $l === $deduct ? 'out' : 'in' ?>"><?= money($x['cents']) ?></td></tr><?php endforeach ?>
<tr><td><strong>Total</strong></td><td></td><td></td><td class="num <?= $l === $deduct ? 'out' : 'in' ?>"><strong><?= money($sum($l)) ?></strong></td></tr></tbody></table></div>
<?php if ($l === $deduct): ?><p class="hint">Nem todo gasto daqui pode ser deduzido. Remédio de farmácia e curso livre, por exemplo, ficam fora.</p><?php endif ?>
<?php endif; endforeach ?>

<?php foreach (['Bens e direitos' => $assets, 'Dívidas' => $debts] as $title => $l): if ($l): ?>
<h2><?= $title ?></h2>
<div class="scroll"><table><thead><tr><th>Tipo</th><th>Nome</th><th class="num">Em 31/12/<?= $y - 1 ?></th><th class="num">Em 31/12/<?= $y ?></th><th>Observação</th></tr></thead><tbody>
<?php foreach ($l as $x): ?><tr><td><?= e($x['group']) ?></td><td><?= e($x['name']) ?></td><td class="num<?= $x['group'] === 'Investimento' ? ' inv' : '' ?>"><?= money($x['before']) ?></td><td class="num<?= $x['group'] === 'Investimento' ? ' inv' : '' ?>"><?= money($x['now']) ?></td><td><?= e($x['note']) ?></td></tr><?php endforeach ?></tbody></table></div>
<?php endif; endforeach ?>
<?php if ($assets): ?><p class="hint">Investimentos aparecem pelo valor aplicado menos os resgates, sem o rendimento.</p><?php endif ?>
