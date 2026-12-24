<?php use Gf\Month; $q = static fn (string $mm): string => u('fatura', ['e' => $w['id'], 'cartao' => $card['id'], 'mes' => substr($mm, 0, 7)]); ?>
<?php place($w, 'cartoes') ?>
<div class="head"><h1><?= e($card['name']) ?>, <?= e(Month::label($m)) ?></h1><?php if ($canEdit && !$card['archived']): ?><p class="row"><a class="btn" href="<?= u('lancamento.novo', ['e' => $w['id'], 'onde' => 'k' . $card['id']]) ?>">Nova compra</a></p><?php endif ?></div>
<?= yearbar($m, $q, 'Mês da fatura') ?>
<dl class="figures"><div><dt>Vencimento</dt><dd><?= day($inv['due']) ?></dd></div><div><dt>Total</dt><dd class="out"><?= money($inv['total']) ?></dd></div><div><dt>Pago</dt><dd><?= money($inv['paid']) ?></dd></div>
<div class="main"><dt><?= $inv['open'] < 0 ? 'Pago a mais' : 'Falta pagar' ?></dt><dd class="<?= $inv['open'] > 0 ? 'out' : '' ?>"><?= money(abs($inv['open'])) ?></dd></div></dl>
<?php if ($rows): ?>
<div class="scroll"><table class="entries"><thead><tr><th>Data</th><th>Descrição</th><th>Categoria</th><th>Pessoa</th><th class="num">Valor</th><th><span class="sr">Ações</span></th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr><td><?= dayIn($r['date'], substr($m, 0, 4)) ?></td>
<td><?php if ($canEdit && $r['type'] !== 'fatura'): ?><a href="<?= u('lancamento', ['e' => $w['id'], 'id' => $r['id']]) ?>"><?= e($r['description']) ?></a><?php else: ?><?= $r['type'] === 'fatura' ? 'Pagamento por ' . e($r['account']) : e($r['description']) ?><?php endif ?><?= $r['parts'] ? ' <span class="tag">' . e($r['part']) . '/' . e($r['parts']) . '</span>' : '' ?><?= $r['recurring_id'] ? ' <span class="tag">fixa</span>' : '' ?></td>
<td><?= e($r['category'] ?? '') ?></td><td><?= e($r['person'] ?? '') ?></td><td class="num"><span class="<?= $r['type'] === 'despesa' ? 'out' : ($r['type'] === 'receita' ? 'in' : '') ?>"><?= $r['type'] === 'despesa' ? '' : '− ' ?><?= money($r['amount_cents']) ?></span></td>
<td><?php if ($canEdit && $r['type'] === 'fatura'): ?><form method="post" action="<?= u('lancamento.excluir') ?>" data-confirm="Excluir este pagamento?"><?= csrf() ?><?= hidden('e', $w['id']) ?><?= hidden('id', $r['id']) ?><?= hidden('version', $r['version']) ?><button class="link danger">Excluir</button></form><?php endif ?></td></tr>
<?php endforeach ?></tbody></table></div>
<?php else: ?><p>Nenhuma compra nesta fatura.</p><?php endif ?>
<?php if ($canEdit && $inv['open'] > 0): ?>
<h2>Registrar pagamento</h2>
<?php if ($accounts): ?><form method="post" action="<?= u('fatura.pagar') ?>" class="form inline"><?= csrf() ?><?= hidden('e', $w['id']) ?><?= hidden('cartao', $card['id']) ?><?= hidden('mes', substr($m, 0, 7)) ?>
<?= select('from', 'Conta', options($accounts), count($accounts) === 1 ? (string) $accounts[0]['id'] : '', 'required data-missing="Selecione a conta para pagar a fatura."') ?><?= field('date', 'Data', 'date', 'required', '', min($inv['due'], Month::today())) ?><?= field('amount', 'Valor', 'text', 'required', '', Gf\Money::plain($inv['open'])) ?><button class="btn">Pagar</button></form>
<?php else: ?><p>Cadastre uma conta para registrar o pagamento.</p><?php endif ?><?php endif ?>
