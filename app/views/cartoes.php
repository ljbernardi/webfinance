<?php place($w, 'cartoes') ?>
<h1><?= h('Cartões') ?></h1>
<?php if ($list): ?><div class="scroll"><table class="stack"><thead><tr><th><?= h('Cartão') ?></th><th><?= h('Fecha / vence') ?></th><th class="num"><?= h('Fatura atual') ?></th><th class="num"><?= h('Limite livre') ?></th><th><span class="sr"><?= h('Ações') ?></span></th></tr></thead><tbody>
<?php foreach ($list as $k): $c = $current[$k['id']]; ?><tr><td><a href="<?= u('fatura', ['e' => $w['id'], 'cartao' => $k['id'], 'mes' => substr($c['month'], 0, 7)]) ?>"><?= e($k['name']) ?></a><?= $k['archived'] ? ' <span class="tag">' . h('arquivado') . '</span>' : '' ?></td><td><?= h('dia {n}', ['n' => e($k['closing_day'])]) ?> / <?= h('dia {n}', ['n' => e($k['due_day'])]) ?></td><td class="num out"><?= money($c['total'], $k['currency']) ?></td>
<td class="num"><?= $k['limit_cents'] === null ? '' : money($k['limit_cents'] - $used[$k['id']], $k['currency']) ?></td>
<td class="acts"><?php if ($canEdit): ?><a href="<?= u('cartoes', ['e' => $w['id'], 'editar' => $k['id']]) ?>"><?= h('Editar') ?></a> <?= archiveButton($w, 'cartao', $k) ?><?php endif ?></td></tr><?php endforeach ?></tbody></table></div>
<?php else: ?><p><?= h('Nenhum cartão cadastrado.') ?></p><?php endif ?>
<?php if ($vouchers): ?>
<h2><?= h('Vale-alimentação') ?></h2>
<div class="scroll"><table class="stack"><thead><tr><th><?= h('Vale') ?></th><th class="num"><?= h('Valor mensal') ?></th><th><?= h('Dia do depósito') ?></th><th><?= h('Próximo depósito') ?></th><th class="num"><?= h('Saldo de hoje') ?></th><th><span class="sr"><?= h('Ações') ?></span></th></tr></thead><tbody>
<?php foreach ($vouchers as $v): $b = $balances[$v['id']] ?? 0; ?><tr><td><a href="<?= u('mes', ['e' => $w['id'], 'conta' => $v['id']]) ?>"><?= e($v['name']) ?></a><?= $v['archived'] ? ' <span class="tag">' . h('arquivado') . '</span>' : '' ?></td><td class="num in"><?= money($v['amount_cents'], $v['currency']) ?></td><td><?= h('dia {n}', ['n' => e($v['day'])]) ?></td><td><?= $v['next'] ? day($v['next']) : '' ?></td><td class="num<?= $b < 0 ? ' neg' : '' ?>"><?= money($b, $v['currency']) ?></td>
<td class="acts"><?php if ($canEdit): ?><a href="<?= u('cartoes', ['e' => $w['id'], 'vale' => $v['id']]) ?>"><?= h('Editar') ?></a> <?= archiveButton($w, 'conta', $v) ?><?php endif ?></td></tr><?php endforeach ?></tbody></table></div>
<?php endif ?>
<?php if ($canEdit): ?>
<h2><?= h($edit ? 'Editar cartão' : ($voucher ? 'Editar vale-alimentação' : ($isVoucher ? 'Novo vale-alimentação' : 'Novo cartão'))) ?></h2>
<?php if (!$edit && !$voucher): ?><nav class="tabs small" aria-label="<?= h('Tipo') ?>"><a href="<?= u('cartoes', ['e' => $w['id']]) ?>"<?= $isVoucher ? '' : ' aria-current="page"' ?>><?= h('Cartão de crédito') ?></a><a href="<?= u('cartoes', ['e' => $w['id'], 'tipo' => 'vale']) ?>"<?= $isVoucher ? ' aria-current="page"' : '' ?>><?= h('Vale-alimentação') ?></a></nav><?php endif ?>
<?php if ($isVoucher && !$edit): $plain = static fn (string $k): string => $voucher ? Gf\Money::plain($voucher[$k], $voucher['currency']) : ''; ?>
<form method="post" action="<?= u('vale.salvar') ?>" class="form"><?= csrf() ?><?= hidden('e', $w['id']) ?><?= hidden('id', $voucher['id'] ?? 0) ?><?= hidden('version', $voucher['version'] ?? 0) ?>
<?= field('name', 'Nome', 'text', 'required maxlength="60"', 'Um apelido basta. Não digite o número do cartão.', $voucher['name'] ?? '') ?>
<div class="pair"><?= field('amount', 'Valor mensal', 'text', 'required inputmode="decimal"', '', $plain('amount_cents')) ?><?= field('day', 'Dia do depósito', 'number', 'required min="1" max="31"', 'Em mês mais curto, vale o último dia.', (string) ($voucher['day'] ?? '')) ?></div>
<?php if ($voucher): ?><?= field('from_date', 'Mudar valor e dia a partir de', 'date', 'required', 'Vale para os depósitos desta data em diante. Os que já caíram e os que você editou à mão ficam como estão.', Gf\Month::today()) ?><?php endif ?>
<div class="pair"><?= field('opening', 'Saldo inicial', 'text', 'required inputmode="decimal"', '', $plain('opening_cents') ?: '0') ?><?= field('opening_date', 'Saldo no começo do dia', 'date', 'required', 'Os depósitos e as compras contam a partir desta data.', $voucher['opening_date'] ?? Gf\Month::current()) ?></div>
<p class="hint"><?= h('O depósito entra sozinho no saldo todo mês. Para descontar uma compra, lance uma despesa e escolha o vale.') ?></p>
<?= $voucher ? '<p class="hint">' . h('Moeda: <strong>{moeda}</strong>. Ela não muda depois.', ['moeda' => e(Gf\Currency::label($voucher['currency']))]) . '</p>' : currencyNote() ?>
<button class="btn"><?= h('Salvar vale-alimentação') ?></button></form>
<?php else: ?>
<form method="post" action="<?= u('cartao.salvar') ?>" class="form"><?= csrf() ?><?= hidden('e', $w['id']) ?><?= hidden('id', $edit['id'] ?? 0) ?><?= hidden('version', $edit['version'] ?? 0) ?>
<div class="pair"><?= field('name', 'Nome', 'text', 'required maxlength="60"', 'Um apelido basta. Não digite o número do cartão.', $edit['name'] ?? '') ?><?= field('limit', 'Limite (opcional)', 'text', '', '', isset($edit['limit_cents']) ? Gf\Money::plain($edit['limit_cents'], $edit['currency']) : '') ?></div>
<div class="pair"><?= field('closing_day', 'Dia do fechamento', 'number', 'required min="1" max="31"', 'Compras a partir deste dia vão para a fatura seguinte.', (string) ($edit['closing_day'] ?? '')) ?><?= field('due_day', 'Dia do vencimento', 'number', 'required min="1" max="31"', '', (string) ($edit['due_day'] ?? '')) ?></div>
<?php if ($edit): ?><p class="hint"><?= h('Mudar os dias vale para as próximas compras. As que já existem ficam na fatura em que estão.') ?></p><?php endif ?>
<?= $edit ? '<p class="hint">' . h('Moeda: <strong>{moeda}</strong>. Ela não muda depois.', ['moeda' => e(Gf\Currency::label($edit['currency']))]) . '</p>' : currencyNote() ?>
<button class="btn"><?= h('Salvar cartão') ?></button></form><?php endif; endif ?>
