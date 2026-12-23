<h1>Segurança da conta</h1>
<h2>Trocar senha</h2>
<form method="post" action="<?= u('seguranca.senha') ?>" class="form">
  <?= csrf() ?>
  <?= field('password', 'Nova senha', 'password', 'required minlength="12" maxlength="200" autocomplete="new-password"', 'Pelo menos 12 caracteres.') ?>
  <?= field('password2', 'Repita a nova senha', 'password', 'required autocomplete="new-password"') ?>
  <?= field('current', 'Senha atual', 'password', 'required autocomplete="current-password"') ?>
  <?= field('code', 'Código do aplicativo', 'text', 'required inputmode="numeric" autocomplete="one-time-code" maxlength="7"') ?>
  <button class="btn">Trocar senha</button>
</form>
<h2>Códigos de recuperação</h2>
<p><?= $left === 1 ? 'Resta 1 código sem uso.' : 'Restam ' . e($left) . ' códigos sem uso.' ?> Gerar novos cancela os anteriores.</p>
<details><summary>Gerar novos códigos</summary>
<form method="post" action="<?= u('seguranca.codigos') ?>" class="form">
  <?= csrf() ?>
  <div class="field"><label for="c2">Senha atual</label><input id="c2" name="current" type="password" required autocomplete="current-password"></div>
  <div class="field"><label for="c3">Código do aplicativo</label><input id="c3" name="code" required inputmode="numeric" autocomplete="one-time-code" maxlength="7"></div>
  <button class="btn">Gerar códigos</button>
</form></details>
<h2>Acessos abertos</h2>
<div class="scroll"><table><thead><tr><th>Navegador</th><th>Endereço IP</th><th>Último uso</th></tr></thead><tbody>
<?php foreach ($sessions as $s): ?>
<tr><td class="break"><?= e($s['agent']) ?><?= $s['id_hash'] === $current ? ' <span class="tag">este acesso</span>' : '' ?></td><td><?= e($s['ip']) ?></td><td><?= e(when($s['seen_at'])) ?></td></tr>
<?php endforeach ?>
</tbody></table></div>
<?php if (count($sessions) > 1): ?><form method="post" action="<?= u('seguranca.encerrar') ?>"><?= csrf() ?><p><button class="btn alt">Encerrar os outros acessos</button></p></form><?php endif ?>
<h2>Atividade recente</h2>
<div class="scroll"><table><thead><tr><th>Quando</th><th>O que aconteceu</th><th>Endereço IP</th></tr></thead><tbody>
<?php foreach ($events as $r): ?>
<tr><td><?= e(when($r['created_at'])) ?></td><td><?= e(ACTION_NAMES[$r['action']] ?? $r['action']) ?></td><td><?= e($r['ip']) ?></td></tr>
<?php endforeach ?>
</tbody></table></div>
