<?php place($w, 'veiculos') ?>
<h1><?= h($old ? 'Dados do veículo' : 'Novo veículo') ?></h1>
<?php if ($error): ?><p class="note bad" role="alert"><?= e($error) ?></p><?php endif ?>
<?php if (!$old): ?><?= currencyNote() ?><?php endif ?>
<form method="post" action="<?= u('veiculo.salvar') ?>" class="form"><?= csrf() ?><?= hidden('e', $w['id']) ?><?= hidden('id', $old['id'] ?? 0) ?><?= hidden('version', $x['version'] ?? 0) ?>
<div class="pair"><?= field('name', 'Nome ou apelido', 'text', 'required maxlength="60"', 'É como ele aparece nas listas e nos lançamentos.', $x['name'] ?? '') ?><?= field('plate', 'Placa', 'text', 'maxlength="12" autocapitalize="characters" autocomplete="off"', '', $x['plate'] ?? '') ?></div>
<div class="pair"><?= field('maker', 'Fabricante', 'text', 'maxlength="60"', '', $x['maker'] ?? '') ?><?= field('model', 'Modelo', 'text', 'maxlength="60"', '', $x['model'] ?? '') ?></div>
<div class="pair"><?= field('tank', 'Capacidade do tanque, em litros', 'text', 'required inputmode="decimal" maxlength="9" autocomplete="off"', 'Ajuda a conferir os litros e a separar a média de cada combustível.', $x['tank'] ?? '') ?>
<?php if (!$old): ?><?= field('odometer', 'Odômetro hoje, em km', 'text', 'inputmode="numeric" maxlength="12" autocomplete="off"', 'Pode ficar vazio.', $x['odometer'] ?? '') ?><?php endif ?></div>
<button class="btn"><?= h('Salvar veículo') ?></button></form>
