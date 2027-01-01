<!DOCTYPE html>
<?php
use Gf\{App, Lang, Request, Session};

[$theme, $mode] = Gf\Theme::current($user);
$place = $user ? Gf\View::$place : null;
$route = Request::query('r') ?: 'inicio';
// A organização em que a pessoa está. O nome só aparece para quem participa de mais de uma.
$orgs = $user ? Gf\Orgs::mine() : [];
$many = count($orgs) > 1;
$orgId = $place ? $place[0]['org_id'] : ($many ? Request::int('o') : $orgs[0]['id'] ?? 0);
$here = array_find($orgs, static fn (array $o): bool => $o['id'] === $orgId);
$menu = [...($many ? [['Organizações', 'inicio', [], $route === 'inicio' && !$here]] : []), ...($here || !$many ? [['Espaços', 'inicio', $many ? ['o' => $orgId] : [], $route === 'inicio']] : []),
    ...($here && $here['admin'] && !$here['suspended_at'] ? [['Organização', 'organizacao', ['o' => $orgId], str_starts_with($route, 'organizacao')]] : []),
    ['Idioma, moeda e aparência', 'aparencia', [], $route === 'aparencia'], ['Segurança', 'seguranca', [], $route === 'seguranca'],
    ...($user['admin'] ?? 0 ? [['Administração', 'administracao', [], $route === 'administracao']] : []), ['Manual', 'manual', [], $route === 'manual'], ['Sobre', 'sobre', [], $route === 'sobre']];
// Textos usados pelo app.js.
$texts = array_map(t(...), ['ended' => 'Sessão encerrada', 'ending' => 'Sessão acabando', 'over' => 'Sua sessão terminou. O que está nesta tela não será salvo. Copie o que precisar antes de entrar de novo.',
    'endsAt' => 'Sua sessão termina às {hora}. Renove para continuar sem entrar de novo.', 'endsLast' => 'Sua sessão termina às {hora} e não pode mais ser renovada. Salve o que estiver fazendo e entre de novo.', 'failed' => 'Não foi possível renovar agora. Confira a internet e tente de novo.',
    'copied' => 'Copiado', 'selected' => 'Selecionado. Agora copie.', 'plus' => 'Somar outro valor']);
?>
<html lang="<?= e(Lang::TAGS[Lang::now()]) ?>" data-tema="<?= e($theme) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex, nofollow">
<meta name="theme-color" content="#22386f">
<meta name="apple-mobile-web-app-title" content="<?= h('Financeiro') ?>">
<title><?= e($title) ?> · <?= h('Financeiro') ?></title>
<link rel="icon" type="image/svg+xml" href="assets/icon.svg">
<link rel="apple-touch-icon" href="assets/icone-180.png">
<?php if ($tab !== null): ?><link rel="manifest" href="<?= u('manifesto', ['idioma' => Lang::now()]) ?>"><?php endif ?>

<link rel="stylesheet" href="<?= asset('app.css') ?>">
<link rel="stylesheet" href="<?= asset('temas.css') ?>">
<link rel="stylesheet" href="<?= asset('escuro.css') ?>" id="escuro" media="<?= ['auto' => '(prefers-color-scheme: dark)', 'claro' => 'not all', 'escuro' => 'all'][$mode] ?>">
<script src="<?= asset('app.js') ?>" defer></script>
</head>
<body<?= $user ? ($place ? ' class="placed"' : '') : ' class="door"' ?> data-textos="<?= e(json_encode($texts, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)) ?>"<?= $tab === null ? '' : ' data-aba="' . e($tab) . '"' ?><?php if ($tab): ?> data-resta="<?= e(Session::secondsLeft()) ?>" data-aviso="<?= e(Session::WARNING) ?>"<?= Session::stays() ? ' data-fica' : '' ?><?= Session::renewable() ? '' : ' data-ultima' ?><?php endif ?>>
<a class="skip" href="#conteudo"><?= h('Ir para o conteúdo') ?></a>
<?php if ($user): ?>
<header class="side">
  <a class="brand" href="index.php"><?= h('Financeiro') ?></a>
  <?php if ($place): ?><p class="space"><?php if ($many): ?><small><?= e($place[0]['org_name']) ?></small> <?php endif ?><?= e($place[0]['name']) ?></p><?php endif ?>
  <input type="checkbox" id="menu" class="sr"><label for="menu" class="menu"><?= h('Menu') ?></label>
  <div class="navs">
  <?php if ($place): ?>
  <nav aria-label="<?= e($place[0]['name']) ?>">
  <?php foreach (SECTIONS as $group): ?><ul><?php foreach ($group as $r => $n): ?><li><a href="<?= u($r, [$r === 'espaco' ? 'id' : 'e' => $place[0]['id']]) ?>"<?= $r === $place[1] ? ' aria-current="page"' : '' ?>><?= h($n) ?></a></li><?php endforeach ?></ul><?php endforeach ?>
  </nav>
  <?php endif ?>
  <nav class="me" aria-label="<?= h('Sua conta') ?>"><p><?= e($user['name']) ?></p><ul>
    <?php foreach ($menu as [$n, $r, $q, $on]): ?><li><a href="<?= u($r, $q) ?>"<?= $on ? ' aria-current="page"' : '' ?>><?= h($n) ?></a></li><?php endforeach ?>
    <li><form method="post" action="<?= u('sair') ?>"><?= csrf() ?><button><?= h('Sair') ?></button></form></li></ul>
  </nav>
  </div>
