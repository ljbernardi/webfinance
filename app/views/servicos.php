<?php place($w, 'veiculos') ?>
<p class="crumb"><a href="<?= u('veiculos', ['e' => $w['id']]) ?>"><?= h('Veículos') ?></a></p>
<h1><?= h('Tipos de serviço') ?></h1>
<?php if ($list): ?><div class="scroll"><table><tbody><?php foreach ($list as $s): ?><tr><td><?= e($s['name']) ?><?= $s['archived'] ? ' <span class="tag">' . h('arquivado') . '</span>' : '' ?></td>
<td class="acts"><?php if ($canEdit): ?><a href="<?= u('servicos', ['e' => $w['id'], 'editar' => $s['id']]) ?>"><?= h('Renomear') ?></a> <?= archiveButton($w, 'servico', $s) ?><?php endif ?></td></tr><?php endforeach ?></tbody></table></div>
<?php else: ?><p><?= h('Os tipos aparecem depois que você cadastra o primeiro veículo.') ?></p><?php endif ?>
<?php if ($canEdit && $list): ?><h2><?= h($edit ? 'Renomear tipo de serviço' : 'Novo tipo de serviço') ?></h2>
<form method="post" action="<?= u('servico.salvar') ?>" class="form inline"><?= csrf() ?><?= hidden('e', $w['id']) ?><?= hidden('id', $edit['id'] ?? 0) ?><?= hidden('version', $edit['version'] ?? 0) ?><?= field('name', 'Nome', 'text', 'required maxlength="60"', '', $edit['name'] ?? '') ?><button class="btn"><?= h('Salvar') ?></button></form><?php endif ?>
