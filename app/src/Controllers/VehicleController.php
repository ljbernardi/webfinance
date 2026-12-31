<?php
declare(strict_types=1);

namespace Gf\Controllers;

use Gf\{App, Db, HttpError, Lang, Ledger, Money, Month, RateLimit, Request, Session, UserError, Vehicles, View, Voucher, Workspaces};

final class VehicleController
{
    use Acts;

    /** @return array<string,mixed> */
    private function space(string $role): array
    {
        $w = Workspaces::access(Request::int('e'), $role);
        if (Request::method() === 'POST') {
            RateLimit::hit('gravar:' . Session::userId(), 1200, 3600);
        }
        return $w;
    }

    public function index(): void
    {
        $w = $this->space('leitor');
        $list = Ledger::items('veiculo', $w['id']);
        // Sem escolha, abre o veículo com o registro mais novo entre os que estão em uso.
        $id = Request::int('v') ?: (int) Db::value('SELECT v.id FROM gf_vehicles v LEFT JOIN gf_vehicle_logs l ON l.vehicle_id = v.id AND l.deleted_at IS NULL WHERE v.workspace_id = ? ORDER BY v.archived, l.date DESC, l.id DESC, v.id LIMIT 1', [$w['id']]);
        $v = $id ? Ledger::item('veiculo', $w['id'], $id) : null;
        $logs = $v ? Vehicles::history($w['id'], $id) : [];
        $years = array_values(array_unique([date('Y'), ...array_reverse(array_map(static fn (array $l): string => substr($l['date'], 0, 4), $logs))]));
        rsort($years);
        $y = in_array(Request::query('ano'), $years, true) ? Request::query('ano') : $years[0];
        $undo = Session::get('desfazer_veiculo');
        if ($undo) {
            Session::set('desfazer_veiculo', null);
        }
        $km = array_filter(array_column($logs, 'odometer'), static fn (?int $x): bool => $x !== null);
        View::show('veiculos', $v['name'] ?? t('Veículos'), [
            'w' => $w, 'canEdit' => $w['role'] !== 'leitor', 'list' => $list, 'v' => $v, 'use' => $v ? Vehicles::consumption($logs, $v['tank_ml']) : null,
            'km' => $km ? max($km) : null, 'years' => $years, 'y' => $y, 'sum' => Vehicles::year($logs, $y),
            'rows' => array_reverse(array_values(array_filter($logs, static fn (array $l): bool => str_starts_with($l['date'], $y)))),
            'undo' => is_array($undo) && $undo[0] === $w['id'] ? $undo[1] : null,
        ]);
    }

    /** @param array<string,string>|null $typed valores digitados, depois de um erro */
    private function vehicleForm(array $w, ?array $old, ?array $typed = null, ?string $error = null): void
    {
        View::show('veiculo', t($old ? 'Dados do veículo' : 'Novo veículo'), [
            'w' => $w, 'old' => $old, 'error' => $error,
            'x' => $typed ?? ($old ? ['tank' => self::liters($old['tank_ml'])] + array_map(strval(...), $old) : []),
        ], $error === null ? 200 : 422);
    }

    /** Litros para um campo do formulário, sem zeros a mais. */
    private static function liters(int $ml): string
    {
        return (string) preg_replace('/[.,]?0+$/', '', Lang::point() === ',' ? sprintf('%d,%03d', intdiv($ml, 1000), $ml % 1000) : sprintf('%d.%03d', intdiv($ml, 1000), $ml % 1000));
    }

    public function vehicle(): void
    {
        $w = $this->space('editor');
        $this->vehicleForm($w, Request::int('id') ? Ledger::item('veiculo', $w['id'], Request::int('id')) : null);
    }

    public function saveVehicle(): void
    {
        $w = $this->space('editor');
        $id = Request::int('id');
        $old = $id ? Ledger::item('veiculo', $w['id'], $id) : null;
        try {
            $new = Vehicles::save($w['id'], $id);
        } catch (UserError $e) {
            $this->vehicleForm($w, $old, ['version' => Request::text('version')] + $this->typed(['name', 'maker', 'model', 'plate', 'tank', 'odometer']), $e->getMessage());
            return;
        }
        Session::flash('ok', t('Veículo salvo.'));
        App::redirect('veiculos', ['e' => $w['id'], 'v' => $new]);
    }