</header>
<?php else: ?>
<header class="side"><a class="brand" href="index.php"><?= h('Financeiro') ?></a></header>
<?php endif ?>
<div class="page">
<main id="conteudo">
<?php foreach ($flash as [$type, $msg]): ?>
  <p class="note <?= $type === 'ok' ? 'ok' : 'bad' ?>" role="<?= $type === 'ok' ? 'status' : 'alert' ?>"><?= e($msg) ?></p>
<?php endforeach ?>
<?php if ($user && Gf\Manual::topic($route) !== null): ?><p class="help"><a href="<?= u('ajuda', ['de' => $route]) ?>" target="_blank" rel="noopener" title="<?= h('Abre o manual em outra aba') ?>"><?= h('Ajuda') ?></a></p><?php endif ?>

<?= $content ?>
</main>
<footer class="foot">
<?php if ($user): ?><p><?= h('Versão {versao}, {data}', ['versao' => App::VERSION, 'data' => Lang::date(App::RELEASED)]) ?></p><?php endif ?>
<p><?= credit() ?></p>
<p><?= license() ?></p>
<?php if (!$user && !$tab): $here = Request::method() === 'GET' ? ['r' => $route] + array_filter(['t' => Request::query('t')]) : ['r' => 'inicio']; ?>
<nav aria-label="<?= h('Idioma') ?>"><?php foreach (Lang::NAMES as $k => $n): ?><a href="<?= e('index.php?' . http_build_query($here + ['idioma' => $k])) ?>" lang="<?= e(Lang::TAGS[$k]) ?>"<?= $k === Lang::now() ? ' aria-current="true"' : '' ?>><?= e($n) ?></a><?php endforeach ?></nav>
<?php endif ?>
</footer>
<?php if ($tab): ?>
<div id="fim-sessao" class="session-end" role="alert" hidden>
  <p></p>
  <button type="button" class="btn"><?= h('Renovar por 2 horas') ?></button>
  <a class="btn" href="<?= u('entrar') ?>" hidden><?= h('Entrar de novo') ?></a>
</div>
<?php endif ?>
<?php if ($place): ?>
<nav class="quickbar" aria-label="<?= h('Atalhos') ?>">
<a href="<?= u('mes', ['e' => $place[0]['id']]) ?>"<?= $route === 'mes' ? ' aria-current="page"' : '' ?>><?= h('Mês') ?></a>
<?php if ($place[0]['role'] !== 'leitor'): ?><a href="<?= u('lancamento.novo', ['e' => $place[0]['id']]) ?>"<?= $route === 'lancamento.novo' ? ' aria-current="page"' : '' ?>><?= h('Lançar') ?></a><?php endif ?>
<a href="<?= u('cartoes', ['e' => $place[0]['id']]) ?>"<?= $place[1] === 'cartoes' ? ' aria-current="page"' : '' ?>><?= h('Cartões') ?></a>
<a href="<?= u('relatorios', ['e' => $place[0]['id']]) ?>"<?= $place[1] === 'relatorios' ? ' aria-current="page"' : '' ?>><?= h('Relatórios') ?></a>
</nav>
<?php endif ?>
</div>
</body>
</html>
