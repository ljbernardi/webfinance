<?php
declare(strict_types=1);

namespace Gf\Controllers;

use Gf\{App, Db, Import, Ledger, RateLimit, Request, Session, UserError, View, Workspaces};

final class ImportController
{
    private const array TARGETS = ['', 'previdencia', 'consorcio', 'renda_fixa', 'acoes', 'fundo', 'outro', 'emprestimo', 'ajuste'];

    /** @return array<string,mixed> */
    private function space(): array
    {
        $w = Workspaces::access(Request::int('e'), 'admin');
        if (Request::method() === 'POST') {
            RateLimit::hit('importar:' . Session::userId(), 60, 3600);
            if (function_exists('set_time_limit')) {
                @set_time_limit(180);
            }
        }
        return $w;
    }

    /** @return array<string,mixed>|null */
    private function current(int $ws): ?array
    {
        return Db::one("SELECT * FROM gf_imports WHERE workspace_id = ? AND status = 'previa' ORDER BY id DESC LIMIT 1", [$ws]);
    }

    public function show(): void
    {
        $w = $this->space();
        $i = $this->current($w['id']);
        if ($i) {
            $this->preview($w, $i, null);
            return;
        }
        $done = Db::all("SELECT * FROM gf_imports WHERE workspace_id = ? AND status = 'feita' ORDER BY id DESC", [$w['id']]);
        foreach ($done as &$d) {
            $d['data'] = json_decode($d['data'], true, 512, JSON_THROW_ON_ERROR);
            $d['months'] = Import::check($w['id'], $d['data']['account'], $d['data']['months']);
        }
        View::show('importar', t('Importar planilha'), ['w' => $w, 'done' => $done]);
    }

    public function upload(): void
    {
        $w = $this->space();
        try {
            $f = $_FILES['file'] ?? null;
            if (!is_array($f) || !is_int($f['error']) || $f['error'] === UPLOAD_ERR_NO_FILE) {
                throw new UserError('Escolha o arquivo da planilha.');
            }
            if ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name']) || $f['size'] > 10_000_000) {
                throw new UserError('O arquivo não chegou inteiro ou passa do tamanho permitido.');
            }
            // O arquivo é lido direto da pasta temporária e nunca é guardado no servidor.
            $data = json_encode(Import::parse((string) file_get_contents($f['tmp_name'])), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
            // A prévia é aberta de novo a cada passo, então precisa caber com folga.
            if (strlen($data) > 4_000_000) {
                throw new UserError('A planilha é grande demais para importar.');
            }
            Db::tx(static function () use ($w, $data): void {
                Db::run("DELETE FROM gf_imports WHERE workspace_id = ? AND status = 'previa'", [$w['id']]);
                Db::run("INSERT INTO gf_imports (workspace_id, user_id, status, data, created_at) VALUES (?, ?, 'previa', ?, UTC_TIMESTAMP())", [$w['id'], Session::userId(), $data]);
            });
        } catch (UserError $e) {
            Session::flash('erro', $e->getMessage());
        }
        App::redirect('importar', ['e' => $w['id']]);
    }

    public function cancel(): void
    {
        $w = $this->space();
        Db::run("DELETE FROM gf_imports WHERE workspace_id = ? AND status = 'previa'", [$w['id']]);
        Session::flash('ok', t('Prévia descartada. Nada foi gravado.'));
        App::redirect('importar', ['e' => $w['id']]);
    }

