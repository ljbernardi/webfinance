<h1><?= e($title) ?></h1>
<?php if ($error !== null): ?><p class="note bad" role="alert"><?= e($error) ?></p><?php endif ?>
<p><?= e($text) ?></p>
<form method="post" action="<?= u($route) ?>" class="form"><?= csrf() ?><?= once() ?><?php foreach ($fields as $k => $v): ?><?= hidden($k, $v) ?><?php endforeach ?>
<?= field('current', 'Sua senha de acesso', 'password', 'required maxlength="200" autocomplete="current-password" autofocus', 'A mesma que você usa para entrar no sistema.') ?>
<div class="row"><button class="btn"><?= e($button) ?></button> <a href="<?= e($back) ?>"><?= h('Voltar') ?></a></div></form>
