<?php place($w, 'categorias') ?>
<h1><?= h('Categorias') ?></h1>
<div class="cols">
<?php foreach (['despesa' => 'Despesas', 'receita' => 'Receitas'] as $t => $title): ?>
<div><h2><?= h($title) ?></h2>
<div class="scroll"><table><tbody><?php foreach ($list as $c): if ($c['type'] === $t): ?><tr><td><?= e($c['name']) ?><?= $c['archived'] ? ' <span class="tag">' . h('arquivada') . '</span>' : '' ?></td>
<td class="acts"><?php if ($canEdit): ?><a href="<?= u('categorias', ['e' => $w['id'], 'editar' => $c['id']]) ?>"><?= h('Renomear') ?></a> <?= archiveButton($w, 'categoria', $c) ?><?php endif ?></td></tr><?php endif; endforeach ?></tbody></table></div></div>
<?php endforeach ?>
</div>
<?php if ($canEdit): ?><h2><?= h($edit ? 'Renomear categoria' : 'Nova categoria') ?></h2>
<form method="post" action="<?= u('categoria.salvar') ?>" class="form inline"><?= csrf() ?><?= hidden('e', $w['id']) ?><?= hidden('id', $edit['id'] ?? 0) ?><?= hidden('version', $edit['version'] ?? 0) ?>
<?= field('name', 'Nome', 'text', 'required maxlength="60"', '', $edit['name'] ?? '') ?><?php if (!$edit): ?><?= select('type', 'Tipo', array_map(t(...), ['despesa' => 'Despesa', 'receita' => 'Receita'])) ?><?php endif ?><button class="btn"><?= h('Salvar') ?></button></form><?php endif ?>
