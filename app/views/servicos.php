<p class="crumb"><a href="<?= u('administracao') ?>"><?= h('Administração') ?></a></p>
<h1><?= h('Tipos de serviço dos veículos') ?></h1>
<p><?= h('Os tipos de serviço de manutenção valem para todas as organizações e espaços.') ?> <?= h('Renomear ou arquivar não muda os registros que já existem.') ?></p>
<div class="scroll"><table><tbody><?php foreach ($list as $s): ?><tr><td><?= e($s['name']) ?><?= $s['archived'] ? ' <span class="tag">' . h('arquivado') . '</span>' : '' ?></td>
<td class="acts"><a href="<?= u('administracao.servicos', ['editar' => $s['id']]) ?>"><?= h('Renomear') ?></a> <form method="post" action="<?= u('administracao.servico') ?>"><?= csrf() ?><?= hidden('id', $s['id']) ?><?= hidden('version', $s['version']) ?><?= hidden('toggle', 1) ?><button class="link"><?= h($s['archived'] ? 'Reativar' : 'Arquivar') ?></button></form></td></tr><?php endforeach ?></tbody></table></div>
<h2><?= h($edit ? 'Renomear tipo de serviço' : 'Novo tipo de serviço') ?></h2>
<form method="post" action="<?= u('administracao.servico') ?>" class="form inline"><?= csrf() ?><?= hidden('id', $edit['id'] ?? 0) ?><?= hidden('version', $edit['version'] ?? 0) ?><?= field('name', 'Nome', 'text', 'required maxlength="60"', '', $edit['name'] ?? '') ?><button class="btn"><?= h('Salvar') ?></button></form>
