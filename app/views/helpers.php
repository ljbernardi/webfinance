<?php
declare(strict_types=1);

use Gf\{App, Lang, Session};

/** O endereço muda junto com o conteúdo, então o navegador nunca usa uma cópia antiga. */
function asset(string $file): string
{
    return "assets/$file?v=" . hash_file('crc32b', dirname(__DIR__, 2) . "/assets/$file");
}

function e(mixed $v): string
{
    return htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Texto traduzido para pôr direto no HTML. O texto pode ter marcação, porque vem do código. Os valores entram
 * como estão, então passe por e(), u() ou money() tudo o que veio de fora.
 */
function h(string $text, array $args = []): string
{
    return t($text, $args);
}

/** Autoria, igual no rodapé e na tela Sobre. */
function credit(): string
{
    return h('Desenvolvido por {autor}', ['autor' => '<a href="' . e(App::AUTHOR_URL) . '" target="_blank" rel="noopener noreferrer" lang="pt-BR">' . e(App::AUTHOR) . '</a>']);
}

function license(): string
{
    return h('Licença {licenca}', ['licenca' => '<a href="' . e(App::LICENSE_URL) . '" target="_blank" rel="noopener noreferrer">' . e(App::LICENSE) . '</a>']);
}

function u(string $r, array $q = []): string
{
    return e(App::url($r, $q));
}

function csrf(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(Session::csrf()) . '">';
}

/** Nos formulários que criam algo: o mesmo envio não grava duas vezes. */
function once(): string
{
    return hidden(Gf\Once::FIELD, Gf\Once::token());
}

function hidden(string $name, mixed $v): string
{
    return '<input type="hidden" name="' . e($name) . '" value="' . e($v) . '">';
}

function when(string $utc): string
{
    $d = new DateTimeImmutable($utc, new DateTimeZone('UTC'))->setTimezone(new DateTimeZone('America/Sao_Paulo'));
    return Lang::date($d->format('Y-m-d')) . $d->format(' H:i');
}

/** Tamanho de arquivo. */
function size(int $bytes): string
{
    return $bytes < 1_000_000 ? Lang::number(max(1, (int) round($bytes / 1000))) . ' KB' : Lang::number($bytes / 1_000_000, 1) . ' MB';
}

/** Campo de formulário com rótulo e dica, que são traduzidos aqui. Senhas nunca voltam preenchidas. */
function field(string $name, string $label, string $type = 'text', string $attrs = 'required', string $hint = '', string $value = ''): string
{
    $id = 'f-' . e($name);
    $val = $type === 'password' ? '' : ' value="' . e($value) . '"';
    return "<div class=\"field\"><label for=\"$id\">" . e(t($label)) . "</label><input id=\"$id\" name=\"" . e($name) . "\" type=\"$type\"$val $attrs"
        . ($hint !== '' ? " aria-describedby=\"$id-h\"" : '') . '>' . ($hint !== '' ? "<p class=\"hint\" id=\"$id-h\">" . e(t($hint)) . '</p>' : '') . '</div>';
}

/** Lista de escolha. O rótulo é traduzido aqui; as opções chegam prontas, porque podem ser nomes digitados. */
function select(string $name, string $label, array $options, string $current = '', string $attrs = ''): string
{
    $o = '';
    foreach ($options as $k => $v) {
        $o .= '<option value="' . e($k) . '"' . ((string) $k === $current ? ' selected' : '') . '>' . e($v) . '</option>';
    }
    return '<div class="field"><label for="s-' . e($name) . '">' . e(t($label)) . '</label><select id="s-' . e($name) . '" name="' . e($name) . "\" $attrs>$o</select></div>";
}

function money(int $cents, string $currency): string
{
    return e(Gf\Money::format($cents, $currency));
}

/** Um valor por moeda, cada um em sua linha. @param array<string,int> $sums moeda => valor */
function moneys(array $sums): string
{
    return implode('<br>', array_map(money(...), $sums, array_keys($sums)));
}

/** Nome da conta ou do cartão, com a moeda quando a lista tem mais de uma. */
function named(array $i, array $all): string
{
    return $i['name'] . (count(array_unique(array_column($all, 'currency'))) > 1 ? " ({$i['currency']})" : '');
}

/** Contas e carteiras para um campo de escolha. @return array<int|string,string> */
function accountOptions(array $list, string $empty = 'Escolha'): array
{
    $out = ['' => t($empty)];
    foreach ($list as $a) {
        $out[$a['id']] = named($a, $list);
    }
    return $out;
}

/** Diz em que moeda um cadastro novo fica, ou pede para escolher uma. */
function currencyNote(string $text = 'Moeda: <strong>{moeda}</strong>. Ela não muda depois. Para usar outra, <a href="{link}">troque a sua moeda</a> antes de salvar.'): string
{
    $mine = Gf\Currency::mine();
    return $mine === '' ? '<p class="note bad">' . h('Você ainda não escolheu a sua moeda. <a href="{link}">Escolher agora</a>', ['link' => u('aparencia')]) . '</p>'
        : '<p class="hint">' . h($text, ['moeda' => e(Gf\Currency::label($mine)), 'link' => u('aparencia')]) . '</p>';
}

/** Total vendido no mês diante do limite de isenção. @param array{cents:int,missing:int} $x */
function saleStatus(array $x): string
{
    $over = $x['cents'] - Gf\CoinCost::EXEMPT;
    return ($over > 0 ? '<span class="neg">' . h('Passou do limite em {valor}', ['valor' => money($over, 'BRL')]) . '</span>' : h('Dentro do limite, faltam {valor}', ['valor' => money(-$over, 'BRL')]))
        . ($x['missing'] ? ' <span class="tag">' . h('sem valor: {n}', ['n' => $x['missing']]) . '</span>' : '');
}

/** De quando é a cotação, de onde vem e o que falta. @param array<string,mixed> $q de Quotes::of() */
function quoteNote(array $q, array $coins): string
{
    if (!$q['prices']) {
        return '<p class="note">' . h('Ainda não há cotação. O sistema tenta de novo a cada 10 minutos.') . '</p>';
    }
    $lack = array_diff($coins, array_keys($q['prices']));
    return ($q['old'] ? '<p class="note bad">' . h('Não foi possível atualizar a cotação. Os valores abaixo são da última que chegou.') . '</p>' : '')
        . '<p class="hint">' . h('Cotação de {data}, atualizada a cada hora. Fontes: Kraken e Coinbase. Só mostra o valor atual, sem mudar custos nem lançamentos.', ['data' => e(when($q['at']))])
        . ($q['currency'] !== $q['wanted'] ? ' ' . h('Não há câmbio para {moeda}, então os valores estão em dólar.', ['moeda' => e(Gf\Currency::label($q['wanted']))]) : '')
        . ($lack ? ' ' . h('Sem cotação: {lista}.', ['lista' => e(implode(', ', $lack))]) : '') . '</p>';
}

/** Dia e mês, com o ano só quando não é o da página. */
function dayIn(string $date, string $year): string
{
    return str_starts_with($date, $year) ? '<span title="' . day($date) . '">' . Lang::dayMonth($date) . '</span>' : day($date);
}

function day(string $date): string
{
    return Lang::date($date);
}

function amount(array $en): string
{
    [$cls, $sign] = match ($en['type']) {
        'receita' => ['in', '+ '],
        'despesa' => ['out', '− '],
        'resgate' => ['inv', '+ '],
        'aplicacao' => ['inv', '− '],
        'emp_entra', 'ajuste_entra' => ['', '+ '],
        'transferencia' => ['', ''],
        default => ['', '− '],
    };
    return '<span class="' . $cls . '">' . $sign . money($en['amount_cents'], $en['currency']) . (($en['to_amount_cents'] ?? null) !== null ? ' → ' . money($en['to_amount_cents'], $en['to_currency']) : '') . '</span>';
}

/** Lista que junta contas, carteiras e cartões, com prefixo c ou k. */
function where(array $accounts, array $cards, string $current, string $empty = 'Escolha', string $attrs = 'required'): string
{
    $o = '<option value="">' . e(t($empty)) . '</option>';
    $wallet = static fn (array $a): bool => in_array($a['kind'], Gf\Ledger::WALLETS, true);
    foreach (['Contas' => ['c', array_filter($accounts, static fn (array $a): bool => !$wallet($a) && !Gf\Voucher::is($a))], 'Carteiras' => ['c', array_filter($accounts, $wallet)], 'Vale-alimentação' => ['c', array_filter($accounts, Gf\Voucher::is(...))], 'Cartões' => ['k', $cards]] as $label => [$p, $list]) {
        if ($list) {
            $o .= "<optgroup label=\"" . e(t($label)) . '">';
            foreach ($list as $i) {
                $o .= "<option value=\"$p{$i['id']}\"" . ($current === $p . $i['id'] ? ' selected' : '') . '>' . e(named($i, [...$accounts, ...$cards])) . '</option>';
            }
            $o .= '</optgroup>';
        }
    }
    return "<div class=\"field\"><label for=\"s-where\">" . e(t('Conta, carteira ou cartão')) . "</label><select id=\"s-where\" name=\"where\" $attrs>$o</select></div>";
}

/** @return array<int|string,string> */
function options(array $list, string $empty = 'Escolha'): array
{
    return ['' => t($empty)] + array_column($list, 'name', 'id');
}

/** Litros, com a terceira casa só quando ela existe. */
function liters(int $ml): string
{
    return Lang::number($ml / 1000, $ml % 10 ? 3 : 2) . ' l';
}

/** Quilômetros por litro. @param array{km:int,ml:int,cents:int}|null $s */
function average(?array $s): string
{
    return $s ? Lang::number($s['km'] * 1000 / $s['ml'], 1) . ' km/l' : '';
}

/** Gasto por quilômetro, na moeda do veículo. */
function perKm(int $cents, int $km, string $currency): string
{
    $d = Gf\Currency::digits($currency);
    return e(Gf\Currency::symbol($currency) . ' ' . Lang::number($cents / 10 ** $d / $km, max(2, $d)));
}

/** Diz ao menu lateral em que espaço e seção a página está. */
function place(array $w, string $section): void
{
    Gf\View::$place = [$w, $section];
}

/** Os doze meses do ano, para ir direto a qualquer um. $link recebe o mês no formato AAAA-MM-01. */
function yearbar(string $m, callable $link, string $label, string $max = '2099-12-01'): string
{
    $y = (int) substr($m, 0, 4);
    $o = '<nav class="year" aria-label="' . e(t($label)) . '"><a class="turn" href="' . $link($y - 1 . '-12-01') . '">‹ ' . $y - 1 . '</a><ol>';
    for ($i = 1; $i <= 12; $i++) {
        $x = sprintf('%d-%02d-01', $y, $i);
        $n = Lang::short($i);
        $o .= '<li>' . ($x > $max ? "<span>$n</span>" : '<a href="' . $link($x) . '" title="' . e(Gf\Month::label($x)) . '"' . ($x === $m ? ' aria-current="page"' : '') . ($x === Gf\Month::current() ? ' class="now"' : '') . ">$n</a>") . '</li>';
    }
    return $o . '</ol>' . ("$y-12-01" < $max ? '<a class="turn" href="' . $link($y + 1 . '-01-01') . '">' . $y + 1 . ' ›</a>' : '') . '</nav>';
}

/** Barra proporcional dentro de uma linha de tabela. */
function bar(int $value, int $max, string $tone): string
{
    $w = $max > 0 ? round(max(0, $value) * 100 / $max, 1) : 0;
    return '<svg class="bar ' . $tone . '" viewBox="0 0 100 1" preserveAspectRatio="none" aria-hidden="true"><rect width="' . $w . '" height="1"/></svg>';
}

/**
 * Aviso de que a pasta app abre pela web. O app.js pede um certificado público que fica nela e mostra o aviso se ele
 * vier: no Apache e no LiteSpeed quem fecha a pasta é o .htaccess, que outros servidores ignoram.
 */
function exposedNote(): string
{
    return '<p class="note bad" role="alert" data-aberta="app/certs/digicert-trusted-root-g4.pem" hidden>'
        . h('<strong>A pasta app está aberta para a web.</strong> Este servidor ignora o arquivo .htaccess, então os backups em app/storage podem ser baixados por quem descobrir o nome. Feche a pasta na configuração do servidor. O manual mostra como, em Instalar > Nginx e outros servidores.') . '</p>';
}

/** Botão que baixa a página atual em PDF, com os filtros dela. */
function pdfButton(): string
{
    $q = array_filter($_GET, static fn (mixed $v, string|int $k): bool => is_string($v) && $v !== '' && !in_array($k, ['antes', 'editar', 'custo'], true), ARRAY_FILTER_USE_BOTH);
    return '<p class="row"><a class="btn alt" href="' . e('index.php?' . http_build_query(['formato' => 'pdf'] + $q)) . '">' . h('Baixar PDF') . '</a></p>';
}

function archiveButton(array $w, string $what, array $i): string
{
    return '<form method="post" action="' . u('cadastro.arquivar') . '">' . csrf() . hidden('e', $w['id']) . hidden('what', $what) . hidden('id', $i['id']) . hidden('version', $i['version']) . hidden('toggle', 1)
        . '<button class="link">' . h($i['archived'] ? 'Reativar' : 'Arquivar') . '</button></form>';
}

const SECTIONS = [
    ['mes' => 'Mês', 'cartoes' => 'Cartões', 'fixas' => 'Contas fixas', 'relatorios' => 'Relatórios'],
    ['contas' => 'Contas', 'carteiras' => 'Carteiras', 'investimentos' => 'Investimentos', 'emprestimos' => 'Empréstimos', 'veiculos' => 'Veículos'],
    ['categorias' => 'Categorias', 'espaco' => 'Pessoas'],
];
const ACCOUNT_KINDS = ['corrente' => 'Conta corrente', 'poupanca' => 'Poupança', 'dinheiro' => 'Dinheiro', 'outra' => 'Outra'];
const WALLET_KINDS = ['carteira' => 'Física', 'cripto' => 'Criptomoeda'];
/** Dica do campo de custo, pelo tipo do lançamento que traz criptomoeda. */
const COST_HINTS = [
    'receita' => 'Para o IRPF: quanto a criptomoeda valia em reais no dia em que entrou, com as taxas. Pode ficar vazio.',
    'transferencia' => 'Para o IRPF, com as taxas da compra. Se saíram reais e o campo ficar vazio, vale o que saiu. Em compra com outra moeda ou cripto, informe o valor em reais no dia.',
];
/** Dica do valor de venda, pelo tipo do lançamento em que sai criptomoeda. */
const SALE_HINTS = [
    'despesa' => 'Para o limite mensal de isenção: quanto valia em reais no dia. Pode ficar vazio. Em taxa de rede, use zero.',
    'transferencia' => 'Para o limite mensal de isenção. Se entraram reais e o campo ficar vazio, vale o que entrou. Se entrou outra moeda, informe o valor em reais no dia.',
];
const INVESTMENT_KINDS = ['renda_fixa' => 'Renda fixa', 'acoes' => 'Ações e fundos imobiliários', 'fundo' => 'Fundo', 'previdencia' => 'Previdência', 'consorcio' => 'Consórcio', 'outro' => 'Outro'];
const MOVE_NAMES = ['emp_sai' => 'Empréstimo', 'emp_entra' => 'Empréstimo', 'aplicacao' => 'Investimento', 'resgate' => 'Investimento', 'ajuste_sai' => 'Ajuste', 'ajuste_entra' => 'Ajuste'];
const TYPE_NAMES = ['despesa' => 'Despesa', 'receita' => 'Receita', 'transferencia' => 'Transferência'];
const ROLE_NAMES = ['admin' => 'Administrador', 'editor' => 'Editor', 'leitor' => 'Leitor'];
const ORG_ROLES = ['admin' => 'Administrador', 'membro' => 'Membro'];
const KIND_NAMES = ['casa' => 'Casa', 'negocio' => 'Negócio'];
const ACTION_NAMES = [
    'sistema.carimbo_ligado' => 'Ligou o carimbo de tempo',
    'sistema.carimbo_desligado' => 'Desligou o carimbo de tempo',
    'sistema.instalado' => 'Instalou o sistema',
    'login.ok' => 'Entrou',
    'login.saiu' => 'Saiu',
    'login.senha_errada' => 'Senha errada',
    'login.codigo_errado' => 'Código errado',
    'login.codigo_de_recuperacao' => 'Entrou com código de recuperação',
    'login.encerrados_por_admin' => 'Encerrou os acessos de outra pessoa',
    'sistema.usuario_excluido' => 'Excluiu um usuário',
    'sistema.backups_guardados' => 'Mudou quantos backups guardar',
    'sistema.agendamento_chave' => 'Gerou outra chave do agendamento',
    'sistema.sessao' => 'Mudou a duração da sessão',
    'login.email_pedido' => 'Pediu a troca do e-mail',
    'login.email_trocado' => 'Trocou o e-mail da conta',
    'login.outros_encerrados' => 'Encerrou os outros acessos',
    '2fa.ativada' => 'Ativou a verificação em duas etapas',
    '2fa.novos_codigos' => 'Gerou novos códigos de recuperação',
    '2fa.redefinida_por_arquivo' => 'Redefiniu a verificação pela hospedagem',
    'senha.recuperacao_pedida' => 'Pediu recuperação de senha',
    'senha.redefinida' => 'Redefiniu a senha',
    'senha.alterada' => 'Alterou a senha',
    'espaco.criado' => 'Criou o espaço',
    'espaco.apagado' => 'Apagou o espaço',
    'espaco.renomeado' => 'Renomeou o espaço',
    'convite.enviado' => 'Convidou',
    'convite.link' => 'Gerou o link do convite',
    'convite.cancelado' => 'Cancelou convite',
    'lancamento.criado' => 'Lançou',
    'lancamento.alterado' => 'Alterou lançamento',
    'lancamento.excluido' => 'Excluiu lançamento',
    'lancamento.restaurado' => 'Restaurou lançamento',
    'lancamento.pago' => 'Marcou como pago ou recebido',
    'fatura.paga' => 'Pagou fatura',
    'emprestimo.criado' => 'Criou empréstimo',
    'emprestimo.alterado' => 'Alterou empréstimo',
    'emprestimo.movimento' => 'Movimentou empréstimo',
    'investimento.criado' => 'Criou investimento',
    'investimento.alterado' => 'Alterou investimento',
    'investimento.movimento' => 'Movimentou investimento',
    'investimento.valor' => 'Informou valor do investimento',
    'importacao.feita' => 'Importou planilha',
    'importacao.desfeita' => 'Desfez importação',
    'backup.baixado' => 'Baixou backup',
    'backup.senha' => 'Definiu a senha dos backups automáticos',
    'backup.senha_retirada' => 'Tirou a senha dos backups automáticos',
    'backup.excluido' => 'Excluiu o backup de espaço apagado',
    'backup.frequencia' => 'Mudou o backup automático',
    'backup.restaurado' => 'Restaurou backup',
    'fixa.criada' => 'Criou conta fixa',
    'fixa.alterada' => 'Alterou conta fixa',
    'fixa.encerrada' => 'Encerrou conta fixa',
    'fixa.reativada' => 'Reativou conta fixa',
    'conta.criada' => 'Criou conta',
    'conta.alterada' => 'Alterou conta',
    'carteira.criada' => 'Criou carteira',
    'carteira.alterada' => 'Alterou carteira',
    'custo.informado' => 'Informou custo de aquisição',
    'venda.informada' => 'Informou valor de venda',
    'cartao.criado' => 'Criou cartão',
    'cartao.alterado' => 'Alterou cartão',
    'vale.criado' => 'Criou vale-alimentação',
    'vale.alterado' => 'Alterou vale-alimentação',
    'categoria.criada' => 'Criou categoria',
    'categoria.alterada' => 'Alterou categoria',
    'veiculo.criado' => 'Criou veículo',
    'veiculo.alterado' => 'Alterou veículo',
    'veiculo.registro_criado' => 'Registrou no veículo',
    'veiculo.registro_alterado' => 'Alterou registro do veículo',
    'veiculo.registro_excluido' => 'Excluiu registro do veículo',
    'veiculo.registro_restaurado' => 'Restaurou registro do veículo',
    'veiculo.lembrete_criado' => 'Criou lembrete do veículo',
    'veiculo.lembrete_alterado' => 'Alterou lembrete do veículo',
    'veiculo.lembrete_excluido' => 'Excluiu lembrete do veículo',
    'sistema.servico' => 'Salvou tipo de serviço',
    'sistema.servico_arquivado' => 'Arquivou tipo de serviço',
    'cadastro.arquivado' => 'Arquivou',
    'cadastro.reativado' => 'Reativou',
    'organizacao.criada' => 'Criou a organização',
    'organizacao.renomeada' => 'Renomeou a organização',
    'organizacao.suspensa' => 'Suspendeu a organização',
    'organizacao.reativada' => 'Reativou a organização',
    'organizacao.excluida' => 'Excluiu a organização',
    'organizacao.restaurada' => 'Restaurou a organização',
    'organizacao.backup_excluido' => 'Excluiu o backup da organização',
    'organizacao.entrou' => 'Entrou na organização',
    'organizacao.pessoa' => 'Adicionou à organização',
    'organizacao.papel' => 'Mudou o papel na organização',
    'organizacao.removeu' => 'Removeu da organização',
    'organizacao.saiu' => 'Saiu da organização',
    'organizacao.selo_ligado' => 'Ligou o envio do selo',
    'organizacao.selo_desligado' => 'Desligou o envio do selo',
    'auditoria.iniciada' => 'Começou a corrente da auditoria',
    'membro.incluido' => 'Deu acesso ao espaço',
    'membro.entrou' => 'Entrou no espaço',
    'membro.papel' => 'Mudou o papel',
    'membro.removido' => 'Removeu',
    'membro.saiu' => 'Saiu do espaço',
];
