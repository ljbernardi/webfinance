<?php $type = $edit['type'] ?? $type; ?>
<?php place($w, 'fixas') ?>
<h1>Contas fixas</h1>
<p>Repetem todo mês. As de conta bancária entram como pendentes até alguém marcar como pagas; as de cartão entram direto na fatura.</p>
<?php if ($list): ?><div class="scroll"><table class="entries first"><thead><tr><th>Descrição</th><th>Vencimento</th><th>Onde</th><th>Categoria</th><th class="num">Valor</th><th><span class="sr">Ações</span></th></tr></thead><tbody>
<?php foreach ($list as $r): ?><tr><td><?= e($r['description']) ?><?= $r['active'] ? '' : ' <span class="tag">encerrada</span>' ?></td><td>dia <?= e($r['day']) ?></td><td><?= e($names[$r['card_id'] ? 'k' . $r['card_id'] : 'c' . $r['account_id']]) ?></td><td><?= e($names['g' . $r['category_id']]) ?></td><td class="num"><?= amount($r) ?></td>
<td class="acts"><?php if ($canEdit): ?><?php if ($r['active']): ?><a href="<?= u('fixas', ['e' => $w['id'], 'editar' => $r['id']]) ?>">Mudar valor ou vencimento</a><?php endif ?>
<form method="post" action="<?= u('fixa.alternar') ?>"><?= csrf() ?><?= hidden('e', $w['id']) ?><?= hidden('id', $r['id']) ?><?= hidden('toggle', 1) ?><button class="link"><?= $r['active'] ? 'Encerrar' : 'Reativar' ?></button></form><?php endif ?></td></tr><?php endforeach ?></tbody></table></div>
<?php else: ?><p>Nenhuma conta fixa cadastrada.</p><?php endif ?>
<?php if ($canEdit && !$accounts && !$cards): ?><p>Cadastre antes uma <a href="<?= u('contas', ['e' => $w['id']]) ?>">conta</a> ou um <a href="<?= u('cartoes', ['e' => $w['id']]) ?>">cartão</a>.</p>
<?php elseif ($canEdit): ?>
<h2><?= $edit ? 'Editar conta fixa' : 'Nova conta fixa' ?></h2>
<?php if (!$edit): ?><nav class="tabs small" aria-label="Tipo"><?php foreach (['despesa', 'receita'] as $k): ?><a href="<?= u('fixas', ['e' => $w['id'], 'tipo' => $k]) ?>"<?= $k === $type ? ' aria-current="page"' : '' ?>><?= TYPE_NAMES[$k] ?></a><?php endforeach ?></nav><?php endif ?>
<form method="post" action="<?= u('fixa.salvar') ?>" class="form"><?= csrf() ?><?= hidden('e', $w['id']) ?><?= hidden('id', $edit['id'] ?? 0) ?><?= hidden('version', $edit['version'] ?? 0) ?><?= hidden('type', $type) ?>
<?= field('description', 'Descrição', 'text', 'required maxlength="120"', '', $edit['description'] ?? '') ?>
<div class="pair"><?= field('amount', 'Valor previsto', 'text', 'required', 'Dá para corrigir em cada mês.', $edit ? Gf\Money::plain($edit['amount_cents']) : '') ?><?= field('day', 'Dia do vencimento', 'number', 'required min="1" max="31"', '', (string) ($edit['day'] ?? '')) ?></div>
<div class="pair"><?= where($accounts, $cards, $edit ? ($edit['card_id'] ? 'k' . $edit['card_id'] : 'c' . $edit['account_id']) : '') ?><?= select('category', 'Categoria', options(array_filter($categories, static fn (array $c): bool => $c['type'] === $type)), (string) ($edit['category_id'] ?? '')) ?></div>
<div class="pair"><?= select('person', 'Responsável', options($people, 'Ninguém em especial'), (string) ($edit['person_id'] ?? '')) ?><?php if (!$edit): ?><?= field('start', 'Começa em', 'month', 'required placeholder="AAAA-MM"', '', substr(Gf\Month::current(), 0, 7)) ?><?php endif ?></div>
<?php if ($edit): ?><?= field('from_date', 'Mudar a partir de', 'date', 'required', 'Vale para os vencimentos desta data em diante. Os anteriores, os já pagos e os que você editou à mão ficam como estão.', Gf\Month::today()) ?><?php endif ?>
<button class="btn">Salvar conta fixa</button></form><?php endif ?>
