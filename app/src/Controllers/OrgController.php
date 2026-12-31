<?php
declare(strict_types=1);

namespace Gf\Controllers;

use Gf\{App, Audit, Auth, AutoBackup, Confirm, Db, Download, HttpError, Lang, Log, Memory, OrgBackup, Orgs, RateLimit, Request, SealMail, Session, Sheet, Stamp, UserError, View};

/**
 * Página da organização. Quem a administra cuida das pessoas, do nome e dos backups; quem administra o sistema cuida
 * das pessoas e do nome, cria, suspende e exclui, sem ver os espaços nem os dados financeiros.
 */
final class OrgController
{
    use Acts;

    public function show(): void
    {
        $o = Orgs::manage(Request::int('o'));
        $admin = (bool) $o['admin'];
        View::show('organizacao', $o['name'], [
            'o' => $o, 'admin' => $admin, 'system' => (bool) Auth::user()['admin'], 'me' => Session::userId(), 'people' => Orgs::people($o['id']),
            'invites' => Db::all('SELECT id, email, role, expires_at FROM gf_invites WHERE org_id = ? AND workspace_id IS NULL AND expires_at > UTC_TIMESTAMP() ORDER BY email', [$o['id']]),
            'link' => $this->takeLink('org_link', $o['id']), 'mail' => \Gf\Mailer::enabled(),
            'spaces' => $admin && $o['suspended_at'] === null ? Db::all('SELECT id, name, backup_every, backup_at, backup_failed, backup_public IS NOT NULL AS locked FROM gf_workspaces WHERE org_id = ? ORDER BY name, id', [$o['id']]) : [],
        ]);
    }

    private static function back(int $id): string
    {
        return App::url('organizacao', ['o' => $id]);
    }

    /** Quem administra o sistema já vê todos os usuários, então um e-mail com conta entra direto. Os outros recebem convite. */
    public function create(): void
    {
        $u = AdminController::admin();
        try {
            $name = Request::name('name', 'o nome da organização', 80);
            $email = Request::email('email');
        } catch (UserError $e) {
            Session::flash('erro', $e->getMessage());
            App::redirect('administracao');
            return;
        }
        if (!self::confirmAdmin(t('Criar organização'), $email, 'organizacao.criar', ['name' => $name, 'email' => $email], App::url('administracao'))) {
            return;
        }
        RateLimit::hit('organizacao:' . $u['id'], 20, 3600);
        [$id, $token] = Db::tx(static function () use ($name, $email, $u): array {
            $id = Orgs::create($name, $u);
            return [$id, self::put($id, $email, 'admin')];
        });
        $token === null ? Session::flash('ok', t('Organização criada.')) : $this->send($id, $token, $email, $name);
        App::redirect('organizacao', ['o' => $id]);
    }

    private static function confirmAdmin(string $title, string $who, string $route, array $fields, string $back): bool
    {
        return Confirm::password($title, t('{pessoa} vai administrar a organização: entra em todos os espaços, cria e apaga espaços, convida e remove pessoas e baixa backups. Para confirmar, digite a sua senha.', ['pessoa' => $who]),
            $title, $route, $fields, $back);
    }

    /** Coloca quem já tem conta ou cria o convite. @return string|null código do convite */
    private static function put(int $id, string $email, string $role): ?string
    {
        $u = Auth::user();
        $p = $u['admin'] ? Auth::byEmail($email) : null;
        if ($p === null) {
            return InviteController::issue($id, null, $email, $role);
        }
        Orgs::join($id, $p['id'], $role === 'admin');
        Db::run('DELETE FROM gf_invites WHERE org_id = ? AND workspace_id IS NULL AND email = ?', [$id, $email]);
        Audit::log('organizacao.pessoa', $u, null, "{$p['name']}: $role", $id);
        return null;
    }

    private function send(int $id, string $token, string $email, string $name): void
    {
        $link = InviteController::deliver($token, $email, t('Convite para uma organização'), t('{pessoa} convidou você para a organização "{nome}".', ['pessoa' => Auth::user()['name'], 'nome' => $name]));
        if ($link !== null) {
            Session::set('org_link', [$id, $link]);
        }
    }

    private static function role(string $r): string
    {
        return in_array($r, ['admin', 'membro'], true) ? $r : throw new UserError('Escolha um papel válido.');
    }

