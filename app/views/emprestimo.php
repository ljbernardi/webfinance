<?php place($w, 'emprestimos') ?>
<h1><?= e($l['name']) ?></h1>
<p><?= h($l['direction'] === 'fornecido' ? 'Você emprestou' : 'Você pegou emprestado') ?><?= $l['note'] !== '' ? ' · ' . e($l['note']) : '' ?></p>
<dl class="figures"><div><dt><?= h('Emprestado') ?></dt><dd><?= money($l['lent'], $l['currency']) ?></dd></div><div><dt><?= h('Devolvido') ?></dt><dd><?= money($l['returned'], $l['currency']) ?></dd></div><?php if ($l['interest']): ?><div><dt><?= h('Juros') ?></dt><dd class="<?= $l['direction'] === 'fornecido' ? 'in' : 'out' ?>"><?= money($l['interest'], $l['currency']) ?></dd></div><?php endif ?><div class="main"><dt><?= h('Falta') ?></dt><dd><?= money($l['open'], $l['currency']) ?></dd></div></dl>
<?php if ($canEdit && !$l['archived']): ?>
<h2><?= h('Registrar movimento') ?></h2>
<form method="post" action="<?= u('emprestimo.movimento') ?>" class="form"><?= csrf() ?><?= once() ?><?= hidden('e', $w['id']) ?><?= hidden('id', $l['id']) ?>
<div class="pair"><?= select('move', 'O que aconteceu', array_map(t(...), $l['direction'] === 'fornecido' ? ['pagamento' => 'Recebi um pagamento', 'mais' => 'Emprestei mais'] : ['pagamento' => 'Paguei uma parte', 'mais' => 'Peguei mais'])) ?><?= select('from', 'Conta usada', accountOptions($accounts, 'Não mexer no saldo das contas')) ?></div>
<div class="pair"><?= field('amount', 'Valor', 'text', 'required') ?><?= field('interest', 'Quanto disso é juros', 'text', '', 'Opcional. Juros não abatem a dívida.') ?><?= field('date', 'Data', 'date', 'required', '', Gf\Month::today()) ?></div>
<button class="btn"><?= h('Registrar') ?></button></form><?php endif ?>
<h2><?= h('Movimentos') ?></h2>
<?= pdfButton() ?>
<?php require __DIR__ . '/moves.php' ?>
<?php if ($canEdit): ?><h2><?= h('Dados') ?></h2>
<form method="post" action="<?= u('emprestimo.salvar') ?>" class="form inline"><?= csrf() ?><?= hidden('e', $w['id']) ?><?= hidden('id', $l['id']) ?><?= hidden('version', $l['version']) ?><?= field('name', 'Com quem', 'text', 'required maxlength="60"', '', $l['name']) ?><?= field('note', 'Observação', 'text', 'maxlength="200"', '', $l['note']) ?><button class="btn alt"><?= h('Salvar dados') ?></button></form><?php endif ?>
