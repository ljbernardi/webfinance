<?= tabs($w, 'categorias') ?>
<h1>Categorias</h1>
<?php foreach (['despesa' => 'Despesas', 'receita' => 'Receitas'] as $t => $title): ?>
<h2><?= $title ?></h2>
<div class="scroll"><table><tbody><?php foreach ($list as $c): if ($c['type'] === $t): ?><tr><td><?= e($c['name']) ?><?= $c['archived'] ? ' <span class="tag">arquivada</span>' : '' ?></td>
<td class="acts"><?php if ($canEdit): ?><a href="<?= u('categorias', ['e' => $w['id'], 'editar' => $c['id']]) ?>">Renomear</a> <?= archiveButton($w, 'categoria', $c) ?><?php endif ?></td></tr><?php endif; endforeach ?></tbody></table></div>
<?php endforeach ?>
<?php if ($canEdit): ?><h2><?= $edit ? 'Renomear categoria' : 'Nova categoria' ?></h2>
<form method="post" action="<?= u('categoria.salvar') ?>" class="card inline"><?= csrf() ?><?= hidden('e', $w['id']) ?><?= hidden('id', $edit['id'] ?? 0) ?><?= hidden('version', $edit['version'] ?? 0) ?>
<?= field('name', 'Nome', 'text', 'required maxlength="60"', '', $edit['name'] ?? '') ?><?php if (!$edit): ?><?= select('type', 'Tipo', ['despesa' => 'Despesa', 'receita' => 'Receita']) ?><?php endif ?><button class="btn">Salvar</button></form><?php endif ?>
