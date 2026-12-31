<?php use Gf\Vehicles; $c = $v['currency'] ?? ''; $link = static fn (string $r, array $q): string => u($r, ['e' => $w['id']] + $q); ?>
<?php place($w, 'veiculos') ?>
<?php if ($undo): ?>
<form method="post" action="<?= u('veiculo.restaurar-registro') ?>" class="note ok"><?= csrf() ?><?= hidden('e', $w['id']) ?><?= hidden('id', $undo) ?><?= h('Excluiu sem querer?') ?> <button class="link"><?= h('Desfazer') ?></button></form>
<?php endif ?>
<?php if (!$v): ?>
<h1><?= h('Veículos') ?></h1>
<p><?= h('Registre abastecimentos e manutenções e veja a média de consumo de cada veículo.') ?></p>
<?php if ($canEdit): ?><p><a class="btn" href="<?= $link('veiculo', []) ?>"><?= h('Cadastrar veículo') ?></a></p><?php else: ?><p><?= h('Nenhum veículo cadastrado.') ?></p><?php endif ?>
<?php return; endif ?>
<?php if (count($list) > 1): ?><nav class="tabs small" aria-label="<?= h('Veículos') ?>"><?php foreach ($list as $i): if (!$i['archived'] || $i['id'] === $v['id']): ?><a href="<?= $link('veiculos', ['v' => $i['id']]) ?>"<?= $i['id'] === $v['id'] ? ' aria-current="page"' : '' ?>><?= e($i['name']) ?></a><?php endif; endforeach ?></nav><?php endif ?>
<?php require __DIR__ . '/alertas.php' ?>
<div class="head"><h1><?= e($v['name']) ?></h1>
<?php if ($canEdit && !$v['archived']): ?><p class="row"><?php foreach (['abastecimento' => 'Novo abastecimento', 'manutencao' => 'Nova manutenção', 'despesa' => 'Outra despesa', 'odometro' => 'Anotar odômetro'] as $k => $n): ?><a class="btn<?= $k === 'abastecimento' ? '' : ' alt' ?>" href="<?= $link('veiculo.registro', ['v' => $v['id'], 'tipo' => $k]) ?>"><?= h($n) ?></a><?php endforeach ?></p><?php endif ?>
</div>
<?php $last = $use['segments'] ? $use['segments'][array_key_last($use['segments'])] : null; ?>
<dl class="figures">
<div class="main"><dt><?= h('Média geral') ?></dt><dd><?= average($use['all']) ?: h('sem média ainda') ?></dd></div>
<?php if ($last): ?><div><dt><?= h('Último trecho') ?></dt><dd><?= average($last) ?></dd></div>
<div><dt><?= h('Combustível por km') ?></dt><dd class="out"><?= perKm($use['all']['cents'], $use['all']['km'], $c) ?></dd></div><?php endif ?>
<div><dt><?= h('Odômetro') ?></dt><dd><?= $km === null ? h('a informar') : e(Gf\Lang::number($km)) . ' km' ?></dd></div>
</dl>
<?php if (!$use['all']): ?><p class="hint"><?= h('A média aparece a partir do segundo abastecimento com o tanque completo.') ?></p><?php endif ?>
<p><?= e(implode(' · ', array_filter([trim("{$v['maker']} {$v['model']}"), $v['plate'], t('tanque de {litros}', ['litros' => Gf\Lang::number($v['tank_ml'] / 1000, $v['tank_ml'] % 1000 ? 2 : 0) . ' l'])]))) ?><?= $v['archived'] ? ' <span class="tag">' . h('arquivado') . '</span>' : '' ?></p>
<div class="quick"><?php if ($canEdit): ?><a href="<?= $link('veiculo', ['id' => $v['id']]) ?>"><?= h('Editar dados') ?></a> <?= archiveButton($w, 'veiculo', $v) ?> <a href="<?= $link('veiculo', []) ?>"><?= h('Cadastrar outro veículo') ?></a> <?php endif ?>
<?php foreach ($list as $i): if ($i['archived'] && $i['id'] !== $v['id']): ?> <a href="<?= $link('veiculos', ['v' => $i['id']]) ?>"><?= e($i['name']) ?> (<?= h('arquivado') ?>)</a><?php endif; endforeach ?></div>

