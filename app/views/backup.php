<?php place($w, 'espaco') ?>
<h1><?= h('Backup') ?></h1>
<p><?= h('O arquivo traz contas, cartões, lançamentos, contas fixas, empréstimos, investimentos e categorias deste espaço. Senhas de acesso e o registro de alterações não entram.') ?></p>
<p><?= $last ? h('Último backup: {data}.', ['data' => e(when($last))]) : h('Este espaço ainda não tem backup.') ?></p>
<form method="post" action="<?= u('backup.baixar') ?>" class="form"><?= csrf() ?><?= hidden('e', $w['id']) ?>
<div class="pair"><?= field('secret', 'Senha para o arquivo', 'password', 'maxlength="200" autocomplete="new-password"', 'Opcional, mas recomendada. Use 10 caracteres ou mais e guarde bem: se esquecer, o arquivo não abre.') ?><?= field('secret2', 'Repita a senha', 'password', 'maxlength="200" autocomplete="new-password"') ?></div>
<button class="btn"><?= h('Baixar backup') ?></button></form>
<h2><?= h('Como restaurar') ?></h2>
<p><?= h('Em <a href="{link}">Espaços</a>, abra "Restaurar um backup" e envie o arquivo. Ele vira um espaço novo, então você confere antes de abandonar o atual. Funciona também em outra instalação.', ['link' => u('inicio')]) ?></p>
