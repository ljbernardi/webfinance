<?php
declare(strict_types=1);

namespace Gf;

use Gf\Controllers\{AccountController, AdminController, AppController, AssetsController, AuthController, BackupController, ImportController, InstallController, InviteController, LedgerController, OrgController, RegistryController, ReportController, TabController, ThemeController, VehicleController, WorkspaceController};

final class App
{
    public const string AUTHOR = 'Lucas José Bernardi';
    public const string AUTHOR_URL = 'https://carreira.bernardi.inf.br/';
    public const string LICENSE = 'GPL-3.0';
    public const string LICENSE_URL = 'https://github.com/ljbernardi/webfinance/blob/main/LICENSE';
    public const string VERSION = '0.14.3';
    /** Data desta versão, mostrada no rodapé. */
    public const string RELEASED = '2027-01-02';

    /** Sem uma destas, o sistema não abre. A mbstring tem substituta em app/vendor/symfony, que usa a iconv. */
    public const array EXTENSIONS = ['pdo_mysql', 'openssl', 'mbstring', 'ctype', 'filter', 'json'];

    /**
     * rota => [método, classe, função, acesso]. Acesso: public (qualquer um), pending (senha já
     * conferida, falta o código) ou user (login completo). Rota fora da lista não existe.
     */
    private const array ROUTES = [
        'entrar' => ['GET', AuthController::class, 'loginForm', 'public'],
        'entrar.enviar' => ['POST', AuthController::class, 'login', 'public'],
        'codigo' => ['GET', AuthController::class, 'codeForm', 'pending'],
        'codigo.enviar' => ['POST', AuthController::class, 'code', 'pending'],
        'ativar' => ['GET', AuthController::class, 'enrollForm', 'pending'],
        'ativar.enviar' => ['POST', AuthController::class, 'enroll', 'pending'],
        'sair' => ['POST', AuthController::class, 'logout', 'public'],
        'esqueci' => ['GET', AuthController::class, 'forgotForm', 'public'],
        'esqueci.enviar' => ['POST', AuthController::class, 'forgot', 'public'],
        'redefinir' => ['GET', AuthController::class, 'resetForm', 'public'],
        'redefinir.enviar' => ['POST', AuthController::class, 'reset', 'public'],
        'convite' => ['GET', InviteController::class, 'show', 'public'],
        'convite.cadastrar' => ['POST', InviteController::class, 'register', 'public'],
        'convite.aceitar' => ['POST', InviteController::class, 'accept', 'user'],
        'pagina.abrir' => ['POST', TabController::class, 'open', 'user'],
        'pagina.fechar' => ['POST', TabController::class, 'close', 'user'],
        'sessao.tempo' => ['GET', TabController::class, 'time', 'user'],
        'sessao.renovar' => ['POST', TabController::class, 'extend', 'user'],
        'manual' => ['GET', AppController::class, 'manual', 'user'],
        'ajuda' => ['GET', AppController::class, 'help', 'user'],
        'sobre' => ['GET', AppController::class, 'about', 'user'],
        'manifesto' => ['GET', AppController::class, 'manifest', 'public'],
        'idioma.salvar' => ['POST', ThemeController::class, 'saveLanguage', 'user'],
        'aparencia' => ['GET', ThemeController::class, 'show', 'user'],
        'aparencia.salvar' => ['POST', ThemeController::class, 'save', 'user'],
        'administracao' => ['GET', AdminController::class, 'show', 'user'],
        'administracao.sessao' => ['POST', AdminController::class, 'session', 'user'],
        'administracao.backups' => ['POST', AdminController::class, 'backups', 'user'],
        'administracao.carimbo' => ['POST', AdminController::class, 'stamp', 'user'],
        'administracao.backup-agora' => ['POST', AdminController::class, 'backupNow', 'user'],
        'administracao.backup' => ['GET', AdminController::class, 'deletedBackup', 'user'],
        'administracao.backup-excluir' => ['POST', AdminController::class, 'dropBackup', 'user'],
        'administracao.suspender' => ['POST', OrgController::class, 'suspend', 'user'],
        'administracao.excluir' => ['GET', OrgController::class, 'deleteForm', 'user'],
        'administracao.excluir-enviar' => ['POST', OrgController::class, 'delete', 'user'],
        'administracao.restaurar' => ['GET', OrgController::class, 'restoreForm', 'user'],
        'administracao.restaurar-enviar' => ['POST', OrgController::class, 'restore', 'user'],
        'administracao.descartar' => ['GET', OrgController::class, 'dropForm', 'user'],
        'administracao.descartar-enviar' => ['POST', OrgController::class, 'drop', 'user'],
        'administracao.servicos' => ['GET', AdminController::class, 'services', 'user'],
        'administracao.servico' => ['POST', AdminController::class, 'saveService', 'user'],
        'administracao.convite' => ['POST', AdminController::class, 'inviteLink', 'user'],
        'administracao.agendamento' => ['POST', AdminController::class, 'cronKey', 'user'],
        'administracao.encerrar' => ['POST', AdminController::class, 'endSessions', 'user'],
        'administracao.usuario' => ['GET', AdminController::class, 'userForm', 'user'],
        'administracao.usuario-excluir' => ['POST', AdminController::class, 'deleteUser', 'user'],
        'tarefas' => ['GET', AdminController::class, 'cron', 'public'],
        'organizacao' => ['GET', OrgController::class, 'show', 'user'],
        'organizacao.criar' => ['POST', OrgController::class, 'create', 'user'],
        'organizacao.salvar' => ['POST', OrgController::class, 'save', 'user'],
        'organizacao.pessoa' => ['POST', OrgController::class, 'add', 'user'],
        'organizacao.cancelar-convite' => ['POST', OrgController::class, 'cancelInvite', 'user'],
        'organizacao.papel' => ['POST', OrgController::class, 'changeRole', 'user'],
        'organizacao.remover' => ['POST', OrgController::class, 'remove', 'user'],
        'organizacao.backups' => ['POST', OrgController::class, 'backups', 'user'],
        'organizacao.selo' => ['POST', OrgController::class, 'sealMail', 'user'],
        'organizacao.selo-enviar' => ['POST', OrgController::class, 'sealNow', 'user'],
        'organizacao.auditoria' => ['GET', OrgController::class, 'audit', 'user'],
        'organizacao.csv' => ['GET', OrgController::class, 'auditCsv', 'user'],
        'organizacao.carimbos' => ['GET', OrgController::class, 'stamps', 'user'],
        'organizacao.carimbo' => ['GET', OrgController::class, 'stampFile', 'user'],
        'organizacao.conferir' => ['POST', OrgController::class, 'checkSeal', 'user'],
        'inicio' => ['GET', WorkspaceController::class, 'index', 'user'],
        'espaco.criar' => ['POST', WorkspaceController::class, 'create', 'user'],
        'espaco' => ['GET', WorkspaceController::class, 'show', 'user'],
        'espaco.salvar' => ['POST', WorkspaceController::class, 'save', 'user'],
        'espaco.convidar' => ['POST', WorkspaceController::class, 'invite', 'user'],
        'espaco.cancelar-convite' => ['POST', WorkspaceController::class, 'cancelInvite', 'user'],
        'espaco.incluir' => ['POST', WorkspaceController::class, 'add', 'user'],
        'espaco.apagar' => ['GET', WorkspaceController::class, 'deleteForm', 'user'],
        'espaco.apagar-enviar' => ['POST', WorkspaceController::class, 'delete', 'user'],
        'espaco.papel' => ['POST', WorkspaceController::class, 'role', 'user'],
        'espaco.remover' => ['POST', WorkspaceController::class, 'remove', 'user'],
        'espaco.registro' => ['GET', WorkspaceController::class, 'audit', 'user'],
        'mes' => ['GET', LedgerController::class, 'month', 'user'],
        'lancamento.novo' => ['GET', LedgerController::class, 'newForm', 'user'],
        'lancamento.criar' => ['POST', LedgerController::class, 'create', 'user'],
        'lancamento' => ['GET', LedgerController::class, 'edit', 'user'],
        'lancamento.salvar' => ['POST', LedgerController::class, 'save', 'user'],
        'lancamento.excluir' => ['POST', LedgerController::class, 'delete', 'user'],
        'lancamento.restaurar' => ['POST', LedgerController::class, 'restore', 'user'],
        'lancamento.pagar' => ['POST', LedgerController::class, 'settle', 'user'],
        'fatura' => ['GET', LedgerController::class, 'invoice', 'user'],
        'fatura.pagar' => ['POST', LedgerController::class, 'pay', 'user'],
        'contas' => ['GET', RegistryController::class, 'accounts', 'user'],
        'conta.salvar' => ['POST', RegistryController::class, 'saveAccount', 'user'],
        'carteiras' => ['GET', RegistryController::class, 'wallets', 'user'],
        'cripto' => ['GET', RegistryController::class, 'crypto', 'user'],
        'vendas' => ['GET', RegistryController::class, 'sales', 'user'],
        'custo.salvar' => ['POST', RegistryController::class, 'saveCost', 'user'],
        'carteira.salvar' => ['POST', RegistryController::class, 'saveWallet', 'user'],
        'cartoes' => ['GET', RegistryController::class, 'cards', 'user'],
        'cartao.salvar' => ['POST', RegistryController::class, 'saveCard', 'user'],
        'vale.salvar' => ['POST', RegistryController::class, 'saveVoucher', 'user'],
        'fixas' => ['GET', RegistryController::class, 'recurring', 'user'],
        'fixa.salvar' => ['POST', RegistryController::class, 'saveRecurring', 'user'],
        'fixa.alternar' => ['POST', RegistryController::class, 'toggleRecurring', 'user'],
        'categorias' => ['GET', RegistryController::class, 'categories', 'user'],
        'categoria.salvar' => ['POST', RegistryController::class, 'saveCategory', 'user'],
        'cadastro.arquivar' => ['POST', RegistryController::class, 'archive', 'user'],
        'relatorios' => ['GET', ReportController::class, 'show', 'user'],
        'relatorios.csv' => ['GET', ReportController::class, 'csv', 'user'],
        'relatorios.pdf' => ['GET', ReportController::class, 'pdf', 'user'],
        'irpf' => ['GET', ReportController::class, 'tax', 'user'],
        'irpf.pdf' => ['GET', ReportController::class, 'taxPdf', 'user'],
        'backup' => ['GET', BackupController::class, 'show', 'user'],
        'backup.baixar' => ['POST', BackupController::class, 'download', 'user'],
        'backup.guardado' => ['POST', BackupController::class, 'downloadStored', 'user'],
        'backup.senha' => ['POST', BackupController::class, 'secret', 'user'],
        'restaurar' => ['GET', BackupController::class, 'choose', 'user'],
        'backup.restaurar' => ['POST', BackupController::class, 'restore', 'user'],
        'emprestimos' => ['GET', AssetsController::class, 'loans', 'user'],
        'emprestimo' => ['GET', AssetsController::class, 'loan', 'user'],
        'emprestimo.criar' => ['POST', AssetsController::class, 'createLoan', 'user'],
        'emprestimo.salvar' => ['POST', AssetsController::class, 'saveLoan', 'user'],
        'emprestimo.movimento' => ['POST', AssetsController::class, 'moveLoan', 'user'],
        'investimentos' => ['GET', AssetsController::class, 'investments', 'user'],
        'investimento' => ['GET', AssetsController::class, 'investment', 'user'],
        'investimento.salvar' => ['POST', AssetsController::class, 'saveInvestment', 'user'],
        'investimento.movimento' => ['POST', AssetsController::class, 'moveInvestment', 'user'],
        'investimento.valor' => ['POST', AssetsController::class, 'setValue', 'user'],
        'veiculos' => ['GET', VehicleController::class, 'index', 'user'],
        'veiculo' => ['GET', VehicleController::class, 'vehicle', 'user'],
        'veiculo.salvar' => ['POST', VehicleController::class, 'saveVehicle', 'user'],
        'veiculo.registro' => ['GET', VehicleController::class, 'log', 'user'],
        'veiculo.registrar' => ['POST', VehicleController::class, 'saveLog', 'user'],
        'veiculo.excluir-registro' => ['POST', VehicleController::class, 'deleteLog', 'user'],
        'veiculo.restaurar-registro' => ['POST', VehicleController::class, 'restoreLog', 'user'],
        'veiculo.lembrete' => ['GET', VehicleController::class, 'reminder', 'user'],
        'veiculo.lembrete-salvar' => ['POST', VehicleController::class, 'saveReminder', 'user'],
        'veiculo.lembrete-excluir' => ['POST', VehicleController::class, 'deleteReminder', 'user'],
        'importar' => ['GET', ImportController::class, 'show', 'user'],
        'importar.enviar' => ['POST', ImportController::class, 'upload', 'user'],
        'importar.cancelar' => ['POST', ImportController::class, 'cancel', 'user'],
        'importar.gravar' => ['POST', ImportController::class, 'run', 'user'],
        'importar.desfazer' => ['POST', ImportController::class, 'undo', 'user'],
        'seguranca' => ['GET', AccountController::class, 'show', 'user'],
        'seguranca.senha' => ['POST', AccountController::class, 'password', 'user'],
        'seguranca.email' => ['POST', AccountController::class, 'email', 'user'],
        'seguranca.email-confirmar' => ['GET', AccountController::class, 'emailForm', 'user'],
        'seguranca.email-trocar' => ['POST', AccountController::class, 'changeEmail', 'user'],
        'seguranca.codigos' => ['POST', AccountController::class, 'codes', 'user'],
        'seguranca.encerrar' => ['POST', AccountController::class, 'endSessions', 'user'],
    ];

