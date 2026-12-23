<h1>Aparência</h1>
<p>A escolha vale para você, em qualquer aparelho. As outras pessoas continuam com o tema delas.</p>
<form method="post" action="<?= u('aparencia.salvar') ?>" id="aparencia"><?= csrf() ?>
<fieldset class="modes"><legend>Fundo</legend>
<?php foreach (Gf\Theme::MODES as $k => $n): ?><label><input type="radio" name="modo" value="<?= e($k) ?>"<?= $k === $now[1] ? ' checked' : '' ?>> <?= e($n) ?></label><?php endforeach ?>
</fieldset>
<fieldset class="themes"><legend>Cor</legend>
<?php foreach (Gf\Theme::NAMES as $k => $n): ?>
<label data-tema="<?= e($k) ?>"><span class="sample" aria-hidden="true"><span class="sample-side"><i></i><i></i><i></i></span><span class="sample-page"><span>Salário <b class="in">+ 4.200,00</b></span><span>Mercado <b class="out">− 318,40</b></span><span>Tesouro <b class="inv">− 500,00</b></span><em>Salvar</em></span></span>
<span class="name"><input type="radio" name="tema" value="<?= e($k) ?>"<?= $k === $now[0] ? ' checked' : '' ?>> <?= e($n) ?></span></label>
<?php endforeach ?>
</fieldset>
<p class="hint">Em todos os temas, <span class="in">receitas ficam em azul</span>, <span class="out">despesas em vermelho</span> e <span class="inv">investimentos em turquesa</span>.</p>
<p class="row"><button class="btn">Salvar aparência</button></p>
</form>
