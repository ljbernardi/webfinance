<?php place($w, 'espaco') ?>
<p class="crumb"><a href="<?= u('espaco', ['id' => $w['id']]) ?>"><?= e($w['name']) ?></a></p>
<h1>Registro de alterações</h1>
<?php if ($rows): ?>
<div class="scroll"><table><thead><tr><th>Quando</th><th>Quem</th><th>O que fez</th><th>Detalhe</th><th>Endereço IP</th></tr></thead><tbody>
<?php foreach ($rows as $r): ?>
<tr><td><?= e(when($r['created_at'])) ?></td><td><?= e($r['user_name']) ?></td><td><?= e(ACTION_NAMES[$r['action']] ?? $r['action']) ?></td><td><?= e($r['details']) ?></td><td><?= e($r['ip']) ?></td></tr>
<?php endforeach ?>
</tbody></table></div>
<?php if ($more): ?><p><a href="<?= u('espaco.registro', ['id' => $w['id'], 'antes' => $more]) ?>">Ver mais antigos</a></p><?php endif ?>
<?php else: ?><p>Nada mais antigo para mostrar.</p><?php endif ?>
