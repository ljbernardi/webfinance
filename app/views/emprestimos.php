<?php place($w, 'emprestimos') ?>
<h1>Empréstimos</h1>
<?php $sum = static fn (string $d): int => array_sum(array_map(static fn (array $l): int => $l['direction'] === $d ? $l['open'] : 0, $list)); ?>
<?php if ($list): ?>
<dl class="figures"><div class="main"><dt>A receber</dt><dd><?= money($sum('fornecido')) ?></dd></div><div class="main"><dt>A pagar</dt><dd><?= money($sum('tomado')) ?></dd></div></dl>
<div class="scroll"><table><thead><tr><th>Com quem</th><th>Tipo</th><th>Desde</th><th class="num">Emprestado</th><th class="num">Devolvido</th><th class="num">Falta</th><th><span class="sr">Ações</span></th></tr></thead><tbody>
<?php foreach ($list as $l): ?><tr><td><a href="<?= u('emprestimo', ['e' => $w['id'], 'id' => $l['id']]) ?>"><?= e($l['name']) ?></a><?= $l['archived'] ? ' <span class="tag">arquivado</span>' : ($l['open'] <= 0 && $l['lent'] > 0 ? ' <span class="tag">quitado</span>' : '') ?></td><td><?= $l['direction'] === 'fornecido' ? 'Emprestei' : 'Peguei emprestado' ?></td><td><?= $l['since'] ? day($l['since']) : '' ?></td>
<td class="num"><?= money($l['lent']) ?></td><td class="num"><?= money($l['returned']) ?></td><td class="num"><?= money($l['open']) ?></td><td class="acts"><?= $canEdit ? archiveButton($w, 'emprestimo', $l) : '' ?></td></tr><?php endforeach ?></tbody></table></div>
<?php else: ?><p>Nenhum empréstimo cadastrado.</p><?php endif ?>
<?php if ($canEdit): ?>
<h2>Novo empréstimo</h2>
<form method="post" action="<?= u('emprestimo.criar') ?>" class="form"><?= csrf() ?><?= hidden('e', $w['id']) ?>
<div class="pair"><?= select('direction', 'Tipo', ['fornecido' => 'Emprestei para alguém', 'tomado' => 'Peguei emprestado']) ?><?= field('name', 'Com quem', 'text', 'required maxlength="60"') ?></div>
<div class="pair"><?= field('amount', 'Valor', 'text', 'required') ?><?= field('date', 'Data', 'date', 'required', '', Gf\Month::today()) ?></div>
<?= select('from', 'Conta usada', options($accounts, 'Não mexer no saldo das contas')) ?>
<p class="hint">Escolha a conta se o dinheiro passou por ela. Para um empréstimo antigo, deixe sem conta.</p>
<?= field('note', 'Observação (opcional)', 'text', 'maxlength="200"') ?>
<button class="btn">Salvar empréstimo</button></form><?php endif ?>
