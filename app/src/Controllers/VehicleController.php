<?php
declare(strict_types=1);

namespace Gf\Controllers;

use Gf\{App, AskFirst, Db, HttpError, Lang, Ledger, Money, Month, RateLimit, Reminders, Request, Session, Sheet, UserError, Vehicles, View, Voucher, Workspaces};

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
        $y = Request::query('ano') === 'todos' ? '' : (in_array(Request::query('ano'), $years, true) ? Request::query('ano') : $years[0]);
        $period = in_array(Request::query('periodo'), ['24', 'tudo'], true) ? Request::query('periodo') : '12';
        $undo = Session::get('desfazer_veiculo');
        if ($undo) {
            Session::set('desfazer_veiculo', null);
        }
        Sheet::show('veiculos', $v['name'] ?? t('Veículos'), [
            'w' => $w, 'canEdit' => $w['role'] !== 'leitor', 'list' => $list, 'v' => $v, 'use' => $use = $v ? Vehicles::consumption($logs, $v['tank_ml']) : null, 'flex' => $v ? Vehicles::flex($logs, $use) : null, 'reminders' => $v ? Reminders::of($w['id'], $id) : [],
            'alerts' => Reminders::alerts($w['id']), 'period' => $period, 'charts' => $v ? Vehicles::charts($logs, $use, $v['currency'], (int) $period) : [],
            'km' => $v ? Vehicles::km($id) : null, 'years' => $years, 'y' => $y, 'sum' => Vehicles::year($logs, $y),
            'rows' => array_reverse(array_values(array_filter($logs, static fn (array $l): bool => str_starts_with($l['date'], $y)))),
            'undo' => is_array($undo) && $undo[0] === $w['id'] ? $undo[1] : null,
        ], $v ? t('Relatório do veículo {nome}', ['nome' => $v['name']]) : null);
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
    private function logForm(array $w, array $v, string $kind, array $x, ?array $old = null, ?string $error = null, bool $ask = false): void
    {
        $used = static fn (string $col): ?int => $old['entries'][0][$col] ?? null;
        $keep = static fn (array $list, ?int $id): array => array_values(array_filter($list, static fn (array $i): bool => $i['currency'] === $v['currency'] && (!$i['archived'] || $i['id'] === $id)));
        View::show('veiculo-registro', t($old ? 'Editar registro' : ['abastecimento' => 'Novo abastecimento', 'manutencao' => 'Nova manutenção', 'despesa' => 'Nova despesa do veículo', 'odometro' => 'Anotar odômetro'][$kind]), [
            'w' => $w, 'v' => $v, 'kind' => $kind, 'x' => $x, 'old' => $old, 'error' => $error, 'ask' => $ask,
            'accounts' => array_values(array_filter($keep(Ledger::items('conta', $w['id']), $used('account_id')), static fn (array $a): bool => !Voucher::is($a))),
            'cards' => $keep(Ledger::items('cartao', $w['id']), $used('card_id')),
            'people' => Workspaces::people($w['id']),
            'services' => $kind === 'manutencao' ? Vehicles::types() : [],
            'prices' => $kind === 'abastecimento' ? Vehicles::lastPrices($w['id'], $v['currency']) : [],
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
        // Repete a conta e o combustível do último registro igual.
        $last = Db::one("SELECT e.account_id, e.card_id FROM gf_entries e JOIN gf_vehicle_logs l ON l.id = e.vehicle_log_id WHERE e.workspace_id = ? AND l.kind = ? AND e.deleted_at IS NULL ORDER BY l.vehicle_id = ? DESC, l.id DESC LIMIT 1", [$w['id'], $kind, $v['id']]);
        $fuel = Db::value('SELECT f.fuel FROM gf_vehicle_fuels f JOIN gf_vehicle_logs l ON l.id = f.log_id WHERE l.vehicle_id = ? AND l.deleted_at IS NULL ORDER BY l.date DESC, l.id DESC, f.volume_ml DESC LIMIT 1', [$v['id']]);
        // Vindo de um lembrete, o serviço dele já vem marcado.
        $r = Request::int('lembrete') ? Reminders::one($w['id'], Request::int('lembrete')) : null;
        $r = $r && $r['vehicle_id'] === $v['id'] ? $r : null;
        $this->logForm($w, $v, $kind, ($r ? ['reminder' => (string) $r['id']] + $this->itemValues($kind, [$r + ['amount_cents' => null]], $v['currency']) : []) + [
            'date' => Month::today(), 'fuel1' => (string) $fuel, 'full' => '1', 'paid' => '1', 'parts' => '1', 'person' => (string) Session::userId(),
            'where' => $last ? ($last['card_id'] !== null ? "k{$last['card_id']}" : "c{$last['account_id']}") : '',
        ]);
    }

    /** Serviços ou despesa como campos do formulário. O que não está mais na lista aparece em "Outro". @return array<string,string> */
    private function itemValues(string $kind, array $items, string $currency): array
    {
        if ($kind === 'despesa') {
            $i = $items[0] ?? ['name' => '', 'std' => null];
            return in_array($i['std'], Vehicles::EXPENSES, true) ? ['expense' => $i['std']] : ['expense' => 'outra', 'expense_name' => $i['name']];
        }
        $types = array_column($kind === 'manutencao' ? Vehicles::types() : [], 'id', 'name');
        $x = [];
        $n = 0;
        foreach ($items as $i) {
            $cents = $i['amount_cents'] === null ? '' : Money::plain($i['amount_cents'], $currency);
            if (isset($types[$i['name']])) {
                $x += ["service{$types[$i['name']]}" => '1', "price{$types[$i['name']]}" => $cents];
            } else {
                $n++;
                $x += ["other$n" => $i['name'], "other_price$n" => $cents];
            }
        }
        return $x;
    }

    /** @return array<string,string> */
    private function values(array $l, string $currency): array
    {
        $x = ['version' => (string) $l['version'], 'date' => $l['date'], 'odometer' => $l['odometer'] === null ? '' : Lang::number($l['odometer']), 'place' => $l['place'], 'note' => $l['note'], 'full' => (string) $l['full_tank'],
            'missed' => (string) $l['missed'], 'total' => Money::plain($l['amount_cents'], $currency), 'outside' => $l['entries'] ? '' : '1', 'paid' => '1', 'parts' => '1', 'person' => (string) Session::userId()];
        foreach ($l['fuels'] as $i => $f) {
            $n = $i + 1;
            $x += ["fuel$n" => $f['fuel'], "liters$n" => self::liters($f['volume_ml']), "unit$n" => Vehicles::unit($f['volume_ml'], $f['amount_cents'], $currency), "value$n" => Money::plain($f['amount_cents'], $currency)];
        }
        $x += $this->itemValues($l['kind'], $l['items'], $currency);
        if ($e = $l['entries'][0] ?? null) {
            $x = ['where' => $e['card_id'] !== null ? "k{$e['card_id']}" : "c{$e['account_id']}", 'person' => (string) $e['person_id'], 'paid' => (string) $e['paid'],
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
        } catch (AskFirst $e) {
            $this->logForm($w, $v, $old['kind'] ?? $kind, $typed, $old, $e->getMessage(), true);
            return;
        }
        Session::flash('ok', t(['abastecimento' => 'Abastecimento salvo.', 'manutencao' => 'Manutenção salva.', 'despesa' => 'Despesa salva.', 'odometro' => 'Odômetro salvo.'][$old['kind'] ?? $kind])
            . ($old ? '' : self::paidNote($w['id'], (int) Db::value('SELECT MAX(id) FROM gf_vehicle_logs WHERE vehicle_id = ? AND updated_by = ?', [$v['id'], Session::userId()]))));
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
        } catch (AskFirst $e) {
            $l = Vehicles::log($w['id'], $id);
            View::show('excluir-fatura', t('Excluir registro'), ['w' => $w, 'tab' => 'veiculos', 'title' => t('Excluir registro'), 'what' => Vehicles::describe($l, Ledger::item('veiculo', $w['id'], $l['vehicle_id'])), 'list' => $e->list, 'route' => 'veiculo.excluir-registro',
                'fields' => ['e' => $w['id'], 'id' => $id, 'version' => Request::int('version')], 'back' => App::url('veiculo.registro', ['e' => $w['id'], 'id' => $id])], 422);
            return;
        }
        Session::flash('ok', t('Registro excluído.'));
        Session::set('desfazer_veiculo', [$w['id'], $id]);
        App::redirect('veiculos', ['e' => $w['id'], 'v' => $v]);
    }

    public function restoreLog(): void
    {
        $w = $this->space('editor');
        try {
            Vehicles::restoreLog($w['id'], Request::int('id'));
            Session::flash('ok', t('Registro restaurado.') . self::paidNote($w['id'], Request::int('id')));
        } catch (UserError $e) {
            Session::flash('erro', $e->getMessage());
        }
        App::redirect('veiculos', ['e' => $w['id']]);
    }

    private static function paidNote(int $ws, int $log): string
    {
        return Ledger::paidNote($ws, Vehicles::log($ws, $log)['entries']);
    }

    /** @param array<string,string> $x */
    private function reminderForm(array $w, array $v, ?array $old, array $x, ?string $error = null): void
    {
        View::show('lembrete', t($old ? 'Editar lembrete' : 'Novo lembrete'), ['w' => $w, 'v' => $v, 'old' => $old, 'x' => $x, 'error' => $error, 'names' => Reminders::names(), 'km' => Vehicles::km($v['id'])], $error === null ? 200 : 422);
    }

    public function reminder(): void
    {
        $w = $this->space('editor');
        $r = Request::int('id') ? Reminders::one($w['id'], Request::int('id')) : null;
        $v = Ledger::item('veiculo', $w['id'], $r['vehicle_id'] ?? Request::int('v'));
        $km = static fn (?int $n): string => $n === null ? '' : Lang::number($n);
        $known = $r && in_array($r['name'], Reminders::names(), true);
        $this->reminderForm($w, $v, $r, $r ? ['version' => (string) $r['version'], 'what' => $known ? $r['name'] : 'outro', 'what_name' => $known ? '' : $r['name'], 'due_date' => (string) $r['due_date'], 'due_km' => $km($r['due_km']),
            'every_months' => (string) $r['every_months'], 'every_km' => $km($r['every_km']), 'mail' => (string) $r['mail']] : ['mail' => '1']);
    }

    public function saveReminder(): void
    {
        $w = $this->space('editor');
        $id = Request::int('id');
        $old = $id ? Reminders::one($w['id'], $id) : null;
        $v = Ledger::item('veiculo', $w['id'], $old['vehicle_id'] ?? Request::int('v'));
        try {
            Reminders::save($w['id'], $v, $old, Request::int('version'));
        } catch (UserError $e) {
            $this->reminderForm($w, $v, $old, $this->typed(['version', 'what', 'what_name', 'due_date', 'due_km', 'every_months', 'every_km', 'mail']), $e->getMessage());
            return;
        }
        Session::flash('ok', t('Lembrete salvo.'));
        App::redirect('veiculos', ['e' => $w['id'], 'v' => $v['id']]);
    }

    public function deleteReminder(): void
    {
        $w = $this->space('editor');
        $r = Reminders::one($w['id'], Request::int('id'));
        $this->act(static fn () => Reminders::delete($w['id'], $r), t('Lembrete excluído.'), 'veiculos', ['e' => $w['id'], 'v' => $r['vehicle_id']]);
    }
}
