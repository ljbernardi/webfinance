<?php place($w, $tab) ?>
<h1><?= e($title) ?></h1>
<p><strong><?= e($what) ?></strong></p>
<p class="note bad" role="alert"><?= h('Esta exclusão mexe em faturas que já têm pagamento: {lista}. O que ficar pago a mais abate a fatura seguinte, e o que faltar volta a ficar em aberto. Nada foi excluído ainda.', ['lista' => e($list)]) ?></p>
<form method="post" action="<?= u($route) ?>" class="form"><?= csrf() ?><?php foreach ($fields as $k => $v): ?><?= hidden($k, $v) ?><?php endforeach ?><?= hidden(Gf\AskFirst::FIELD, 1) ?>
<div class="row"><button class="btn"><?= h('Excluir assim mesmo') ?></button> <a href="<?= e($back) ?>"><?= h('Voltar') ?></a></div></form>
