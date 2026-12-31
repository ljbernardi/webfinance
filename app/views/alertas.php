<?php foreach ([2 => 'Manutenção atrasada', 1 => 'Manutenção chegando'] as $level => $n): $rows_ = array_filter($alerts, static fn (array $r): bool => $r['level'] === $level); if ($rows_): ?>
<div class="note<?= $level === 2 ? ' bad' : '' ?>" role="status"><p><strong><?= h($n) ?></strong></p><ul>
<?php foreach ($rows_ as $r): ?><li><?= e($r['vehicle']) ?>: <?= e($r['name']) ?>, <?= e(Gf\Reminders::when($r)) ?><?= isset($w['id'], $m) || isset($v) ? '' : ' (' . e($r['space']) . ')' ?><?php if ($r['role'] !== 'leitor'): ?> <a href="<?= Gf\Reminders::link($r) ?>"><?= h('Registrar manutenção') ?></a><?php endif ?></li><?php endforeach ?>
</ul></div>
<?php endif; endforeach ?>
