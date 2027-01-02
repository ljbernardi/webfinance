<?php
use Gf\Month;
$q = static fn (string $mm): string => u('mes', ['e' => $w['id'], 'mes' => substr($mm, 0, 7)] + array_filter($f));
$card = static fn (array $i): string => u('fatura', ['e' => $w['id'], 'cartao' => $i['card_id'], 'mes' => substr($i['month'], 0, 7)]);
?>
<?php place($w, 'mes') ?>
<?php if ($undo): ?>
<form method="post" action="<?= u('lancamento.restaurar') ?>" class="note ok"><?= csrf() ?><?= hidden('e', $w['id']) ?><?= hidden('id', $undo) ?><?= h('Excluiu sem querer?') ?> <button class="link"><?= h('Desfazer') ?></button></form>
<?php endif ?>
<div class="head"><h1><?= e(ucfirst(Month::label($m))) ?></h1>
<?php if ($canEdit && !$empty): ?><p class="row"><?php foreach (['despesa' => 'Nova despesa', 'receita' => 'Nova receita', 'transferencia' => 'Transferir'] as $k => $n): ?><a class="btn<?= $k === 'despesa' ? '' : ' alt' ?>" href="<?= u('lancamento.novo', ['e' => $w['id'], 'tipo' => $k, 'mes' => substr($m, 0, 7)]) ?>"><?= h($n) ?></a><?php endforeach ?></p><?php endif ?>
</div>
<?php require __DIR__ . '/alertas.php' ?>
<?= yearbar($m, $q, 'Mês', Month::add(Month::current(), 12)) ?>
<?php if ($empty && $canEdit): ?>
<p class="note ok"><?= h('Comece cadastrando uma conta com o saldo de hoje.') ?> <a href="<?= u('contas', ['e' => $w['id']]) ?>"><?= h('Cadastrar conta') ?></a></p>
<?php endif ?>
<?php $names = array_filter([
    $f['conta'] ? array_column($accounts, 'name', 'id')[$f['conta']] ?? null : null,
    $f['categoria'] ? array_column($categories, 'name', 'id')[$f['categoria']] ?? null : null,
    $f['pessoa'] ? array_column($people, 'name', 'id')[$f['pessoa']] ?? null : null,
]);
$part = $f['categoria'] || $f['pessoa']; ['start' => $start, 'end' => $end, 'in' => $in, 'out' => $out, 'today' => $today, 'open' => $open] = $sum; $others = $end - $start - $in + $out; ?>
<?php if ($names): ?><p><?= h('Valores de <strong>{filtros}</strong>.', ['filtros' => e(implode(', ', $names))]) ?> <a href="<?= u('mes', ['e' => $w['id'], 'mes' => substr($m, 0, 7)]) ?>"><?= h('Ver tudo') ?></a></p><?php endif ?>
<?php if ($more): ?><h2><?= e(Gf\Currency::label($cur)) ?></h2><?php endif ?>
<dl class="figures sum">
  <?php if (!$part): ?><div><dt><?= h('Saldo no início') ?></dt><dd><?= money($start, $cur) ?></dd></div><?php endif ?>
  <div class="add"><dt><?= h('Entradas') ?></dt><dd class="in"><?= money($in, $cur) ?></dd></div>
  <div class="less"><dt><?= h('Saídas') ?></dt><dd class="out"><?= money($out, $cur) ?></dd></div>
  <?php if ($part): $r = $in - $out; ?><div class="main equal"><dt><?= h('Entradas menos saídas') ?></dt><dd class="<?= $r < 0 ? 'neg' : '' ?>"><?= money($r, $cur) ?></dd></div>
  <?php else: ?><?php if (($f['conta'] || $more) && $others !== 0): ?><div class="add"><dt><?= h('Transferências, faturas e outros') ?></dt><dd><?= money($others, $cur) ?></dd></div><?php endif ?>
  <div class="main equal"><dt><?= h($past ? 'Saldo no fim do mês' : 'Previsto para o fim do mês') ?></dt><dd class="<?= $end < 0 ? 'neg' : '' ?>"><?= money($end, $cur) ?></dd></div><?php endif ?>
