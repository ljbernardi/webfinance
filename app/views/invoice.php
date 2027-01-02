<?php use Gf\Month; $q = static fn (string $mm): string => u('fatura', ['e' => $w['id'], 'cartao' => $card['id'], 'mes' => substr($mm, 0, 7)]); ?>
<?php place($w, 'cartoes') ?>
<div class="head"><h1><?= e($card['name']) ?>, <?= e(Month::label($m)) ?></h1><?php if ($canEdit && !$card['archived']): ?><p class="row"><a class="btn" href="<?= u('lancamento.novo', ['e' => $w['id'], 'onde' => 'k' . $card['id']]) ?>"><?= h('Nova compra') ?></a></p><?php endif ?></div>
<?= yearbar($m, $q, 'Mês da fatura') ?>
<dl class="figures"><div><dt><?= h('Vencimento') ?></dt><dd><?= day($inv['due']) ?></dd></div><div><dt><?= h('Total') ?></dt><dd class="out"><?= money($inv['total'], $card['currency']) ?></dd></div><div><dt><?= h('Pago') ?></dt><dd><?= money($inv['paid'], $card['currency']) ?></dd></div>
<?php if ($inv['credit']): ?><div><dt><?= h('Crédito da anterior') ?></dt><dd><?= money($inv['credit'], $card['currency']) ?></dd></div><?php endif ?>
<div class="main"><dt><?= h($inv['open'] < 0 ? 'Crédito para a próxima' : 'Falta pagar') ?></dt><dd class="<?= $inv['open'] > 0 ? 'out' : '' ?>"><?= money(abs($inv['open']), $card['currency']) ?></dd></div></dl>
<?php if ($inv['open'] < 0): ?><p class="hint"><?= h('O que passou das compras abate a próxima fatura deste cartão.') ?></p><?php endif ?>
<?php if ($rows): ?>
<?= pdfButton() ?>
<div class="scroll"><table class="entries"><thead><tr><th><?= h('Data') ?></th><th><?= h('Descrição') ?></th><th><?= h('Categoria') ?></th><th><?= h('Pessoa') ?></th><th class="num"><?= h('Valor') ?></th><th><span class="sr"><?= h('Ações') ?></span></th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr><td><?= dayIn($r['date'], substr($m, 0, 4)) ?></td>
<td><?php if ($canEdit && $r['type'] !== 'fatura'): ?><a href="<?= u('lancamento', ['e' => $w['id'], 'id' => $r['id']]) ?>"><?= e($r['description']) ?></a><?php else: ?><?= $r['type'] === 'fatura' ? h('Pagamento por {conta}', ['conta' => e($r['account'])]) : e($r['description']) ?><?php endif ?><?= $r['parts'] ? ' <span class="tag">' . e($r['part']) . '/' . e($r['parts']) . '</span>' : '' ?><?= $r['recurring_id'] ? ' <span class="tag">' . h('fixa') . '</span>' : '' ?></td>
<td><?= e($r['category'] ?? '') ?></td><td><?= e($r['person'] ?? '') ?></td><td class="num"><span class="<?= $r['type'] === 'despesa' ? 'out' : ($r['type'] === 'receita' ? 'in' : '') ?>"><?= $r['type'] === 'despesa' ? '' : '− ' ?><?= money($r['amount_cents'], $card['currency']) ?></span></td>
<td><?php if ($canEdit && $r['type'] === 'fatura'): ?><form method="post" action="<?= u('lancamento.excluir') ?>" data-confirm="<?= h('Excluir este pagamento?') ?>"><?= csrf() ?><?= hidden('e', $w['id']) ?><?= hidden('id', $r['id']) ?><?= hidden('version', $r['version']) ?><button class="link danger"><?= h('Excluir') ?></button></form><?php endif ?></td></tr>
<?php endforeach ?></tbody></table></div>
<?php else: ?><p><?= h('Nenhuma compra nesta fatura.') ?></p><?php endif ?>
<?php if ($canEdit && $inv['open'] > 0): ?>
<h2><?= h('Registrar pagamento') ?></h2>
<?php if ($accounts): ?><form method="post" action="<?= u('fatura.pagar') ?>" class="form inline"><?= csrf() ?><?= once() ?><?= hidden('e', $w['id']) ?><?= hidden('cartao', $card['id']) ?><?= hidden('mes', substr($m, 0, 7)) ?>
<?= select('from', 'Conta', options($accounts), count($accounts) === 1 ? (string) $accounts[0]['id'] : '', 'required data-missing="' . h('Selecione a conta para pagar a fatura.') . '"') ?><?= field('date', 'Data', 'date', 'required', '', min($inv['due'], Month::today())) ?><?= field('amount', 'Valor', 'text', 'required', '', Gf\Money::plain($inv['open'], $card['currency'])) ?><button class="btn"><?= h('Pagar') ?></button></form>
<?php else: ?><p><?= h('Cadastre uma conta em {moeda} para registrar o pagamento.', ['moeda' => e(Gf\Currency::label($card['currency']))]) ?></p><?php endif ?><?php endif ?>
