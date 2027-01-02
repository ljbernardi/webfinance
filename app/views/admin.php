<?php use Gf\Settings; $days = $hours >= 24 && $hours % 24 === 0; ?>
<h1><?= h('Administração') ?></h1>
<?= exposedNote() ?>
<p><?= h('Estes ajustes valem para o sistema inteiro. Só quem instalou o sistema vê esta página.') ?></p>

<h2 id="organizacoes"><?= h('Organizações') ?></h2>
<p><?= h('Cada organização tem os próprios espaços, pessoas e auditoria. Você só vê os dados financeiros das que participa.') ?></p>
<?php if ($orgs): ?><div class="scroll"><table class="stack"><thead><tr><th><?= h('Organização') ?></th><th class="num"><?= h('Espaços') ?></th><th class="num"><?= h('Pessoas') ?></th><th class="num"><?= h('Backups guardados') ?></th><th><span class="sr"><?= h('Ações') ?></span></th></tr></thead><tbody>
<?php foreach ($orgs as $o): ?><tr><td><a href="<?= u('organizacao', ['o' => $o['id']]) ?>"><?= e($o['name']) ?></a><?= $o['suspended_at'] ? ' <span class="tag">' . h('suspensa') . '</span>' : '' ?><?= $o['admins'] ? '' : ' <span class="danger">' . h('(sem administrador)') . '</span>' ?><?= $o['failed'] ? ' <span class="danger">' . h('(a última tentativa de backup falhou)') . '</span>' : '' ?></td>
<td class="num"><?= e($o['spaces']) ?></td><td class="num"><?= e($o['people']) ?></td><td class="num"><?= e($o['n']) ?><?= $o['n'] ? ' (' . e(size((int) $o['bytes'])) . ')' : '' ?></td><td class="acts"><a href="<?= u('organizacao.auditoria', ['o' => $o['id']]) ?>" aria-label="<?= h('Auditoria de {nome}', ['nome' => e($o['name'])]) ?>"><?= h('Auditoria') ?></a></td></tr>
<?php endforeach ?></tbody></table></div><?php else: ?><p><?= h('Não há nenhuma organização no sistema.') ?></p><?php endif ?>
<p><a href="<?= u('organizacao.auditoria', ['o' => 0]) ?>"><?= h('Auditoria do sistema') ?></a> <span class="hint"><?= h('Entradas, senhas e ajustes gerais.') ?></span></p>

<h2><?= h('Criar organização') ?></h2>
<form method="post" action="<?= u('organizacao.criar') ?>" class="form inline"><?= csrf() ?>
  <?= field('name', 'Nome', 'text', 'required maxlength="80"') ?>
  <?= field('email', 'E-mail do administrador', 'email', 'required maxlength="190" list="pessoas" autocomplete="off"') ?>
  <datalist id="pessoas"><?php foreach ($users as $p): ?><option value="<?= e($p['email']) ?>"><?= e($p['name']) ?></option><?php endforeach ?></datalist>
  <button class="btn"><?= h('Criar organização') ?></button></form>
<p class="hint"><?= h('Pode ser você. Quem ainda não tem conta recebe um convite.') ?></p>

<?php if ($gone): ?>
<h2><?= h('Organizações excluídas') ?></h2>
<div class="scroll"><table class="stack"><thead><tr><th><?= h('Organização') ?></th><th><?= h('Excluída em') ?></th><th class="num"><?= h('Backup') ?></th><th><span class="sr"><?= h('Ações') ?></span></th></tr></thead><tbody>
<?php foreach ($gone as $o): ?><tr><td><?= e($o['name']) ?></td><td><?= e(when($o['deleted_at'])) ?></td><td class="num"><?= $o['kept'] ? e(size((int) $o['backup_bytes'])) : h('Excluído') ?></td>
<td class="acts"><a href="<?= u('organizacao.auditoria', ['o' => $o['id']]) ?>" aria-label="<?= h('Auditoria de {nome}', ['nome' => e($o['name'])]) ?>"><?= h('Auditoria') ?></a><?php if ($o['kept']): ?> <a href="<?= u('administracao.restaurar', ['o' => $o['id']]) ?>"><?= h('Restaurar') ?></a> <a class="danger" href="<?= u('administracao.descartar', ['o' => $o['id']]) ?>"><?= h('Excluir backup') ?></a><?php endif ?></td></tr>
<?php endforeach ?></tbody></table></div>
<?php endif ?>

