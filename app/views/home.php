<?php if (!$org && $orgs): ?>
<h1><?= h('Organizações') ?></h1>
<?php else: ?>
<?php if ($org && ($org['admin'] || count(Gf\Orgs::mine()) > 1)): ?><p class="crumb"><?= e($org['name']) ?></p><?php endif ?>
<h1><?= h('Meus espaços') ?></h1>
<?php endif ?>
<?php require __DIR__ . '/alertas.php' ?>
<?php foreach ($invites as $i): ?>
<form method="post" action="<?= u('convite.aceitar') ?>" class="note"><?= csrf() ?><?= hidden('id', $i['id']) ?>
<p><?= $i['workspace_id'] === null ? h('{pessoa} convidou você para a organização <strong>{nome}</strong>, como {papel}.', ['pessoa' => e($i['person']), 'nome' => e($i['org']), 'papel' => h(ORG_ROLES[$i['role']])])
    : h('{pessoa} convidou você para o espaço <strong>{espaco}</strong>, como {papel}.', ['pessoa' => e($i['person']), 'espaco' => e($i['workspace']), 'papel' => h(ROLE_NAMES[$i['role']])]) ?></p>
<button class="btn"><?= h('Aceitar convite') ?></button></form>
<?php endforeach ?>
<?php if (!$org && $orgs): ?>
<p><?= h('Escolha a organização e, depois, o espaço em que vai lançar.') ?></p>
<ul class="spaces">
<?php foreach ($orgs as $x): $r = ORG_ROLES[$x['admin'] ? 'admin' : 'membro']; ?>
  <li><a href="<?= u('inicio', ['o' => $x['id']]) ?>"><strong><?= e($x['name']) ?></strong>
    <span><?= h($x['spaces'] === 1 ? '1 espaço' : '{n} espaços', ['n' => e($x['spaces'])]) ?></span>
    <span><?= $x['suspended_at'] ? h('Suspensa') : h($r) ?></span></a></li>
<?php endforeach ?>
</ul>
<?php elseif ($org && $org['suspended_at']): ?>
<p class="note bad"><?= h('Esta organização está suspensa. Os dados continuam guardados. Fale com quem administra o sistema.') ?></p>
<?php else: ?>
<?php if ($list): ?>
<ul class="spaces">
<?php foreach ($list as $w): ?>
  <li><a href="<?= u('mes', ['e' => $w['id']]) ?>"><strong><?= e($w['name']) ?></strong>
    <span><?= h(KIND_NAMES[$w['kind']]) ?> · <?= h($w['people'] === 1 ? '1 pessoa' : '{n} pessoas', ['n' => e($w['people'])]) ?></span>
    <span><?= h(ROLE_NAMES[$w['role']]) ?></span></a></li>
<?php endforeach ?>
</ul>
<?php elseif ($org && $org['admin']): ?><p><?= h('Esta organização ainda não tem espaços. Crie o primeiro abaixo.') ?></p>
<?php else: ?><p><?= h('Você ainda não tem acesso a nenhum espaço. Peça a quem administra a organização.') ?></p>
<?php endif ?>
<?php if ($org && $org['admin']): ?>
<h2><?= h('Criar espaço') ?></h2>
<form method="post" action="<?= u('espaco.criar') ?>" class="form inline">
  <?= csrf() ?><?= once() ?><?= hidden('o', $org['id']) ?>
  <?= field('name', 'Nome', 'text', 'required maxlength="80"') ?>
  <?= select('kind', 'Tipo', array_map(t(...), KIND_NAMES)) ?>
  <button class="btn"><?= h('Criar') ?></button>
</form>
<p><a href="<?= u('restaurar') ?>"><?= h('Restaurar um backup') ?></a></p>
<?php elseif ($org): ?>
<form method="post" action="<?= u('organizacao.remover') ?>" data-confirm="<?= h('Sair desta organização e de todos os espaços dela?') ?>"><?= csrf() ?><?= hidden('o', $org['id']) ?><?= hidden('user', Gf\Session::userId()) ?><p class="hint"><button class="link"><?= h('Sair da organização') ?></button></p></form>
<?php endif ?>
<?php endif ?>
