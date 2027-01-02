<h1><?= h('Restaurar um backup') ?></h1>
<?php if ($chosen === null && !$file): ?>
<p><?= h('Escolha um dos backups guardados no servidor. Aqui aparecem os das organizações que você administra.') ?></p>
<?php if ($list): ?><div class="scroll"><table class="stack"><thead><tr><th><?= h('Espaço') ?></th><th><?= h('Data') ?></th><th class="num"><?= h('Tamanho') ?></th><th><span class="sr"><?= h('Ações') ?></span></th></tr></thead><tbody>
<?php foreach ($list as $b): ?><tr><td><strong><?= e($b['workspace']) ?></strong><?= count(array_unique(array_column($list, 'org_id'))) > 1 ? ' <span class="tag">' . e($b['org']) . '</span>' : '' ?><?= $b['workspace_id'] ? '' : ' <span class="tag">' . h('espaço apagado') . '</span>' ?><?= $b['locked'] ? ' <span class="tag">' . h('com senha') . '</span>' : '' ?></td><td><?= e(when($b['created_at'])) ?></td><td class="num"><?= e(size($b['bytes'])) ?></td><td class="acts"><a href="<?= u('restaurar', ['e' => (int) $b['workspace_id'], 'id' => $b['id']]) ?>" aria-label="<?= h('Restaurar {espaco}, {data}', ['espaco' => e($b['workspace']), 'data' => e(when($b['created_at']))]) ?>"><?= h('Restaurar') ?></a><?php if ($system && !$b['workspace_id']): ?> <a class="danger" href="<?= u('administracao.backup', ['id' => $b['id']]) ?>" aria-label="<?= h('Excluir o backup de {espaco}, {data}', ['espaco' => e($b['workspace']), 'data' => e(when($b['created_at']))]) ?>"><?= h('Excluir') ?></a><?php endif ?></td></tr>
<?php endforeach ?></tbody></table></div>
<?php else: ?><p class="note"><?= h('Nenhum backup guardado no servidor ainda.') ?></p><?php endif ?>
<?php if ($orgs): ?><p><a class="btn alt" href="<?= u('restaurar', ['arquivo' => 1]) ?>"><?= h('Usar um arquivo do computador') ?></a></p><?php endif ?>
<?php else: ?>
<form method="post" action="<?= u('backup.restaurar') ?>" enctype="multipart/form-data" class="form"><?= csrf() ?><?= once() ?>
<?php if ($chosen): ?><?= hidden('e', (int) $chosen['workspace_id']) ?><?= hidden('id', $chosen['id']) ?>
<p><?= h('Backup escolhido: <strong>{espaco}</strong>, {data} ({tamanho}).', ['espaco' => e($chosen['workspace']), 'data' => e(when($chosen['created_at'])), 'tamanho' => e(size($chosen['bytes']))]) ?></p>
<?php if ($chosen['locked']): ?><?= field('secret', 'Senha do backup', 'password', 'required maxlength="200" autocomplete="off"', 'A que valia para os backups automáticos do espaço quando este foi feito.') ?><?php endif ?>
<?php else: ?><?= count($orgs) > 1 ? select('o', 'Organização', array_column($orgs, 'name', 'id')) : hidden('o', $orgs[0]['id']) ?>
<?= field('file', 'Arquivo de backup (.gfbackup)', 'file', 'required accept=".gfbackup"') ?>
<?= field('secret', 'Senha do backup', 'password', 'maxlength="200" autocomplete="off"', 'Só se você escolheu uma ao baixar.') ?><?php endif ?>
<p class="hint"><?= $returns ? h('O backup vira um espaço novo na mesma organização e volta para as pessoas que participavam dele. Nenhum espaço atual muda.') : h('O backup vira um espaço novo, e nenhum espaço atual muda. Quem administra a organização já entra nele. Depois, dê acesso às outras pessoas.') ?></p>
<?= field('current', 'Sua senha de acesso', 'password', 'required maxlength="200" autocomplete="current-password"', 'A mesma que você usa para entrar no sistema.') ?>
<?= field('phrase', 'Confirmação', 'text', 'required maxlength="60" autocomplete="off" autocapitalize="none" spellcheck="false"', 'Escreva "restaurar backup" para confirmar.') ?>
<div class="row"><button class="btn"><?= h('Restaurar') ?></button> <a href="<?= u('restaurar') ?>"><?= h('Escolher outro backup') ?></a></div></form>
<?php endif ?>
