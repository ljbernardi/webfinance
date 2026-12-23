<?php place($w, 'investimentos') ?>
<h1><?= e($i['name']) ?></h1>
<p><?= e(INVESTMENT_KINDS[$i['kind']]) ?><?= $i['owner'] !== '' ? ' · de ' . e($i['owner']) : '' ?></p>
<dl class="figures"><div><dt>Aplicado</dt><dd class="inv"><?= money($i['put_in']) ?></dd></div><div><dt>Resgatado</dt><dd class="inv"><?= money($i['taken']) ?></dd></div><div class="main"><dt>Valor atual</dt><dd class="inv"><?= $i['current'] === null ? 'a informar' : money($i['current']) ?></dd></div><?php if ($i['gain'] !== null): ?><div><dt>Resultado</dt><dd class="inv"><?= money($i['gain']) ?></dd></div><?php endif ?></dl>
<?php if ($i['value_date']): ?><p class="hint">Último valor informado em <?= day($i['value_date']) ?>. Aplicações e resgates depois dessa data já estão somados.</p><?php endif ?>
<?php if ($canEdit && !$i['archived']): ?>
<h2>Informar valor atual</h2>
<form method="post" action="<?= u('investimento.valor') ?>" class="form inline"><?= csrf() ?><?= hidden('e', $w['id']) ?><?= hidden('id', $i['id']) ?><?= field('amount', 'Valor no fim do dia', 'text', 'required') ?><?= str_replace('f-date', 'f-date2', field('date', 'Data', 'date', 'required', '', Gf\Month::today())) ?><button class="btn">Salvar valor</button></form>
<h2>Registrar movimento</h2>
<form method="post" action="<?= u('investimento.movimento') ?>" class="form"><?= csrf() ?><?= hidden('e', $w['id']) ?><?= hidden('id', $i['id']) ?>
<div class="pair"><?= select('move', 'O que aconteceu', ['aplicacao' => 'Apliquei', 'resgate' => 'Resgatei']) ?><?= select('from', 'Conta usada', options($accounts, 'Não mexer no saldo das contas')) ?></div>
<div class="pair"><?= str_replace('f-amount', 'f-amount2', field('amount', 'Valor', 'text', 'required')) ?><?= field('date', 'Data', 'date', 'required', '', Gf\Month::today()) ?></div>
<button class="btn">Registrar</button></form><?php endif ?>
<h2>Movimentos</h2>
<?php require __DIR__ . '/moves.php' ?>
<?php if ($values): ?><h2>Valores informados</h2>
<div class="scroll"><table><tbody><?php foreach ($values as $v): ?><tr><td><?= day($v['date']) ?></td><td class="num inv"><?= money($v['value_cents']) ?></td></tr><?php endforeach ?></tbody></table></div><?php endif ?>
<?php if ($canEdit): ?><h2>Dados</h2>
<form method="post" action="<?= u('investimento.salvar') ?>" class="form inline"><?= csrf() ?><?= hidden('e', $w['id']) ?><?= hidden('id', $i['id']) ?><?= hidden('version', $i['version']) ?><?= field('name', 'Nome', 'text', 'required maxlength="60"', '', $i['name']) ?><?= select('kind', 'Tipo', INVESTMENT_KINDS, $i['kind']) ?><?= field('owner', 'De quem é', 'text', 'maxlength="60"', '', $i['owner']) ?><button class="btn alt">Salvar dados</button></form><?php endif ?>