</dl>
<?php if (!$past && !$part): ?><p class="hint"><?= h('Saldo de hoje: <strong>{valor}</strong>.', ['valor' => money($today, $cur)]) ?> <?= !$f['conta'] ? h('A previsão inclui o que está pendente e as faturas em aberto.') : h('A previsão inclui o que está pendente nesta conta.') . ($open > 0 && !$onVoucher ? ' ' . h('As faturas em aberto ({valor}) ficam fora, porque ainda não têm conta de pagamento.', ['valor' => money($open, $cur)]) : '') ?></p><?php endif ?>
<?php if ($more): ?>
<h2><?= h('Outras moedas') ?></h2>
<div class="scroll"><table class="stack"><thead><tr><th><?= h('Moeda') ?></th><?php if (!$part): ?><th class="num"><?= h('Saldo no início') ?></th><?php endif ?><th class="num"><?= h('Entradas') ?></th><th class="num"><?= h('Saídas') ?></th><?php if (!$part): ?><th class="num"><?= h($past ? 'Saldo no fim do mês' : 'Previsto para o fim do mês') ?></th><?php if (!$past): ?><th class="num"><?= h('Saldo de hoje') ?></th><?php endif; endif ?></tr></thead><tbody>
<?php foreach ($more as $c => $x): ?><tr><td><?= e(Gf\Currency::label($c)) ?></td><?php if (!$part): ?><td class="num"><?= money($x['start'], $c) ?></td><?php endif ?><td class="num in"><?= money($x['in'], $c) ?></td><td class="num out"><?= money($x['out'], $c) ?></td><?php if (!$part): ?><td class="num<?= $x['end'] < 0 ? ' neg' : '' ?>"><?= money($x['end'], $c) ?></td><?php if (!$past): ?><td class="num<?= $x['today'] < 0 ? ' neg' : '' ?>"><?= money($x['today'], $c) ?></td><?php endif; endif ?></tr>
<?php endforeach ?></tbody></table></div>
<p class="hint"><?= h('Valores de moedas diferentes não são somados nem convertidos.') ?></p>
<?php endif ?>
<?php if ($vouchers): ?>
<h2><?= h('Vale-alimentação') ?></h2>
<div class="scroll"><table class="stack"><thead><tr><th><?= h('Vale') ?></th><?php if (!$part): ?><th class="num"><?= h('Saldo no início') ?></th><?php endif ?><th class="num"><?= h('Depósitos') ?></th><th class="num"><?= h('Compras') ?></th><?php if (!$part): ?><th class="num"><?= h($past ? 'Saldo no fim do mês' : 'Previsto para o fim do mês') ?></th><?php if (!$past): ?><th class="num"><?= h('Saldo de hoje') ?></th><?php endif; endif ?></tr></thead><tbody>
<?php foreach ($vouchers as $x): $c = $x['currency']; ?><tr><td><a href="<?= u('mes', ['e' => $w['id'], 'mes' => substr($m, 0, 7), 'conta' => $x['id']]) ?>"><?= e($x['name']) ?></a></td><?php if (!$part): ?><td class="num"><?= money($x['start'], $c) ?></td><?php endif ?><td class="num in"><?= money($x['in'], $c) ?></td><td class="num out"><?= money($x['out'], $c) ?></td><?php if (!$part): ?><td class="num<?= $x['end'] < 0 ? ' neg' : '' ?>"><?= money($x['end'], $c) ?></td><?php if (!$past): ?><td class="num<?= $x['today'] < 0 ? ' neg' : '' ?>"><?= money($x['today'], $c) ?></td><?php endif; endif ?></tr>
<?php endforeach ?></tbody></table></div>
<p class="hint"><?= h('O vale só paga alimentação, então o saldo, os depósitos e as compras dele não entram nos totais acima.') ?></p>
<?php endif ?>

<?php if ($oldBackup): ?><p class="note ok"><?= h('Faz mais de 30 dias que este espaço não tem backup.') ?> <a href="<?= u('backup', ['e' => $w['id']]) ?>"><?= h('Fazer backup agora') ?></a></p><?php endif ?>
<?php if ($late || $lateInvoices): ?>
<div class="note bad"><p><?= h('De meses anteriores e ainda sem pagamento:') ?></p><ul>
<?php foreach ($lateInvoices as $i): ?><li><a href="<?= $card($i) ?>"><?= h('Fatura {cartao}, {mes}', ['cartao' => e($i['name']), 'mes' => e(Month::label($i['month']))]) ?></a>: <span class="out"><?= money($i['open'], $i['currency']) ?></span></li><?php endforeach ?>
<?php foreach (array_slice($late, 0, 8) as $r): ?><li><a href="<?= $r['loan_id'] || $r['investment_id'] ? u($r['loan_id'] ? 'emprestimo' : 'investimento', ['e' => $w['id'], 'id' => $r['loan_id'] ?? $r['investment_id']]) : u('lancamento', ['e' => $w['id'], 'id' => $r['id']]) ?>"><?= e($r['description']) ?></a>, <?= day($r['date']) ?>: <?= amount($r) ?></li><?php endforeach ?>
<?php if (count($late) > 8): ?><li><?= h('e mais {n} lançamentos', ['n' => count($late) - 8]) ?></li><?php endif ?>
</ul></div>
<?php endif ?>