<h2><?= h('Sessão dos usuários') ?></h2>
<form method="post" action="<?= u('administracao.sessao') ?>" class="form inline"><?= csrf() ?>
  <?= field('tempo', 'Duração', 'number', 'required min="1" max="' . Settings::SESSION_MAX . '" inputmode="numeric"', '', (string) ($days ? $hours / 24 : $hours)) ?>
  <?= select('unidade', 'Unidade', ['horas' => t('Horas'), 'dias' => t('Dias')], $days ? 'dias' : 'horas') ?>
  <button class="btn"><?= h('Salvar duração') ?></button>
</form>
<p class="hint"><?= h('No máximo 42 dias, contados do login. Os usuários continuam conectados depois de fechar o sistema. Um prazo maior vale a partir do próximo login, e um menor vale na hora.') ?></p>
<p class="hint"><?= h('A sua sessão, de administrador, continua em 8 horas e termina ao fechar a última aba.') ?></p>

<h2><?= h('Backup automático') ?></h2>
<form method="post" action="<?= u('administracao.backups') ?>" class="form inline"><?= csrf() ?>
<?= field('guardar', 'Quantos guardar por espaço', 'number', 'required min="1" max="' . Settings::KEEP_MAX . '" inputmode="numeric"', '', (string) $keep) ?>
<button class="btn"><?= h('Salvar backups') ?></button></form>
<form method="post" class="save" action="<?= u('administracao.backup-agora') ?>"><?= csrf() ?><button class="btn alt"><?= h('Fazer backup de todos agora') ?></button></form>
<p class="hint"><?= h('Quando passa do limite, o mais antigo é apagado. Quem administra cada organização escolhe a frequência na página dela.') ?></p>

<h2><?= h('Veículos') ?></h2>
<p><?= h('Os tipos de serviço de manutenção valem para todas as organizações e espaços.') ?> <a href="<?= u('administracao.servicos') ?>"><?= h('Ver e criar tipos') ?></a></p>

<h2><?= h('Carimbo de tempo da auditoria') ?></h2>
<p><?= h('Uma vez por dia, o sistema manda à DigiCert, um serviço externo, um código que resume cada auditoria que mudou. Ela devolve esse código assinado com a data. Nenhum nome, valor ou descrição é enviado.') ?></p>
<?php if ($stamp && $stampError !== ''): ?><p class="note bad"><?= h('A última tentativa falhou.') ?> <?= e(t($stampError)) ?> <?= h('O sistema tenta de novo a cada hora. Se continuar, peça à hospedagem para liberar o acesso a timestamp.digicert.com.') ?></p><?php endif ?>
<form method="post" action="<?= u('administracao.carimbo') ?>"><?= csrf() ?><?= $stamp ? '' : hidden('ligar', 1) ?>
<p><?= $stamp ? h('O carimbo está ligado.') : h('O carimbo está desligado.') ?> <?= $stampAt ? h('Último: {data}.', ['data' => e(when($stampAt))]) : '' ?> <button class="link"><?= $stamp ? h('Desligar') : h('Ligar') ?></button></p></form>

