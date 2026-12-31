<?php use Gf\AutoBackup; $id = $o['id']; $org = hidden('o', $id); ?>
<h1><?= e($o['name']) ?></h1>
<?php if ($o['suspended_at']): ?><p class="note bad"><?= h('Organização suspensa desde {data}. Ninguém abre os espaços dela.', ['data' => e(when($o['suspended_at']))]) ?></p><?php endif ?>
<p><?php if ($admin && !$o['suspended_at']): ?><a href="<?= u('inicio', ['o' => $id]) ?>"><?= h('Espaços') ?></a> · <?php endif ?><a href="<?= u('organizacao.auditoria', ['o' => $id]) ?>"><?= h('Auditoria') ?></a><?php if ($system): ?> · <a href="<?= u('administracao') ?>"><?= h('Administração') ?></a><?php endif ?></p>
<?php if (!$admin): ?><p class="hint"><?= h('Você administra o sistema, mas não esta organização. Por isso não vê aqui os espaços nem os dados financeiros dela.') ?></p><?php endif ?>

<?php if ($link): ?>
<div class="note ok"><p><?= h('Link do convite, visível só agora. Envie apenas para a pessoa convidada:') ?></p>
<p><code id="link" class="break"><?= e($link) ?></code></p><button class="btn alt" type="button" data-copy="link"><?= h('Copiar link') ?></button></div>
<?php endif ?>

<h2><?= h('Pessoas da organização') ?></h2>
<?php if ($people): ?><div class="scroll"><table class="stack">
<thead><tr><th><?= h('Nome') ?></th><th><?= h('E-mail') ?></th><th><?= h('Papel') ?></th><th class="num"><?= h('Espaços') ?></th><th><span class="sr"><?= h('Ações') ?></span></th></tr></thead><tbody>
<?php foreach ($people as $p): ?>
<tr><td><?= e($p['name']) ?><?= $p['id'] === $me ? ' ' . h('(você)') : '' ?></td><td><?= e($p['email']) ?></td>
<td><form method="post" action="<?= u('organizacao.papel') ?>" class="mini"><?= csrf() ?><?= $org ?><?= hidden('user', $p['id']) ?>
<select name="role" aria-label="<?= h('Papel de {pessoa}', ['pessoa' => e($p['name'])]) ?>"><?php foreach (ORG_ROLES as $k => $n): ?><option value="<?= e($k) ?>"<?= ($k === 'admin') === (bool) $p['admin'] ? ' selected' : '' ?>><?= h($n) ?></option><?php endforeach ?></select>
<button class="btn alt"><?= h('Salvar') ?></button></form></td>
<td class="num"><?= $p['admin'] ? h('todos') : e($p['spaces']) ?></td>
<td><form method="post" action="<?= u('organizacao.remover') ?>" data-confirm="<?= $p['id'] === $me ? h('Sair desta organização e de todos os espaços dela?') : h('Remover {pessoa} da organização e de todos os espaços dela?', ['pessoa' => e($p['name'])]) ?>"><?= csrf() ?><?= $org ?><?= hidden('user', $p['id']) ?><button class="link danger"><?= h($p['id'] === $me ? 'Sair da organização' : 'Remover') ?></button></form></td></tr>
<?php endforeach ?></tbody></table></div>
<?php else: ?><p class="note bad"><?= h('Esta organização ainda não tem ninguém. Ela precisa de um administrador.') ?></p><?php endif ?>
<p class="hint"><?= h('O administrador entra em todos os espaços, cria e apaga espaços e cuida das pessoas. O membro só entra nos espaços em que alguém der acesso a ele, em Pessoas, dentro do espaço.') ?></p>

<?php if ($invites): ?>
<h2><?= h('Convites pendentes') ?></h2>
<div class="scroll"><table class="stack"><thead><tr><th><?= h('E-mail') ?></th><th><?= h('Papel') ?></th><th><?= h('Vale até') ?></th><th><span class="sr"><?= h('Ações') ?></span></th></tr></thead><tbody>
<?php foreach ($invites as $i): ?>
<tr><td><?= e($i['email']) ?></td><td><?= h(ORG_ROLES[$i['role']]) ?></td><td><?= e(when($i['expires_at'])) ?></td>
<td><form method="post" action="<?= u('organizacao.cancelar-convite') ?>"><?= csrf() ?><?= $org ?><?= hidden('invite', $i['id']) ?><button class="link danger"><?= h('Cancelar') ?></button></form></td></tr>
<?php endforeach ?></tbody></table></div>
<?php endif ?>

