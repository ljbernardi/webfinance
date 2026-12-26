<h1><?= h('Ative a verificação em duas etapas') ?></h1>
<ol class="steps">
  <li><?= h('Instale um aplicativo autenticador no celular, como Google Authenticator, Microsoft Authenticator ou Aegis.') ?></li>
  <li><?= h('Leia o QR code com o aplicativo.') ?>
    <img class="qr" src="<?= e($qr) ?>" alt="<?= h('QR code para o aplicativo autenticador') ?>" width="220" height="220">
    <details><summary><?= h('Não consigo ler o QR code') ?></summary><p><?= h('Digite esta chave no aplicativo:') ?> <code><?= e($secret) ?></code></p></details>
  </li>
  <li><?= h('Digite o código que aparece no aplicativo.') ?></li>
</ol>
<form method="post" action="<?= u('ativar.enviar') ?>" class="form">
  <?= csrf() ?>
  <?= field('code', 'Código de seis números', 'text', 'required inputmode="numeric" autocomplete="one-time-code" maxlength="7" class="code"') ?>
  <button class="btn"><?= h('Ativar e entrar') ?></button>
</form>
