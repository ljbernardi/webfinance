<h1><?= h('Meus espaços') ?></h1>
<?php foreach ($invites as $i): ?>
<form method="post" action="<?= u('convite.aceitar') ?>" class="note"><?= csrf() ?><?= hidden('id', $i['id']) ?>
<p><?= h('{pessoa} convidou você para o espaço <strong>{espaco}</strong>, como {papel}.', ['pessoa' => e($i['person']), 'espaco' => e($i['workspace']), 'papel' => h(ROLE_NAMES[$i['role']])]) ?></p>
<button class="btn"><?= h('Aceitar convite') ?></button></form>
<?php endforeach ?>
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
<p><a href="<?= u('restaurar') ?>"><?= h('Restaurar um backup') ?></a></p>
