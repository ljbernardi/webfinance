<?php $g = static fn (string $k): string => $x[$k] ?? ''; $num = 'inputmode="decimal" maxlength="80" autocomplete="off"'; $fueling = $kind === 'abastecimento'; $on = static fn (string $k): string => $g($k) === '1' ? ' checked' : ''; ?>
<?php place($w, 'veiculos') ?>
<p class="crumb"><a href="<?= u('veiculos', ['e' => $w['id'], 'v' => $v['id']]) ?>"><?= e($v['name']) ?></a></p>
<h1><?= h($old ? 'Editar registro' : ['abastecimento' => 'Novo abastecimento', 'manutencao' => 'Nova manutenção', 'despesa' => 'Nova despesa do veículo', 'odometro' => 'Anotar odômetro'][$kind]) ?></h1>
<?php if ($error): ?><p class="note bad" role="alert"><?= e($error) ?></p><?php endif ?>
<form method="post" action="<?= u('veiculo.registrar') ?>" class="form" id="registro" data-casas="<?= e(Gf\Currency::digits($v['currency'])) ?>" data-ponto="<?= e(Gf\Lang::point()) ?>"<?= $prices ? ' data-precos="' . e(json_encode($prices, JSON_THROW_ON_ERROR)) . '"' : '' ?>><?= csrf() ?><?= $old ? '' : once() ?><?= hidden('e', $w['id']) ?><?= hidden('v', $v['id']) ?><?= hidden('id', $old['id'] ?? 0) ?><?= hidden('version', $g('version')) ?><?= hidden('kind', $kind) ?><?= hidden('reminder', $g('reminder')) ?>
<div class="pair"><?= field('date', 'Data', 'date', 'required min="2000-01-01" max="' . Gf\Month::today() . '"', '', $g('date')) ?>
<?= field('odometer', ($free = in_array($kind, ['manutencao', 'despesa'], true)) ? 'Odômetro, em km (opcional)' : 'Odômetro, em km', 'text', ($free ? '' : 'required ') . 'inputmode="numeric" maxlength="12" autocomplete="off"', $last ? t('Maior registrado: {km} km, em {data}.', ['km' => Gf\Lang::number($last['odometer']), 'data' => day($last['date'])]) : '', $g('odometer')) ?></div>
<?php if ($fueling): $fuels = ['' => t('Escolha')] + array_map(t(...), Gf\Vehicles::FUELS); ?>
<?php for ($i = 1; $i <= Gf\Vehicles::MAX_FUELS; $i++): ?>
<?php if ($i > 1): ?><details class="wide"<?= $g("fuel$i") . $g("liters$i") . $g("unit$i") . $g("value$i") !== '' ? ' open' : '' ?>><summary><?= h($i === 2 ? 'Outro combustível na mesma abastecida' : 'Mais um combustível') ?></summary><?php endif ?>
<?= select("fuel$i", 'Combustível', $fuels, $g("fuel$i"), $i === 1 ? 'required' : '') ?><div class="pair"><?= field("liters$i", 'Litros', 'text', 'inputmode="decimal" maxlength="9" autocomplete="off"', '', $g("liters$i")) ?><?= field("unit$i", 'Preço por litro', 'text', 'inputmode="decimal" maxlength="14" autocomplete="off"', '', $g("unit$i")) ?><?= field("value$i", 'Valor total', 'text', $num, '', $g("value$i")) ?></div>
<?php if ($i === 1): ?><p class="hint"><?= h('Preencha dois destes campos: litros, preço por litro e valor total. O outro é calculado.') ?><?= $prices && !$old ? ' ' . h('O preço vem do último abastecimento com o mesmo combustível, e você pode mudar.') : '' ?></p><?php endif ?>
<?php if ($i > 1): ?></details><?php endif ?>
<?php endfor ?>
<label class="check"><input type="checkbox" name="full" value="1"<?= $on('full') ?>> <?= h('Completei o tanque') ?></label>
<label class="check"><input type="checkbox" name="missed" value="1"<?= $on('missed') ?>> <?= h('Esqueci de lançar um abastecimento antes deste') ?></label>
<p class="hint"><?= h('A média é calculada entre dois tanques completos. Se faltou lançar algum, só aquele trecho fica sem média.') ?></p>
<?php elseif ($kind === 'manutencao'): ?>
<fieldset><legend><?= h('Serviços') ?></legend>
<div class="services"><?php foreach ($services as $s): $n = $s['id']; ?><div><label class="check"><input type="checkbox" name="service<?= e($n) ?>" value="1"<?= $on("service$n") ?>> <?= e($s['name']) ?></label><input name="price<?= e($n) ?>" value="<?= e($g("price$n")) ?>" <?= $num ?> placeholder="<?= h('Valor (opcional)') ?>" aria-label="<?= h('Valor de {servico}', ['servico' => e($s['name'])]) ?>"></div>
<?php endforeach ?></div>
<?php for ($n = 3; $g('other' . ($n + 1)) . $g('other_price' . ($n + 1)) !== ''; $n++); ?>
<?php for ($i = 1; $i <= $n; $i++): ?><?php if ($i === 2): ?><details class="wide"<?= $g('other2') . $g('other_price2') . $g('other3') . $g('other_price3') !== '' ? ' open' : '' ?>><summary><?= h('Mais serviços fora da lista') ?></summary><?php endif ?>
<div class="pair"><?= field("other$i", 'Outro serviço', 'text', 'maxlength="60" autocomplete="off"', $i === 1 ? 'Escreva o nome. Vale só nesta nota.' : '', $g("other$i")) ?><?= field("other_price$i", 'Valor do outro serviço', 'text', $num, '', $g("other_price$i")) ?></div>
<?php endfor ?></details>
</fieldset>
<?= field('total', 'Total da nota', 'text', $num, 'É a soma dos valores dos serviços. Se algum ficar sem valor, digite o total. Use zero se não custou nada.', $g('total')) ?>
<?php elseif ($kind === 'despesa'): ?>
<div class="pair"><?= select('expense', 'Tipo de despesa', ['' => t('Escolha')] + array_combine(Gf\Vehicles::EXPENSES, array_map(t(...), Gf\Vehicles::EXPENSES)) + ['outra' => t('Outra')], $g('expense'), 'required') ?><?= field('total', 'Valor', 'text', 'required ' . $num, '', $g('total')) ?></div>
<div data-outra class="fields"><?= field('expense_name', 'Nome da outra despesa', 'text', 'maxlength="60" autocomplete="off"', '', $g('expense_name')) ?></div>
<?php endif ?>
<?php if ($kind !== 'odometro'): ?>
<fieldset><legend><?= h('Pagamento') ?></legend>
<label class="check"><input type="checkbox" name="outside" value="1"<?= $on('outside') ?>> <?= h('Não lançar nas contas (só no controle do veículo)') ?></label>
<div class="fields" data-contas>
<?= where($accounts, $cards, $g('where'), 'Escolha', '') ?>
<p class="hint"><?= h('Nas contas, o gasto aparece como "Veículos". O detalhe fica só aqui.') ?></p>
<div data-card class="fields"><div class="pair"><?= field('parts', 'Número de parcelas', 'number', 'min="1" max="99"', '', $g('parts') ?: '1') ?><?= field('invoice', 'Mês da fatura', 'month', 'placeholder="' . t('AAAA-MM') . '"', 'Deixe vazio para usar o dia de fechamento do cartão.', $g('invoice')) ?></div></div>
<?= select('person', 'Responsável', options($people, 'Ninguém em especial'), $g('person')) ?>
<label class="check" data-account><input type="checkbox" name="paid" value="1"<?= $on('paid') ?>> <?= h('Já pago') ?></label>
</div></fieldset>
<?= field('place', ['abastecimento' => 'Posto (opcional)', 'manutencao' => 'Oficina ou loja (opcional)', 'despesa' => 'Local (opcional)'][$kind], 'text', 'maxlength="60"', '', $g('place')) ?>
<?php endif ?>
<?= field('note', 'Observação (opcional)', 'text', 'maxlength="200"', '', $g('note')) ?>
<?php if ($ask): ?><label class="check"><input type="checkbox" name="<?= Gf\Vehicles::AGREED ?>" value="1" required> <?= h('Mudar também as faturas que já têm pagamento') ?></label><?php endif ?>
<button class="btn"><?= h('Salvar') ?></button></form>
<?php if ($old): ?>
<form method="post" action="<?= u('veiculo.excluir-registro') ?>" class="after" data-confirm="<?= h('Excluir este registro e o lançamento dele nas contas?') ?>"><?= csrf() ?><?= hidden('e', $w['id']) ?><?= hidden('id', $old['id']) ?><?= hidden('version', $old['version']) ?><button class="link danger"><?= h('Excluir registro') ?></button></form>
<p class="hint"><?= h('Última alteração: {pessoa}, {data}.', ['pessoa' => e($old['updated_name'] ?? t('sistema')), 'data' => e(when($old['updated_at']))]) ?></p>
<?php endif ?>
