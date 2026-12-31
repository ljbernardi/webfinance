<?php $g = static fn (string $k): string => $x[$k] ?? ''; $num = 'inputmode="decimal" maxlength="80" autocomplete="off"'; $fueling = $kind === 'abastecimento'; $on = static fn (string $k): string => $g($k) === '1' ? ' checked' : ''; ?>
<?php place($w, 'veiculos') ?>
<p class="crumb"><a href="<?= u('veiculos', ['e' => $w['id'], 'v' => $v['id']]) ?>"><?= e($v['name']) ?></a></p>
<h1><?= h($old ? 'Editar registro' : ['abastecimento' => 'Novo abastecimento', 'manutencao' => 'Nova manutenção', 'odometro' => 'Anotar odômetro'][$kind]) ?></h1>
<?php if ($error): ?><p class="note bad" role="alert"><?= e($error) ?></p><?php endif ?>
<form method="post" action="<?= u('veiculo.registrar') ?>" class="form" id="registro"><?= csrf() ?><?= hidden('e', $w['id']) ?><?= hidden('v', $v['id']) ?><?= hidden('id', $old['id'] ?? 0) ?><?= hidden('version', $g('version')) ?><?= hidden('kind', $kind) ?>
<div class="pair"><?= field('date', 'Data', 'date', 'required min="2000-01-01" max="' . Gf\Month::today() . '"', '', $g('date')) ?>
<?= field('odometer', $kind === 'manutencao' ? 'Odômetro, em km (opcional)' : 'Odômetro, em km', 'text', ($kind === 'manutencao' ? '' : 'required ') . 'inputmode="numeric" maxlength="12" autocomplete="off"', $last ? t('Maior registrado: {km} km, em {data}.', ['km' => Gf\Lang::number($last['odometer']), 'data' => day($last['date'])]) : '', $g('odometer')) ?></div>
<?php if ($fueling): $fuels = ['' => t('Escolha')] + array_map(t(...), Gf\Vehicles::FUELS); ?>
<?php for ($i = 1; $i <= Gf\Vehicles::MAX_FUELS; $i++): ?>
<?php if ($i > 1): ?><details class="wide"<?= $g("fuel$i") . $g("liters$i") . $g("value$i") !== '' ? ' open' : '' ?>><summary><?= h($i === 2 ? 'Outro combustível na mesma abastecida' : 'Mais um combustível') ?></summary><?php endif ?>
<div class="pair"><?= select("fuel$i", 'Combustível', $fuels, $g("fuel$i"), $i === 1 ? 'required' : '') ?><?= field("liters$i", 'Litros', 'text', ($i === 1 ? 'required ' : '') . 'inputmode="decimal" maxlength="9" autocomplete="off"', '', $g("liters$i")) ?><?= field("value$i", 'Valor pago', 'text', ($i === 1 ? 'required ' : '') . $num, '', $g("value$i")) ?></div>
<?php if ($i > 1): ?></details><?php endif ?>
<?php endfor ?>
<label class="check"><input type="checkbox" name="full" value="1"<?= $on('full') ?>> <?= h('Completei o tanque') ?></label>
<label class="check"><input type="checkbox" name="missed" value="1"<?= $on('missed') ?>> <?= h('Esqueci de lançar um abastecimento antes deste') ?></label>
<p class="hint"><?= h('A média é calculada entre dois tanques completos. Se faltou lançar algum, só aquele trecho fica sem média.') ?></p>
<?php elseif ($kind === 'manutencao'): ?>
<fieldset><legend><?= h('Serviços') ?></legend>
<div class="services"><?php foreach ($services as $s): $n = $s['id']; ?><div><label class="check"><input type="checkbox" name="service<?= e($n) ?>" value="1"<?= $on("service$n") ?>> <?= e($s['name']) ?></label><input name="price<?= e($n) ?>" value="<?= e($g("price$n")) ?>" <?= $num ?> placeholder="<?= h('Valor (opcional)') ?>" aria-label="<?= h('Valor de {servico}', ['servico' => e($s['name'])]) ?>"></div>
<?php endforeach ?></div>
<div class="pair"><?= field('new_service', 'Outro serviço', 'text', 'maxlength="60" autocomplete="off"', 'Entra na lista para as próximas vezes.', $g('new_service')) ?><?= field('new_price', 'Valor do outro serviço', 'text', $num, '', $g('new_price')) ?></div>
</fieldset>
<?= field('total', 'Total da nota', 'text', $num, 'Pode ficar vazio se todos os serviços tiverem valor. Use zero se não custou nada.', $g('total')) ?>
<?php endif ?>
<?php if ($kind !== 'odometro'): ?>
<fieldset><legend><?= h('Pagamento') ?></legend>
<label class="check"><input type="checkbox" name="outside" value="1"<?= $on('outside') ?>> <?= h('Não lançar nas contas (só no controle do veículo)') ?></label>
<div class="fields" data-contas>
<div class="pair"><?= where($accounts, $cards, $g('where'), 'Escolha', '') ?><?= select('category', 'Categoria', options($categories), $g('category')) ?></div>
<div data-card class="fields"><div class="pair"><?= field('parts', 'Número de parcelas', 'number', 'min="1" max="99"', '', $g('parts') ?: '1') ?><?= field('invoice', 'Mês da fatura', 'month', 'placeholder="' . t('AAAA-MM') . '"', 'Deixe vazio para usar o dia de fechamento do cartão.', $g('invoice')) ?></div></div>
<?= select('person', 'Responsável', options($people, 'Ninguém em especial'), $g('person')) ?>
<label class="check" data-account><input type="checkbox" name="paid" value="1"<?= $on('paid') ?>> <?= h('Já pago') ?></label>
</div></fieldset>
<?= field('place', $fueling ? 'Posto (opcional)' : 'Oficina ou loja (opcional)', 'text', 'maxlength="60"', '', $g('place')) ?>
<?php endif ?>
<?= field('note', 'Observação (opcional)', 'text', 'maxlength="200"', '', $g('note')) ?>
<button class="btn"><?= h('Salvar') ?></button></form>
<?php if ($old): ?>
<form method="post" action="<?= u('veiculo.excluir-registro') ?>" class="after" data-confirm="<?= h('Excluir este registro e o lançamento dele nas contas?') ?>"><?= csrf() ?><?= hidden('e', $w['id']) ?><?= hidden('id', $old['id']) ?><?= hidden('version', $old['version']) ?><button class="link danger"><?= h('Excluir registro') ?></button></form>
<p class="hint"><?= h('Última alteração: {pessoa}, {data}.', ['pessoa' => e($old['updated_name'] ?? t('sistema')), 'data' => e(when($old['updated_at']))]) ?></p>
<?php endif ?>
