<?php
declare(strict_types=1);

use Gf\{App, Session};

/** O endereço muda junto com o conteúdo, então o navegador nunca usa uma cópia antiga. */
function asset(string $file): string
{
    return "assets/$file?v=" . hash_file('crc32b', dirname(__DIR__, 2) . "/assets/$file");
}

function e(mixed $v): string
{
    return htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function u(string $r, array $q = []): string
{
    return e(App::url($r, $q));
}

function csrf(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(Session::csrf()) . '">';
}

function hidden(string $name, mixed $v): string
{
    return '<input type="hidden" name="' . e($name) . '" value="' . e($v) . '">';
}

function when(string $utc): string
{
    return new DateTimeImmutable($utc, new DateTimeZone('UTC'))->setTimezone(new DateTimeZone('America/Sao_Paulo'))->format('d/m/Y H:i');
}

/** Campo de formulário com rótulo. Senhas nunca voltam preenchidas. */
function field(string $name, string $label, string $type = 'text', string $attrs = 'required', string $hint = '', string $value = ''): string
{
    $id = 'f-' . e($name);
    $val = $type === 'password' ? '' : ' value="' . e($value) . '"';
    return "<div class=\"field\"><label for=\"$id\">" . e($label) . "</label><input id=\"$id\" name=\"" . e($name) . "\" type=\"$type\"$val $attrs"
        . ($hint !== '' ? " aria-describedby=\"$id-h\"" : '') . '>' . ($hint !== '' ? "<p class=\"hint\" id=\"$id-h\">" . e($hint) . '</p>' : '') . '</div>';
}

function select(string $name, string $label, array $options, string $current = ''): string
{
    $o = '';
    foreach ($options as $k => $v) {
        $o .= '<option value="' . e($k) . '"' . ((string) $k === $current ? ' selected' : '') . '>' . e($v) . '</option>';
    }
    return '<div class="field"><label for="s-' . e($name) . '">' . e($label) . '</label><select id="s-' . e($name) . '" name="' . e($name) . "\">$o</select></div>";
}

function money(int $cents): string
{
    return 'R$ ' . e(Gf\Money::plain($cents));
}

function day(string $date): string
{
    return substr($date, 8, 2) . '/' . substr($date, 5, 2) . '/' . substr($date, 0, 4);
}

function amount(array $en): string
{
    [$cls, $sign] = match ($en['type']) {
        'receita', 'emp_entra', 'resgate', 'ajuste_entra' => ['plus', '+ '],
        'transferencia' => ['', ''],
        default => ['', '− '],
    };
    return '<span class="' . $cls . '">' . $sign . money($en['amount_cents']) . '</span>';
}

/** Lista que junta contas e cartões, com prefixo c ou k. */
function where(array $accounts, array $cards, string $current, string $empty = 'Escolha', string $attrs = 'required'): string
{
    $o = '<option value="">' . e($empty) . '</option>';
    foreach (['Contas' => ['c', $accounts], 'Cartões' => ['k', $cards]] as $label => [$p, $list]) {
        if ($list) {
            $o .= "<optgroup label=\"$label\">";
            foreach ($list as $i) {
                $o .= "<option value=\"$p{$i['id']}\"" . ($current === $p . $i['id'] ? ' selected' : '') . '>' . e($i['name']) . '</option>';
            }
            $o .= '</optgroup>';
        }
    }
    return "<div class=\"field\"><label for=\"s-where\">Conta ou cartão</label><select id=\"s-where\" name=\"where\" $attrs>$o</select></div>";
}

/** @return array<int|string,string> */
function options(array $list, string $empty = 'Escolha'): array
{
    return ['' => $empty] + array_column($list, 'name', 'id');
}

function tabs(array $w, string $tab): string
{
    $o = '<p class="crumb"><a href="' . u('inicio') . '">Espaços</a></p><p class="space">' . e($w['name']) . '</p><nav class="tabs" aria-label="' . e($w['name']) . '">';
    foreach (['mes' => 'Mês', 'relatorios' => 'Relatórios', 'cartoes' => 'Cartões', 'contas' => 'Contas', 'fixas' => 'Contas fixas', 'emprestimos' => 'Empréstimos', 'investimentos' => 'Investimentos', 'categorias' => 'Categorias', 'espaco' => 'Pessoas'] as $r => $n) {
        $o .= '<a href="' . u($r, [$r === 'espaco' ? 'id' : 'e' => $w['id']]) . '"' . ($r === $tab ? ' aria-current="page"' : '') . ">$n</a>";
    }
    return $o . '</nav>';
}

function archiveButton(array $w, string $what, array $i): string
{
    return '<form method="post" action="' . u('cadastro.arquivar') . '">' . csrf() . hidden('e', $w['id']) . hidden('what', $what) . hidden('id', $i['id']) . hidden('version', $i['version']) . hidden('toggle', 1)
        . '<button class="link">' . ($i['archived'] ? 'Reativar' : 'Arquivar') . '</button></form>';
}

const ACCOUNT_KINDS = ['corrente' => 'Conta corrente', 'poupanca' => 'Poupança', 'dinheiro' => 'Dinheiro', 'outra' => 'Outra'];
const INVESTMENT_KINDS = ['renda_fixa' => 'Renda fixa', 'acoes' => 'Ações e fundos imobiliários', 'fundo' => 'Fundo', 'previdencia' => 'Previdência', 'consorcio' => 'Consórcio', 'outro' => 'Outro'];
const MOVE_NAMES = ['emp_sai' => 'Empréstimo', 'emp_entra' => 'Empréstimo', 'aplicacao' => 'Investimento', 'resgate' => 'Investimento', 'ajuste_sai' => 'Ajuste', 'ajuste_entra' => 'Ajuste'];
const TYPE_NAMES = ['despesa' => 'Despesa', 'receita' => 'Receita', 'transferencia' => 'Transferência'];
const ROLE_NAMES = ['admin' => 'Administrador', 'editor' => 'Editor', 'leitor' => 'Leitor'];
const KIND_NAMES = ['casa' => 'Casa', 'negocio' => 'Negócio'];
const ACTION_NAMES = [
    'sistema.instalado' => 'Instalou o sistema',
    'login.ok' => 'Entrou',
    'login.saiu' => 'Saiu',
    'login.senha_errada' => 'Senha errada',
    'login.codigo_errado' => 'Código errado',
    'login.codigo_de_recuperacao' => 'Entrou com código de recuperação',
    'login.outros_encerrados' => 'Encerrou os outros acessos',
    '2fa.ativada' => 'Ativou a verificação em duas etapas',
    '2fa.novos_codigos' => 'Gerou novos códigos de recuperação',
    '2fa.redefinida_por_arquivo' => 'Redefiniu a verificação pela hospedagem',
    'senha.recuperacao_pedida' => 'Pediu recuperação de senha',
    'senha.redefinida' => 'Redefiniu a senha',
    'senha.alterada' => 'Alterou a senha',
    'espaco.criado' => 'Criou o espaço',
    'espaco.renomeado' => 'Renomeou o espaço',
    'convite.enviado' => 'Convidou',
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
    'backup.restaurado' => 'Restaurou backup',
    'fixa.criada' => 'Criou conta fixa',
    'fixa.alterada' => 'Alterou conta fixa',
    'fixa.encerrada' => 'Encerrou conta fixa',
    'fixa.reativada' => 'Reativou conta fixa',
    'conta.criada' => 'Criou conta',
    'conta.alterada' => 'Alterou conta',
    'cartao.criado' => 'Criou cartão',
    'cartao.alterado' => 'Alterou cartão',
    'categoria.criada' => 'Criou categoria',
    'categoria.alterada' => 'Alterou categoria',
    'cadastro.arquivado' => 'Arquivou',
    'cadastro.reativado' => 'Reativou',
    'membro.entrou' => 'Entrou no espaço',
    'membro.papel' => 'Mudou o papel',
    'membro.removido' => 'Removeu',
    'membro.saiu' => 'Saiu do espaço',
];
