<?php
declare(strict_types=1);

namespace Gf\Controllers;

use Gf\{App, Audit, Auth, Config, Db, Log, Migrator, Orgs, Request, UserError, View, Workspaces};

/** Só existe enquanto não houver app/config/config.php. */
final class InstallController
{
    private const string RECOMMENDED = '12.3.2';
    private const string MINIMUM = '10.6.0';

    private string $keyFile;

    public function __construct()
    {
        $this->keyFile = dirname(__DIR__, 2) . '/storage/chave-instalacao.php';
    }

    public function handle(): void
    {
        $checks = $this->checks();
        $ready = !in_array(false, array_column($checks, 1), true);
        if ($ready) {
            $this->ensureKey();
        }
        $error = null;
        $askOld = false;
        if (Request::method() === 'POST' && $ready) {
            try {
                $this->install();
                View::show('installed', t('Instalação concluída'));
                return;
            } catch (OldDatabase $e) {
                $error = $e->getMessage();
                $askOld = true;
            } catch (UserError $e) {
                $error = $e->getMessage();
            }
        }
        View::show('install', t('Instalação'), compact('checks', 'ready', 'error', 'askOld') + ['url' => $this->baseUrl()], $error ? 422 : 200);
    }

    /** @return list<array{string,bool,string}> */
    private function checks(): array
    {
        $app = dirname(__DIR__, 2);
        $local = in_array(Request::ip(), ['127.0.0.1', '::1'], true)
            && preg_match('/^(localhost|127\.0\.0\.1)(:\d+)?$/', $_SERVER['HTTP_HOST'] ?? '') === 1;
        $c = [[t('PHP 8.4 ou mais novo'), PHP_VERSION_ID >= 80400, PHP_VERSION]];
        foreach (App::EXTENSIONS as $x) {
            $c[] = [t('Extensão {nome}', ['nome' => $x]), App::hasExtension($x), t(extension_loaded($x) ? 'ativa' : (App::hasExtension($x) ? 'inativa; o sistema usa uma substituta' : 'ative em "Selecionar versão do PHP"'))];
        }
        // Só a importação de planilhas depende desta, então a falta dela não impede a instalação.
        $c[] = [t('Extensão xmlreader (importar planilhas)'), true, t(extension_loaded('xmlreader') ? 'ativa' : 'inativa; ative para importar planilhas')];
        $c[] = [t('Conexão segura (HTTPS)'), Request::https() || $local, t(Request::https() ? 'ativa' : 'abra o endereço com https://')];
        foreach (['config', 'storage'] as $d) {
            $c[] = [t('Gravação em {pasta}', ['pasta' => "app/$d"]), is_writable("$app/$d"), t(is_writable("$app/$d") ? 'permitida' : 'use a permissão 755 na pasta')];
        }
        return $c;
    }

    /** A chave prova que quem instala tem acesso aos arquivos da hospedagem. */
    private function ensureKey(): void
    {
        $f = @fopen($this->keyFile, 'x');
        if ($f !== false) {
            fwrite($f, "<?php http_response_code(404); exit; ?>\nCHAVE DE INSTALACAO: " . bin2hex(random_bytes(16)) . "\n");
            fclose($f);
            @chmod($this->keyFile, 0600);
        }
    }

    private function checkKey(): void
    {
        preg_match('/CHAVE DE INSTALACAO: ([0-9a-f]{32})/', (string) file_get_contents($this->keyFile), $m);
        if (!isset($m[1]) || !hash_equals($m[1], strtolower(Request::text('key')))) {
            sleep(1);
            throw new UserError('Chave de instalação incorreta. Ela está no arquivo app/storage/chave-instalacao.php.');
        }
    }

    private function baseUrl(): string
    {
        $host = $_SERVER['HTTP_HOST'] ?? '';
        if (!preg_match('/^[A-Za-z0-9.\-]+(:\d+)?$|^\[[0-9a-fA-F:]+\](:\d+)?$/', $host)) {
            $host = 'localhost';
        }
        return (Request::https() ? 'https://' : 'http://') . $host . Request::basePath();
    }

