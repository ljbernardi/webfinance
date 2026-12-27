<?php use Gf\{AutoBackup, Settings}; $days = $hours >= 24 && $hours % 24 === 0; ?>
<h1><?= h('Administração') ?></h1>
<p><?= h('Estes ajustes valem para o sistema inteiro. Só quem instalou o sistema vê esta página.') ?></p>

<h2><?= h('Sessão dos usuários') ?></h2>
<form method="post" action="<?= u('administracao.sessao') ?>" class="form inline"><?= csrf() ?>
  <?= field('tempo', 'Duração', 'number', 'required min="1" max="' . Settings::SESSION_MAX . '" inputmode="numeric"', '', (string) ($days ? $hours / 24 : $hours)) ?>
  <?= select('unidade', 'Unidade', ['horas' => t('Horas'), 'dias' => t('Dias')], $days ? 'dias' : 'horas') ?>
  <button class="btn"><?= h('Salvar duração') ?></button>
</form>
<p class="hint"><?= h('No máximo 42 dias, contados do login. Os usuários continuam conectados depois de fechar o sistema. Um prazo maior vale a partir do próximo login, e um menor vale na hora.') ?></p>
<p class="hint"><?= h('A sua sessão, de administrador, continua em 8 horas e termina ao fechar a última aba.') ?></p>

<h2><?= h('Backup automático') ?></h2>
<form method="post" action="<?= u('administracao.backups') ?>"><?= csrf() ?>
<div class="scroll"><table class="stack"><thead><tr><th><?= h('Espaço') ?></th><th><?= h('Frequência') ?></th><th><?= h('Último backup') ?></th><th class="num"><?= h('Guardados') ?></th><th class="num"><?= h('Tamanho') ?></th></tr></thead><tbody>
<?php foreach ($spaces as $s): ?>
<tr><td><?= e($s['name']) ?><?= $s['locked'] ? ' <span class="tag">' . h('com senha') . '</span>' : '' ?></td>
<td><select name="cada[<?= e($s['id']) ?>]" class="wide" aria-label="<?= h('Frequência de {espaco}', ['espaco' => e($s['name'])]) ?>"><?php foreach (AutoBackup::EVERY as $k => $n): ?><option value="<?= e($k) ?>"<?= $k === $s['backup_every'] ? ' selected' : '' ?>><?= h($n) ?></option><?php endforeach ?></select></td>
<td><?= $s['backup_at'] ? e(when($s['backup_at'])) : h('Nenhum') ?><?= $s['backup_failed'] ? ' <span class="danger">' . h('(a última tentativa falhou)') . '</span>' : '' ?></td>
<td class="num"><?= e($s['n']) ?></td><td class="num"><?= $s['n'] ? e(size((int) $s['bytes'])) : '' ?></td></tr>
<?php endforeach ?></tbody></table></div>
<div class="filters save"><?= field('guardar', 'Quantos guardar por espaço', 'number', 'required min="1" max="' . Settings::KEEP_MAX . '" inputmode="numeric"', '', (string) $keep) ?>
<button class="btn"><?= h('Salvar backups') ?></button></div></form>
<form method="post" action="<?= u('administracao.backup-agora') ?>"><?= csrf() ?><button class="btn alt"><?= h('Fazer backup de todos agora') ?></button></form>
<p class="hint"><?= h('Quando passa do limite, o mais antigo é apagado. Espaços sem lançamentos não entram. Para baixar ou restaurar, quem administra o espaço abre Pessoas > Fazer backup.') ?></p>

<h2><?= h('Agendamento no cPanel') ?></h2>
<p><?= h('Sem agendamento, o backup é feito no primeiro acesso depois do prazo, então nada acontece enquanto ninguém entrar. Para fazer mesmo assim, abra "Cron Jobs" no cPanel, escolha "Once Per Day" e cole este comando:') ?></p>
<div class="note"><p><code id="cron" class="break"><?= e($cron) ?></code></p><button class="btn alt" type="button" data-copy="cron"><?= h('Copiar comando') ?></button></div>
<p class="hint"><?= $cronAt ? h('Última execução do agendamento: {data}.', ['data' => e(when($cronAt))]) : h('O agendamento ainda não rodou.') ?></p>