    public function add(): void
    {
        $o = Orgs::manage(Request::int('o'));
        $id = $o['id'];
        RateLimit::hit('convite:' . Session::userId(), 20, 3600);
        try {
            $email = Request::email('email');
            $role = self::role(Request::text('role'));
            if ($role === 'admin' && !self::confirmAdmin(t('Adicionar administrador'), $email, 'organizacao.pessoa', ['o' => $id, 'email' => $email, 'role' => $role], self::back($id))) {
                return;
            }
            $token = Db::tx(static function () use ($id, $email, $role): ?string {
                Orgs::lockManage($id);
                if (in_array($email, array_column(Orgs::people($id), 'email'), true)) {
                    throw new UserError('Esta pessoa já faz parte da organização.');
                }
                return self::put($id, $email, $role);
            });
            $token === null ? Session::flash('ok', t('Pessoa adicionada.')) : $this->send($id, $token, $email, $o['name']);
        } catch (UserError $e) {
            Session::flash('erro', $e->getMessage());
        }
        App::redirect('organizacao', ['o' => $id]);
    }

    public function cancelInvite(): void
    {
        $id = Orgs::manage(Request::int('o'))['id'];
        $this->act(static function () use ($id): void {
            Db::tx(static function () use ($id): void {
                $i = Db::one('SELECT id, email FROM gf_invites WHERE id = ? AND org_id = ? AND workspace_id IS NULL FOR UPDATE', [Request::int('invite'), $id]) ?? throw HttpError::notFound();
                Db::run('DELETE FROM gf_invites WHERE id = ?', [$i['id']]);
                Audit::log('convite.cancelado', Auth::user(), null, $i['email'], $id);
            });
        }, t('Convite cancelado.'), 'organizacao', ['o' => $id]);
    }

    /** @return array<string,mixed> */
    private static function person(int $org, int $user): array
    {
        return array_find(Orgs::people($org), static fn (array $p): bool => $p['id'] === $user) ?? throw HttpError::notFound();
    }

