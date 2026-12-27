<h1><?= h('Idioma, moeda e aparência') ?></h1>
<h2><?= h('Idioma e moeda') ?></h2>
<form method="post" action="<?= u('idioma.salvar') ?>" class="form inline" id="idioma" data-moedas="<?= e(json_encode(Gf\Currency::BY_LANG, JSON_THROW_ON_ERROR)) ?>"><?= csrf() ?>
<?= select('idioma', 'Idioma da interface', Gf\Lang::NAMES, Gf\Lang::now()) ?><?= select('moeda', 'Moeda', ['' => t('Selecione na lista')] + Gf\Currency::options(), Gf\Currency::mine(), 'required') ?><button class="btn"><?= h('Salvar idioma e moeda') ?></button></form>
<p class="hint"><?= h('Ao trocar para português, a moeda muda para o real. Em inglês, para o dólar americano. Em espanhol, você escolhe na lista. Depois disso, dá para usar qualquer moeda em qualquer idioma.') ?></p>
<p class="hint"><?= h('A moeda vale para as contas, carteiras, cartões, empréstimos e investimentos que você criar. O que já existe continua na moeda em que foi criado, sem conversão.') ?></p>
<p class="hint"><?= h('Os nomes e as descrições que você digitou não são traduzidos.') ?></p>
<h2><?= h('Aparência') ?></h2>
<p><?= h('A escolha vale para você, em qualquer aparelho. As outras pessoas continuam com o tema delas.') ?></p>
<form method="post" action="<?= u('aparencia.salvar') ?>" id="aparencia"><?= csrf() ?>
<fieldset class="modes"><legend><?= h('Fundo|cor') ?></legend>
<?php foreach (Gf\Theme::MODES as $k => $n): ?><label><input type="radio" name="modo" value="<?= e($k) ?>"<?= $k === $now[1] ? ' checked' : '' ?>> <?= e(t($n)) ?></label><?php endforeach ?>
</fieldset>
<fieldset class="themes"><legend><?= h('Cor') ?></legend>
<?php foreach (Gf\Theme::NAMES as $k => $n): ?>
<label data-tema="<?= e($k) ?>"><span class="sample" aria-hidden="true"><span class="sample-side"><i></i><i></i><i></i></span><span class="sample-page"><span><?= h('Salário') ?> <b class="in">+ <?= Gf\Money::plain(420000, 'BRL') ?></b></span><span><?= h('Mercado') ?> <b class="out">− <?= Gf\Money::plain(31840, 'BRL') ?></b></span><span><?= h('Tesouro') ?> <b class="inv">− <?= Gf\Money::plain(50000, 'BRL') ?></b></span><em><?= h('Salvar') ?></em></span></span>
<span class="name"><input type="radio" name="tema" value="<?= e($k) ?>"<?= $k === $now[0] ? ' checked' : '' ?>> <?= e(t($n)) ?></span></label>
<?php endforeach ?>
</fieldset>
<p class="hint"><?= h('Em todos os temas, <span class="in">receitas ficam em azul</span>, <span class="out">despesas em vermelho</span> e <span class="inv">investimentos em turquesa</span>.') ?></p>
<p class="row"><button class="btn"><?= h('Salvar aparência') ?></button></p>
</form>
