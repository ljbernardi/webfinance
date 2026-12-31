<p class="crumb"><a href="<?= u('organizacao.auditoria', ['o' => $id]) ?>"><?= $o === null ? h('Auditoria do sistema') : h('Auditoria de {nome}', ['nome' => e($o['name'])]) ?></a></p>
<h1><?= h('Carimbos de tempo') ?></h1>
<p><?= h('Cada carimbo é a assinatura da DigiCert sobre o selo da auditoria naquele momento. O sistema confere agora a assinatura e se o selo ainda é o mesmo. Baixe o arquivo e guarde fora do servidor junto com o selo: quem controla o servidor pode apagar os carimbos daqui, mas não os que você guardou.') ?></p>
<?php if ($rows): ?>
<div class="scroll"><table class="stack"><thead><tr><th><?= h('Data assinada') ?></th><th class="num"><?= h('Até o registro') ?></th><th><?= h('Situação') ?></th><th><?= h('Selo') ?></th><th><span class="sr"><?= h('Ações') ?></span></th></tr></thead><tbody>
<?php foreach ($rows as $r): ?>
<tr><td><?= e(when($r['at'])) ?></td><td class="num"><?= e(Gf\Lang::number($r['seq'])) ?></td>
<td><?= $r['state'] === 'ok' ? h('Confere') : ($r['state'] === 'vencido' ? h('Assinatura certa, mas o certificado venceu') : '<span class="danger">' . h('Não confere') . '</span>') ?></td>
<td class="break"><?= e($r['seal'] ?? '') ?></td><td class="acts"><a href="<?= u('organizacao.carimbo', ['o' => $id, 'n' => $r['seq']]) ?>"><?= h('Baixar') ?></a></td></tr>
<?php endforeach ?></tbody></table></div>
<?php if ($more): ?><p><a href="<?= u('organizacao.carimbos', ['o' => $id, 'antes' => $more]) ?>"><?= h('Ver mais antigos') ?></a></p><?php endif ?>
<?php else: ?><p><?= $stamping ? h('Ainda não há carimbo. O primeiro é feito logo depois de um acesso ou pelo agendamento.') : h('O carimbo está desligado em Administração.') ?></p><?php endif ?>
