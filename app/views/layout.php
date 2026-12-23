<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<meta name="color-scheme" content="light dark">
<title><?= e($title) ?> · Financeiro</title>
<link rel="icon" type="image/svg+xml" href="assets/icon.svg">
<link rel="stylesheet" href="<?= asset('app.css') ?>">
<script src="<?= asset('app.js') ?>" defer></script>
</head>
<body<?= $tab === null ? '' : ' data-aba="' . e($tab) . '"' ?>>
<a class="skip" href="#conteudo">Ir para o conteúdo</a>
<header class="top"><div class="wrap">
  <a class="brand" href="index.php">Financeiro</a>
  <?php if ($user): ?>
  <nav aria-label="Principal">
    <a href="<?= u('inicio') ?>">Espaços</a>
    <a href="<?= u('seguranca') ?>">Segurança</a>
    <form method="post" action="<?= u('sair') ?>"><?= csrf() ?><button class="link">Sair</button></form>
  </nav>
  <?php endif ?>
</div></header>
<main id="conteudo" class="wrap<?= $user ? '' : ' narrow' ?>">
<?php foreach ($flash as [$type, $msg]): ?>
  <p class="note <?= $type === 'ok' ? 'ok' : 'bad' ?>" role="<?= $type === 'ok' ? 'status' : 'alert' ?>"><?= e($msg) ?></p>
<?php endforeach ?>
<?= $content ?>
</main>
</body>
</html>
