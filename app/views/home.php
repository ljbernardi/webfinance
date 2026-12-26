<h1><?= h('Meus espaços') ?></h1>
<?php if ($list): ?>
<ul class="spaces">
<?php foreach ($list as $w): ?>
  <li><a href="<?= u('mes', ['e' => $w['id']]) ?>"><strong><?= e($w['name']) ?></strong>
    <span><?= h(KIND_NAMES[$w['kind']]) ?> · <?= h($w['people'] === 1 ? '1 pessoa' : '{n} pessoas', ['n' => e($w['people'])]) ?></span>
    <span><?= h(ROLE_NAMES[$w['role']]) ?></span></a></li>
<?php endforeach ?>
</ul>
<?php else: ?>
<p><?= h('Você ainda não participa de nenhum espaço. Crie o primeiro abaixo.') ?></p>
<?php endif ?>
<h2><?= h('Criar espaço') ?></h2>
<form method="post" action="<?= u('espaco.criar') ?>" class="form inline">
  <?= csrf() ?>
  <?= field('name', 'Nome', 'text', 'required maxlength="80"') ?>
  <?= select('kind', 'Tipo', array_map(t(...), KIND_NAMES)) ?>
  <button class="btn"><?= h('Criar') ?></button>
</form>
<details><summary><?= h('Restaurar um backup') ?></summary>
<form method="post" action="<?= u('backup.restaurar') ?>" enctype="multipart/form-data" class="form"><?= csrf() ?>
<?= field('file', 'Arquivo de backup (.gfbackup)', 'file', 'required accept=".gfbackup"') ?>
<?= field('secret', 'Senha do backup', 'password', 'maxlength="200" autocomplete="off"', 'Só se você escolheu uma ao baixar.') ?>
<p class="hint"><?= h('O backup vira um espaço novo, e nenhum espaço atual muda. Depois, convide as outras pessoas de novo.') ?></p>
<button class="btn"><?= h('Restaurar') ?></button></form></details>