    /** Junta a leitura com as escolhas enviadas, ou com as sugestões na primeira vez. @return array<string,mixed> */
    private function choices(int $ws, array $i): array
    {
        $sent = Request::method() === 'POST';
        $data = json_decode($i['data'], true, 512, JSON_THROW_ON_ERROR);
        $groups = Import::groups($data);
        $targets = [];
        foreach ($groups as $n => &$g) {
            if ($sent) {
                $g['to'] = in_array(Request::text("g$n"), self::TARGETS, true) ? Request::text("g$n") : '';
                $g['name'] = mb_substr(Request::text("n$n"), 0, 60) ?: $g['name'] ?: mb_substr($g['desc'], 0, 60);
            }
            $targets[$g['key']] = ['to' => $g['to'], 'name' => $g['name']];
        }
        unset($g);
        $cards = [];
        $n = 0;
        foreach ($data['cards'] as $k => $c) {
            $cards[$k] = ['name' => $sent ? Request::text("cn$n") : $c['name'], 'closing' => $sent ? Request::int("cf$n") : 5, 'due' => $sent ? Request::int("cv$n") : 12];
            $n++;
        }
        $accepted = [];
        foreach ($data['months'] as $m => $month) {
            foreach ($month['doubts'] as $j => $x) {
                if (Request::raw('d' . str_replace('-', '', $m) . "_$j") === '1') {
                    $accepted[] = "$m:$j";
                }
            }
        }
        $plan = Import::plan($data, $targets, $accepted, $cards);
        $all = Ledger::items('categoria', $ws, false);
        $categories = [];
        foreach ($plan['labels'] as $k => $l) {
            $f = 'l' . substr(hash('sha256', $k), 0, 12);
            $id = Import::match($l['label'], $l['type'], $all);
            if ($sent && Request::raw($f) !== '') {
                $id = Request::int($f);
            }
            $categories[$k] = $id;
            $plan['labels'][$k]['field'] = $f;
        }
        return ['data' => $data, 'groups' => $groups, 'cards' => $cards, 'accepted' => $accepted, 'plan' => $plan, 'categories' => $categories, 'all' => $all,
            'account' => $sent ? Request::text('account') : t('Conta corrente')];
    }

    private function preview(array $w, array $i, ?string $error, ?array $c = null): void
    {
        $used = (int) Db::value('SELECT COUNT(*) FROM gf_entries WHERE workspace_id = ? AND deleted_at IS NULL', [$w['id']]);
        View::show('previa', t('Prévia da importação'), ['w' => $w, 'i' => $i, 'error' => $error, 'used' => $used] + ($c ?? $this->choices($w['id'], $i)), $error ? 422 : 200);
    }

    public function run(): void
    {
        $w = $this->space();
        $i = $this->current($w['id']);
        if (!$i || $i['id'] !== Request::int('id')) {
            Session::flash('erro', t('Esta prévia não existe mais. Envie a planilha de novo.'));
            App::redirect('importar', ['e' => $w['id']]);
            return;
        }
        $c = $this->choices($w['id'], $i);
        if (Request::raw('recalc') === '1') {
            $this->preview($w, $i, null, $c);
            return;
        }
        try {
            $account = Request::name('account', 'o nome da conta', 60);
            $names = [];
            foreach ($c['cards'] as $k) {
                if ($k['name'] === '' || mb_strlen($k['name']) > 60 || min($k['closing'], $k['due']) < 1 || max($k['closing'], $k['due']) > 31) {
                    throw new UserError('Preencha o nome e os dias (1 a 31) de cada cartão.');
                }
                $names[] = mb_strtolower($k['name']);
            }
            if (count(array_unique($names)) !== count($names)) {
                throw new UserError('Use um nome diferente para cada cartão.');
            }
            foreach ([['conta', [$account]], ['cartao', array_column($c['cards'], 'name')], ['investimento', array_column($c['plan']['investments'], 'name')]] as [$what, $new]) {
                $old = array_map(Import::key(...), array_column(Ledger::items($what, $w['id']), 'name'));
                foreach ($new as $n) {
                    if (in_array(Import::key($n), $old, true)) {
                        throw new UserError('Já existe "{nome}" neste espaço. Use outro nome na importação.', ['nome' => $n]);
                    }
                }
            }
            Import::run($w['id'], $i['id'], $account, $c['cards'], $c['categories'], $c['plan'], $c['data']);
        } catch (UserError $e) {
            $this->preview($w, $i, $e->getMessage(), $c);
            return;
        }
        Session::flash('ok', t('Planilha importada.'));
        App::redirect('importar', ['e' => $w['id']]);
    }

    public function undo(): void
    {
        $w = $this->space();
        try {
            Import::undo($w['id'], Request::int('id'));
            Session::flash('ok', t('Importação desfeita.'));
        } catch (UserError $e) {
            Session::flash('erro', $e->getMessage());
        }
        App::redirect('importar', ['e' => $w['id']]);
    }
}
