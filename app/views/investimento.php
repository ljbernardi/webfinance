<?php place($w, 'investimentos') ?>
<h1><?= e($i['name']) ?></h1>
<p><?= h(INVESTMENT_KINDS[$i['kind']]) ?><?= $i['owner'] !== '' ? ' · ' . h('de {pessoa}', ['pessoa' => e($i['owner'])]) : '' ?></p>
<dl class="figures"><div><dt><?= h('Aplicado') ?></dt><dd class="inv"><?= money($i['put_in'], $i['currency']) ?></dd></div><div><dt><?= h('Resgatado') ?></dt><dd class="inv"><?= money($i['taken'], $i['currency']) ?></dd></div><div class="main"><dt><?= h('Valor atual') ?></dt><dd class="inv"><?= $i['current'] === null ? h('a informar') : money($i['current'], $i['currency']) ?></dd></div><?php if ($i['gain'] !== null): ?><div><dt><?= h('Resultado') ?></dt><dd class="inv"><?= money($i['gain'], $i['currency']) ?></dd></div><?php endif ?></dl>
<?php if ($i['value_date']): ?><p class="hint"><?= h('Último valor informado em {data}. Aplicações e resgates depois dessa data já estão somados.', ['data' => day($i['value_date'])]) ?></p><?php endif ?>
<?php if ($canEdit && !$i['archived']): ?>
<h2><?= h('Informar valor atual') ?></h2>
<form method="post" action="<?= u('investimento.valor') ?>" class="form inline"><?= csrf() ?><?= hidden('e', $w['id']) ?><?= hidden('id', $i['id']) ?><?= field('amount', 'Valor no fim do dia', 'text', 'required') ?><?= str_replace('f-date', 'f-date2', field('date', 'Data', 'date', 'required', '', Gf\Month::today())) ?><button class="btn"><?= h('Salvar valor') ?></button></form>
<h2><?= h('Registrar movimento') ?></h2>
<form method="post" action="<?= u('investimento.movimento') ?>" class="form"><?= csrf() ?><?= once() ?><?= hidden('e', $w['id']) ?><?= hidden('id', $i['id']) ?>
<div class="pair"><?= select('move', 'O que aconteceu', array_map(t(...), ['aplicacao' => 'Apliquei', 'resgate' => 'Resgatei'])) ?><?= select('from', 'Conta usada', accountOptions($accounts, 'Não mexer no saldo das contas')) ?></div>
<div class="pair"><?= str_replace('f-amount', 'f-amount2', field('amount', 'Valor', 'text', 'required')) ?><?= field('date', 'Data', 'date', 'required', '', Gf\Month::today()) ?></div>
<button class="btn"><?= h('Registrar') ?></button></form><?php endif ?>
<h2><?= h('Movimentos') ?></h2>
<?= pdfButton() ?>
<?php require __DIR__ . '/moves.php' ?>
<?php if ($values): ?><h2><?= h('Valores informados') ?></h2>
<div class="scroll"><table><tbody><?php foreach ($values as $v): ?><tr><td><?= day($v['date']) ?></td><td class="num inv"><?= money($v['value_cents'], $i['currency']) ?></td></tr><?php endforeach ?></tbody></table></div><?php endif ?>
<?php if ($canEdit): ?><h2><?= h('Dados') ?></h2>
<form method="post" action="<?= u('investimento.salvar') ?>" class="form inline"><?= csrf() ?><?= hidden('e', $w['id']) ?><?= hidden('id', $i['id']) ?><?= hidden('version', $i['version']) ?><?= field('name', 'Nome', 'text', 'required maxlength="60"', '', $i['name']) ?><?= select('kind', 'Tipo', array_map(t(...), INVESTMENT_KINDS), $i['kind']) ?><?= field('owner', 'De quem é', 'text', 'maxlength="60"', '', $i['owner']) ?><button class="btn alt"><?= h('Salvar dados') ?></button></form><?php endif ?>
