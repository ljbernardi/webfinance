<h1><?= e($title) ?></h1>
<div class="manual">
<nav class="contents" id="sumario" aria-labelledby="sumario-titulo" tabindex="-1">
<h2 id="sumario-titulo"><?= h('Sumário') ?></h2>
<ul><?php foreach ($sections as $s): ?><li><a href="#<?= e($s['id']) ?>"><?= e($s['title']) ?></a>
<?php if ($s['topics']): ?><ul><?php foreach ($s['topics'] as $t): ?><li><a href="#<?= e($t['id']) ?>"><?= e($t['title']) ?></a></li><?php endforeach ?></ul><?php endif ?></li><?php endforeach ?></ul>
</nav>
<div class="text">
<?php foreach ($sections as $s): ?>
<section aria-labelledby="<?= e($s['id']) ?>">
<h2 id="<?= e($s['id']) ?>"><?= e($s['title']) ?></h2>
<?= $s['html'] /* já escapado em Manual::parse */ ?>
<p class="up"><a href="#sumario"><?= h('Voltar ao sumário') ?></a></p>
</section>
<?php endforeach ?>
</div>
</div>
