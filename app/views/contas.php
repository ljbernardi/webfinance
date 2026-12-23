<?php place($w, 'contas') ?>
<h1>Contas</h1>
<?php if ($list): ?><div class="scroll"><table><thead><tr><th>Nome</th><th>Tipo</th><th class="num">Saldo de hoje</th><th><span class="sr">Ações</span></th></tr></thead><tbody>
<?php foreach ($list as $a): ?><tr><td><?= e($a['name']) ?><?= $a['archived'] ? ' <span class="tag">arquivada</span>' : '' ?></td><td><?= e(ACCOUNT_KINDS[$a['kind']]) ?></td><td class="num<?= ($balances[$a['id']] ?? 0) < 0 ? ' neg' : '' ?>"><?= money($balances[$a['id']] ?? 0) ?></td>
<td class="acts"><?php if ($canEdit): ?><a href="<?= u('contas', ['e' => $w['id'], 'editar' => $a['id']]) ?>">Editar</a> <?= archiveButton($w, 'conta', $a) ?><?php endif ?></td></tr><?php endforeach ?></tbody></table></div>
<?php else: ?><p>Nenhuma conta cadastrada.</p><?php endif ?>
<?php if ($canEdit): ?>
<h2><?= $edit ? 'Editar conta' : 'Nova conta' ?></h2>
<form method="post" action="<?= u('conta.salvar') ?>" class="form"><?= csrf() ?><?= hidden('e', $w['id']) ?><?= hidden('id', $edit['id'] ?? 0) ?><?= hidden('version', $edit['version'] ?? 0) ?>
<div class="pair"><?= field('name', 'Nome', 'text', 'required maxlength="60"', '', $edit['name'] ?? '') ?><?= select('kind', 'Tipo', ACCOUNT_KINDS, $edit['kind'] ?? '') ?></div>
<div class="pair"><?= field('opening', 'Saldo inicial', 'text', 'required', 'Use o sinal de menos se estiver no negativo.', Gf\Money::plain($edit['opening_cents'] ?? 0)) ?><?= field('opening_date', 'Saldo no começo do dia', 'date', 'required', 'Só entram lançamentos a partir desta data.', $edit['opening_date'] ?? Gf\Month::current()) ?></div>
<button class="btn">Salvar conta</button></form><?php endif ?>
