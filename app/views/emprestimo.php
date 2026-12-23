<?php place($w, 'emprestimos') ?>
<h1><?= e($l['name']) ?></h1>
<p><?= $l['direction'] === 'fornecido' ? 'Você emprestou' : 'Você pegou emprestado' ?><?= $l['note'] !== '' ? ' · ' . e($l['note']) : '' ?></p>
<dl class="figures"><div><dt>Emprestado</dt><dd><?= money($l['lent']) ?></dd></div><div><dt>Devolvido</dt><dd><?= money($l['returned']) ?></dd></div><?php if ($l['interest']): ?><div><dt>Juros</dt><dd class="<?= $l['direction'] === 'fornecido' ? 'in' : 'out' ?>"><?= money($l['interest']) ?></dd></div><?php endif ?><div class="main"><dt>Falta</dt><dd><?= money($l['open']) ?></dd></div></dl>
<?php if ($canEdit && !$l['archived']): ?>
<h2>Registrar movimento</h2>
<form method="post" action="<?= u('emprestimo.movimento') ?>" class="form"><?= csrf() ?><?= hidden('e', $w['id']) ?><?= hidden('id', $l['id']) ?>
<div class="pair"><?= select('move', 'O que aconteceu', $l['direction'] === 'fornecido' ? ['pagamento' => 'Recebi um pagamento', 'mais' => 'Emprestei mais'] : ['pagamento' => 'Paguei uma parte', 'mais' => 'Peguei mais']) ?><?= select('from', 'Conta usada', options($accounts, 'Não mexer no saldo das contas')) ?></div>
<div class="pair"><?= field('amount', 'Valor', 'text', 'required') ?><?= field('interest', 'Quanto disso é juros', 'text', '', 'Opcional. Juros não abatem a dívida.') ?><?= field('date', 'Data', 'date', 'required', '', Gf\Month::today()) ?></div>
<button class="btn">Registrar</button></form><?php endif ?>
<h2>Movimentos</h2>
<?php require __DIR__ . '/moves.php' ?>
<?php if ($canEdit): ?><h2>Dados</h2>
<form method="post" action="<?= u('emprestimo.salvar') ?>" class="form inline"><?= csrf() ?><?= hidden('e', $w['id']) ?><?= hidden('id', $l['id']) ?><?= hidden('version', $l['version']) ?><?= field('name', 'Com quem', 'text', 'required maxlength="60"', '', $l['name']) ?><?= field('note', 'Observação', 'text', 'maxlength="200"', '', $l['note']) ?><button class="btn alt">Salvar dados</button></form><?php endif ?>