    private function install(): void
    {
        $this->checkKey();
        $lock = fopen($this->keyFile, 'r');
        if (!flock($lock, LOCK_EX | LOCK_NB) || Config::installed()) {
            throw new UserError('A instalação já está em andamento.');
        }
        $name = Request::name('name', 'seu nome', 100);
        $email = Request::email('email');
        if (Request::raw('password') !== Request::raw('password2')) {
            throw new UserError('As duas senhas não são iguais.');
        }
        Auth::checkNewPassword(Request::raw('password'), $email, $name);
        $space = Request::name('space', 'o nome do espaço', 80);
        $kind = Request::text('kind');
        $smtp = $this->smtp();
        $db = ['host' => Request::text('db_host'), 'port' => Request::int('db_port') ?: 3306, 'name' => Request::text('db_name'), 'user' => Request::text('db_user'), 'pass' => Request::raw('db_pass')];
        try {
            $pdo = Db::connect($db['host'], $db['port'], $db['name'], $db['user'], $db['pass']);
        } catch (\PDOException $e) {
            Log::error($e);
            throw new UserError('Não foi possível conectar ao banco. Confira servidor, nome, usuário e senha, e se o usuário foi adicionado ao banco no cPanel.');
        }
        Db::use($pdo);
        $this->checkDatabase();
        $config = ['base_url' => $this->baseUrl(), 'app_key' => base64_encode(random_bytes(32)), 'db' => $db, 'smtp' => $smtp];
        Config::use($config);
        try {
            Migrator::migrate();
            Db::tx(static function () use ($name, $email, $space, $kind): void {
                $id = Auth::create($name, $email, Request::raw('password'));
                Db::run('UPDATE gf_users SET admin = 1 WHERE id = ?', [$id]);
                $user = Auth::find($id);
                Audit::log('sistema.instalado', $user);
                $org = Orgs::create(t('Principal'), $user);
                Orgs::join($org, $id, true);
                Workspaces::create($org, $space, $kind, $user);
            });
            Config::write($config);
        } catch (\Throwable $e) {
            // O banco estava sem tabelas gf_, então tudo o que existe agora foi criado aqui.
            Db::run('SET FOREIGN_KEY_CHECKS = 0');
            foreach (Db::all("SHOW TABLES LIKE 'gf\\_%'") as $row) {
                Db::run('DROP TABLE `' . array_values($row)[0] . '`');
            }
            throw $e;
        }
        @unlink($this->keyFile);
    }

    private function checkDatabase(): void
    {
        $v = (string) Db::value('SELECT VERSION()');
        if (stripos($v, 'mariadb') === false) {
            throw new UserError('O banco precisa ser MariaDB. Este servidor respondeu: {versao}', ['versao' => $v]);
        }
        preg_match('/(\d+\.\d+\.\d+)-MariaDB/i', $v, $m);
        $num = $m[1] ?? '0';
        if (version_compare($num, self::MINIMUM, '<')) {
            throw new UserError('O MariaDB {versao} é antigo demais. Peça à hospedagem a versão {recomendada} ou mais nova.', ['versao' => $num, 'recomendada' => self::RECOMMENDED]);
        }
        if (version_compare($num, self::RECOMMENDED, '<') && Request::raw('accept_old') !== '1') {
            throw new OldDatabase('Sua hospedagem usa o MariaDB {versao}, e o recomendado é {recomendada} ou mais novo. Marque a confirmação no fim da página para instalar assim mesmo.', ['versao' => $num, 'recomendada' => self::RECOMMENDED]);
        }
        if (Db::all("SHOW TABLES LIKE 'gf\\_%'")) {
            throw new UserError('Este banco já tem dados do gerenciador. Use um banco vazio para não apagar nada.');
        }
    }

    /** @return array<string,mixed> */
    private function smtp(): array
    {
        $host = Request::text('smtp_host');
        if ($host === '') {
            return ['host' => ''];
        }
        $sec = Request::text('smtp_security');
        if (!preg_match('/^[A-Za-z0-9.\-]+$/', $host) || !in_array($sec, ['ssl', 'tls'], true)) {
            throw new UserError('Confira o servidor e a segurança do e-mail.');
        }
        return ['host' => $host, 'port' => Request::int('smtp_port') ?: 465, 'security' => $sec, 'user' => Request::text('smtp_user'), 'pass' => Request::raw('smtp_pass'), 'from' => Request::email('smtp_from')];
    }
}
