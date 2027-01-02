<?php $g = static fn (string $k): string => (string) ($v[$k] ?? ''); ?>
<?php $coins = array_column($accounts, 'currency', 'id'); $mixed = count(array_unique([...$coins, ...array_column($cards, 'currency')])) > 1;
$hasCrypto = array_any($coins, Gf\Currency::isCrypto(...)); $cost = $hasCrypto && isset(COST_HINTS[$type]) ? field('cost', 'Custo de aquisição em reais', 'text', 'inputmode="decimal" maxlength="80" autocomplete="off"', COST_HINTS[$type], $g('cost')) : '';
$sale = $hasCrypto && isset(SALE_HINTS[$type]) ? field('sale', 'Valor da venda em reais', 'text', 'inputmode="decimal" maxlength="80" autocomplete="off"', SALE_HINTS[$type], $g('sale')) : '';
$byWhere = []; foreach (['c' => $accounts, 'k' => $cards] as $p => $l) { foreach ($l as $i) { $byWhere[$p . $i['id']] = $i['currency']; } } ?>
<?php place($w, 'mes') ?>
<h1><?= h($old ? 'Editar lançamento' : 'Novo lançamento') ?></h1>
<?php if ($error): ?><p class="note bad" role="alert"><?= e($error) ?></p><?php endif ?>
<?php if ($conflict): ?>
<div class="note bad" role="alert"><p><?= h('<strong>{pessoa} salvou este lançamento enquanto você editava.</strong> Nada do que você digitou foi gravado ainda.', ['pessoa' => e($conflict['updated_name'] ?? t('Outra pessoa'))]) ?></p>
<p><?= h('Está salvo agora:') ?> <?= e(Gf\Ledger::describe($conflict)) ?><?= $conflict['category'] ? ', ' . e($conflict['category']) : '' ?>, <?= e($conflict['card'] ?? $conflict['account']) ?>.</p>
<p><?= h('Salve de novo para trocar pelos seus valores, ou <a href="{link}">fique com os que estão salvos</a>.', ['link' => u('lancamento', ['e' => $w['id'], 'id' => $old['id']])]) ?></p></div>
<?php endif ?>
<?php if (!$old): ?>
<nav class="tabs small" aria-label="<?= h('Tipo') ?>"><?php foreach (TYPE_NAMES as $k => $n): ?><a href="<?= u('lancamento.novo', ['e' => $w['id'], 'tipo' => $k, 'data' => $g('date')]) ?>"<?= $k === $type ? ' aria-current="page"' : '' ?>><?= h($n) ?></a><?php endforeach ?></nav>
<?php endif ?>
<form method="post" action="<?= u($old ? 'lancamento.salvar' : 'lancamento.criar') ?>" class="form" id="lancamento"<?= $mixed || $hasCrypto ? ' data-moedas="' . e(json_encode($byWhere, JSON_THROW_ON_ERROR)) . '"' : '' ?><?= $hasCrypto ? ' data-criptos="' . e(implode(' ', array_keys(Gf\Currency::CRYPTO))) . '"' : '' ?> data-suggest="<?= e(json_encode((object) $suggestions, JSON_UNESCAPED_UNICODE)) ?>">
  <?= csrf() ?><?= hidden('e', $w['id']) ?><?= $old ? hidden('id', $old['id']) . hidden('version', $version) : hidden('type', $type) . once() ?>
  <div class="pair">
    <?= field('amount', 'Valor', 'text', 'required inputmode="decimal" maxlength="80" autocomplete="off"' . ($old ? '' : ' autofocus'), 'Aceita somas, como 70+138,50.', $g('amount')) ?>
    <?= field('date', 'Data', 'date', 'required min="2000-01-01" max="2099-12-31"', '', $g('date')) ?>
  </div>
  <?= field('description', 'Descrição', 'text', 'required maxlength="120" autocomplete="off" list="descricoes"', '', $g('description')) ?>
  <datalist id="descricoes"><?php foreach (array_keys($suggestions) as $d): ?><option value="<?= e($d) ?>"></option><?php endforeach ?></datalist>
  <?php if ($type === 'transferencia'): ?>
  <div class="pair"><?= select('from', 'Sai de', accountOptions($accounts), $g('from')) ?><?= select('to', 'Entra em', accountOptions($accounts), $g('to')) ?></div>
  <?php if (count(array_unique($coins)) > 1): ?><div data-entra><?= field('amount_to', 'Valor que entra', 'text', 'inputmode="decimal" maxlength="80" autocomplete="off"', 'Preencha se as contas têm moedas diferentes. O campo Valor é o que sai.', $g('amount_to')) ?></div><?php endif ?>
  <?php else: ?>
  <div class="pair"><?= where($accounts, $cards, $g('where')) ?><?= select('category', 'Categoria', options($categories), $g('category')) ?></div>
  <?php endif ?>
  <?php if ($cost): ?><div data-custo><?= $cost ?></div><?php endif ?>
  <?php if ($sale): ?><div data-venda><?= $sale ?></div><?php endif ?>
  <?= select('person', 'Responsável', options($people, 'Ninguém em especial') + ($old && $old['person_id'] ? [$old['person_id'] => $old['person']] : []), $g('person')) ?>
  <?php if ($type !== 'transferencia' && $cards): ?>
  <fieldset data-card><legend><?= h('Se for no cartão') ?></legend>
    <?= field('invoice', 'Mês da fatura', 'month', 'placeholder="' . t('AAAA-MM') . '"', 'Deixe vazio para usar o dia de fechamento do cartão.', $g('invoice')) ?>
    <?php if (!$old && $type === 'despesa'): ?>
    <div class="pair"><?= field('parts', 'Número de parcelas', 'number', 'min="1" max="99"', '', $g('parts') ?: '1') ?><?= field('first', 'Começar na parcela', 'number', 'min="1" max="99"', 'Use para uma compra que já está em andamento.', $g('first') ?: '1') ?></div>
    <?= select('amount_is', 'O valor informado é', array_map(t(...), ['total' => 'da compra inteira', 'parcela' => 'de cada parcela']), $g('amount_is') ?: 'total') ?>
    <?php endif ?>
  </fieldset>
  <?php endif ?>
  <label class="check" data-account><input type="checkbox" name="paid" value="1"<?= $g('paid') === '1' ? ' checked' : '' ?>> <?= h($type === 'receita' ? 'Já recebido' : ($type === 'transferencia' ? 'Já feita' : 'Já pago')) ?> <?= h('(datas futuras ficam pendentes)') ?></label>
  <?php if ($old && $old['group_key']): ?><?= select('scope', t('Parcela {n} de {total}', ['n' => $old['part'], 'total' => $old['parts']]), array_map(t(...), ['uma' => 'Alterar só esta', 'proximas' => 'Alterar esta e as próximas']), $g('scope')) ?><p class="hint"><?= h('Data, cartão e mês da fatura mudam só nesta parcela.') ?></p><?php endif ?>
  <?php if ($ask): ?><label class="check"><input type="checkbox" name="<?= Gf\AskFirst::FIELD ?>" value="1" required> <?= h('Mudar também as faturas que já têm pagamento') ?></label><?php endif ?>
  <p class="row"><button class="btn"><?= h('Salvar') ?></button><?php if (!$old): ?> <button class="btn alt" name="again" value="1"><?= h('Salvar e lançar outro') ?></button><?php endif ?></p>
</form>
<?php if ($old): ?>
<form method="post" action="<?= u('lancamento.excluir') ?>" class="after" data-confirm="<?= h('Excluir este lançamento?') ?>"><?= csrf() ?><?= hidden('e', $w['id']) ?><?= hidden('id', $old['id']) ?><?= hidden('version', $version) ?>
<?php if ($old['group_key']): ?><?= str_replace('s-scope', 's-scope2', select('scope', 'Ao excluir', array_map(t(...), ['uma' => 'Excluir só esta parcela', 'proximas' => 'Excluir esta e as próximas']))) ?><?php endif ?>
<button class="link danger"><?= h('Excluir lançamento') ?></button></form>
<p class="hint"><?= h('Última alteração: {pessoa}, {data}.', ['pessoa' => e($old['updated_name'] ?? t('sistema')), 'data' => e(when($old['updated_at']))]) ?></p>
<?php endif ?>
