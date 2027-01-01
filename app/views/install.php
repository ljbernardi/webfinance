<?php $old = static fn (string $k, string $d = ''): string => Gf\Request::text($k) ?: $d; ?>
<h1><?= h('Instalação') ?></h1>
<?= exposedNote() ?>
<?php if ($error): ?><p class="note bad" role="alert"><?= e($error) ?></p><?php endif ?>
<?php if (!$ready): ?>
<p><?= h('Corrija os itens marcados e atualize a página.') ?></p>
<ul class="checks"><?php foreach ($checks as [$label, $ok, $info]): ?><li class="<?= $ok ? 'yes' : 'no' ?>"><strong><?= e($label) ?></strong>: <?= e($info) ?></li><?php endforeach ?></ul>
<?php else: ?>
<p><?= h('A hospedagem atende aos requisitos.') ?> <?= h('Endereço do sistema:') ?> <code class="break"><?= e($url) ?></code></p>
<form method="post" action="index.php" class="form" autocomplete="off">
  <fieldset><legend><?= h('1. Prove que a hospedagem é sua') ?></legend>
    <?= field('key', 'Chave de instalação', 'text', 'required spellcheck="false"', 'No Gerenciador de Arquivos do cPanel, abra app/storage/chave-instalacao.php e copie a chave.', $old('key')) ?>
  </fieldset>
  <fieldset><legend><?= h('2. Banco de dados') ?></legend>
    <?= field('db_host', 'Servidor', 'text', 'required', 'Na maioria das hospedagens é localhost.', $old('db_host', 'localhost')) ?>
    <?= field('db_port', 'Porta', 'text', 'required inputmode="numeric"', '', $old('db_port', '3306')) ?>
    <?= field('db_name', 'Nome do banco', 'text', 'required', '', $old('db_name')) ?>
    <?= field('db_user', 'Usuário do banco', 'text', 'required', '', $old('db_user')) ?>
    <?= field('db_pass', 'Senha do banco', 'password', 'autocomplete="off"') ?>
  </fieldset>
  <fieldset><legend><?= h('3. Sua conta') ?></legend>
    <?= field('name', 'Seu nome', 'text', 'required maxlength="100"', '', $old('name')) ?>
    <?= field('email', 'E-mail', 'email', 'required', '', $old('email')) ?>
    <?= field('password', 'Senha', 'password', 'required minlength="12" maxlength="200" autocomplete="new-password"', 'Pelo menos 12 caracteres. Uma frase com quatro palavras funciona bem.') ?>
    <?= field('password2', 'Repita a senha', 'password', 'required autocomplete="new-password"') ?>
  </fieldset>
  <fieldset><legend><?= h('4. Primeiro espaço') ?></legend>
    <?= field('space', 'Nome', 'text', 'required maxlength="80"', '', $old('space', t('Casa'))) ?>
    <?= select('kind', 'Tipo', array_map(t(...), KIND_NAMES), $old('kind', 'casa')) ?>
  </fieldset>
  <fieldset><legend><?= h('5. Envio de e-mail (opcional)') ?></legend>
    <p class="hint"><?= h('Sem isso, a recuperação de senha fica desligada e os convites precisam ser enviados por você. Crie uma conta em "Contas de e-mail" no cPanel e use os dados dela.') ?></p>
    <?= field('smtp_host', 'Servidor SMTP', 'text', '', '', $old('smtp_host')) ?>
    <?= field('smtp_port', 'Porta', 'text', 'inputmode="numeric"', '', $old('smtp_port', '465')) ?>
    <?= select('smtp_security', 'Segurança', array_map(t(...), ['ssl' => 'SSL/TLS (porta 465)', 'tls' => 'STARTTLS (porta 587)']), $old('smtp_security', 'ssl')) ?>
    <?= field('smtp_user', 'Usuário', 'text', '', '', $old('smtp_user')) ?>
    <?= field('smtp_pass', 'Senha do e-mail', 'password', 'autocomplete="off"') ?>
    <?= field('smtp_from', 'E-mail remetente', 'email', '', '', $old('smtp_from')) ?>
  </fieldset>
  <?php if ($askOld): ?><p><label class="check"><input type="checkbox" name="accept_old" value="1" required> <?= h('Entendo que esta versão do MariaDB é mais antiga que a recomendada e quero instalar assim mesmo.') ?></label></p><?php endif ?>
  <button class="btn"><?= h('Instalar') ?></button>
</form>
<?php endif ?>
