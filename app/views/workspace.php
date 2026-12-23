<?php place($w, 'espaco') ?>
<h1>Pessoas e nome do espaço</h1>
<p><?= e(KIND_NAMES[$w['kind']]) ?> · seu papel: <?= e(ROLE_NAMES[$w['role']]) ?><?php if ($admin): ?> · <a href="<?= u('espaco.registro', ['id' => $w['id']]) ?>">Registro de alterações</a><?php endif ?></p>

<?php if ($link): ?>
<div class="note ok"><p>Link do convite, visível só agora. Envie apenas para a pessoa convidada:</p>
<p><code id="link" class="break"><?= e($link) ?></code></p><button class="btn alt" type="button" data-copy="link">Copiar link</button></div>
<?php endif ?>

<h2>Pessoas</h2>
<div class="scroll"><table>
<thead><tr><th>Nome</th><?php if ($admin): ?><th>E-mail</th><?php endif ?><th>Papel</th><th><span class="sr">Ações</span></th></tr></thead>
<tbody>
<?php foreach ($members as $m): ?>
<tr><td><?= e($m['name']) ?><?= $m['id'] === $me ? ' (você)' : '' ?></td>
<?php if ($admin): ?><td><?= e($m['email']) ?></td><?php endif ?>
<td><?php if ($admin): ?>
  <form method="post" action="<?= u('espaco.papel') ?>" class="mini"><?= csrf() ?><?= hidden('id', $w['id']) ?><?= hidden('user', $m['id']) ?>
  <select name="role" aria-label="Papel de <?= e($m['name']) ?>"><?php foreach (ROLE_NAMES as $k => $v): ?><option value="<?= e($k) ?>"<?= $k === $m['role'] ? ' selected' : '' ?>><?= e($v) ?></option><?php endforeach ?></select>
  <button class="btn alt">Salvar</button></form>
<?php else: ?><?= e(ROLE_NAMES[$m['role']]) ?><?php endif ?></td>
<td><?php if ($admin || $m['id'] === $me): ?>
  <form method="post" action="<?= u('espaco.remover') ?>" data-confirm="<?= $m['id'] === $me ? 'Sair deste espaço?' : 'Remover ' . e($m['name']) . ' deste espaço?' ?>"><?= csrf() ?><?= hidden('id', $w['id']) ?><?= hidden('user', $m['id']) ?><button class="link danger"><?= $m['id'] === $me ? 'Sair' : 'Remover' ?></button></form>
<?php endif ?></td></tr>
<?php endforeach ?>
</tbody></table></div>

<?php if ($admin): ?>
<?php if ($invites): ?>
<h2>Convites pendentes</h2>
<div class="scroll"><table><thead><tr><th>E-mail</th><th>Papel</th><th>Vale até</th><th><span class="sr">Ações</span></th></tr></thead><tbody>
<?php foreach ($invites as $i): ?>
<tr><td><?= e($i['email']) ?></td><td><?= e(ROLE_NAMES[$i['role']]) ?></td><td><?= e(when($i['expires_at'])) ?></td>
<td><form method="post" action="<?= u('espaco.cancelar-convite') ?>"><?= csrf() ?><?= hidden('id', $w['id']) ?><?= hidden('invite', $i['id']) ?><button class="link danger">Cancelar</button></form></td></tr>
<?php endforeach ?>
</tbody></table></div>
<?php endif ?>
<h2>Convidar pessoa</h2>
<form method="post" action="<?= u('espaco.convidar') ?>" class="form inline">
  <?= csrf() ?><?= hidden('id', $w['id']) ?>
  <?= field('email', 'E-mail', 'email') ?>
  <?= select('role', 'Papel', ROLE_NAMES, 'editor') ?>
  <button class="btn">Convidar</button>
</form>
<p class="hint">Leitor só consulta. Editor também lança e altera valores. Administrador também gerencia pessoas.</p>
<h2>Nome do espaço</h2>
<form method="post" action="<?= u('espaco.salvar') ?>" class="form inline">
  <?= csrf() ?><?= hidden('id', $w['id']) ?><?= hidden('version', $w['version']) ?>
  <?= field('name', 'Nome', 'text', 'required maxlength="80"', '', $w['name']) ?>
  <button class="btn alt">Salvar nome</button>
</form>
<h2>Importar planilha</h2>
<p>Traga o histórico de uma planilha mensal do Excel. Você confere tudo antes de gravar e pode desfazer.</p>
<p><a class="btn alt" href="<?= u('importar', ['e' => $w['id']]) ?>">Importar planilha</a></p>
<h2>Backup</h2>
<p>Baixe uma cópia de tudo o que está neste espaço.</p>
<p><a class="btn alt" href="<?= u('backup', ['e' => $w['id']]) ?>">Fazer backup</a></p>
<?php endif ?>
