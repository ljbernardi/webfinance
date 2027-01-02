<?php place($w, 'emprestimos') ?>
<h1><?= h('Empréstimos') ?></h1>
<?php $sum = static fn (string $d): string => moneys(Gf\Currency::sums(array_filter($list, static fn (array $l): bool => $l['direction'] === $d), 'open') ?: [$list[0]['currency'] => 0]); ?>
<?php if ($list): ?>
<dl class="figures"><div class="main"><dt><?= h('A receber') ?></dt><dd><?= $sum('fornecido') ?></dd></div><div class="main"><dt><?= h('A pagar') ?></dt><dd><?= $sum('tomado') ?></dd></div></dl>
<?= pdfButton() ?>
<div class="scroll"><table class="stack"><thead><tr><th><?= h('Com quem') ?></th><th><?= h('Tipo') ?></th><th><?= h('Desde') ?></th><th class="num"><?= h('Emprestado') ?></th><th class="num"><?= h('Devolvido') ?></th><th class="num"><?= h('Falta') ?></th><th><span class="sr"><?= h('Ações') ?></span></th></tr></thead><tbody>
<?php foreach ($list as $l): ?><tr><td><a href="<?= u('emprestimo', ['e' => $w['id'], 'id' => $l['id']]) ?>"><?= e($l['name']) ?></a><?= $l['archived'] ? ' <span class="tag">' . h('arquivado') . '</span>' : ($l['open'] <= 0 && $l['lent'] > 0 ? ' <span class="tag">' . h('quitado') . '</span>' : '') ?></td><td><?= h($l['direction'] === 'fornecido' ? 'Emprestei' : 'Peguei emprestado') ?></td><td><?= $l['since'] ? day($l['since']) : '' ?></td>
<td class="num"><?= money($l['lent'], $l['currency']) ?></td><td class="num"><?= money($l['returned'], $l['currency']) ?></td><td class="num"><?= money($l['open'], $l['currency']) ?></td><td class="acts"><?= $canEdit ? archiveButton($w, 'emprestimo', $l) : '' ?></td></tr><?php endforeach ?></tbody></table></div>
<?php else: ?><p><?= h('Nenhum empréstimo cadastrado.') ?></p><?php endif ?>
<?php if ($canEdit): ?>
<h2><?= h('Novo empréstimo') ?></h2>
<form method="post" action="<?= u('emprestimo.criar') ?>" class="form"><?= csrf() ?><?= once() ?><?= hidden('e', $w['id']) ?>
<div class="pair"><?= select('direction', 'Tipo', array_map(t(...), ['fornecido' => 'Emprestei para alguém', 'tomado' => 'Peguei emprestado'])) ?><?= field('name', 'Com quem', 'text', 'required maxlength="60"') ?></div>
<div class="pair"><?= field('amount', 'Valor', 'text', 'required') ?><?= field('date', 'Data', 'date', 'required', '', Gf\Month::today()) ?></div>
<?= select('from', 'Conta usada', accountOptions($accounts, 'Não mexer no saldo das contas')) ?>
<p class="hint"><?= h('Escolha a conta se o dinheiro passou por ela. Para um empréstimo antigo, deixe sem conta.') ?></p>
<?= currencyNote('A moeda é a da conta escolhida. Sem conta, vale a sua: <strong>{moeda}</strong>. Ela não muda depois. <a href="{link}">Trocar a minha moeda</a>') ?>
<?= field('note', 'Observação (opcional)', 'text', 'maxlength="200"') ?>
<button class="btn"><?= h('Salvar empréstimo') ?></button></form><?php endif ?>