    public static function hasExtension(string $x): bool
    {
        return extension_loaded($x) || ($x === 'mbstring' && extension_loaded('iconv'));
    }

    /** @return list<string> */
    public static function missingExtensions(): array
    {
        return array_values(array_filter(self::EXTENSIONS, static fn (string $x): bool => !self::hasExtension($x)));
    }

    public static function run(): void
    {
        ini_set('display_errors', '0');
        error_reporting(E_ALL);
        date_default_timezone_set('America/Sao_Paulo');
        mb_internal_encoding('UTF-8');
        set_error_handler(static function (int $no, string $msg, string $file, int $line): bool {
            // Aviso de função que um PHP futuro vai retirar: ainda funciona, então só vai para o error_log do PHP.
            if ($no & (E_DEPRECATED | E_USER_DEPRECATED)) {
                return false;
            }
            if (error_reporting() & $no) {
                throw new \ErrorException($msg, 0, $no, $file, $line);
            }
            return true;
        });
        self::headers();
        Lang::fromBrowser();
        try {
            self::dispatch();
        } catch (HttpError $e) {
            View::error($e->status, $e->getMessage());
        } catch (\Throwable $e) {
            View::error(500, t('Ocorreu um erro inesperado. Código para suporte: {codigo}', ['codigo' => Log::error($e)]));
        }
    }

