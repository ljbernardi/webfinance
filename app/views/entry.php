<?php $g = static fn (string $k): string => (string) ($v[$k] ?? ''); ?>
<?php place($w, 'mes') ?>
<h1><?= $old ? 'Editar lançamento' : 'Novo lançamento' ?></h1>
<?php if ($error): ?><p class="note bad" role="alert"><?= e($error) ?></p><?php endif ?>
<?php if ($conflict): ?>
<div class="note bad" role="alert"><p><strong><?= e($conflict['updated_name'] ?? 'Outra pessoa') ?> salvou este lançamento enquanto você editava.</strong> Nada do que você digitou foi gravado ainda.</p>
<p>Está salvo agora: <?= e(Gf\Ledger::describe($conflict)) ?><?= $conflict['category'] ? ', ' . e($conflict['category']) : '' ?>, <?= e($conflict['card'] ?? $conflict['account']) ?>.</p>
<p>Salve de novo para trocar pelos seus valores, ou <a href="<?= u('lancamento', ['e' => $w['id'], 'id' => $old['id']]) ?>">fique com os que estão salvos</a>.</p></div>
<?php endif ?>
<?php if (!$old): ?>
<nav class="tabs small" aria-label="Tipo"><?php foreach (TYPE_NAMES as $k => $n): ?><a href="<?= u('lancamento.novo', ['e' => $w['id'], 'tipo' => $k, 'data' => $g('date')]) ?>"<?= $k === $type ? ' aria-current="page"' : '' ?>><?= $n ?></a><?php endforeach ?></nav>
<?php endif ?>
<form method="post" action="<?= u($old ? 'lancamento.salvar' : 'lancamento.criar') ?>" class="form" id="lancamento" data-suggest="<?= e(json_encode((object) $suggestions, JSON_UNESCAPED_UNICODE)) ?>">
  <?= csrf() ?><?= hidden('e', $w['id']) ?><?= $old ? hidden('id', $old['id']) . hidden('version', $version) : hidden('type', $type) ?>
  <div class="pair">
    <?= field('amount', 'Valor', 'text', 'required inputmode="text" maxlength="80" autocomplete="off"' . ($old ? '' : ' autofocus'), 'Aceita somas, como 70+138,50.', $g('amount')) ?>
    <?= field('date', 'Data', 'date', 'required min="2000-01-01" max="2099-12-31"', '', $g('date')) ?>
  </div>
  <?= field('description', 'Descrição', 'text', 'required maxlength="120" autocomplete="off" list="descricoes"', '', $g('description')) ?>
  <datalist id="descricoes"><?php foreach (array_keys($suggestions) as $d): ?><option value="<?= e($d) ?>"></option><?php endforeach ?></datalist>
  <?php if ($type === 'transferencia'): ?>
  <div class="pair"><?= select('from', 'Sai de', options($accounts), $g('from')) ?><?= select('to', 'Entra em', options($accounts), $g('to')) ?></div>
  <?php else: ?>
  <div class="pair"><?= where($accounts, $cards, $g('where')) ?><?= select('category', 'Categoria', options($categories), $g('category')) ?></div>
  <?php endif ?>
  <?= select('person', 'Responsável', options($people, 'Ninguém em especial') + ($old && $old['person_id'] ? [$old['person_id'] => $old['person']] : []), $g('person')) ?>
  <?php if ($type !== 'transferencia' && $cards): ?>
  <fieldset data-card><legend>Se for no cartão</legend>
    <?= field('invoice', 'Mês da fatura', 'month', 'placeholder="AAAA-MM"', 'Deixe vazio para usar o dia de fechamento do cartão.', $g('invoice')) ?>
    <?php if (!$old && $type === 'despesa'): ?>
    <div class="pair"><?= field('parts', 'Número de parcelas', 'number', 'min="1" max="99"', '', $g('parts') ?: '1') ?><?= field('first', 'Começar na parcela', 'number', 'min="1" max="99"', 'Use para uma compra que já está em andamento.', $g('first') ?: '1') ?></div>
    <?= select('amount_is', 'O valor informado é', ['total' => 'da compra inteira', 'parcela' => 'de cada parcela'], $g('amount_is') ?: 'total') ?>
    <?php endif ?>
  </fieldset>
  <?php endif ?>
  <label class="check" data-account><input type="checkbox" name="paid" value="1"<?= $g('paid') === '1' ? ' checked' : '' ?>> <?= $type === 'receita' ? 'Já recebido' : ($type === 'transferencia' ? 'Já feita' : 'Já pago') ?> (datas futuras ficam pendentes)</label>
  <?php if ($old && $old['group_key']): ?><?= select('scope', 'Parcela ' . $old['part'] . ' de ' . $old['parts'], ['uma' => 'Alterar só esta', 'proximas' => 'Alterar esta e as próximas'], $g('scope')) ?><p class="hint">Data, cartão e mês da fatura mudam só nesta parcela.</p><?php endif ?>
  <p class="row"><button class="btn">Salvar</button><?php if (!$old): ?> <button class="btn alt" name="again" value="1">Salvar e lançar outro</button><?php endif ?></p>
</form>
<?php if ($old): ?>
<form method="post" action="<?= u('lancamento.excluir') ?>" class="after" data-confirm="Excluir este lançamento?"><?= csrf() ?><?= hidden('e', $w['id']) ?><?= hidden('id', $old['id']) ?><?= hidden('version', $version) ?>
<?php if ($old['group_key']): ?><?= str_replace('s-scope', 's-scope2', select('scope', 'Ao excluir', ['uma' => 'Excluir só esta parcela', 'proximas' => 'Excluir esta e as próximas'])) ?><?php endif ?>
<button class="link danger">Excluir lançamento</button></form>
<p class="hint">Última alteração: <?= e($old['updated_name'] ?? 'sistema') ?>, <?= e(when($old['updated_at'])) ?>.</p>
<?php endif ?>