<h2><?= h('Espaços do sistema') ?></h2>
<?php if ($spaces): ?><div class="scroll"><table class="stack"><thead><tr><th><?= h('Espaço') ?></th><th class="num"><?= h('Pessoas') ?></th><th><span class="sr"><?= h('Ações') ?></span></th></tr></thead><tbody>
<?php foreach ($spaces as $s): ?><tr><td><?= e($s['name']) ?></td><td class="num"><?= e($s['people']) ?></td><td class="acts"><a class="danger" href="<?= u('administracao.espaco', ['id' => $s['id']]) ?>" aria-label="<?= h('Apagar o espaço {espaco}', ['espaco' => e($s['name'])]) ?>"><?= h('Apagar') ?></a></td></tr>
<?php endforeach ?></tbody></table></div><?php else: ?><p><?= h('Não há nenhum espaço no sistema.') ?></p><?php endif ?>

<?php if ($invites): ?>
<h2 id="convites"><?= h('Convites sem e-mail') ?></h2>
<p><?= h('O sistema não conseguiu enviar estes convites. Gere o link e entregue você mesmo, só depois de confirmar que o e-mail é mesmo da pessoa. Quem já tem conta não precisa de link.') ?></p>
<?php if ($link): ?><div class="note ok"><p><?= h('Link de {email}, visível só agora:', ['email' => e($link[0])]) ?></p><p><code id="link" class="break"><?= e($link[1]) ?></code></p><button class="btn alt" type="button" data-copy="link"><?= h('Copiar link') ?></button></div><?php endif ?>
<div class="scroll"><table class="stack"><thead><tr><th><?= h('E-mail') ?></th><th><?= h('Espaço') ?></th><th><?= h('Papel') ?></th><th><?= h('Quem convidou') ?></th><th><span class="sr"><?= h('Ações') ?></span></th></tr></thead><tbody>
<?php foreach ($invites as $i): ?><tr><td><?= e($i['email']) ?></td><td><?= e($i['workspace']) ?></td><td><?= h(ROLE_NAMES[$i['role']]) ?></td><td><?= e($i['person']) ?></td><td class="acts"><form method="post" action="<?= u('administracao.convite') ?>"><?= csrf() ?><?= hidden('id', $i['id']) ?><button class="link"><?= h('Gerar link') ?></button></form></td></tr>
<?php endforeach ?></tbody></table></div>
<?php endif ?>

<h2><?= h('Usuários do sistema') ?></h2>
<div class="scroll"><table class="stack"><thead><tr><th><?= h('Nome') ?></th><th><?= h('E-mail') ?></th><th class="num"><?= h('Acessos abertos') ?></th><th><span class="sr"><?= h('Ações') ?></span></th></tr></thead><tbody>
<?php foreach ($users as $p): ?>
<tr><td><?= e($p['name']) ?><?= $p['admin'] ? ' <span class="tag">' . h('administra o sistema') . '</span>' : '' ?></td><td><?= e($p['email']) ?></td><td class="num"><?= e($p['sessions']) ?></td>
<td class="acts"><?php if ($p['sessions'] && !$p['admin']): ?><form method="post" action="<?= u('administracao.encerrar') ?>" data-confirm="<?= h('Encerrar os acessos de {pessoa} em todos os aparelhos?', ['pessoa' => e($p['name'])]) ?>"><?= csrf() ?><?= hidden('user', $p['id']) ?><button class="link danger"><?= h('Encerrar acessos') ?></button></form><?php endif ?></td></tr>
<?php endforeach ?></tbody></table></div>
<p class="hint"><?= h('Se alguém perder o celular, encerre os acessos dessa pessoa. Ela entra de novo com a senha e o código.') ?></p>
