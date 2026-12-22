<?php
declare(strict_types=1);

use Gf\{App, Session};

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
    'membro.entrou' => 'Entrou no espaço',
    'membro.papel' => 'Mudou o papel',
    'membro.removido' => 'Removeu',
    'membro.saiu' => 'Saiu do espaço',
];
