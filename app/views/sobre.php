<?php use Gf\{App, Lang}; ?>
<h1><?= h('Sobre') ?></h1>
<p><?= h('Versão {versao}, {data}', ['versao' => App::VERSION, 'data' => Lang::date(App::RELEASED)]) ?></p>
<p><?= credit() ?></p>
<p><?= license() ?></p>
<h2><?= h('Bibliotecas usadas') ?></h2>
<p><?= h('O sistema inclui estes projetos de terceiros, cada um com a própria licença.') ?></p>
<div class="scroll"><table class="stack"><thead><tr><th><?= h('Nome') ?></th><th><?= h('Para que serve') ?></th><th><?= h('Licença') ?></th></tr></thead><tbody>
<?php foreach ($libraries as [$name, $use, $license, $url]): ?>
<tr><td><a href="<?= e($url) ?>" target="_blank" rel="noopener noreferrer"><?= e($name) ?></a></td><td><?= h($use) ?></td><td><?= e($license) ?></td></tr>
<?php endforeach ?></tbody></table></div>
