<h1><?= h('Verificação em duas etapas') ?></h1>
<p><?= h('Digite o código de seis números do seu aplicativo autenticador. Sem o celular, use um código de recuperação.') ?></p>
<form method="post" action="<?= u('codigo.enviar') ?>" class="form">
  <?= csrf() ?>
  <?= field('code', 'Código', 'text', 'required autocomplete="one-time-code" autofocus maxlength="20" spellcheck="false" class="code"') ?>
  <button class="btn"><?= h('Entrar') ?></button>
</form>
<form method="post" action="<?= u('sair') ?>"><?= csrf() ?><button class="link"><?= h('Usar outra conta') ?></button></form>
