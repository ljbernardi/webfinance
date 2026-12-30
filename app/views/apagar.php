<h1><?= h('Apagar espaço') ?></h1>
<form method="post" action="<?= u('espaco.apagar-enviar') ?>" class="form"><?= csrf() ?><?= hidden('id', $w['id']) ?>
<p><?= h('Você vai apagar o espaço <strong>{espaco}</strong>, com {n} lançamentos, e tudo o que há nele: contas, cartões, empréstimos, investimentos e backups automáticos. A auditoria da organização continua, sem os detalhes financeiros deste espaço.', ['espaco' => e($w['name']), 'n' => e(Gf\Lang::number($entries))]) ?></p>
<?php if ($people): ?><p><?= h('Estas pessoas perdem o acesso na hora:') ?></p>
<ul><?php foreach ($people as $p): ?><li><?= e($p['name']) ?><?= $p['id'] === $me ? ' ' . h('(você)') : '' ?></li><?php endforeach ?></ul><?php endif ?>
<p class="hint"><?= h('Antes de apagar, o sistema guarda um último backup no servidor, que só sai de lá se o administrador do sistema excluir. Se esse backup falhar, nada é apagado. Para trazer o espaço de volta, abra Espaços > "Restaurar um backup".') ?></p>
<?= field('current', 'Sua senha de acesso', 'password', 'required maxlength="200" autocomplete="current-password"', 'A mesma que você usa para entrar no sistema.') ?>
<p id="phrase-text"><?= h('Para confirmar, escreva:') ?> <strong class="break"><?= e($phrase) ?></strong></p>
<?= field('phrase', 'Confirmação', 'text', 'required maxlength="250" autocomplete="off" autocapitalize="none" spellcheck="false" aria-describedby="phrase-text"') ?>
<div class="row"><button class="btn bad"><?= h('Apagar espaço') ?></button> <a href="<?= u('espaco', ['id' => $w['id']]) ?>"><?= h('Cancelar') ?></a></div></form>
