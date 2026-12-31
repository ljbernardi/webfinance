<div class="charts">
<?php foreach ($charts as $g): ?><figure data-grafico><figcaption><?= e($g->title) ?></figcaption>
<?php if (count($g->series) > 1): ?><p class="legend"><?php foreach (array_keys($g->series) as $k => $n): ?><span><svg class="key" viewBox="0 0 1 1" aria-hidden="true"><rect width="1" height="1" class="f-<?= $g->tones()[$k] ?>"/></svg> <?= e($n) ?></span> <?php endforeach ?></p><?php endif ?>
<?= $g->svg() ?><output class="hint"><?= e($g->read($g->last())) ?></output></figure>
<?php endforeach ?></div>
<details class="wide"><summary><?= h('Ver os números') ?></summary>
<div class="scroll"><table class="stack"><thead><tr><th><?= h('Período') ?></th><?php foreach ($charts as $g): foreach ($g->series as $n => $s): ?><th class="num"><?= e(count($g->series) > 1 ? $n : $g->title) ?></th><?php endforeach; endforeach ?></tr></thead><tbody>
<?php foreach (array_reverse($charts[0]->names, true) as $i => $name): ?><tr><td><?= e($name) ?></td><?php foreach ($charts as $g): foreach ($g->series as $s): ?><td class="num"><?= ($s[$i] ?? null) === null ? '' : e(($g->format)($s[$i])) ?></td><?php endforeach; endforeach ?></tr>
<?php endforeach ?></tbody></table></div></details>
