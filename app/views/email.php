<h1><?= h('Confirmar o novo e-mail') ?></h1>
<p><?= h('O e-mail da sua conta vai passar de <strong>{antigo}</strong> para <strong>{novo}</strong>. Use o novo no próximo login. Os outros acessos abertos serão encerrados.', ['antigo' => e($old), 'novo' => e($new)]) ?></p>
<form method="post" action="<?= u('seguranca.email-trocar') ?>" class="form"><?= csrf() ?><?= hidden('t', $token) ?>
<div class="row"><button class="btn"><?= h('Trocar e-mail') ?></button> <a href="<?= u('seguranca') ?>"><?= h('Cancelar') ?></a></div></form>
