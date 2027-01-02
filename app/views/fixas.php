<?php $type = $edit['type'] ?? $type; $at = static fn (array $r): string => $currencies[$r['card_id'] ? 'k' . $r['card_id'] : 'c' . $r['account_id']]; ?>
<?php place($w, 'fixas') ?>
<h1><?= h('Contas fixas') ?></h1>
<p><?= h('Repetem todo mês. As de conta bancária entram como pendentes até alguém marcar como pagas; as de cartão entram direto na fatura.') ?></p>
<?php if ($list): ?><div class="scroll"><table class="entries first"><thead><tr><th><?= h('Descrição') ?></th><th><?= h('Vencimento') ?></th><th><?= h('Onde') ?></th><th><?= h('Categoria') ?></th><th class="num"><?= h('Valor') ?></th><th><span class="sr"><?= h('Ações') ?></span></th></tr></thead><tbody>
<?php foreach ($list as $r): ?><tr><td><?= e($r['description']) ?><?= $r['active'] ? '' : ' <span class="tag">' . h('encerrada') . '</span>' ?></td><td><?= h('dia {n}', ['n' => e($r['day'])]) ?></td><td><?= e($names[$r['card_id'] ? 'k' . $r['card_id'] : 'c' . $r['account_id']]) ?></td><td><?= e($names['g' . $r['category_id']]) ?></td><td class="num"><?= amount($r + ['currency' => $at($r)]) ?></td>
<td class="acts"><?php if ($canEdit): ?><?php if ($r['active']): ?><a href="<?= u('fixas', ['e' => $w['id'], 'editar' => $r['id']]) ?>"><?= h('Mudar valor ou vencimento') ?></a><?php endif ?>
<form method="post" action="<?= u('fixa.alternar') ?>"><?= csrf() ?><?= hidden('e', $w['id']) ?><?= hidden('id', $r['id']) ?><?= hidden('toggle', 1) ?><?= hidden('ativa', $r['active'] ? 0 : 1) ?><button class="link"><?= h($r['active'] ? 'Encerrar' : 'Reativar') ?></button></form><?php endif ?></td></tr><?php endforeach ?></tbody></table></div>
<?php else: ?><p><?= h('Nenhuma conta fixa cadastrada.') ?></p><?php endif ?>
<?php if ($canEdit && !$accounts && !$cards): ?><p><?= h('Cadastre antes uma <a href="{conta}">conta</a> ou um <a href="{cartao}">cartão</a>.', ['conta' => u('contas', ['e' => $w['id']]), 'cartao' => u('cartoes', ['e' => $w['id']])]) ?></p>
<?php elseif ($canEdit): ?>
<h2><?= h($edit ? 'Editar conta fixa' : 'Nova conta fixa') ?></h2>
<?php if (!$edit): ?><nav class="tabs small" aria-label="<?= h('Tipo') ?>"><?php foreach (['despesa', 'receita'] as $k): ?><a href="<?= u('fixas', ['e' => $w['id'], 'tipo' => $k]) ?>"<?= $k === $type ? ' aria-current="page"' : '' ?>><?= h(TYPE_NAMES[$k]) ?></a><?php endforeach ?></nav><?php endif ?>
<form method="post" action="<?= u('fixa.salvar') ?>" class="form"><?= csrf() ?><?= $edit ? '' : once() ?><?= hidden('e', $w['id']) ?><?= hidden('id', $edit['id'] ?? 0) ?><?= hidden('version', $edit['version'] ?? 0) ?><?= hidden('type', $type) ?>
<?= field('description', 'Descrição', 'text', 'required maxlength="120"', '', $edit['description'] ?? '') ?>
<div class="pair"><?= field('amount', 'Valor previsto', 'text', 'required', 'Dá para corrigir em cada mês.', $edit ? Gf\Money::plain($edit['amount_cents'], $at($edit)) : '') ?><?= field('day', 'Dia do vencimento', 'number', 'required min="1" max="31"', '', (string) ($edit['day'] ?? '')) ?></div>
<div class="pair"><?= where($accounts, $cards, $edit ? ($edit['card_id'] ? 'k' . $edit['card_id'] : 'c' . $edit['account_id']) : '') ?><?= select('category', 'Categoria', options(array_filter($categories, static fn (array $c): bool => $c['type'] === $type)), (string) ($edit['category_id'] ?? '')) ?></div>
<div class="pair"><?= select('person', 'Responsável', options($people, 'Ninguém em especial'), (string) ($edit['person_id'] ?? '')) ?><?php if (!$edit): ?><?= field('start', 'Começa em', 'month', 'required placeholder="' . t('AAAA-MM') . '"', '', substr(Gf\Month::current(), 0, 7)) ?><?php endif ?></div>
<?php if ($edit): ?><?= field('from_date', 'Mudar a partir de', 'date', 'required', 'Vale para os vencimentos desta data em diante. Os anteriores, os já pagos e os que você editou à mão ficam como estão.', Gf\Month::today()) ?><?php endif ?>
<button class="btn"><?= h('Salvar conta fixa') ?></button></form><?php endif ?>
