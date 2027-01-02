<?php $g = static fn (string $k): string => $x[$k] ?? ''; $num = 'inputmode="numeric" maxlength="12" autocomplete="off"'; ?>
<?php place($w, 'veiculos') ?>
<p class="crumb"><a href="<?= u('veiculos', ['e' => $w['id'], 'v' => $v['id']]) ?>"><?= e($v['name']) ?></a></p>
<h1><?= h($old ? 'Editar lembrete' : 'Novo lembrete') ?></h1>
<?php if ($error): ?><p class="note bad" role="alert"><?= e($error) ?></p><?php endif ?>
<form method="post" action="<?= u('veiculo.lembrete-salvar') ?>" class="form"><?= csrf() ?><?= $old ? '' : once() ?><?= hidden('e', $w['id']) ?><?= hidden('v', $v['id']) ?><?= hidden('id', $old['id'] ?? 0) ?><?= hidden('version', $g('version')) ?>
<div class="pair"><?= select('what', 'Serviço', ['' => t('Escolha')] + array_combine($names, $names) + ['outro' => t('Outro')], $g('what'), 'required') ?><?= field('what_name', 'Nome, se for outro', 'text', 'maxlength="60" autocomplete="off"', '', $g('what_name')) ?></div>
<div class="pair"><?= field('due_date', 'Data', 'date', 'min="2000-01-01" max="2099-12-31"', 'Preencha a data, a quilometragem ou as duas. Vale o que chegar primeiro.', $g('due_date')) ?><?= field('due_km', 'Odômetro, em km', 'text', $num, $km === null ? '' : t('Hoje: {km} km.', ['km' => Gf\Lang::number($km)]), $g('due_km')) ?></div>
<div class="pair"><?= field('every_months', 'Repetir a cada quantos meses', 'text', $num, 'Conta a partir de cada manutenção registrada. Vazio, o lembrete vale uma vez.', $g('every_months')) ?><?= field('every_km', 'Repetir a cada quantos km', 'text', $num, '', $g('every_km')) ?></div>
<label class="check"><input type="checkbox" name="mail" value="1"<?= $g('mail') === '1' ? ' checked' : '' ?>> <?= h('Avisar também por e-mail') ?></label>
<p class="hint"><?= h('O aviso começa 15 dias ou 500 km antes. O e-mail vai para quem pode lançar neste espaço, uma vez quando está chegando e outra se atrasar.') ?><?= Gf\Mailer::enabled() ? '' : ' ' . h('O envio de e-mail não está configurado neste sistema.') ?></p>
<button class="btn"><?= h('Salvar lembrete') ?></button></form>
<?php if ($old): ?><form method="post" action="<?= u('veiculo.lembrete-excluir') ?>" class="after" data-confirm="<?= h('Excluir este lembrete?') ?>"><?= csrf() ?><?= hidden('e', $w['id']) ?><?= hidden('id', $old['id']) ?><button class="link danger"><?= h('Excluir lembrete') ?></button></form><?php endif ?>
