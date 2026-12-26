<?php place($w, 'espaco') ?>
<h1><?= h('Backup') ?></h1>
<p><?= h('O arquivo traz contas, cartões, lançamentos, contas fixas, empréstimos, investimentos e categorias deste espaço. Senhas de acesso e o registro de alterações não entram.') ?></p>
<p><?= $last ? h('Último backup baixado: {data}.', ['data' => e(when($last))]) : h('Ninguém baixou um backup deste espaço ainda.') ?></p>
<form method="post" action="<?= u('backup.baixar') ?>" class="form"><?= csrf() ?><?= hidden('e', $w['id']) ?>
<div class="pair"><?= field('secret', 'Senha para o arquivo', 'password', 'maxlength="200" autocomplete="new-password"', 'Opcional, mas recomendada. Use 10 caracteres ou mais e guarde bem: se esquecer, o arquivo não abre.') ?><?= field('secret2', 'Repita a senha', 'password', 'maxlength="200" autocomplete="new-password"') ?></div>
<button class="btn"><?= h('Baixar backup') ?></button></form>
<h2><?= h('Backups automáticos') ?></h2>
<p><?= h('Frequência: <strong>{frequencia}</strong>.', ['frequencia' => h(Gf\AutoBackup::EVERY[$w['backup_every']])]) ?> <?= $admin ? h('Mude em <a href="{link}">Administração</a>.', ['link' => u('administracao')]) : h('Quem administra o sistema define a frequência.') ?></p>
<?php if ($w['backup_failed']): ?><p class="note bad"><?= h('O último backup automático falhou. Avise quem administra o sistema.') ?></p><?php endif ?>
<?php if ($stored): ?>
<div class="scroll"><table class="stack"><thead><tr><th><?= h('Data') ?></th><th class="num"><?= h('Tamanho') ?></th><th><span class="sr"><?= h('Ações') ?></span></th></tr></thead><tbody>
<?php foreach ($stored as $b): ?>
<tr><td><?= e(when($b['created_at'])) ?></td><td class="num"><?= e(size($b['bytes'])) ?></td><td class="acts">
<form method="post" action="<?= u('backup.guardado') ?>"><?= csrf() ?><?= hidden('e', $w['id']) ?><?= hidden('id', $b['id']) ?><button class="link"><?= h('Baixar') ?></button></form>
<form method="post" action="<?= u('backup.restaurar-guardado') ?>" data-confirm="<?= h('Restaurar este backup em um espaço novo? O espaço atual não muda.') ?>"><?= csrf() ?><?= hidden('e', $w['id']) ?><?= hidden('id', $b['id']) ?><button class="link"><?= h('Restaurar') ?></button></form></td></tr>
<?php endforeach ?></tbody></table></div>
<p class="hint"><?= h('Estes arquivos ficam na mesma hospedagem do sistema e não têm senha. Baixe um de vez em quando e guarde em outro lugar.') ?></p>
<?php else: ?><p><?= h('Nenhum backup automático guardado ainda.') ?></p><?php endif ?>
<h2><?= h('Como restaurar') ?></h2>
<p><?= h('Em <a href="{link}">Espaços</a>, abra "Restaurar um backup" e envie o arquivo. Ele vira um espaço novo, então você confere antes de abandonar o atual. Funciona também em outra instalação.', ['link' => u('inicio')]) ?></p>
