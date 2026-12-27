<?php place($w, 'carteiras') ?>
<h1><?= h('Carteiras') ?></h1>
<p><?= h('Para dinheiro em espécie ou criptomoedas. As carteiras recebem lançamentos e transferências como as contas.') ?></p>
<?php if ($list): ?><div class="scroll"><table class="stack"><thead><tr><th><?= h('Nome') ?></th><th><?= h('Tipo') ?></th><th><?= h('Moeda') ?></th><th class="num"><?= h('Saldo de hoje') ?></th><th><span class="sr"><?= h('Ações') ?></span></th></tr></thead><tbody>
<?php foreach ($list as $a): ?><tr><td><?= e($a['name']) ?><?= $a['archived'] ? ' <span class="tag">' . h('arquivada') . '</span>' : '' ?></td><td><?= h(WALLET_KINDS[$a['kind']]) ?></td><td><?= e(Gf\Currency::label($a['currency'])) ?></td><td class="num<?= ($balances[$a['id']] ?? 0) < 0 ? ' neg' : '' ?>"><?= money($balances[$a['id']] ?? 0, $a['currency']) ?></td>
<td class="acts"><?php if ($canEdit): ?><a href="<?= u('carteiras', ['e' => $w['id'], 'editar' => $a['id']]) ?>"><?= h('Editar') ?></a> <?= archiveButton($w, 'conta', $a) ?><?php endif ?></td></tr><?php endforeach ?></tbody></table></div>
<?php else: ?><p><?= h('Nenhuma carteira cadastrada.') ?></p><?php endif ?>
<?php if ($canEdit): ?>
<h2><?= h($edit ? 'Editar carteira' : 'Nova carteira') ?></h2>
<form method="post" action="<?= u('carteira.salvar') ?>" class="form" id="carteira"><?= csrf() ?><?= hidden('e', $w['id']) ?><?= hidden('id', $edit['id'] ?? 0) ?><?= hidden('version', $edit['version'] ?? 0) ?>
<?= field('name', 'Nome', 'text', 'required maxlength="60"', '', $edit['name'] ?? '') ?>
<?php if ($edit): ?>
<p class="hint"><?= h('{tipo}, <strong>{moeda}</strong>. O tipo e a moeda não mudam. Se foi criada errada, crie outra e arquive esta.', ['tipo' => h(WALLET_KINDS[$edit['kind']]), 'moeda' => e(Gf\Currency::label($edit['currency']))]) ?></p>
<?php else: ?>
<label class="check"><input type="checkbox" name="cripto" value="1"> <?= h('É uma carteira de criptomoeda') ?></label>
<div data-cripto="1"><?= select('moeda', 'Criptomoeda', ['' => t('Selecione na lista')] + Gf\Currency::cryptoOptions()) ?></div>
<div data-cripto="0"><?= currencyNote('Moeda da carteira física: <strong>{moeda}</strong>. Para usar outra, <a href="{link}">troque a sua moeda</a> antes de salvar.') ?></div>
<p class="hint"><?= h('O tipo e a moeda não mudam depois de salvar. Se errar, crie outra carteira.') ?></p>
<?php endif ?>
<div class="pair"><?= field('opening', 'Saldo inicial', 'text', 'required inputmode="decimal"', $edit && $edit['kind'] === 'cripto' ? 'Aceita até 8 casas decimais.' : '', $edit ? Gf\Money::plain($edit['opening_cents'], $edit['currency']) : '0') ?><?= field('opening_date', 'Saldo no começo do dia', 'date', 'required', 'Só entram lançamentos a partir desta data.', $edit['opening_date'] ?? Gf\Month::current()) ?></div>
<button class="btn"><?= h('Salvar carteira') ?></button></form><?php endif ?>
