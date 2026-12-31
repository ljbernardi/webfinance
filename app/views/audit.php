<?php place($w, 'espaco') ?>
<p class="crumb"><a href="<?= u('espaco', ['id' => $w['id']]) ?>"><?= e($w['name']) ?></a></p>
<h1><?= h('Registro de alterações') ?></h1>
<?php if ($rows): ?>
<?= pdfButton() ?>
<div class="scroll"><table class="stack"><thead><tr><th><?= h('Quando') ?></th><th><?= h('Quem') ?></th><th><?= h('O que fez') ?></th><th><?= h('Detalhe') ?></th><th><?= h('Endereço IP') ?></th></tr></thead><tbody>
<?php foreach ($rows as $r): ?>
<tr><td><?= e(when($r['created_at'])) ?></td><td><?= e($r['user_name']) ?></td><td><?= e(t(ACTION_NAMES[$r['action']] ?? $r['action'])) ?></td><td><?= $r['details'] === null ? '' : e($r['details']) ?></td><td><?= e($r['ip']) ?></td></tr>
<?php endforeach ?>
</tbody></table></div>
<?php if ($more): ?><p><a href="<?= u('espaco.registro', ['id' => $w['id'], 'antes' => $more]) ?>"><?= h('Ver mais antigos') ?></a></p><?php endif ?>
<?php else: ?><p><?= h('Nada mais antigo para mostrar.') ?></p><?php endif ?>
