<?php place($w, 'cartoes') ?>
<h1><?= h('Cartões') ?></h1>
<?php if ($list): ?><div class="scroll"><table class="stack"><thead><tr><th><?= h('Cartão') ?></th><th><?= h('Fecha / vence') ?></th><th class="num"><?= h('Fatura atual') ?></th><th class="num"><?= h('Limite livre') ?></th><th><span class="sr"><?= h('Ações') ?></span></th></tr></thead><tbody>
<?php foreach ($list as $k): $c = $current[$k['id']]; ?><tr><td><a href="<?= u('fatura', ['e' => $w['id'], 'cartao' => $k['id'], 'mes' => substr($c['month'], 0, 7)]) ?>"><?= e($k['name']) ?></a><?= $k['archived'] ? ' <span class="tag">' . h('arquivado') . '</span>' : '' ?></td><td><?= h('dia {n}', ['n' => e($k['closing_day'])]) ?> / <?= h('dia {n}', ['n' => e($k['due_day'])]) ?></td><td class="num out"><?= money($c['total'], $k['currency']) ?></td>
<td class="num"><?= $k['limit_cents'] === null ? '' : money($k['limit_cents'] - $used[$k['id']], $k['currency']) ?></td>
<td class="acts"><?php if ($canEdit): ?><a href="<?= u('cartoes', ['e' => $w['id'], 'editar' => $k['id']]) ?>"><?= h('Editar') ?></a> <?= archiveButton($w, 'cartao', $k) ?><?php endif ?></td></tr><?php endforeach ?></tbody></table></div>
<?php else: ?><p><?= h('Nenhum cartão cadastrado.') ?></p><?php endif ?>
<?php if ($canEdit): ?>
<h2><?= h($edit ? 'Editar cartão' : 'Novo cartão') ?></h2>
<form method="post" action="<?= u('cartao.salvar') ?>" class="form"><?= csrf() ?><?= hidden('e', $w['id']) ?><?= hidden('id', $edit['id'] ?? 0) ?><?= hidden('version', $edit['version'] ?? 0) ?>
<div class="pair"><?= field('name', 'Nome', 'text', 'required maxlength="60"', 'Um apelido basta. Não digite o número do cartão.', $edit['name'] ?? '') ?><?= field('limit', 'Limite (opcional)', 'text', '', '', isset($edit['limit_cents']) ? Gf\Money::plain($edit['limit_cents'], $edit['currency']) : '') ?></div>
<div class="pair"><?= field('closing_day', 'Dia do fechamento', 'number', 'required min="1" max="31"', 'Compras a partir deste dia vão para a fatura seguinte.', (string) ($edit['closing_day'] ?? '')) ?><?= field('due_day', 'Dia do vencimento', 'number', 'required min="1" max="31"', '', (string) ($edit['due_day'] ?? '')) ?></div>
<?php if ($edit): ?><p class="hint"><?= h('Mudar os dias vale para as próximas compras. As que já existem ficam na fatura em que estão.') ?></p><?php endif ?>
<?= $edit ? '<p class="hint">' . h('Moeda: <strong>{moeda}</strong>. Ela não muda depois.', ['moeda' => e(Gf\Currency::label($edit['currency']))]) . '</p>' : currencyNote() ?>
<button class="btn"><?= h('Salvar cartão') ?></button></form><?php endif ?>
