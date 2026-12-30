<?php use Gf\Lang; ?>
<?php if ($o && !$o['deleted_at']): ?><p class="crumb"><a href="<?= u('organizacao', ['o' => $id]) ?>"><?= e($o['name']) ?></a></p>
<?php else: ?><p class="crumb"><a href="<?= u('administracao') ?>"><?= h('Administração') ?></a></p><?php endif ?>
<h1><?= $o === null ? h('Auditoria do sistema') : ($o['deleted_at'] ? h('Auditoria de {nome}, excluída', ['nome' => e($o['name'])]) : h('Auditoria')) ?></h1>
<?php if ($v): ?>
<?php if ($v['ok']): ?>
<div class="note ok"><p><?= h('Corrente verificada agora: {n} registros, nenhum alterado, apagado ou fora de ordem.', ['n' => e(Lang::number($v['seq']))]) ?></p>
<?php if ($v['old']): ?><p><?= h('Os {n} primeiros são de antes da corrente, que começou em {data}. O que tiver mudado neles antes dessa data não aparece aqui.', ['n' => e(Lang::number($v['old'])), 'data' => e(when($v['since']))]) ?></p><?php endif ?></div>
<?php else: ?>
<div class="note bad" role="alert"><p><strong><?= h('A auditoria não confere.') ?></strong> <?= e(t($v['reason'])) ?> <?= $v['broken'] ? h('Ponto do problema: registro nº {n}. O que vem depois dele não está garantido.', ['n' => e(Lang::number($v['broken']))]) : '' ?></p>
<p><?= h('Isso também acontece se o banco foi restaurado de uma cópia antiga ou se o config.php mudou. O manual explica o que fazer.') ?></p></div>
<?php endif ?>
<?php if ($seal): ?>
<h2><?= h('Selo de hoje') ?></h2>
<p><?= h('Copie e guarde fora do servidor. Quem tem o banco e o config.php consegue refazer a corrente inteira, mas não consegue fazer um selo já guardado bater com ela.') ?></p>
<div class="note"><p><code id="selo" class="break"><?= e($seal) ?></code></p><button class="btn alt" type="button" data-copy="selo"><?= h('Copiar selo') ?></button></div>
<?php endif ?>
<h2><?= h('Conferir um selo') ?></h2>
<form method="post" action="<?= u('organizacao.conferir') ?>" class="form inline"><?= csrf() ?><?= hidden('o', $id) ?>
<?= field('selo', 'Selo guardado', 'text', 'required maxlength="120" autocomplete="off" autocapitalize="none" spellcheck="false"') ?><button class="btn alt"><?= h('Conferir') ?></button></form>
<h2><?= h('Registros') ?></h2>
<?php endif ?>
<?php if (!$full): ?><p class="hint"><?= h('Valores e descrições de lançamentos aparecem só para quem administra a organização.') ?></p><?php endif ?>
<?php if ($rows): ?>
<div class="scroll"><table class="stack"><thead><tr><th class="num"><?= h('Nº') ?></th><th><?= h('Quando') ?></th><th><?= h('Quem') ?></th><?php if ($o): ?><th><?= h('Espaço') ?></th><?php endif ?><th><?= h('O que fez') ?></th><th><?= h('Detalhe') ?></th><th><?= h('Endereço IP') ?></th></tr></thead><tbody>
<?php foreach ($rows as $r): ?>
<tr><td class="num"><?= e($r['seq']) ?></td><td><?= e(when($r['created_at'])) ?></td><td><?= $r['user_name'] === '' ? h('Sistema') : e($r['user_name']) ?></td>
<?php if ($o): ?><td><?= $r['workspace_id'] === null ? '' : ($r['workspace'] === null ? h('Espaço apagado') : e($r['workspace'])) ?></td><?php endif ?>
<td><?= e(t(ACTION_NAMES[$r['action']] ?? $r['action'])) ?></td><td class="break"><?= $r['hidden'] ? '<span class="hint">' . h('dado financeiro') . '</span>' : ($r['details'] === null ? '<span class="hint">' . h('apagado com o espaço') . '</span>' : e($r['details'])) ?></td><td><?= e($r['ip']) ?></td></tr>
<?php endforeach ?></tbody></table></div>
<?php if ($more): ?><p><a href="<?= u('organizacao.auditoria', ['o' => $id, 'antes' => $more]) ?>"><?= h('Ver mais antigos') ?></a></p><?php endif ?>
<?php else: ?><p><?= h('Nada mais antigo para mostrar.') ?></p><?php endif ?>