<div class="cols">
<?php if ($own = array_filter($accounts, static fn (array $a): bool => !Gf\Voucher::is($a))): ?>
<div><h2><?= h('Saldo de hoje por conta') ?></h2>
<div class="scroll"><table><tbody><?php foreach ($own as $a): if (!$a['archived']): ?><tr><td><?= e($a['name']) ?></td><td class="num<?= ($balances[$a['id']] ?? 0) < 0 ? ' neg' : '' ?>"><?= money($balances[$a['id']] ?? 0, $a['currency']) ?></td></tr><?php endif; endforeach ?></tbody></table></div></div>
<?php endif ?>
<?php if ($invoices): ?>
<div><h2><?= h('Faturas que vencem no mês') ?></h2>
<div class="scroll"><table><thead><tr><th><?= h('Cartão') ?></th><th><?= h('Vencimento') ?></th><th class="num"><?= h('Total') ?></th><th><?= h('Situação') ?></th></tr></thead><tbody>
<?php foreach ($invoices as $i): ?>
<tr><td><a href="<?= $card($i) ?>"><?= e($i['name']) ?></a></td><td><?= day($i['due']) ?></td><td class="num out"><?= money($i['total'], $i['currency']) ?></td>
<td><?= $i['open'] <= 0 ? h('Paga') : ($i['paid'] > 0 || $i['credit'] > 0 ? h('Falta {valor}', ['valor' => money($i['open'], $i['currency'])]) : h('Em aberto')) ?></td></tr>
<?php endforeach ?></tbody></table></div></div>
<?php endif ?>
</div>

<h2><?= h('Lançamentos') ?></h2>
<form method="get" action="index.php" class="filters"><?= hidden('r', 'mes') ?><?= hidden('e', $w['id']) ?><?= hidden('mes', substr($m, 0, 7)) ?>
  <?= select('conta', 'Conta', accountOptions($accounts, 'Todas'), (string) $f['conta']) ?>
  <?= select('categoria', 'Categoria', options($categories, 'Todas'), (string) $f['categoria']) ?>
  <?= select('pessoa', 'Pessoa', options($people, 'Todas'), (string) $f['pessoa']) ?>
  <button class="btn alt"><?= h('Filtrar') ?></button>
</form>
<?php if (!$empty): ?><?= pdfButton() ?><?php endif ?>
<?php if ($rows): ?>
<div class="scroll"><table class="entries"><thead><tr><th><?= h('Data') ?></th><th><?= h('Descrição') ?></th><th><?= h('Categoria') ?></th><th><?= h('Onde') ?></th><th><?= h('Pessoa') ?></th><th class="num"><?= h('Valor') ?></th><th><?= h('Situação') ?></th></tr></thead><tbody>
<?php foreach ($rows as $r): ?>
<tr<?= $r['paid'] ? '' : ' class="open"' ?>><td><?= dayIn($r['date'], substr($m, 0, 4)) ?></td>
<td><?php if ($r['type'] === 'fatura'): ?><a href="<?= $card(['month' => $r['invoice_month']] + $r) ?>"><?= e($r['description']) ?></a><?php elseif ($r['loan_id'] || $r['investment_id']): ?><a href="<?= u($r['loan_id'] ? 'emprestimo' : 'investimento', ['e' => $w['id'], 'id' => $r['loan_id'] ?? $r['investment_id']]) ?>"><?= e($r['description']) ?></a><?php elseif ($canEdit && !isset(MOVE_NAMES[$r['type']])): ?><a href="<?= u('lancamento', ['e' => $w['id'], 'id' => $r['id']]) ?>"><?= e($r['description']) ?></a><?php else: ?><?= e($r['description']) ?><?php endif ?><?= $r['parts'] ? ' <span class="tag">' . e($r['part']) . '/' . e($r['parts']) . '</span>' : '' ?><?= $r['recurring_id'] ? ' <span class="tag">' . h('fixa') . '</span>' : '' ?></td>
<td><?= e($r['category'] ?? t(MOVE_NAMES[$r['type']] ?? '')) ?></td>
<td><?= $r['type'] === 'transferencia' ? e($r['account']) . ' → ' . e($r['to_account']) : e($r['type'] === 'fatura' ? $r['account'] : $r['account'] ?? $r['card']) ?></td>
<td><?= e($r['person'] ?? '') ?></td><td class="num"><?= amount($r) ?></td>
<td><?php if ($canEdit && str_starts_with($r['type'], 'ajuste')): ?><form method="post" action="<?= u('lancamento.excluir') ?>" data-confirm="<?= h('Excluir este ajuste?') ?>"><?= csrf() ?><?= hidden('e', $w['id']) ?><?= hidden('id', $r['id']) ?><?= hidden('version', $r['version']) ?><button class="link danger"><?= h('Excluir') ?></button></form><?php elseif ($r['paid']): ?><?= h($r['card_id'] && $r['type'] !== 'fatura' ? 'Na fatura' : ($r['type'] === 'receita' ? 'Recebido' : 'Pago')) ?><?php elseif ($canEdit): ?>
<form method="post" action="<?= u('lancamento.pagar') ?>"><?= csrf() ?><?= hidden('e', $w['id']) ?><?= hidden('id', $r['id']) ?><?= hidden('version', $r['version']) ?><button class="btn small"><?= h($r['type'] === 'receita' ? 'Marcar recebido' : 'Marcar pago') ?></button></form>
<?php else: ?><?= h('Pendente') ?><?php endif ?></td></tr>
<?php endforeach ?></tbody></table></div>
<?php else: ?><p><?= h(array_filter($f) ? 'Nenhum lançamento com estes filtros.' : 'Nenhum lançamento neste mês.') ?></p><?php endif ?>