    /** @param list<string> $keys @return array<string,string> */
    private function typed(array $keys): array
    {
        return array_combine($keys, array_map(Request::text(...), $keys));
    }

    /** @param array<string,string> $x */
    private function logForm(array $w, array $v, string $kind, array $x, ?array $old = null, ?string $error = null): void
    {
        $used = static fn (string $col): ?int => $old['entries'][0][$col] ?? null;
        $keep = static fn (array $list, ?int $id): array => array_values(array_filter($list, static fn (array $i): bool => $i['currency'] === $v['currency'] && (!$i['archived'] || $i['id'] === $id)));
        View::show('veiculo-registro', t($old ? 'Editar registro' : ['abastecimento' => 'Novo abastecimento', 'manutencao' => 'Nova manutenção', 'odometro' => 'Anotar odômetro'][$kind]), [
            'w' => $w, 'v' => $v, 'kind' => $kind, 'x' => $x, 'old' => $old, 'error' => $error,
            'accounts' => array_values(array_filter($keep(Ledger::items('conta', $w['id']), $used('account_id')), static fn (array $a): bool => !Voucher::is($a))),
            'cards' => $keep(Ledger::items('cartao', $w['id']), $used('card_id')),
            'categories' => array_values(array_filter(Ledger::items('categoria', $w['id']), static fn (array $c): bool => $c['type'] === 'despesa' && (!$c['archived'] || $c['id'] === $used('category_id')))),
            'people' => Workspaces::people($w['id']),
            'services' => $kind === 'manutencao' ? array_values(array_filter(Ledger::items('servico', $w['id']), static fn (array $s): bool => !$s['archived'] || array_key_exists($s['id'], $old['services'] ?? []))) : [],
            'last' => Db::one('SELECT date, odometer FROM gf_vehicle_logs WHERE vehicle_id = ? AND odometer IS NOT NULL AND deleted_at IS NULL ORDER BY odometer DESC LIMIT 1', [$v['id']]),
        ], $error === null ? 200 : 422);
    }

    public function log(): void
    {
        $w = $this->space('editor');
        if (Request::int('id')) {
            $l = Vehicles::log($w['id'], Request::int('id'));
            $this->logForm($w, Ledger::item('veiculo', $w['id'], $l['vehicle_id']), $l['kind'], $this->values($l, Ledger::item('veiculo', $w['id'], $l['vehicle_id'])['currency']), $l);
            return;
        }
        $v = Ledger::item('veiculo', $w['id'], Request::int('v'));
        $kind = Request::query('tipo');
        $kind = isset(Vehicles::KINDS[$kind]) ? $kind : 'abastecimento';
        // Repete a conta, a categoria e o combustível do último registro igual.
        $last = Db::one("SELECT e.account_id, e.card_id, e.category_id FROM gf_entries e JOIN gf_vehicle_logs l ON l.id = e.vehicle_log_id WHERE e.workspace_id = ? AND l.kind = ? AND e.deleted_at IS NULL ORDER BY l.vehicle_id = ? DESC, l.id DESC LIMIT 1", [$w['id'], $kind, $v['id']]);
        $fuel = Db::value('SELECT f.fuel FROM gf_vehicle_fuels f JOIN gf_vehicle_logs l ON l.id = f.log_id WHERE l.vehicle_id = ? AND l.deleted_at IS NULL ORDER BY l.date DESC, l.id DESC, f.volume_ml DESC LIMIT 1', [$v['id']]);
        $this->logForm($w, $v, $kind, [
            'date' => Month::today(), 'fuel1' => (string) $fuel, 'full' => '1', 'paid' => '1', 'parts' => '1', 'person' => (string) Session::userId(),
            'where' => $last ? ($last['card_id'] !== null ? "k{$last['card_id']}" : "c{$last['account_id']}") : '',
            'category' => (string) ($last['category_id'] ?? Db::value("SELECT id FROM gf_categories WHERE workspace_id = ? AND type = 'despesa' AND archived = 0 AND std IN (?, ?) ORDER BY std = ? DESC LIMIT 1", [$w['id'], 'Veículo', 'Transporte', 'Veículo'])),
        ]);
    }

