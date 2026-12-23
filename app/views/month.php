<?php
use Gf\Month;
$q = static fn (string $mm): string => u('mes', ['e' => $w['id'], 'mes' => substr($mm, 0, 7)] + array_filter($f));
$card = static fn (array $i): string => u('fatura', ['e' => $w['id'], 'cartao' => $i['card_id'], 'mes' => substr($i['month'], 0, 7)]);
?>
<?php place($w, 'mes') ?>
<?php if ($undo): ?>
<form method="post" action="<?= u('lancamento.restaurar') ?>" class="note ok"><?= csrf() ?><?= hidden('e', $w['id']) ?><?= hidden('id', $undo) ?>Excluiu sem querer? <button class="link">Desfazer</button></form>
<?php endif ?>
<div class="head"><h1><?= e(ucfirst(Month::label($m))) ?></h1>
<?php if ($canEdit && !$empty): ?><p class="row"><?php foreach (['despesa' => 'Nova despesa', 'receita' => 'Nova receita', 'transferencia' => 'Transferir'] as $k => $n): ?><a class="btn<?= $k === 'despesa' ? '' : ' alt' ?>" href="<?= u('lancamento.novo', ['e' => $w['id'], 'tipo' => $k, 'mes' => substr($m, 0, 7)]) ?>"><?= $n ?></a><?php endforeach ?></p><?php endif ?>
</div>
<?= yearbar($m, $q, 'Mês', Month::add(Month::current(), 12)) ?>
<?php if ($empty && $canEdit): ?>
<p class="note ok">Comece cadastrando uma conta com o saldo de hoje. <a href="<?= u('contas', ['e' => $w['id']]) ?>">Cadastrar conta</a></p>
<?php endif ?>
<?php $names = array_filter([
    $f['conta'] ? array_column($accounts, 'name', 'id')[$f['conta']] ?? null : null,
    $f['categoria'] ? array_column($categories, 'name', 'id')[$f['categoria']] ?? null : null,
    $f['pessoa'] ? array_column($people, 'name', 'id')[$f['pessoa']] ?? null : null,
]);
$part = $f['categoria'] || $f['pessoa']; $others = $end - $start - $totals['in'] + $totals['out']; ?>
<?php if ($names): ?><p>Valores de <strong><?= e(implode(', ', $names)) ?></strong>. <a href="<?= u('mes', ['e' => $w['id'], 'mes' => substr($m, 0, 7)]) ?>">Ver tudo</a></p><?php endif ?>
<dl class="figures sum">
  <?php if (!$part): ?><div><dt>Saldo no início</dt><dd><?= money($start) ?></dd></div><?php endif ?>
  <div class="add"><dt>Entradas</dt><dd class="in"><?= money($totals['in']) ?></dd></div>
  <div class="less"><dt>Saídas</dt><dd class="out"><?= money($totals['out']) ?></dd></div>
  <?php if ($part): $r = $totals['in'] - $totals['out']; ?><div class="main equal"><dt>Entradas menos saídas</dt><dd class="<?= $r < 0 ? 'neg' : '' ?>"><?= money($r) ?></dd></div>
  <?php else: ?><?php if ($f['conta'] && $others !== 0): ?><div class="add"><dt>Transferências, faturas e outros</dt><dd><?= money($others) ?></dd></div><?php endif ?>
  <div class="main equal"><dt><?= $past ? 'Saldo no fim do mês' : 'Previsto para o fim do mês' ?></dt><dd class="<?= $end < 0 ? 'neg' : '' ?>"><?= money($end) ?></dd></div><?php endif ?>
</dl>
<?php if (!$past && !$part): ?><p class="hint">Saldo de hoje: <strong><?= money($today) ?></strong>. <?= !$f['conta'] ? 'A previsão inclui o que está pendente e as faturas em aberto.' : 'A previsão inclui o que está pendente nesta conta.' . ($open > 0 ? ' As faturas em aberto (' . money($open) . ') ficam fora, porque ainda não têm conta de pagamento.' : '') ?></p><?php endif ?>

<?php if ($oldBackup): ?><p class="note ok">Faz mais de 30 dias que este espaço não tem backup. <a href="<?= u('backup', ['e' => $w['id']]) ?>">Fazer backup agora</a></p><?php endif ?>
<?php if ($late || $lateInvoices): ?>
<div class="note bad"><p>De meses anteriores e ainda sem pagamento:</p><ul>
<?php foreach ($lateInvoices as $i): ?><li><a href="<?= $card($i) ?>">Fatura <?= e($i['name']) ?>, <?= e(Month::label($i['month'])) ?></a>: <span class="out"><?= money($i['open']) ?></span></li><?php endforeach ?>
<?php foreach (array_slice($late, 0, 8) as $r): ?><li><a href="<?= $r['loan_id'] || $r['investment_id'] ? u($r['loan_id'] ? 'emprestimo' : 'investimento', ['e' => $w['id'], 'id' => $r['loan_id'] ?? $r['investment_id']]) : u('lancamento', ['e' => $w['id'], 'id' => $r['id']]) ?>"><?= e($r['description']) ?></a>, <?= day($r['date']) ?>: <?= amount($r) ?></li><?php endforeach ?>
<?php if (count($late) > 8): ?><li>e mais <?= count($late) - 8 ?> lançamentos</li><?php endif ?>
</ul></div>
<?php endif ?>