<h2><?= h('Agendamento no cPanel') ?></h2>
<p><?= h('Sem agendamento, o backup é feito no primeiro acesso depois do prazo, então nada acontece enquanto ninguém entrar. Para fazer mesmo assim, abra "Cron Jobs" no cPanel, escolha "Once Per Day" e cole este comando:') ?></p>
<div class="note"><p><code id="cron" class="break"><?= e($cron) ?></code></p><button class="btn alt" type="button" data-copy="cron"><?= h('Copiar comando') ?></button></div>
<p class="hint"><?= $cronAt ? h('Última execução do agendamento: {data}.', ['data' => e(when($cronAt))]) : h('O agendamento ainda não rodou.') ?></p>
<form method="post" action="<?= u('administracao.agendamento') ?>" data-confirm="<?= h('Gerar uma chave nova? O comando que está no cPanel para de funcionar até você trocá-lo.') ?>"><?= csrf() ?><p class="hint"><?= h('Se alguém viu este comando, ou se o do cPanel ainda traz a chave no endereço, gere uma chave nova e troque o comando.') ?> <button class="link"><?= h('Gerar chave nova') ?></button></p></form>

<?php if ($invites): ?>
<h2 id="convites"><?= h('Convites sem e-mail') ?></h2>
<p><?= h('O sistema não conseguiu enviar estes convites. Gere o link e entregue você mesmo, só depois de confirmar que o e-mail é mesmo da pessoa. Quem já tem conta não precisa de link.') ?></p>
<?php if ($link): ?><div class="note ok"><p><?= h('Link de {email}, visível só agora:', ['email' => e($link[0])]) ?></p><p><code id="link" class="break"><?= e($link[1]) ?></code></p><button class="btn alt" type="button" data-copy="link"><?= h('Copiar link') ?></button></div><?php endif ?>
<div class="scroll"><table class="stack"><thead><tr><th><?= h('E-mail') ?></th><th><?= h('Organização') ?></th><th><?= h('Espaço') ?></th><th><?= h('Papel') ?></th><th><?= h('Quem convidou') ?></th><th><span class="sr"><?= h('Ações') ?></span></th></tr></thead><tbody>
<?php foreach ($invites as $i): ?><tr><td><?= e($i['email']) ?></td><td><?= e($i['org']) ?></td><td><?= e($i['workspace'] ?? '') ?></td><td><?= h((ROLE_NAMES + ORG_ROLES)[$i['role']]) ?></td><td><?= e($i['person']) ?></td><td class="acts"><form method="post" action="<?= u('administracao.convite') ?>"><?= csrf() ?><?= hidden('id', $i['id']) ?><button class="link"><?= h('Gerar link') ?></button></form></td></tr>
<?php endforeach ?></tbody></table></div>
<?php endif ?>

<h2><?= h('Usuários do sistema') ?></h2>
<div class="scroll"><table class="stack"><thead><tr><th><?= h('Nome') ?></th><th><?= h('E-mail') ?></th><th class="num"><?= h('Acessos abertos') ?></th><th><span class="sr"><?= h('Ações') ?></span></th></tr></thead><tbody>
<?php foreach ($users as $p): ?>
<tr><td><?= e($p['name']) ?><?= $p['admin'] ? ' <span class="tag">' . h('administra o sistema') . '</span>' : '' ?></td><td><?= e($p['email']) ?></td><td class="num"><?= e($p['sessions']) ?></td>
<td class="acts"><?php if ($p['sessions'] && !$p['admin']): ?><form method="post" action="<?= u('administracao.encerrar') ?>" data-confirm="<?= h('Encerrar os acessos de {pessoa} em todos os aparelhos?', ['pessoa' => e($p['name'])]) ?>"><?= csrf() ?><?= hidden('user', $p['id']) ?><button class="link danger"><?= h('Encerrar acessos') ?></button></form><?php endif ?><?php if (!$p['admin']): ?> <a class="danger" href="<?= u('administracao.usuario', ['o' => $p['id']]) ?>" aria-label="<?= h('Excluir {nome}', ['nome' => e($p['name'])]) ?>"><?= h('Excluir') ?></a><?php endif ?></td></tr>
<?php endforeach ?></tbody></table></div>
<p class="hint"><?= h('Se alguém perder o celular, encerre os acessos dessa pessoa. Ela entra de novo com a senha e o código.') ?></p>
