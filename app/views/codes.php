<h1><?= h('Guarde seus códigos de recuperação') ?></h1>
<p><?= h('Cada código permite entrar uma vez se você perder o celular. Eles não aparecem de novo depois que você sair desta página.') ?></p>
<ul class="codes" id="codigos"><?php foreach ($codes as $c): ?><li><code><?= e($c) ?></code></li><?php endforeach ?></ul>
<p class="row"><button class="btn alt" type="button" data-copy="codigos"><?= h('Copiar códigos') ?></button> <a class="btn" href="<?= e($to) ?>"><?= h('Já guardei') ?></a></p>