    private static function headers(): void
    {
        header_remove('X-Powered-By');
        header("Content-Security-Policy: default-src 'none'; style-src 'self'; script-src 'self'; img-src 'self' data:; font-src 'self'; manifest-src 'self'; worker-src 'self'; connect-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        header('Referrer-Policy: no-referrer');
        header('Cross-Origin-Opener-Policy: same-origin');
        header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
        header('Cache-Control: no-store');
        header('Content-Type: text/html; charset=utf-8');
    }

    private static function dispatch(): void
    {
        if (!Config::installed()) {
            (new InstallController())->handle();
            return;
        }
        if (str_starts_with((string) Config::get('base_url'), 'https://')) {
            if (!Request::https()) {
                header('Location: ' . Config::get('base_url'), true, 302);
                return;
            }
            header('Strict-Transport-Security: max-age=15552000');
        }
        if (Migrator::pending()) {
            Migrator::migrate();
        }
        Session::start();
        $user = Auth::user();
        Lang::fromUser($user);
        if ($user) {
            Device::remember($user);
        }

        $r = Request::query('r') ?: 'inicio';
        $route = self::ROUTES[$r] ?? throw HttpError::notFound();
        [$method, $class, $fn, $access] = $route;
        if (Request::method() !== $method && !($method === 'GET' && Request::method() === 'HEAD')) {
            header("Allow: $method");
            throw new HttpError(405, 'Método não permitido.');
        }
        if ($method === 'POST') {
            if (Request::tooLarge()) {
                throw new HttpError(413, 'O envio passa do tamanho que a hospedagem aceita. Quem cuida dela pode aumentar post_max_size e upload_max_filesize nas opções do PHP.');
            }
            Session::checkCsrf();
        }
        if ($access === 'user' && Session::userId() === null) {
            self::redirect(Session::pendingId() !== null ? 'codigo' : 'entrar');
            return;
        }
        if ($access === 'pending' && Session::pendingId() === null) {
            self::redirect(Session::userId() !== null ? 'inicio' : 'entrar');
            return;
        }
        try {
            (new $class())->$fn();
        } catch (Repeated $e) {
            Session::flash('ok', t('Este formulário já tinha sido enviado, então nada foi gravado de novo.'));
            self::redirect($e->route, $e->q);
        }
        if ($access === 'user' && $method === 'GET') {
            self::afterPage();
        }
    }

    /** A página já foi entregue, então um erro aqui só vai para o registro. */
    private static function afterPage(): void
    {
        try {
            AutoBackup::afterPage();
        } catch (\Throwable $e) {
            Log::error($e);
        }
    }

    /** @param array<string,scalar> $q */
    public static function url(string $r, array $q = []): string
    {
        return 'index.php?' . http_build_query(['r' => $r] + $q);
    }

    /** @param array<string,scalar> $q */
    public static function fullUrl(string $r, array $q = []): string
    {
        return Config::get('base_url') . self::url($r, $q);
    }

    /** @param array<string,scalar> $q */
    public static function redirect(string $r, array $q = []): void
    {
        header('Location: ' . self::url($r, $q), true, 303);
    }
}
