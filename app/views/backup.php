<?php place($w, 'espaco') ?>
<h1><?= h('Backup') ?></h1>
<p><?= h('O arquivo traz contas, cartões, lançamentos, contas fixas, empréstimos, investimentos e categorias deste espaço. Senhas de acesso e o registro de alterações não entram.') ?></p>
<p><?= $last ? h('Último backup baixado: {data}.', ['data' => e(when($last))]) : h('Ninguém baixou um backup deste espaço ainda.') ?></p>
<form method="post" action="<?= u('backup.baixar') ?>" class="form"><?= csrf() ?><?= hidden('e', $w['id']) ?>
<div class="pair"><?= field('secret', 'Senha para o arquivo', 'password', 'maxlength="200" autocomplete="new-password"', 'Opcional, mas recomendada. Use 10 caracteres ou mais e guarde bem: se esquecer, o arquivo não abre.') ?><?= field('secret2', 'Repita a senha', 'password', 'maxlength="200" autocomplete="new-password"') ?></div>
<?= field('current', 'Sua senha de acesso', 'password', 'required maxlength="200" autocomplete="current-password"', 'A mesma que você usa para entrar no sistema.') ?>
<button class="btn"><?= h('Baixar backup') ?></button></form>
<h2><?= h('Backups automáticos') ?></h2>
<p><?= h('Frequência: <strong>{frequencia}</strong>.', ['frequencia' => h(Gf\AutoBackup::EVERY[$w['backup_every']])]) ?> <?= $w['org_admin'] ? h('Mude na <a href="{link}">página da organização</a>.', ['link' => u('organizacao', ['o' => $w['org_id']])]) : h('Quem administra a organização define a frequência.') ?></p>
<?php if ($w['backup_failed']): ?><p class="note bad"><?= h('O último backup automático falhou. Avise quem administra o sistema.') ?></p><?php endif ?>
<?php if ($stored): ?>
<div class="scroll"><table class="stack"><thead><tr><th><?= h('Data') ?></th><th class="num"><?= h('Tamanho') ?></th><th><span class="sr"><?= h('Ações') ?></span></th></tr></thead><tbody>
<?php foreach ($stored as $b): ?>
<tr><td><?= e(when($b['created_at'])) ?><?= $b['locked'] ? ' <span class="tag">' . h('com senha') . '</span>' : '' ?></td><td class="num"><?= e(size($b['bytes'])) ?></td><td class="acts">
<form method="post" action="<?= u('backup.guardado') ?>"><?= csrf() ?><?= hidden('e', $w['id']) ?><?= hidden('id', $b['id']) ?><button class="link"><?= h('Baixar') ?></button></form>
<?php if ($w['org_admin']): ?><a href="<?= u('restaurar', ['e' => $w['id'], 'id' => $b['id']]) ?>"><?= h('Restaurar') ?></a><?php endif ?></td></tr>
<?php endforeach ?></tbody></table></div>
<p class="hint"><?= h('Estes arquivos ficam na mesma hospedagem do sistema. Baixe um de vez em quando e guarde em outro lugar.') ?></p>
<?php else: ?><p><?= h('Nenhum backup automático guardado ainda.') ?></p><?php endif ?>
<?php $locked = $w['backup_public'] !== null; $open = count(array_filter($stored, static fn (array $b): bool => !$b['locked'])); ?>
<h2><?= h('Senha dos backups automáticos') ?></h2>
<p><?= $locked ? h('Os backups automáticos deste espaço têm senha. O último backup, feito se o espaço for apagado, usa a mesma.') : h('Os backups automáticos deste espaço não têm senha. Quem tiver acesso aos arquivos da hospedagem consegue ler os lançamentos.') ?></p>
<p class="note bad"><?= h('O sistema não guarda essa senha e ninguém consegue recuperá-la. Se você esquecer, os backups feitos com ela não abrem mais. Anote em um lugar seguro antes de salvar.') ?></p>
<form method="post" action="<?= u('backup.senha') ?>" class="form"><?= csrf() ?><?= hidden('e', $w['id']) ?>
<div class="pair"><?= str_replace('f-secret', 'f-auto', field('secret', $locked ? 'Nova senha dos backups' : 'Senha dos backups', 'password', 'required minlength="10" maxlength="200" autocomplete="new-password"', $locked ? 'Os backups que já têm senha continuam com a antiga.' : 'Use 10 caracteres ou mais.')) ?><?= str_replace('f-secret', 'f-auto', field('secret2', 'Repita a senha', 'password', 'required maxlength="200" autocomplete="new-password"')) ?></div>
<?php if ($open): ?><p><label class="check"><input type="checkbox" name="antigos" value="1" checked> <?= h('Pôr a senha também nos {n} já guardados sem ela', ['n' => $open]) ?></label></p><?php endif ?>
<?= str_replace('f-current', 'f-current2', field('current', 'Sua senha de acesso', 'password', 'required maxlength="200" autocomplete="current-password"')) ?>
<button class="btn"><?= h('Salvar senha dos backups') ?></button></form>
<?php if ($locked): ?><form method="post" action="<?= u('backup.senha') ?>" class="form inline"><?= csrf() ?><?= hidden('e', $w['id']) ?><?= hidden('tirar', 1) ?>
<?= str_replace('f-current', 'f-current3', field('current', 'Sua senha de acesso', 'password', 'required maxlength="200" autocomplete="current-password"')) ?>
<button class="btn alt"><?= h('Deixar os próximos sem senha') ?></button></form><?php endif ?>
<h2><?= h('Como restaurar') ?></h2>
<p><?= !$w['org_admin'] ? h('Restaurar cria um espaço novo, então só quem administra a organização consegue.') : h('Abra <a href="{link}">Restaurar um backup</a> e escolha um dos guardados no servidor ou envie um arquivo. Ele vira um espaço novo, então você confere antes de abandonar o atual. O arquivo funciona também em outra instalação.', ['link' => u('restaurar')]) ?></p>
