<?php place($w, 'contas') ?>
<h1><?= h('Contas') ?></h1>
<?php if ($list): ?><div class="scroll"><table class="stack"><thead><tr><th><?= h('Nome') ?></th><th><?= h('Tipo') ?></th><th class="num"><?= h('Saldo de hoje') ?></th><th><span class="sr"><?= h('Ações') ?></span></th></tr></thead><tbody>
<?php foreach ($list as $a): ?><tr><td><?= e($a['name']) ?><?= $a['archived'] ? ' <span class="tag">' . h('arquivada') . '</span>' : '' ?></td><td><?= e(t(ACCOUNT_KINDS[$a['kind']])) ?></td><td class="num<?= ($balances[$a['id']] ?? 0) < 0 ? ' neg' : '' ?>"><?= money($balances[$a['id']] ?? 0, $a['currency']) ?></td>
<td class="acts"><?php if ($canEdit): ?><a href="<?= u('contas', ['e' => $w['id'], 'editar' => $a['id']]) ?>"><?= h('Editar') ?></a> <?= archiveButton($w, 'conta', $a) ?><?php endif ?></td></tr><?php endforeach ?></tbody></table></div>
<?php else: ?><p><?= h('Nenhuma conta cadastrada.') ?></p><?php endif ?>
<?php if ($canEdit): ?>
<h2><?= h($edit ? 'Editar conta' : 'Nova conta') ?></h2>
<form method="post" action="<?= u('conta.salvar') ?>" class="form"><?= csrf() ?><?= hidden('e', $w['id']) ?><?= hidden('id', $edit['id'] ?? 0) ?><?= hidden('version', $edit['version'] ?? 0) ?>
<div class="pair"><?= field('name', 'Nome', 'text', 'required maxlength="60"', '', $edit['name'] ?? '') ?><?= select('kind', 'Tipo', array_map(t(...), ACCOUNT_KINDS), $edit['kind'] ?? '') ?></div>
<div class="pair"><?= field('opening', 'Saldo inicial', 'text', 'required', 'Use o sinal de menos se estiver no negativo.', Gf\Money::plain($edit['opening_cents'] ?? 0, $edit['currency'] ?? (Gf\Currency::mine() ?: 'BRL'))) ?><?= field('opening_date', 'Saldo no começo do dia', 'date', 'required', 'Só entram lançamentos a partir desta data.', $edit['opening_date'] ?? Gf\Month::current()) ?></div>
<?= $edit ? '<p class="hint">' . h('Moeda: <strong>{moeda}</strong>. Ela não muda depois.', ['moeda' => e(Gf\Currency::label($edit['currency']))]) . '</p>' : currencyNote() ?>
<button class="btn"><?= h('Salvar conta') ?></button></form><?php endif ?>
