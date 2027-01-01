<h1><?= h('Segurança da conta') ?></h1>
<h2><?= h('Trocar senha') ?></h2>
<form method="post" action="<?= u('seguranca.senha') ?>" class="form">
  <?= csrf() ?>
  <?= field('password', 'Nova senha', 'password', 'required minlength="12" maxlength="200" autocomplete="new-password"', 'Pelo menos 12 caracteres.') ?>
  <?= field('password2', 'Repita a nova senha', 'password', 'required autocomplete="new-password"') ?>
  <?= field('current', 'Senha atual', 'password', 'required autocomplete="current-password"') ?>
  <?= field('code', 'Código do aplicativo', 'text', 'required inputmode="numeric" autocomplete="one-time-code" maxlength="7"') ?>
  <button class="btn"><?= h('Trocar senha') ?></button>
</form>
<h2><?= h('E-mail da conta') ?></h2>
<p><?= h('Hoje é {email}. Ele serve para entrar, recuperar a senha e receber convites.', ['email' => '<strong class="break">' . e($email) . '</strong>']) ?></p>
<?php if ($mail): ?><details><summary><?= h('Trocar e-mail') ?></summary>
<form method="post" action="<?= u('seguranca.email') ?>" class="form">
  <?= csrf() ?>
  <?= field('email', 'Novo e-mail', 'email', 'required maxlength="190" autocomplete="off"', 'Você recebe um link nele, e a troca só vale depois da confirmação.') ?>
  <div class="field"><label for="e2"><?= h('Senha atual') ?></label><input id="e2" name="current" type="password" required autocomplete="current-password"></div>
  <div class="field"><label for="e3"><?= h('Código do aplicativo') ?></label><input id="e3" name="code" required inputmode="numeric" autocomplete="one-time-code" maxlength="7"></div>
  <button class="btn"><?= h('Enviar link') ?></button>
</form></details>
<?php else: ?><p class="hint"><?= h('Para trocar, o envio de e-mail precisa estar configurado no sistema.') ?></p><?php endif ?>
<h2><?= h('Códigos de recuperação') ?></h2>
<p><?= h($left === 1 ? 'Resta 1 código sem uso.' : 'Restam {n} códigos sem uso.', ['n' => $left]) ?> <?= h('Gerar novos cancela os anteriores.') ?></p>
<details><summary><?= h('Gerar novos códigos') ?></summary>
<form method="post" action="<?= u('seguranca.codigos') ?>" class="form">
  <?= csrf() ?>
  <div class="field"><label for="c2"><?= h('Senha atual') ?></label><input id="c2" name="current" type="password" required autocomplete="current-password"></div>
  <div class="field"><label for="c3"><?= h('Código do aplicativo') ?></label><input id="c3" name="code" required inputmode="numeric" autocomplete="one-time-code" maxlength="7"></div>
  <button class="btn"><?= h('Gerar códigos') ?></button>
</form></details>
<h2><?= h('Acessos abertos') ?></h2>
<div class="scroll"><table class="stack"><thead><tr><th><?= h('Navegador') ?></th><th><?= h('Endereço IP') ?></th><th><?= h('Último uso') ?></th></tr></thead><tbody>
<?php foreach ($sessions as $s): ?>
<tr><td class="break"><?= e($s['agent']) ?><?= $s['id_hash'] === $current ? ' <span class="tag">' . h('este acesso') . '</span>' : '' ?></td><td><?= e($s['ip']) ?></td><td><?= e(when($s['seen_at'])) ?></td></tr>
<?php endforeach ?>
</tbody></table></div>
<?php if (count($sessions) > 1): ?><form method="post" action="<?= u('seguranca.encerrar') ?>"><?= csrf() ?><p><button class="btn alt"><?= h('Encerrar os outros acessos') ?></button></p></form><?php endif ?>
<h2><?= h('Atividade recente') ?></h2>
<div class="scroll"><table class="stack"><thead><tr><th><?= h('Quando') ?></th><th><?= h('O que aconteceu') ?></th><th><?= h('Endereço IP') ?></th></tr></thead><tbody>
<?php foreach ($events as $r): ?>
<tr><td><?= e(when($r['created_at'])) ?></td><td><?= e(t(ACTION_NAMES[$r['action']] ?? $r['action'])) ?></td><td><?= e($r['ip']) ?></td></tr>
<?php endforeach ?>
</tbody></table></div>