<?php if ($use['fuels']): ?>
<h2><?= h('Média por combustível') ?></h2>
<div class="scroll"><table class="stack"><thead><tr><th><?= h('Combustível') ?></th><th class="num"><?= h('Média') ?></th><th class="num"><?= h('Km rodados') ?></th><th class="num"><?= h('Litros') ?></th><th class="num"><?= h('Combustível por km') ?></th></tr></thead><tbody>
<?php foreach (array_intersect_key(Vehicles::FUELS, $use['fuels']) as $k => $n): $s = $use['fuels'][$k]; ?><tr><td><?= h($n) ?></td><td class="num"><?= average($s) ?></td><td class="num"><?= e(Gf\Lang::number($s['km'])) ?></td><td class="num"><?= liters($s['ml']) ?></td><td class="num out"><?= perKm($s['cents'], $s['km'], $c) ?></td></tr>
<?php endforeach ?></tbody></table></div>
<p class="hint"><?= h('Conta só os trechos em que o carro rodou com um combustível no tanque. Os trechos com mistura entram apenas na média geral.') ?></p>
<?php endif ?>

<?php if ($flex): $price = static fn (array $p): string => e(Gf\Currency::symbol($c) . ' ' . Gf\Lang::number($p['price'] / 10 ** Gf\Currency::digits($c), 3)) . ' (' . day($p['date']) . ')'; ?>
<h2><?= h('Etanol ou gasolina') ?></h2>
<?php if ($flex['ratio'] === null): ?><p><?= h('A comparação aparece quando houver a média de cada um: dois abastecimentos completos seguidos com etanol e dois com gasolina.') ?></p>
<?php else: $pays = $flex['etanol']['price'] / $flex['gasolina']['price'] < $flex['ratio']; ?>
<p><?= h('Neste veículo, um litro de etanol rende {parte}% do que rende um litro de gasolina. O etanol compensa quando custa menos de {parte}% do preço da gasolina.', ['parte' => e(Gf\Lang::number($flex['ratio'] * 100))]) ?></p>
<p><?= h('Últimos preços por litro: etanol {etanol}, gasolina {gasolina}.', ['etanol' => $price($flex['etanol']), 'gasolina' => $price($flex['gasolina'])]) ?> <strong><?= h($pays ? 'Com eles, compensa o etanol.' : 'Com eles, compensa a gasolina.') ?></strong></p>
<?php endif ?><?php endif ?>

<h2><?= h('Próximas manutenções') ?></h2>
<?php if ($reminders): ?><div class="scroll"><table class="entries first"><thead><tr><th><?= h('Serviço') ?></th><th><?= h('Quando') ?></th><th><?= h('Repete') ?></th><th><span class="sr"><?= h('Ações') ?></span></th></tr></thead><tbody>
<?php foreach ($reminders as $r): ?><tr><td><?php if ($canEdit): ?><a href="<?= $link('veiculo.lembrete', ['id' => $r['id']]) ?>"><?= e($r['name']) ?></a><?php else: ?><?= e($r['name']) ?><?php endif ?><?= $r['level'] === 2 ? ' <strong class="danger">' . h('atrasada') . '</strong>' : '' ?></td><td><?= e(Gf\Reminders::when($r)) ?></td><td><?= e(Gf\Reminders::repeats($r)) ?></td>
<td class="acts"><?php if ($canEdit && !$v['archived']): ?><a href="<?= Gf\Reminders::link($r) ?>"><?= h('Registrar') ?></a><?php endif ?></td></tr>
<?php endforeach ?></tbody></table></div><?php else: ?><p><?= h('Nenhum lembrete.') ?></p><?php endif ?>
<?php if ($canEdit && !$v['archived']): ?><p><a href="<?= $link('veiculo.lembrete', ['v' => $v['id']]) ?>"><?= h('Criar lembrete') ?></a></p><?php endif ?>

<?php if ($charts): ?>
<h2 id="graficos"><?= h('Ao longo do tempo') ?></h2>
<nav class="tabs small" aria-label="<?= h('Período') ?>"><?php foreach (['12' => t('{n} meses', ['n' => 12]), '24' => t('{n} meses', ['n' => 24]), 'tudo' => t('Tudo')] as $k => $n): ?><a href="<?= $link('veiculos', ['v' => $v['id'], 'ano' => $y ?: 'todos', 'periodo' => $k]) ?>#graficos"<?= (string) $k === $period ? ' aria-current="page"' : '' ?>><?= e($n) ?></a><?php endforeach ?></nav>
<?php require __DIR__ . '/graficos.php' ?>
<?php endif ?>

