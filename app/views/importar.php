<?php use Gf\Month; ?>
<?php place($w, 'espaco') ?>
<h1><?= h('Importar planilha') ?></h1>
<?php foreach ($done as $d): $bad = array_filter($d['months'], static fn (array $x): bool => !$x['ok']); $n = count($d['months']); ?>
<section class="form"><h2><?= h('Importação de {data}', ['data' => e(when($d['created_at']))]) ?></h2>
<p><?= h('{n} lançamentos. Hoje, o saldo de <strong>{certos} de {total}</strong> meses é igual ao da planilha, com tolerância de 5 centavos por arredondamento.', ['n' => e($d['data']['n']), 'certos' => $n - count($bad), 'total' => $n]) ?><?= $bad ? ' ' . h('Diferenças aparecem quando você altera ou lança algo nesses meses.') : '' ?></p>
<?php if ($bad): ?><div class="scroll"><table><thead><tr><th><?= h('Mês') ?></th><th class="num"><?= h('Planilha') ?></th><th class="num"><?= h('Sistema') ?></th></tr></thead><tbody><?php foreach ($bad as $m => $x): ?><tr><td><?= e(Month::label($m)) ?></td><td class="num"><?= money($x['sheet'] + $x['extra'], 'BRL') ?></td><td class="num"><?= money($x['got'], 'BRL') ?></td></tr><?php endforeach ?></tbody></table></div><?php endif ?>
<?php if ($d['data']['notes']): ?><details><summary><?= h('Problemas da planilha e como foram tratados') ?></summary><ul><?php foreach ($d['data']['notes'] as $t): ?><li><?= e($t) ?></li><?php endforeach ?></ul></details><?php endif ?>
<form method="post" action="<?= u('importar.desfazer') ?>" data-confirm="<?= h('Desfazer a importação? Tudo o que veio da planilha será apagado, inclusive o que você já corrigiu.') ?>"><?= csrf() ?><?= hidden('e', $w['id']) ?><?= hidden('id', $d['id']) ?><button class="link danger"><?= h('Desfazer importação') ?></button></form></section>
<?php endforeach ?>
<p><?= h('A planilha precisa ter uma aba por ano (com o nome 2024, por exemplo) e, em cada aba, os meses lado a lado com Descrição, Crédito, Débito e Saldo. Faturas em blocos "Cartão" e a aba "Empréstimos" também são lidas.') ?></p>
<form method="post" action="<?= u('importar.enviar') ?>" enctype="multipart/form-data" class="form"><?= csrf() ?><?= hidden('e', $w['id']) ?>
<?= field('file', 'Arquivo do Excel (.xlsx)', 'file', 'required accept=".xlsx"', 'Até 10 MB. O arquivo é só lido, não fica guardado no servidor.') ?>
<button class="btn"><?= h('Ver prévia') ?></button></form>
<p class="hint"><?= h('Nada é gravado antes de você conferir e confirmar.') ?></p>
