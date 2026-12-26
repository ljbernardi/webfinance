<h1><?= h('Criar nova senha') ?></h1>
<form method="post" action="<?= u('redefinir.enviar') ?>" class="form">
  <?= csrf() ?><?= hidden('t', $token) ?>
  <?= field('password', 'Nova senha', 'password', 'required minlength="12" maxlength="200" autocomplete="new-password"', 'Pelo menos 12 caracteres. Uma frase com quatro palavras funciona bem.') ?>
  <?= field('password2', 'Repita a nova senha', 'password', 'required autocomplete="new-password"') ?>
  <button class="btn"><?= h('Salvar senha') ?></button>
</form>