<div class="cols">
<?php if ($accounts): ?>
<div><h2>Saldo de hoje por conta</h2>
<div class="scroll"><table><tbody><?php foreach ($accounts as $a): if (!$a['archived']): ?><tr><td><?= e($a['name']) ?></td><td class="num<?= ($balances[$a['id']] ?? 0) < 0 ? ' neg' : '' ?>"><?= money($balances[$a['id']] ?? 0) ?></td></tr><?php endif; endforeach ?></tbody></table></div></div>
<?php endif ?>
<?php if ($invoices): ?>
<div><h2>Faturas que vencem no mês</h2>
<div class="scroll"><table><thead><tr><th>Cartão</th><th>Vencimento</th><th class="num">Total</th><th>Situação</th></tr></thead><tbody>
<?php foreach ($invoices as $i): ?>
<tr><td><a href="<?= $card($i) ?>"><?= e($i['name']) ?></a></td><td><?= day($i['due']) ?></td><td class="num out"><?= money($i['total']) ?></td>
<td><?= $i['open'] <= 0 ? 'Paga' : ($i['paid'] > 0 ? 'Falta ' . money($i['open']) : 'Em aberto') ?></td></tr>
<?php endforeach ?></tbody></table></div></div>
<?php endif ?>
</div>

<h2>Lançamentos</h2>
<form method="get" action="index.php" class="filters"><?= hidden('r', 'mes') ?><?= hidden('e', $w['id']) ?><?= hidden('mes', substr($m, 0, 7)) ?>
  <?= select('conta', 'Conta', options($accounts, 'Todas'), (string) $f['conta']) ?>
  <?= select('categoria', 'Categoria', options($categories, 'Todas'), (string) $f['categoria']) ?>
  <?= select('pessoa', 'Pessoa', options($people, 'Todas'), (string) $f['pessoa']) ?>
  <button class="btn alt">Filtrar</button>
</form>
<?php if ($rows): ?>
<div class="scroll"><table class="entries"><thead><tr><th>Data</th><th>Descrição</th><th>Categoria</th><th>Onde</th><th>Pessoa</th><th class="num">Valor</th><th>Situação</th></tr></thead><tbody>
<?php foreach ($rows as $r): ?>
<tr<?= $r['paid'] ? '' : ' class="open"' ?>><td><?= dayIn($r['date'], substr($m, 0, 4)) ?></td>
<td><?php if ($r['type'] === 'fatura'): ?><a href="<?= $card(['month' => $r['invoice_month']] + $r) ?>"><?= e($r['description']) ?></a><?php elseif ($r['loan_id'] || $r['investment_id']): ?><a href="<?= u($r['loan_id'] ? 'emprestimo' : 'investimento', ['e' => $w['id'], 'id' => $r['loan_id'] ?? $r['investment_id']]) ?>"><?= e($r['description']) ?></a><?php elseif ($canEdit && !isset(MOVE_NAMES[$r['type']])): ?><a href="<?= u('lancamento', ['e' => $w['id'], 'id' => $r['id']]) ?>"><?= e($r['description']) ?></a><?php else: ?><?= e($r['description']) ?><?php endif ?><?= $r['parts'] ? ' <span class="tag">' . e($r['part']) . '/' . e($r['parts']) . '</span>' : '' ?><?= $r['recurring_id'] ? ' <span class="tag">fixa</span>' : '' ?></td>
<td><?= e($r['category'] ?? MOVE_NAMES[$r['type']] ?? '') ?></td>
<td><?= $r['type'] === 'transferencia' ? e($r['account']) . ' → ' . e($r['to_account']) : e($r['type'] === 'fatura' ? $r['account'] : $r['account'] ?? $r['card']) ?></td>
<td><?= e($r['person'] ?? '') ?></td><td class="num"><?= amount($r) ?></td>
<td><?php if ($canEdit && str_starts_with($r['type'], 'ajuste')): ?><form method="post" action="<?= u('lancamento.excluir') ?>" data-confirm="Excluir este ajuste?"><?= csrf() ?><?= hidden('e', $w['id']) ?><?= hidden('id', $r['id']) ?><?= hidden('version', $r['version']) ?><button class="link danger">Excluir</button></form><?php elseif ($r['paid']): ?><?= $r['card_id'] && $r['type'] !== 'fatura' ? 'Na fatura' : ($r['type'] === 'receita' ? 'Recebido' : 'Pago') ?><?php elseif ($canEdit): ?>
<form method="post" action="<?= u('lancamento.pagar') ?>"><?= csrf() ?><?= hidden('e', $w['id']) ?><?= hidden('id', $r['id']) ?><?= hidden('version', $r['version']) ?><button class="btn small"><?= $r['type'] === 'receita' ? 'Marcar recebido' : 'Marcar pago' ?></button></form>
<?php else: ?>Pendente<?php endif ?></td></tr>
<?php endforeach ?></tbody></table></div>
<?php else: ?><p>Nenhum lançamento <?= array_filter($f) ? 'com estes filtros' : 'neste mês' ?>.</p><?php endif ?>
