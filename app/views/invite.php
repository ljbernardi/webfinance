<h1><?= h('Convite para "{espaco}"', ['espaco' => e($inv['workspace'] ?? $inv['org'])]) ?></h1>
<p><?= h('Você foi convidado como <strong>{papel}</strong> pelo e-mail {email}.', ['papel' => h((ROLE_NAMES + ORG_ROLES)[$inv['role']]), 'email' => e($inv['email'])]) ?></p>
<?php if ($match): ?>
<form method="post" action="<?= u('convite.aceitar') ?>"><?= csrf() ?><?= hidden('t', $token) ?><button class="btn"><?= h('Aceitar convite') ?></button></form>
<?php elseif ($logged): ?>
<p class="note bad"><?= h('Você entrou com outra conta. Saia e abra o link de novo com a conta do e-mail convidado.') ?></p>
<?php elseif ($exists): ?>
<p><?= h('Este e-mail já tem uma conta.') ?></p>
<p><a class="btn" href="<?= u('entrar') ?>"><?= h('Entrar para aceitar') ?></a></p>
<?php else: ?>
<form method="post" action="<?= u('convite.cadastrar') ?>" class="form">
  <?= csrf() ?><?= hidden('t', $token) ?>
  <?= field('name', 'Seu nome', 'text', 'required maxlength="100" autocomplete="name"') ?>
  <?= field('password', 'Senha', 'password', 'required minlength="12" maxlength="200" autocomplete="new-password"', 'Pelo menos 12 caracteres. Uma frase com quatro palavras funciona bem.') ?>
  <?= field('password2', 'Repita a senha', 'password', 'required autocomplete="new-password"') ?>
  <button class="btn"><?= h('Criar conta e aceitar') ?></button>
</form>
<?php endif ?>
