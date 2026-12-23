<!DOCTYPE html>
<?php [$theme, $mode] = Gf\Theme::current($user); $place = $user ? Gf\View::$place : null; $route = Gf\Request::query('r') ?: 'inicio'; ?>
<html lang="pt-BR" data-tema="<?= e($theme) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?= e($title) ?> · Financeiro</title>
<link rel="icon" type="image/svg+xml" href="assets/icon.svg">
<link rel="stylesheet" href="<?= asset('app.css') ?>">
<link rel="stylesheet" href="<?= asset('temas.css') ?>">
<link rel="stylesheet" href="<?= asset('escuro.css') ?>" id="escuro" media="<?= ['auto' => '(prefers-color-scheme: dark)', 'claro' => 'not all', 'escuro' => 'all'][$mode] ?>">
<script src="<?= asset('app.js') ?>" defer></script>
</head>
<body<?= $user ? '' : ' class="door"' ?><?= $tab === null ? '' : ' data-aba="' . e($tab) . '"' ?><?php if ($tab): ?> data-resta="<?= e(Gf\Session::secondsLeft()) ?>" data-aviso="<?= e(Gf\Session::WARNING) ?>"<?php endif ?>>
<a class="skip" href="#conteudo">Ir para o conteúdo</a>
<?php if ($user): ?>
<header class="side">
  <a class="brand" href="index.php">Financeiro</a>
  <?php if ($place): ?><p class="space"><?= e($place[0]['name']) ?></p><?php endif ?>
  <input type="checkbox" id="menu" class="sr"><label for="menu" class="menu">Menu</label>
  <div class="navs">
  <?php if ($place): ?>
  <nav aria-label="<?= e($place[0]['name']) ?>">
  <?php foreach (SECTIONS as $group): ?><ul><?php foreach ($group as $r => $n): ?><li><a href="<?= u($r, [$r === 'espaco' ? 'id' : 'e' => $place[0]['id']]) ?>"<?= $r === $place[1] ? ' aria-current="page"' : '' ?>><?= e($n) ?></a></li><?php endforeach ?></ul><?php endforeach ?>
  </nav>
  <?php endif ?>
  <nav class="me" aria-label="Sua conta"><p><?= e($user['name']) ?></p><ul>
    <?php foreach (['inicio' => 'Espaços', 'aparencia' => 'Aparência', 'seguranca' => 'Segurança'] as $r => $n): ?><li><a href="<?= u($r) ?>"<?= $r === $route ? ' aria-current="page"' : '' ?>><?= $n ?></a></li><?php endforeach ?>
    <li><form method="post" action="<?= u('sair') ?>"><?= csrf() ?><button>Sair</button></form></li></ul>
  </nav>
  </div>
</header>
<?php else: ?>
<header class="side"><a class="brand" href="index.php">Financeiro</a></header>
<?php endif ?>
<div class="page">
<main id="conteudo">
<?php foreach ($flash as [$type, $msg]): ?>
  <p class="note <?= $type === 'ok' ? 'ok' : 'bad' ?>" role="<?= $type === 'ok' ? 'status' : 'alert' ?>"><?= e($msg) ?></p>
<?php endforeach ?>
<?= $content ?>
</main>
<?php if ($tab): ?>
<div id="fim-sessao" class="session-end" role="alert" hidden>
  <p></p>
  <button type="button" class="btn">Renovar por 2 horas</button>
  <a class="btn" href="<?= u('entrar') ?>" hidden>Entrar de novo</a>
</div>
<?php endif ?>
</div>
</body>
</html>
