<h1><?= e($title) ?></h1>
<form method="post" action="<?= u($route) ?>" class="form"><?= csrf() ?><?= hidden('o', $id) ?>
<?php foreach ($text as $p): ?><p><?= e($p) ?></p><?php endforeach ?>
<?= field('current', 'Sua senha de acesso', 'password', 'required maxlength="200" autocomplete="current-password"', 'A mesma que você usa para entrar no sistema.') ?>
<p id="phrase-text"><?= h('Para confirmar, escreva:') ?> <strong class="break"><?= e($phrase) ?></strong></p>
<?= field('phrase', 'Confirmação', 'text', 'required maxlength="250" autocomplete="off" autocapitalize="none" spellcheck="false" aria-describedby="phrase-text"') ?>
<div class="row"><button class="btn<?= $danger ? ' bad' : '' ?>"><?= e($title) ?></button> <a href="<?= e($back) ?>"><?= h('Cancelar') ?></a></div></form>