    /** Os convites que a pessoa deixou de poder fazer perdem o valor. */
    private static function dropInvites(int $org, int $user): void
    {
        foreach (Db::all("SELECT i.id, i.email, i.workspace_id FROM gf_invites i LEFT JOIN gf_members m ON m.workspace_id = i.workspace_id AND m.user_id = i.invited_by AND m.role = 'admin'
            WHERE i.org_id = ? AND i.invited_by = ? AND m.user_id IS NULL", [$org, $user]) as $i) {
            Db::run('DELETE FROM gf_invites WHERE id = ?', [$i['id']]);
            Audit::log('convite.cancelado', Auth::user(), $i['workspace_id'], $i['email'], $org);
        }
    }

    public function changeRole(): void
    {
        $id = Orgs::manage(Request::int('o'))['id'];
        $user = Request::int('user');
        if (Request::text('role') === 'admin') {
            $p = self::person($id, $user);
            if (!$p['admin'] && !self::confirmAdmin(t('Tornar administrador'), $p['name'], 'organizacao.papel', ['o' => $id, 'user' => $user, 'role' => 'admin'], self::back($id))) {
                return;
            }
        }
        // Quem deixa de administrar a própria organização pode não ter mais acesso a esta página.
        $self = $user === Session::userId() && Request::text('role') !== 'admin' && !Auth::user()['admin'];
        $this->act(static function () use ($id, $user): void {
            Db::tx(static function () use ($id, $user): void {
                Orgs::lockManage($id);
                $role = self::role(Request::text('role'));
                $p = self::person($id, $user);
                $was = $p['admin'] ? 'admin' : 'membro';
                if ($role !== 'admin') {
                    Orgs::ensureOtherAdmin($id, $user);
                }
                Db::run('UPDATE gf_org_members SET admin = ? WHERE org_id = ? AND user_id = ?', [(int) ($role === 'admin'), $id, $user]);
                if ($role !== 'admin') {
                    self::dropInvites($id, $user);
                }
                Audit::log('organizacao.papel', Auth::user(), null, "{$p['name']}: $was → $role", $id);
            });
        }, t('Papel alterado.'), $self ? 'inicio' : 'organizacao', ['o' => $id]);
    }

    /** Tira a pessoa da organização e de todos os espaços dela. Qualquer pessoa pode sair sozinha. */
    public function remove(): void
    {
        $id = Request::int('o');
        $user = Request::int('user');
        $self = $user === Session::userId();
        $self ? (Orgs::pick($id) ?? throw HttpError::notFound()) : Orgs::manage($id);
        $this->act(static function () use ($id, $user, $self): void {
            Db::tx(static function () use ($id, $user, $self): void {
                $self ? Orgs::lock($id) : Orgs::lockManage($id);
                $p = self::person($id, $user);
                if ($p['admin']) {
                    Orgs::ensureOtherAdmin($id, $user);
                }
                Db::run('DELETE m FROM gf_members m JOIN gf_workspaces w ON w.id = m.workspace_id WHERE w.org_id = ? AND m.user_id = ?', [$id, $user]);
                Db::run('DELETE FROM gf_org_members WHERE org_id = ? AND user_id = ?', [$id, $user]);
                self::dropInvites($id, $user);
                // Um convite antigo não pode trazer a pessoa de volta.
                Db::run('DELETE FROM gf_invites WHERE org_id = ? AND email = ?', [$id, $p['email']]);
                Audit::log($self ? 'organizacao.saiu' : 'organizacao.removeu', Auth::user(), null, $p['name'], $id);
            });
        }, $self ? t('Você saiu da organização.') : t('Pessoa removida.'), $self ? 'inicio' : 'organizacao', $self ? [] : ['o' => $id]);
    }

    public function save(): void
    {
        $o = Orgs::manage(Request::int('o'));
        $this->act(static function () use ($o): void {
            $name = Request::name('name', 'o nome da organização', 80);
            Db::tx(static function () use ($o, $name): void {
                Orgs::lockManage($o['id']);
                if (Db::run('UPDATE gf_orgs SET name = ?, version = version + 1 WHERE id = ? AND version = ?', [$name, $o['id'], Request::int('version')])->rowCount() !== 1) {
                    throw new UserError('Outra pessoa alterou esta organização enquanto você editava. Confira o nome atual e salve de novo.');
                }
                Audit::log('organizacao.renomeada', Auth::user(), null, "{$o['name']} → $name", $o['id']);
            });
        }, t('Nome salvo.'), 'organizacao', ['o' => $o['id']]);
    }

    /** Frequência do backup automático de cada espaço. */
    public function backups(): void
    {
        $id = Orgs::access(Request::int('o'))['id'];
        $this->act(static function () use ($id): void {
            $want = is_array($_POST['cada'] ?? null) ? $_POST['cada'] : [];
            Db::tx(static function () use ($id, $want): void {
                foreach (Db::all('SELECT id, backup_every FROM gf_workspaces WHERE org_id = ? ORDER BY id', [$id]) as $w) {
                    $new = $want[$w['id']] ?? $w['backup_every'];
                    if (!is_string($new) || !isset(AutoBackup::EVERY[$new])) {
                        throw new UserError('Escolha uma das frequências da lista.');
                    }
                    if ($new !== $w['backup_every']) {
                        // Zera a espera, para a nova frequência valer logo.
                        Db::run('UPDATE gf_workspaces SET backup_every = ?, backup_tried_at = NULL WHERE id = ?', [$new, $w['id']]);
                        Audit::log('backup.frequencia', Auth::user(), $w['id'], t(AutoBackup::EVERY[$new]));
                    }
                }
            });
        }, t('Backup automático salvo.'), 'organizacao', ['o' => $id]);
    }

    /** Liga ou desliga o envio semanal do selo por e-mail. */
    public function sealMail(): void
    {
        $id = Orgs::access(Request::int('o'))['id'];
        $on = Request::raw('ligar') === '1';
        $this->act(static function () use ($id, $on): void {
            Db::tx(static function () use ($id, $on): void {
                if (Db::run('UPDATE gf_orgs SET seal_mail = ? WHERE id = ?', [(int) $on, $id])->rowCount()) {
                    Audit::log($on ? 'organizacao.selo_ligado' : 'organizacao.selo_desligado', Auth::user(), null, '', $id);
                }
            });
        }, $on ? t('Envio do selo ligado.') : t('Envio do selo desligado.'), 'organizacao', ['o' => $id]);
    }

    public function sealNow(): void
    {
        $id = Orgs::access(Request::int('o'))['id'];
        $u = Auth::user();
        RateLimit::hit('selo:' . $u['id'], 10, 3600);
        $this->act(static function () use ($id, $u): void {
            if (!SealMail::now($id, $u)) {
                throw new UserError('O e-mail não foi enviado. Confira os dados de SMTP e o registro de erros do sistema.');
            }
        }, t('E-mail enviado para {email}.', ['email' => $u['email']]), 'organizacao', ['o' => $id]);
    }

    /** O registro de uma organização, inclusive excluída, ou o do sistema, que é o de número 0. @return array{int,?array<string,mixed>,bool} */
    private static function auditOf(): array
    {
        $id = Request::int('o');
        $system = (bool) Auth::user()['admin'];
        if ($system && $id === 0 && (Request::query('o') === '0' || Request::raw('o') === '0')) {
            return [0, null, true];
        }
        $o = $system ? Db::one('SELECT o.*, COALESCE(g.admin, 0) AS admin FROM gf_orgs o LEFT JOIN gf_org_members g ON g.org_id = o.id AND g.user_id = ? WHERE o.id = ?', [Session::userId(), $id]) ?? throw HttpError::notFound() : Orgs::access($id);
        // Detalhe financeiro só para quem administra a organização.
        return [$id, $o, (bool) $o['admin'] && $o['deleted_at'] === null];
    }

    public function audit(): void
    {
        [$id, $o, $full] = self::auditOf();
        $before = Request::int('antes') ?: PHP_INT_MAX;
        $f = self::filters();
        $q = array_filter($f);
        // O PDF leva todos os registros do filtro, e a tela, 50 por vez.
        $pdf = Request::query('formato') === 'pdf';
        $size = $pdf ? Sheet::MAX : 50;
        if ($pdf) {
            $before = PHP_INT_MAX;
            self::moreTime();
            Memory::raise();
        }
        $rows = Audit::page($id, $before, $size + 1, $full, $f);
        if ($pdf && count($rows) > $size) {
            Session::flash('erro', t('São mais de {n} registros. Escolha um período menor.', ['n' => Lang::number($size)]));
            App::redirect('organizacao.auditoria', ['o' => $id] + $q);
            return;
        }
        $v = $before === PHP_INT_MAX && !$q ? Audit::verify($id) : null;
        Sheet::show('auditoria', t('Auditoria'), ['id' => $id, 'o' => $o, 'full' => $full, 'v' => $v, 'seal' => $v && $v['ok'] && $v['seq'] ? Audit::seal($id, $v) : null,
            'f' => $f, 'q' => $q, 'choices' => Audit::choices($id), 'stamps' => $v ? Stamp::ends($id) : null, 'stamping' => Stamp::enabled(),
            'rows' => array_slice($rows, 0, $size), 'more' => count($rows) > $size ? $rows[$size - 1]['seq'] : null], $o === null ? t('Auditoria do sistema') : null);
    }

    /** Filtros da auditoria. Data inválida é ignorada. @return array{pessoa:int,espaco:int,de:string,ate:string} */
    private static function filters(): array
    {
        $day = static fn (string $k): string => preg_match('/^(20\d\d)-(\d\d)-(\d\d)$/D', Request::query($k), $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $m[0] : '';
        return ['pessoa' => Request::int('pessoa'), 'espaco' => Request::int('espaco'), 'de' => $day('de'), 'ate' => $day('ate')];
    }

    /** Os registros filtrados, com o que a pessoa pode ver na tela. O código de cada um vai junto, para comparar depois. */
    public function auditCsv(): void
    {
        [$id, $o, $full] = self::auditOf();
        $max = 50_000;
        self::moreTime();
        Memory::raise();
        $out = [array_map(t(...), ['Nº', 'Quando', 'Quem', 'Espaço', 'O que fez', 'Detalhe', 'Endereço IP', 'Código'])];
        $before = PHP_INT_MAX;
        do {
            $rows = Audit::page($id, $before, 2000, $full, self::filters());
            foreach ($rows as $r) {
                $out[] = [(string) $r['seq'], self::when($r['created_at']), $r['user_name'] === '' ? t('Sistema') : Download::text($r['user_name']),
                    $r['workspace_id'] === null ? '' : ($r['workspace'] === null ? t('Espaço apagado') : Download::text($r['workspace'])), t(ACTION_NAMES[$r['action']] ?? $r['action']),
                    $r['hidden'] ? t('dado financeiro') : ($r['details'] === null ? t('apagado com o espaço') : Download::text($r['details'])), $r['ip'], $r['hash']];
                $before = $r['seq'];
            }
            if (count($out) > $max + 1) {
                Session::flash('erro', t('São mais de {n} registros. Escolha um período menor.', ['n' => Lang::number($max)]));
                App::redirect('organizacao.auditoria', ['o' => $id] + array_filter(self::filters()));
                return;
            }
        } while (count($rows) === 2000);
        Download::send(t('auditoria') . "-$id-" . date('Y-m-d') . '.csv', 'text/csv; charset=utf-8', Download::csv($out));
    }

    public function stamps(): void
    {
        [$id, $o] = self::auditOf();
        $rows = Stamp::page($id, Request::int('antes') ?: PHP_INT_MAX, 31);
        View::show('carimbos', t('Carimbos de tempo'), ['id' => $id, 'o' => $o, 'rows' => array_slice($rows, 0, 30), 'more' => count($rows) > 30 ? $rows[29]['seq'] : null, 'stamping' => Stamp::enabled()]);
    }

    /** O carimbo como o serviço o devolveu, para guardar ou conferir em outro programa. */
    public function stampFile(): void
    {
        [$id] = self::auditOf();
        $seq = Request::int('n');
        $f = Stamp::file($id, $seq, Stamp::token($id, $seq) ?? throw HttpError::notFound());
        Download::send($f['name'], $f['type'], $f['body']);
    }

    public function checkSeal(): void
    {
        [$id] = self::auditOf();
        $msg = 'erro';
        try {
            $s = Audit::check($id, Request::text('selo'));
            $ok = Audit::verify($id)['ok'];
            $text = match (true) {
                $s === null => t('O selo não bate com a auditoria atual. Algum registro até aquele ponto foi alterado ou apagado depois que ele foi guardado.'),
                !$ok => t('O selo bate, mas a verificação encontrou um problema. Veja abaixo.'),
                default => t('O selo confere. Nada mudou até o registro nº {n}, de {data}.', ['n' => Lang::number($s['seq']), 'data' => self::when($s['at'])]),
            };
            $msg = $s !== null && $ok ? 'ok' : 'erro';
        } catch (UserError $e) {
            $text = $e->getMessage();
        }
        Session::flash($msg, $text);
        App::redirect('organizacao.auditoria', ['o' => $id]);
    }

    private static function when(string $utc): string
    {
        require_once dirname(__DIR__, 2) . '/views/helpers.php';
        return when($utc);
    }

    /** Suspender bloqueia o acesso de todos e mantém os dados. */
    public function suspend(): void
    {
        $u = AdminController::admin();
        $o = Orgs::manage(Request::int('o'));
        $on = Request::raw('reativar') !== '1';
        $title = $on ? t('Suspender organização') : t('Reativar organização');
        if (!Confirm::password($title, $on ? t('Ninguém vai conseguir abrir os espaços de {nome} até você reativar. Os dados ficam guardados e os backups automáticos param. Para confirmar, digite a sua senha.', ['nome' => $o['name']])
            : t('As pessoas de {nome} voltam a ter o acesso de antes. Para confirmar, digite a sua senha.', ['nome' => $o['name']]), $title, 'administracao.suspender', ['o' => $o['id']] + ($on ? [] : ['reativar' => 1]), self::back($o['id']))) {
            return;
        }
        $this->act(static function () use ($o, $on, $u): void {
            Db::tx(static function () use ($o, $on, $u): void {
                Orgs::lockManage($o['id']);
                if (Db::run('UPDATE gf_orgs SET suspended_at = ' . ($on ? 'UTC_TIMESTAMP()' : 'NULL') . ' WHERE id = ? AND suspended_at IS ' . ($on ? 'NULL' : 'NOT NULL'), [$o['id']])->rowCount()) {
                    Audit::log($on ? 'organizacao.suspensa' : 'organizacao.reativada', $u, null, $o['name'], $o['id']);
                }
            });
        }, $on ? t('Organização suspensa.') : t('Organização reativada.'), 'organizacao', ['o' => $o['id']]);
    }

    /**
     * Página que pede a senha e uma frase antes de uma ação sem volta ou de grande efeito.
     *
     * @param list<string> $text parágrafos já traduzidos, sem marcação
     */
    private function ask(string $title, array $text, string $phrase, string $route, int $id, string $back, bool $danger = true): void
    {
        View::show('frase', $title, compact('title', 'text', 'phrase', 'route', 'id', 'back', 'danger'));
    }

    /** Faz a ação depois da senha e da frase. Uma falha inesperada volta à página com $failed. */
    private function confirmed(string $phrase, callable $fn, string $formRoute, int $id, string $failed): void
    {
        self::moreTime();
        try {
            Auth::confirm($phrase);
            Session::flash('ok', $fn());
            App::redirect('administracao');
        } catch (UserError | \RuntimeException $e) {
            if ($e instanceof HttpError) {
                throw $e;
            }
            if (!$e instanceof UserError) {
                Log::error($e);
            }
            Session::flash('erro', $e instanceof UserError ? $e->getMessage() : $failed);
            App::redirect($formRoute, ['o' => $id]);
        }
    }

    private static function deletePhrase(array $o): string
    {
        return t('confirmo que quero excluir a organização {nome}', ['nome' => $o['name']]);
    }

    public function deleteForm(): void
    {
        AdminController::admin();
        $o = Orgs::manage(Request::int('o'));
        $spaces = Lang::number((int) Db::value('SELECT COUNT(*) FROM gf_workspaces WHERE org_id = ?', [$o['id']]));
        $people = Lang::number(count(Orgs::people($o['id'])));
        $this->ask(t('Excluir organização'), [
            t('Você vai excluir a organização {nome} e tudo o que há nela. Espaços: {espacos}. Pessoas que perdem o acesso na hora: {pessoas}.', ['nome' => $o['name'], 'espacos' => $spaces, 'pessoas' => $people]),
            t('Antes de apagar, o sistema guarda no servidor um backup da organização inteira. Se ele falhar, nada é apagado. Com ele você consegue trazer a organização de volta, com as mesmas pessoas e os mesmos papéis.'),
            t('A auditoria continua em Administração, sem os detalhes financeiros. Eles não voltam nem com a restauração.'),
        ], self::deletePhrase($o), 'administracao.excluir-enviar', $o['id'], self::back($o['id']));
    }

    public function delete(): void
    {
        $u = AdminController::admin();
        $o = Orgs::manage(Request::int('o'));
        $this->confirmed(self::deletePhrase($o), static function () use ($o, $u): string {
            OrgBackup::delete($o['id'], $u);
            return t('Organização {nome} excluída. O backup dela está em Organizações excluídas.', ['nome' => $o['name']]);
        }, 'administracao.excluir', $o['id'], t('Não foi possível fazer o backup da organização, então nada foi apagado. Veja se há espaço livre na hospedagem e o motivo em app/storage/logs.'));
    }

    public function restoreForm(): void
    {
        AdminController::admin();
        $o = OrgBackup::deleted(Request::int('o'));
        $this->ask(t('Restaurar organização'), [
            t('A organização {nome} volta como estava, com os espaços, as pessoas e os papéis. Você só entra nela se já participava.', ['nome' => $o['name']]),
            t('Espaço com senha nos backups não abre sem ela. Ele volta como espaço apagado, e quem administra a organização o restaura em Espaços > "Restaurar um backup", com a senha.'),
        ], t('restaurar organização'), 'administracao.restaurar-enviar', $o['id'], App::url('administracao'), false);
    }

    public function restore(): void
    {
        $u = AdminController::admin();
        $o = OrgBackup::deleted(Request::int('o'));
        $this->confirmed(t('restaurar organização'), static function () use ($o, $u): string {
            $n = OrgBackup::restore($o['id'], $u);
            return t('Organização {nome} restaurada.', ['nome' => $o['name']]) . ($n ? ' ' . t('Espaços que esperam a senha do backup: {n}.', ['n' => $n]) : '');
        }, 'administracao.restaurar', $o['id'], t('Não foi possível restaurar, então nada mudou. Veja o motivo em app/storage/logs.'));
    }

    private static function dropPhrase(array $o): string
    {
        return t('confirmo que quero excluir o backup da organização {nome}', ['nome' => $o['name']]);
    }

    public function dropForm(): void
    {
        AdminController::admin();
        $o = OrgBackup::deleted(Request::int('o'));
        $this->ask(t('Excluir backup'), [t('Você vai excluir do servidor o backup da organização {nome}. Esta exclusão não tem volta: sem ele, os espaços dela não podem mais ser recuperados. A auditoria continua.', ['nome' => $o['name']])],
            self::dropPhrase($o), 'administracao.descartar-enviar', $o['id'], App::url('administracao'));
    }

    public function drop(): void
    {
        $u = AdminController::admin();
        $o = OrgBackup::deleted(Request::int('o'));
        $this->confirmed(self::dropPhrase($o), static function () use ($o, $u): string {
            OrgBackup::drop($o['id'], $u);
            return t('Backup da organização {nome} excluído do servidor.', ['nome' => $o['name']]);
        }, 'administracao.descartar', $o['id'], t('Não foi possível excluir o backup. Veja o motivo em app/storage/logs.'));
    }
}
