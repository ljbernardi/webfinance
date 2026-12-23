<h1>Meus espaços</h1>
<?php if ($list): ?>
<ul class="tiles">
<?php foreach ($list as $w): ?>
  <li><a href="<?= u('mes', ['e' => $w['id']]) ?>"><strong><?= e($w['name']) ?></strong>
    <span><?= e(KIND_NAMES[$w['kind']]) ?> · <?= $w['people'] === 1 ? '1 pessoa' : e($w['people']) . ' pessoas' ?></span>
    <span class="tag"><?= e(ROLE_NAMES[$w['role']]) ?></span></a></li>
<?php endforeach ?>
</ul>
<?php else: ?>
<p>Você ainda não participa de nenhum espaço. Crie o primeiro abaixo.</p>
<?php endif ?>
<h2>Criar espaço</h2>
<form method="post" action="<?= u('espaco.criar') ?>" class="card inline">
  <?= csrf() ?>
  <?= field('name', 'Nome', 'text', 'required maxlength="80"') ?>
  <?= select('kind', 'Tipo', KIND_NAMES) ?>
  <button class="btn">Criar</button>
</form>
<details><summary>Restaurar um backup</summary>
<form method="post" action="<?= u('backup.restaurar') ?>" enctype="multipart/form-data" class="card"><?= csrf() ?>
<?= field('file', 'Arquivo de backup (.gfbackup)', 'file', 'required accept=".gfbackup"') ?>
<?= field('secret', 'Senha do backup', 'password', 'maxlength="200" autocomplete="off"', 'Só se você escolheu uma ao baixar.') ?>
<p class="hint">O backup vira um espaço novo, e nenhum espaço atual muda. Depois, convide as outras pessoas de novo.</p>
<button class="btn">Restaurar</button></form></details>