    /** @return array<string,string> */
    private function values(array $l, string $currency): array
    {
        $x = ['version' => (string) $l['version'], 'date' => $l['date'], 'odometer' => $l['odometer'] === null ? '' : Lang::number($l['odometer']), 'place' => $l['place'], 'note' => $l['note'], 'full' => (string) $l['full_tank'],
            'missed' => (string) $l['missed'], 'total' => Money::plain($l['amount_cents'], $currency), 'outside' => $l['entries'] ? '' : '1', 'paid' => '1', 'parts' => '1', 'person' => (string) Session::userId()];
        foreach ($l['fuels'] as $i => $f) {
            $n = $i + 1;
            $x += ["fuel$n" => $f['fuel'], "liters$n" => self::liters($f['volume_ml']), "value$n" => Money::plain($f['amount_cents'], $currency)];
        }
        foreach ($l['services'] as $s => $cents) {
            $x += ["service$s" => '1', "price$s" => $cents === null ? '' : Money::plain($cents, $currency)];
        }
        if ($e = $l['entries'][0] ?? null) {
            $x = ['where' => $e['card_id'] !== null ? "k{$e['card_id']}" : "c{$e['account_id']}", 'category' => (string) $e['category_id'], 'person' => (string) $e['person_id'], 'paid' => (string) $e['paid'],
                'invoice' => $e['invoice_month'] ? substr($e['invoice_month'], 0, 7) : '', 'parts' => (string) count($l['entries'])] + $x;
        }
        return $x;
    }

    public function saveLog(): void
    {
        $w = $this->space('editor');
        $id = Request::int('id');
        $kind = isset(Vehicles::KINDS[Request::text('kind')]) ? Request::text('kind') : throw HttpError::notFound();
        $old = $id ? Vehicles::log($w['id'], $id) : null;
        $v = Ledger::item('veiculo', $w['id'], $old['vehicle_id'] ?? Request::int('v'));
        // Copia antes de gravar, porque a gravação completa alguns campos do pedido.
        $typed = $this->typed(array_values(array_filter(array_map(strval(...), array_keys($_POST)), static fn (string $k): bool => (bool) preg_match('/^[a-z_]+\d*$/D', $k) && $k !== '_csrf')));
        try {
            Vehicles::saveLog($w['id'], $kind, $v['id'], $id, Request::int('version'));
        } catch (UserError $e) {
            $this->logForm($w, $v, $old['kind'] ?? $kind, $typed, $old, $e->getMessage());
            return;
        }
        Session::flash('ok', t(['abastecimento' => 'Abastecimento salvo.', 'manutencao' => 'Manutenção salva.', 'odometro' => 'Odômetro salvo.'][$old['kind'] ?? $kind]));
        App::redirect('veiculos', ['e' => $w['id'], 'v' => $v['id'], 'ano' => substr(Request::text('date'), 0, 4)]);
    }

    public function deleteLog(): void
    {
        $w = $this->space('editor');
        $id = Request::int('id');
        try {
            $v = Vehicles::deleteLog($w['id'], $id, Request::int('version'));
        } catch (UserError $e) {
            Session::flash('erro', $e->getMessage());
            App::redirect('veiculo.registro', ['e' => $w['id'], 'id' => $id]);
            return;
        }
        Session::flash('ok', t('Registro excluído.'));
        Session::set('desfazer_veiculo', [$w['id'], $id]);
        App::redirect('veiculos', ['e' => $w['id'], 'v' => $v]);
    }

    public function restoreLog(): void
    {
        $w = $this->space('editor');
        $this->act(static fn () => [Vehicles::restoreLog($w['id'], Request::int('id'))], t('Registro restaurado.'), 'veiculos', ['e' => $w['id']]);
    }

    public function services(): void
    {
        $w = $this->space('leitor');
        $canEdit = $w['role'] !== 'leitor';
        View::show('servicos', t('Tipos de serviço'), ['w' => $w, 'canEdit' => $canEdit, 'list' => Ledger::items('servico', $w['id']),
            'edit' => $canEdit && Request::int('editar') ? Ledger::item('servico', $w['id'], Request::int('editar')) : null]);
    }

    public function saveService(): void
    {
        $w = $this->space('editor');
        $this->act(static function () use ($w): void {
            Db::tx(static fn () => Vehicles::saveService($w['id'], Request::int('id'), Request::int('version'), Request::name('name', 'o nome', 60)));
        }, t('Tipo de serviço salvo.'), 'servicos', ['e' => $w['id']]);
    }
}
