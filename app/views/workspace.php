<?php place($w, 'espaco') ?>
<h1><?= h('Pessoas e nome do espaço') ?></h1>
<p><?= h(KIND_NAMES[$w['kind']]) ?> · <?= h('seu papel: {papel}', ['papel' => h(ROLE_NAMES[$w['role']])]) ?><?php if ($admin): ?> · <a href="<?= u('espaco.registro', ['id' => $w['id']]) ?>"><?= h('Registro de alterações') ?></a><?php endif ?></p>

<?php if ($link): ?>
<div class="note ok"><p><?= h('Link do convite, visível só agora. Envie apenas para a pessoa convidada:') ?></p>
<p><code id="link" class="break"><?= e($link) ?></code></p><button class="btn alt" type="button" data-copy="link"><?= h('Copiar link') ?></button></div>
<?php endif ?>

<h2><?= h('Pessoas') ?></h2>
<div class="scroll"><table class="stack">
<thead><tr><th><?= h('Nome') ?></th><?php if ($admin): ?><th><?= h('E-mail') ?></th><?php endif ?><th><?= h('Papel') ?></th><th><span class="sr"><?= h('Ações') ?></span></th></tr></thead>
<tbody>
<?php foreach ($members as $m): ?>
<tr><td><?= e($m['name']) ?><?= $m['id'] === $me ? ' ' . h('(você)') : '' ?></td>
<?php if ($admin): ?><td><?= e($m['email']) ?></td><?php endif ?>
<td><?php if ($m['org_admin']): ?><?= h('Administrador') ?> <span class="tag"><?= h('da organização') ?></span>
<?php elseif ($admin): ?>
  <form method="post" action="<?= u('espaco.papel') ?>" class="mini"><?= csrf() ?><?= hidden('id', $w['id']) ?><?= hidden('user', $m['id']) ?>
  <select name="role" aria-label="<?= h('Papel de {pessoa}', ['pessoa' => e($m['name'])]) ?>"><?php foreach (ROLE_NAMES as $k => $v): ?><option value="<?= e($k) ?>"<?= $k === $m['role'] ? ' selected' : '' ?>><?= h($v) ?></option><?php endforeach ?></select>
  <button class="btn alt"><?= h('Salvar') ?></button></form>
<?php else: ?><?= h(ROLE_NAMES[$m['role']]) ?><?php endif ?></td>
<td><?php if (!$m['org_admin'] && ($admin || $m['id'] === $me)): ?>
  <form method="post" action="<?= u('espaco.remover') ?>" data-confirm="<?= $m['id'] === $me ? h('Sair deste espaço?') : h('Remover {pessoa} deste espaço?', ['pessoa' => e($m['name'])]) ?>"><?= csrf() ?><?= hidden('id', $w['id']) ?><?= hidden('user', $m['id']) ?><button class="link danger"><?= h($m['id'] === $me ? 'Sair do espaço' : 'Remover') ?></button></form>
<?php endif ?></td></tr>
<?php endforeach ?>
</tbody></table></div>

<?php if ($admin): ?>
<?php if ($invites): ?>
<h2><?= h('Convites pendentes') ?></h2>
<div class="scroll"><table class="stack"><thead><tr><th><?= h('E-mail') ?></th><th><?= h('Papel') ?></th><th><?= h('Vale até') ?></th><th><span class="sr"><?= h('Ações') ?></span></th></tr></thead><tbody>
<?php foreach ($invites as $i): ?>
<tr><td><?= e($i['email']) ?></td><td><?= h(ROLE_NAMES[$i['role']]) ?></td><td><?= e(when($i['expires_at'])) ?></td>
<td><form method="post" action="<?= u('espaco.cancelar-convite') ?>"><?= csrf() ?><?= hidden('id', $w['id']) ?><?= hidden('invite', $i['id']) ?><button class="link danger"><?= h('Cancelar') ?></button></form></td></tr>
<?php endforeach ?>
</tbody></table></div>
<?php endif ?>
<?php if ($others): ?>
<h2><?= h('Dar acesso a quem já está na organização') ?></h2>
<form method="post" action="<?= u('espaco.incluir') ?>" class="form inline">
  <?= csrf() ?><?= hidden('id', $w['id']) ?>
  <?= select('user', 'Pessoa', array_column($others, 'name', 'id')) ?>
  <?= str_replace('s-role', 's-papel', select('role', 'Papel', array_map(t(...), ROLE_NAMES), 'editor')) ?>
  <button class="btn"><?= h('Dar acesso') ?></button>
</form>
<?php endif ?>
<h2><?= h('Convidar pessoa') ?></h2>
<form method="post" action="<?= u('espaco.convidar') ?>" class="form inline">
  <?= csrf() ?><?= hidden('id', $w['id']) ?>
  <?= field('email', 'E-mail', 'email') ?>
  <?= select('role', 'Papel', array_map(t(...), ROLE_NAMES), 'editor') ?>
  <button class="btn"><?= h('Convidar') ?></button>
</form>
<p class="hint"><?= h('Leitor só consulta. Editor também lança e altera valores. Administrador também gerencia pessoas.') ?></p>
<h2><?= h('Nome do espaço') ?></h2>
<form method="post" action="<?= u('espaco.salvar') ?>" class="form inline">
  <?= csrf() ?><?= hidden('id', $w['id']) ?><?= hidden('version', $w['version']) ?>
  <?= field('name', 'Nome', 'text', 'required maxlength="80"', '', $w['name']) ?>
  <button class="btn alt"><?= h('Salvar nome') ?></button>
</form>
<h2><?= h('Importar planilha') ?></h2>
<p><?= h('Traga o histórico de uma planilha mensal do Excel. Você confere tudo antes de gravar e pode desfazer.') ?></p>
<p><a class="btn alt" href="<?= u('importar', ['e' => $w['id']]) ?>"><?= h('Importar planilha') ?></a></p>
<h2><?= h('Backup') ?></h2>
<p><?= h('Baixe uma cópia de tudo o que está neste espaço.') ?></p>
<p><a class="btn alt" href="<?= u('backup', ['e' => $w['id']]) ?>"><?= h('Fazer backup') ?></a></p>
<?php endif ?>
<?php if ($w['org_admin']): ?>
<h2><?= h('Apagar espaço') ?></h2>
<p><a class="btn bad" href="<?= u('espaco.apagar', ['id' => $w['id']]) ?>"><?= h('Apagar este espaço') ?></a></p>
<?php endif ?>