<h2 id="gastos"><?= $y === '' ? h('Gastos de todos os anos') : h('Gastos em {ano}', ['ano' => e($y)]) ?></h2>
<?php if (count($years) > 1): ?><nav class="tabs small" aria-label="<?= h('Ano') ?>"><?php foreach ([...$years, ''] as $x): ?><a href="<?= $link('veiculos', ['v' => $v['id'], 'ano' => $x ?: 'todos', 'periodo' => $period]) ?>#gastos"<?= $x === $y ? ' aria-current="page"' : '' ?>><?= $x === '' ? h('Todos') : e($x) ?></a><?php endforeach ?></nav><?php endif ?>
<dl class="figures"><div><dt><?= h('Abastecimento') ?></dt><dd class="out"><?= money($sum['abastecimento'], $c) ?></dd></div><div><dt><?= h('Manutenção') ?></dt><dd class="out"><?= money($sum['manutencao'], $c) ?></dd></div><div><dt><?= h('Outras despesas') ?></dt><dd class="out"><?= money($sum['despesa'], $c) ?></dd></div><div class="main"><dt><?= h('Total') ?></dt><dd class="out"><?= money($all = $sum['abastecimento'] + $sum['manutencao'] + $sum['despesa'], $c) ?></dd></div>
<?php if ($sum['km']): ?><div><dt><?= h('Km rodados') ?></dt><dd><?= e(Gf\Lang::number($sum['km'])) ?></dd></div><div><dt><?= h('Custo por km') ?></dt><dd class="out"><?= perKm($all, $sum['km'], $c) ?></dd></div><?php endif ?></dl>

<?= pdfButton() ?>
<?php if ($rows): ?><div class="scroll"><table class="entries"><thead><tr><th><?= h('Data') ?></th><th><?= h('Registro') ?></th><th class="num"><?= h('Odômetro') ?></th><th class="num"><?= h('Litros') ?></th><th class="num"><?= h('Preço por litro') ?></th><th class="num"><?= h('Média') ?></th><th class="num"><?= h('Valor') ?></th></tr></thead><tbody>
<?php foreach ($rows as $l):
    $fuel = $l['kind'] === 'abastecimento';
    $ml = array_sum(array_column($l['fuels'], 'volume_ml'));
    $text = Vehicles::label($l); ?>
<tr><td><?= dayIn($l['date'], $y ?: '-') ?></td>
<td><?php if ($canEdit): ?><a href="<?= $link('veiculo.registro', ['id' => $l['id']]) ?>"><?= e($text) ?></a><?php else: ?><?= e($text) ?><?php endif ?><?= $l['place'] !== '' ? ' <span class="tag">' . e($l['place']) . '</span>' : '' ?><?= $fuel && !$l['full_tank'] ? ' <span class="tag">' . h('parcial') . '</span>' : '' ?><?= $l['missed'] ? ' <span class="tag">' . h('faltou um antes') . '</span>' : '' ?><?= $l['amount_cents'] && !$l['in_ledger'] ? ' <span class="tag">' . h('fora das contas') . '</span>' : '' ?><?= $l['note'] !== '' ? '<br><span class="hint">' . e($l['note']) . '</span>' : '' ?></td>
<td class="side-num"><?= $l['odometer'] === null ? '' : e(Gf\Lang::number($l['odometer'])) . ' km' ?></td><td class="side-num"><?= $fuel ? liters($ml) : '' ?></td><td class="side-num"><?= $fuel ? implode('<br>', array_map(static fn (array $f): string => e(Gf\Currency::symbol($c) . ' ' . Gf\Lang::number($f['amount_cents'] * 1000 / $f['volume_ml'] / 10 ** Gf\Currency::digits($c), 3)), $l['fuels'])) : '' ?></td><td class="side-num"><?= average($use['segments'][$l['id']] ?? null) ?></td>
<td class="num"><?= $l['kind'] === 'odometro' ? '' : '<span class="out">− ' . money($l['amount_cents'], $c) . '</span>' ?></td></tr>
<?php endforeach ?></tbody></table></div>
<?php else: ?><p><?= h('Nenhum registro neste ano.') ?></p><?php endif ?>
