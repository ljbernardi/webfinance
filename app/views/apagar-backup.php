<h1><?= h('Excluir backup') ?></h1>
<form method="post" action="<?= u('administracao.backup-excluir') ?>" class="form"><?= csrf() ?><?= hidden('id', $b['id']) ?>
<p><?= h('Você vai excluir do servidor o último backup do espaço apagado <strong>{espaco}</strong>, feito em {data} ({tamanho}).', ['espaco' => e($b['name']), 'data' => e(when($b['created_at'])), 'tamanho' => e(size($b['bytes']))]) ?></p>
<p class="danger"><?= h('Esta exclusão não tem volta. Sem este arquivo, o sistema não consegue mais trazer o espaço de volta.') ?></p>
<?= field('current', 'Sua senha de acesso', 'password', 'required maxlength="200" autocomplete="current-password"', 'A mesma que você usa para entrar no sistema.') ?>
<p id="phrase-text"><?= h('Para confirmar, escreva:') ?> <strong class="break"><?= e($phrase) ?></strong></p>
<?= field('phrase', 'Confirmação', 'text', 'required maxlength="250" autocomplete="off" autocapitalize="none" spellcheck="false" aria-describedby="phrase-text"') ?>
<div class="row"><button class="btn bad"><?= h('Excluir backup') ?></button> <a href="<?= u('restaurar') ?>"><?= h('Cancelar') ?></a></div></form>
