<?php place($w, 'investimentos') ?>
<h1><?= h('Investimentos') ?></h1>
<?php if ($list): ?>
<?php $known = array_filter($list, static fn (array $i): bool => $i['current'] !== null && !$i['archived']); $missing = count(array_filter($list, static fn (array $i): bool => $i['current'] === null && !$i['archived'])); ?>
<?php if ($known): ?><dl class="figures"><div class="main"><dt><?= h('Valor atual') ?></dt><dd class="inv"><?= moneys(Gf\Currency::sums($known, 'current')) ?></dd></div><div><dt><?= h('Resultado') ?></dt><dd class="inv"><?= moneys(Gf\Currency::sums($known, 'gain')) ?></dd></div></dl><?php endif ?>
<?php if ($missing): ?><p class="hint"><?= h($missing === 1 ? '1 investimento está fora destes totais porque o valor atual ainda não foi informado.' : '{n} investimentos estão fora destes totais porque o valor atual ainda não foi informado.', ['n' => $missing]) ?></p><?php endif ?>
<?= pdfButton() ?>
<div class="scroll"><table class="stack"><thead><tr><th><?= h('Nome') ?></th><th class="extra"><?= h('Tipo') ?></th><th class="extra"><?= h('De quem') ?></th><th class="num"><?= h('Aplicado menos resgates') ?></th><th class="num"><?= h('Valor atual') ?></th><th class="num"><?= h('Resultado') ?></th><th><span class="sr"><?= h('Ações') ?></span></th></tr></thead><tbody>
<?php foreach ($list as $i): ?><tr><td><a href="<?= u('investimento', ['e' => $w['id'], 'id' => $i['id']]) ?>"><?= e($i['name']) ?></a><?= $i['archived'] ? ' <span class="tag">' . h('arquivado') . '</span>' : '' ?></td><td class="extra"><?= h(INVESTMENT_KINDS[$i['kind']]) ?></td><td class="extra"><?= e($i['owner']) ?></td><td class="num inv"><?= money($i['net'], $i['currency']) ?></td>
<td class="num inv"><?= $i['current'] === null ? h('a informar') : money($i['current'], $i['currency']) ?></td><td class="num inv"><?= $i['gain'] === null ? '' : money($i['gain'], $i['currency']) ?></td><td class="acts"><?= $canEdit ? archiveButton($w, 'investimento', $i) : '' ?></td></tr><?php endforeach ?></tbody></table></div>
<?php else: ?><p><?= h('Nenhum investimento cadastrado.') ?></p><?php endif ?>
<?php if ($canEdit): ?><h2><?= h('Novo investimento') ?></h2>
<form method="post" action="<?= u('investimento.salvar') ?>" class="form"><?= csrf() ?><?= hidden('e', $w['id']) ?>
<div class="pair"><?= field('name', 'Nome', 'text', 'required maxlength="60"') ?><?= select('kind', 'Tipo', array_map(t(...), INVESTMENT_KINDS)) ?><?= field('owner', 'De quem é (opcional)', 'text', 'maxlength="60"') ?></div>
<?= currencyNote() ?>
<button class="btn"><?= h('Salvar investimento') ?></button></form><?php endif ?>
