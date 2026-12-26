<h1><?= h('Recuperar senha') ?></h1>
<?php if ($mail): ?>
<p><?= h('Enviaremos um link para criar uma nova senha. O código do aplicativo autenticador continua sendo pedido.') ?></p>
<form method="post" action="<?= u('esqueci.enviar') ?>" class="form">
  <?= csrf() ?>
  <?= field('email', 'E-mail', 'email', 'required autocomplete="username" autofocus') ?>
  <button class="btn"><?= h('Enviar link') ?></button>
</form>
<?php else: ?>
<p><?= h('O envio de e-mail não foi configurado neste sistema. Peça a quem administra a hospedagem para configurá-lo, seguindo o manual de instalação.') ?></p>
<?php endif ?>
<p><a href="<?= u('entrar') ?>"><?= h('Voltar para entrar') ?></a></p>