<h2><?= h('Adicionar pessoa') ?></h2>
<form method="post" action="<?= u('organizacao.pessoa') ?>" class="form inline"><?= csrf() ?><?= $org ?>
  <?= field('email', 'E-mail', 'email') ?>
  <?= select('role', 'Papel', array_map(t(...), ORG_ROLES), 'membro') ?>
  <button class="btn"><?= h('Adicionar') ?></button></form>
<p class="hint"><?= $system ? h('Quem já tem conta no sistema entra na hora. Os outros recebem um convite.') : h('A pessoa recebe um convite e entra quando aceitar.') ?></p>

<?php if ($spaces): ?>
<h2><?= h('Backup automático') ?></h2>
<form method="post" action="<?= u('organizacao.backups') ?>"><?= csrf() ?><?= $org ?>
<div class="scroll"><table class="stack"><thead><tr><th><?= h('Espaço') ?></th><th><?= h('Frequência') ?></th><th><?= h('Último backup') ?></th></tr></thead><tbody>
<?php foreach ($spaces as $s): ?>
<tr><td><?= e($s['name']) ?><?= $s['locked'] ? ' <span class="tag">' . h('com senha') . '</span>' : '' ?></td>
<td><select name="cada[<?= e($s['id']) ?>]" class="wide" aria-label="<?= h('Frequência de {espaco}', ['espaco' => e($s['name'])]) ?>"><?php foreach (AutoBackup::EVERY as $k => $n): ?><option value="<?= e($k) ?>"<?= $k === $s['backup_every'] ? ' selected' : '' ?>><?= h($n) ?></option><?php endforeach ?></select></td>
<td><?= $s['backup_at'] ? e(when($s['backup_at'])) : h('Nenhum') ?><?= $s['backup_failed'] ? ' <span class="danger">' . h('(a última tentativa falhou)') . '</span>' : '' ?></td></tr>
<?php endforeach ?></tbody></table></div>
<p class="save"><button class="btn"><?= h('Salvar backups') ?></button></p></form>
<p class="hint"><?= h('Espaços sem lançamentos não entram. Para baixar, abra Pessoas > Fazer backup, dentro do espaço.') ?></p>
<?php endif ?>

<?php if ($admin && !$o['suspended_at']): ?>
<h2><?= h('Selo da auditoria por e-mail') ?></h2>
<p><?= h('Toda semana, quem administra a organização recebe um código que prova como a auditoria estava naquele dia. Guardado fora do servidor, ele mostra se alguém mexeu nos registros depois. Se houver carimbo de tempo, o arquivo do mais novo vai em anexo.') ?></p>
<form method="post" action="<?= u('organizacao.selo') ?>"><?= csrf() ?><?= $org ?><?= $o['seal_mail'] ? '' : hidden('ligar', 1) ?>
<p><?= $o['seal_mail'] ? h('O envio está ligado.') : h('O envio está desligado.') ?> <button class="link"><?= $o['seal_mail'] ? h('Desligar') : h('Ligar') ?></button></p></form>
<?php if ($mail): ?>
<form method="post" action="<?= u('organizacao.selo-enviar') ?>"><?= csrf() ?><?= $org ?>
<p><button class="btn alt"><?= h('Enviar agora') ?></button> <span class="hint"><?= h('Vai só para você, e serve para testar o e-mail.') ?></span></p></form>
<?php else: ?><p class="hint"><?= h('O envio de e-mail não está configurado neste sistema, então nada é enviado. Copie o selo na página de auditoria de vez em quando.') ?></p><?php endif ?>
<?php endif ?>

<h2><?= h('Nome da organização') ?></h2>
<form method="post" action="<?= u('organizacao.salvar') ?>" class="form inline"><?= csrf() ?><?= $org ?><?= hidden('version', $o['version']) ?>
  <?= field('name', 'Nome', 'text', 'required maxlength="80"', '', $o['name']) ?>
  <button class="btn alt"><?= h('Salvar nome') ?></button></form>

<?php if ($system): ?>
<h2><?= h('Suspender ou excluir') ?></h2>
<p><?= h('Suspender bloqueia o acesso e mantém tudo guardado. Excluir apaga os espaços depois de um backup da organização inteira.') ?></p>
<div class="row"><form method="post" action="<?= u('administracao.suspender') ?>"><?= csrf() ?><?= $org ?><?= $o['suspended_at'] ? hidden('reativar', 1) : '' ?><button class="btn alt"><?= $o['suspended_at'] ? h('Reativar organização') : h('Suspender organização') ?></button></form>
<a class="btn bad" href="<?= u('administracao.excluir', ['o' => $id]) ?>"><?= h('Excluir organização') ?></a></div>
<?php endif ?>
