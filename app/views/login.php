<h1><?= h('Entrar') ?></h1>
<form method="post" action="<?= u('entrar.enviar') ?>" class="form">
  <?= csrf() ?>
  <?= field('email', 'E-mail', 'email', 'required autocomplete="username" autofocus') ?>
  <?= field('password', 'Senha', 'password', 'required autocomplete="current-password"') ?>
  <button class="btn"><?= h('Continuar') ?></button>
</form>
<p><a href="<?= u('esqueci') ?>"><?= h('Esqueci minha senha') ?></a></p>
