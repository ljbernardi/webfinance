<?php
declare(strict_types=1);

namespace Gf;

/**
 * Veículos: odômetro, abastecimentos e manutenções. O registro do veículo é a fonte do gasto. Quando ele também mexe
 * nas contas, os lançamentos dele (um, ou um por parcela) ficam em gf_entries com vehicle_log_id e só mudam por aqui,
 * então o valor nunca conta duas vezes nem fica diferente nos dois lugares.
 */
final class Vehicles
{
    public const array FUELS = ['gasolina' => 'Gasolina', 'gasolina_aditivada' => 'Gasolina aditivada', 'gasolina_premium' => 'Gasolina premium', 'etanol' => 'Etanol', 'diesel' => 'Diesel', 'diesel_s10' => 'Diesel S10'];
    public const array KINDS = ['abastecimento' => 'Abastecimento', 'manutencao' => 'Manutenção', 'odometro' => 'Odômetro'];
    /** Combustíveis diferentes em um abastecimento. */
    public const int MAX_FUELS = 3;
    /** Tipos de serviço que vêm prontos. Aparecem no idioma de cada pessoa, como as categorias padrão. */
    private const array SERVICES = ['Ar Condicionado', 'Bateria', 'Correias', 'Discos de Freio', 'Filtro de Ar', 'Filtro de Combustível', 'Filtro de Óleo', 'Fluido de Freio', 'Lava-rápido', 'Luzes', 'Mão de obra',
        'Pastilha de Freio', 'Pneus', 'Pneus - Alinhamento/Balanceamento', 'Pneus - Calibragem', 'Pneus - Rodízio', 'Revisão', 'Suspensão/Amortecedores', 'Troca de Óleo'];
    /** Parte do que foi gasto no trecho que precisa ser de um combustível só para contar na média dele. */
    private const float PURE = 0.95;

    // ---------------------------------------------------------------- leitura de números

    /** Volume em mililitros. A vírgula e o ponto são sempre a casa decimal, porque nenhum tanque passa de 9.999 litros. */
    private static function volume(string $s): int
    {
        if (!preg_match('/^(\d{1,4})(?:[.,](\d{1,3}))?$/D', (string) preg_replace('/\s|l$/iu', '', $s), $m) || ($ml = (int) $m[1] * 1000 + (int) str_pad($m[2] ?? '', 3, '0')) === 0) {
            throw new UserError('Informe os litros como {exemplo}.', ['exemplo' => Lang::number(42.315, 3)]);
        }
        return $ml;
    }

    /** Quilômetros inteiros, com ou sem separador de milhar. */
    private static function odometer(string $s): int
    {
        $s = (string) preg_replace('/\s|km$/iu', '', $s);
        if (!preg_match('/^(\d{1,7}|\d{1,3}([.,]\d{3}){1,2})$/D', $s) || ($km = (int) preg_replace('/\D/', '', $s)) > 9_999_999) {
            throw new UserError('Informe o odômetro em quilômetros inteiros, como {exemplo}.', ['exemplo' => Lang::number(45230)]);
        }
        return $km;
    }

    // ---------------------------------------------------------------- veículos e tipos de serviço

    public static function save(int $ws, int $id): int
    {
        return Db::tx(static function () use ($ws, $id): int {
            $name = Request::name('name', 'o nome', 60);
            $d = ['name' => $name, 'maker' => mb_substr(Request::text('maker'), 0, 60), 'model' => mb_substr(Request::text('model'), 0, 60),
                'plate' => mb_substr(mb_strtoupper(Request::text('plate')), 0, 12), 'tank_ml' => self::volume(Request::text('tank'))];
            if ($d['tank_ml'] < 1000 || $d['tank_ml'] > 2_000_000) {
                throw new UserError('A capacidade do tanque precisa ser de 1 a 2.000 litros.');
            }
            $km = $id || Request::text('odometer') === '' ? null : self::odometer(Request::text('odometer'));
            if (!$id) {
                $d['currency'] = Currency::needed();
            }
            $new = Ledger::saveItem('veiculo', $ws, $id, Request::int('version'), $d);
            if (!$id) {
                self::seed($ws);
                if ($km !== null) {
                    Db::run("INSERT INTO gf_vehicle_logs (workspace_id, vehicle_id, kind, date, odometer, updated_by, updated_at) VALUES (?, ?, 'odometro', ?, ?, ?, UTC_TIMESTAMP())", [$ws, $new, Month::today(), $km, Session::userId()]);
                }
            }
            Audit::log($id ? 'veiculo.alterado' : 'veiculo.criado', Auth::user(), $ws, $name);
            return $new;
        });
    }

    /** Os tipos padrão entram junto com o primeiro veículo do espaço. */
    private static function seed(int $ws): void
    {
        if (!Db::value('SELECT 1 FROM gf_vehicle_services WHERE workspace_id = ? LIMIT 1', [$ws])) {
            foreach (self::SERVICES as $n) {
                Db::run('INSERT IGNORE INTO gf_vehicle_services (workspace_id, name, std, updated_at) VALUES (?, ?, ?, UTC_TIMESTAMP())', [$ws, $n, $n]);
            }
        }
    }

    public static function saveService(int $ws, int $id, int $version, string $name): int
    {
        $std = Categories::match(self::SERVICES, $name);
        $new = Ledger::saveItem('servico', $ws, $id, $version, ['name' => $std ?? $name, 'std' => $std]);
        Audit::log($id ? 'servico.alterado' : 'servico.criado', Auth::user(), $ws, $name);
        return $new;
    }

    // ---------------------------------------------------------------- registros

    /** @return array<string,mixed> registro com fuels, services e entries */
    public static function log(int $ws, int $id): array
    {
        $l = Db::one('SELECT l.*, u.name AS updated_name FROM gf_vehicle_logs l LEFT JOIN gf_users u ON u.id = l.updated_by WHERE l.id = ? AND l.workspace_id = ? AND l.deleted_at IS NULL', [$id, $ws]) ?? throw HttpError::notFound();
        $l['fuels'] = Db::all('SELECT * FROM gf_vehicle_fuels WHERE log_id = ? ORDER BY volume_ml DESC, fuel', [$id]);
        $l['services'] = array_column(Db::all('SELECT service_id, amount_cents FROM gf_vehicle_log_services WHERE log_id = ?', [$id]), 'amount_cents', 'service_id');
        $l['entries'] = self::entries($ws, $id);
        return $l;
    }

    /** @return list<array<string,mixed>> lançamentos do registro, na ordem das parcelas */
    private static function entries(int $ws, int $log): array
    {
        return Db::all('SELECT * FROM gf_entries WHERE workspace_id = ? AND vehicle_log_id = ? AND deleted_at IS NULL ORDER BY part, id', [$ws, $log]);
    }

    /** Registros do veículo, do mais antigo para o mais novo, com combustíveis e serviços. @return list<array<string,mixed>> */
    public static function history(int $ws, int $vehicle): array
    {
        $where = 'l.workspace_id = ? AND l.vehicle_id = ? AND l.deleted_at IS NULL';
        $fuels = $services = [];
        foreach (Db::all("SELECT f.* FROM gf_vehicle_fuels f JOIN gf_vehicle_logs l ON l.id = f.log_id WHERE $where ORDER BY f.volume_ml DESC, f.fuel", [$ws, $vehicle]) as $f) {
            $fuels[$f['log_id']][] = $f;
        }
        foreach (Db::all("SELECT x.log_id, x.amount_cents, s.name, s.std FROM gf_vehicle_log_services x JOIN gf_vehicle_logs l ON l.id = x.log_id JOIN gf_vehicle_services s ON s.id = x.service_id WHERE $where ORDER BY s.name", [$ws, $vehicle]) as $s) {
            $services[$s['log_id']][] = Categories::show($s, 'name', 'std');
        }
        return array_map(static fn (array $l): array => $l + ['fuels' => $fuels[$l['id']] ?? [], 'services' => $services[$l['id']] ?? []],
            Db::all("SELECT l.*, EXISTS (SELECT 1 FROM gf_entries e WHERE e.vehicle_log_id = l.id AND e.deleted_at IS NULL) AS in_ledger FROM gf_vehicle_logs l WHERE $where ORDER BY l.date, l.odometer, l.id", [$ws, $vehicle]));
    }

    /**
     * Médias entre tanques cheios. O que entra depois de um tanque cheio, até o próximo inclusive, é o que foi gasto
     * no trecho. Um abastecimento esquecido descarta só o trecho dele.
     *
     * A média de cada combustível não pode olhar só o que entrou no fim do trecho, porque o carro rodou com o que já
     * estava no tanque. Por isso o conteúdo do tanque é acompanhado, e o trecho conta para um combustível quando quase
     * tudo o que foi gasto era dele.
     *
     * @param list<array<string,mixed>> $logs de history()
     * @return array{segments:array<int,array{km:int,ml:int,cents:int}>,all:?array{km:int,ml:int,cents:int},fuels:array<string,array{km:int,ml:int,cents:int}>}
     */
    public static function consumption(array $logs, int $tank): array
    {
        $segments = $fuels = $open = [];
        $mix = [];
        $start = null;
        $broken = false;
        $sum = static fn (?array $a, array $b): array => ['km' => ($a['km'] ?? 0) + $b['km'], 'ml' => ($a['ml'] ?? 0) + $b['ml'], 'cents' => ($a['cents'] ?? 0) + $b['cents']];
        $all = null;
        foreach ($logs as $l) {
            if ($l['kind'] !== 'abastecimento') {
                continue;
            }
            $broken = $broken || $l['missed'];
            $open[] = $l;
            if (!$l['full_tank']) {
                continue;
            }
            $ml = array_sum(array_map(static fn (array $o): int => array_sum(array_column($o['fuels'], 'volume_ml')), $open));
            $km = $start === null ? 0 : $l['odometer'] - $start;
            if ($start !== null && !$broken && $km > 0 && $ml > 0) {
                $s = $segments[$l['id']] = ['km' => $km, 'ml' => $ml, 'cents' => array_sum(array_column($open, 'amount_cents'))];
                $all = $sum($all, $s);
                [$mix, $burnt] = self::burn($mix, $open, $start, $ml / $km);
                $main = $burnt ? array_search(max($burnt), $burnt, true) : '';
                if ($main !== '' && $burnt[$main] >= self::PURE * array_sum($burnt)) {
                    $fuels[$main] = $sum($fuels[$main] ?? null, $s);
                }
            } else {
                // Não dá para saber o que restava no tanque, então a sobra fica sem combustível definido.
                $mix = array_column($l['fuels'], 'volume_ml', 'fuel');
                $mix['?'] = max(0, $tank - array_sum($mix));
            }
            [$start, $open, $broken] = [$l['odometer'], [], false];
        }
        unset($fuels['?']);
        return ['segments' => $segments, 'all' => $all, 'fuels' => $fuels];
    }

    /**
     * Refaz o trecho no consumo médio dele: gasta o conteúdo do tanque até cada abastecimento e soma o que entrou.
     *
     * @param array<string,int|float> $mix combustível => mililitros no começo do trecho
     * @return array{array<string,int|float>,array<string,int|float>} o que ficou no tanque e o que foi gasto
     */
    private static function burn(array $mix, array $fills, int $at, float $rate): array
    {
        $burnt = [];
        foreach ($fills as $f) {
            $level = array_sum($mix);
            $part = $level > 0 ? min(1, max(0, $f['odometer'] - $at) * $rate / $level) : 0;
            foreach ($mix as $k => $v) {
                $burnt[$k] = ($burnt[$k] ?? 0) + $v * $part;
                $mix[$k] = $v * (1 - $part);
            }
            foreach ($f['fuels'] as $x) {
                $mix[$x['fuel']] = ($mix[$x['fuel']] ?? 0) + $x['volume_ml'];
            }
            $at = $f['odometer'];
        }
        return [$mix, $burnt];
    }

    /** Gastos e quilômetros de um ano. @return array{fuel:int,service:int,km:?int} */
    public static function year(array $logs, string $year): array
    {
        $out = ['fuel' => 0, 'service' => 0, 'km' => null];
        $before = null;
        $in = [];
        foreach ($logs as $l) {
            $y = substr($l['date'], 0, 4);
            if ($y === $year) {
                $out[$l['kind'] === 'abastecimento' ? 'fuel' : 'service'] += $l['amount_cents'];
            }
            if ($l['odometer'] !== null && $y < $year) {
                $before = max($before ?? 0, $l['odometer']);
            } elseif ($l['odometer'] !== null && $y === $year) {
                $in[] = $l['odometer'];
            }
        }
        $first = $before ?? ($in ? min($in) : 0);
        if ($in && max($in) > $first) {
            $out['km'] = max($in) - $first;
        }
        return $out;
    }

    // ---------------------------------------------------------------- gravação

    /** Cria (id 0) ou altera um registro e os lançamentos dele. @return int id do veículo */
    public static function saveLog(int $ws, string $kind, int $vehicle, int $id, int $version): int
    {
        return Db::tx(static function () use ($ws, $kind, $vehicle, $id, $version): int {
            $old = $id ? self::log($ws, $id) : null;
            $kind = $old['kind'] ?? $kind;
            // A trava no veículo põe em fila quem registra ao mesmo tempo, para a ordem do odômetro valer.
            $v = Ledger::item('veiculo', $ws, $old['vehicle_id'] ?? $vehicle, true);
            if ($v['archived'] && !$old) {
                throw new UserError('Reative antes {nome}, que está arquivado.', ['nome' => $v['name']]);
            }
            $date = Month::date(Request::text('date'));
            if ($date > Month::today()) {
                throw new UserError('A data não pode ser no futuro.');
            }
            $d = ['kind' => $kind, 'date' => $date, 'odometer' => null, 'amount_cents' => 0, 'full_tank' => 0, 'missed' => 0,
                'place' => mb_substr(Request::text('place'), 0, 60), 'note' => mb_substr(Request::text('note'), 0, 200)];
            if ($kind !== 'manutencao' || Request::text('odometer') !== '') {
                $d['odometer'] = self::odometer(Request::text('odometer'));
                self::checkOdometer($v['id'], $id, $date, $d['odometer']);
            }
            $fuels = $services = [];
            $names = '';
            if ($kind === 'abastecimento') {
                $fuels = self::readFuels($v);
                $d['amount_cents'] = array_sum(array_column($fuels, 'amount_cents'));
                $d['full_tank'] = (int) (Request::raw('full') === '1');
                $d['missed'] = (int) (Request::raw('missed') === '1');
            } elseif ($kind === 'manutencao') {
                [$services, $d['amount_cents'], $names] = self::readServices($ws, $v['currency'], $old['services'] ?? []);
            }
            if ($old) {
                $set = implode(', ', array_map(static fn (string $c): string => "$c = ?", array_keys($d)));
                if (Db::run("UPDATE gf_vehicle_logs SET $set, updated_by = ?, updated_at = UTC_TIMESTAMP(), version = version + 1 WHERE id = ? AND workspace_id = ? AND version = ? AND deleted_at IS NULL",
                    [...array_values($d), Session::userId(), $id, $ws, $version])->rowCount() !== 1) {
                    throw new UserError('Outra pessoa alterou este registro enquanto você editava. Nada foi gravado. Abra o registro de novo para ver os valores atuais.');
                }
                Db::run('DELETE FROM gf_vehicle_fuels WHERE log_id = ?', [$id]);
                Db::run('DELETE FROM gf_vehicle_log_services WHERE log_id = ?', [$id]);
            } else {
                $d += ['workspace_id' => $ws, 'vehicle_id' => $v['id'], 'updated_by' => Session::userId()];
                Db::run('INSERT INTO gf_vehicle_logs (' . implode(', ', array_keys($d)) . ', updated_at) VALUES (' . str_repeat('?, ', count($d)) . 'UTC_TIMESTAMP())', array_values($d));
            }
            $log = $id ?: Db::id();
            foreach ($fuels as $f) {
                Db::run('INSERT INTO gf_vehicle_fuels (log_id, fuel, volume_ml, amount_cents) VALUES (?, ?, ?, ?)', [$log, $f['fuel'], $f['volume_ml'], $f['amount_cents']]);
            }
            foreach ($services as $s => $cents) {
                Db::run('INSERT INTO gf_vehicle_log_services (log_id, service_id, amount_cents) VALUES (?, ?, ?)', [$log, $s, $cents]);
            }
            $title = t($kind === 'abastecimento' ? 'Abastecimento: {veiculo}' : 'Manutenção: {veiculo}', ['veiculo' => $v['name']]) . ($names !== '' ? " ($names)" : '') . ($d['place'] !== '' ? ", {$d['place']}" : '');
            self::post($ws, $log, $old['entries'] ?? [], mb_strlen($title) > 120 ? mb_substr($title, 0, 119) . '…' : $title, $d['amount_cents'], $v['currency']);
            Audit::log($old ? 'veiculo.registro_alterado' : 'veiculo.registro_criado', Auth::user(), $ws, ($old ? self::describe($old, $v) . ' → ' : '') . self::describe($d, $v));
            return $v['id'];
        });
    }

    /** O odômetro só sobe: precisa caber entre os registros de antes e os de depois. No mesmo dia, a ordem é a do próprio odômetro. */
    private static function checkOdometer(int $vehicle, int $except, string $date, int $km): void
    {
        foreach (['MAX(odometer)' => '<', 'MIN(odometer)' => '>'] as $limit => $side) {
            $x = Db::one("SELECT date, odometer FROM gf_vehicle_logs WHERE vehicle_id = ? AND id <> ? AND deleted_at IS NULL AND date $side ? AND odometer = (SELECT $limit FROM gf_vehicle_logs WHERE vehicle_id = ? AND id <> ? AND deleted_at IS NULL AND date $side ?) LIMIT 1",
                [$vehicle, $except, $date, $vehicle, $except, $date]);
            if ($x && ($side === '<' ? $km < $x['odometer'] : $km > $x['odometer'])) {
                throw new UserError($side === '<' ? 'O odômetro está menor que os {km} km de {data}. Confira o número e a data.' : 'O odômetro está maior que os {km} km de {data}. Confira o número e a data.',
                    ['km' => Lang::number($x['odometer']), 'data' => Lang::date($x['date'])]);
            }
        }
    }

    /** @return list<array{fuel:string,volume_ml:int,amount_cents:int}> */
    private static function readFuels(array $v): array
    {
        $out = [];
        for ($i = 1; $i <= self::MAX_FUELS; $i++) {
            $fuel = Request::text("fuel$i");
            if ($i > 1 && $fuel === '' && Request::text("liters$i") === '' && Request::text("value$i") === '') {
                continue;
            }
            if (!isset(self::FUELS[$fuel])) {
                throw new UserError('Escolha o combustível.');
            }
            if (isset($out[$fuel])) {
                throw new UserError('O mesmo combustível está duas vezes. Junte os litros e os valores.');
            }
            $out[$fuel] = ['fuel' => $fuel, 'volume_ml' => self::volume(Request::text("liters$i")), 'amount_cents' => Money::parse(Request::text("value$i"), $v['currency'])];
        }
        // A folga cobre o gargalo do tanque, que sempre aceita um pouco mais do que a capacidade informada.
        if (array_sum(array_column($out, 'volume_ml')) > $v['tank_ml'] * 1.2) {
            throw new UserError('São mais litros do que cabem no tanque, que é de {litros} litros. Confira os litros ou a capacidade no cadastro do veículo.', ['litros' => Lang::number(round($v['tank_ml'] / 1000))]);
        }
        return array_values($out);
    }

    /** @param array<int,?int> $before serviços que o registro já tinha @return array{array<int,?int>,int,string} serviço => valor, total e nomes */
    private static function readServices(int $ws, string $currency, array $before): array
    {
        $value = static fn (string $k): ?int => Request::text($k) === '' ? null : Money::parse(Request::text($k), $currency, false, true);
        $out = $names = [];
        foreach (Ledger::items('servico', $ws) as $s) {
            if (Request::raw("service{$s['id']}") === '1' && (!$s['archived'] || array_key_exists($s['id'], $before))) {
                $out[$s['id']] = $value("price{$s['id']}");
                $names[] = $s['name'];
            }
        }
        $new = Request::text('new_service');
        if ($new !== '') {
            $new = Request::name('new_service', 'o tipo de serviço', 60);
            $std = Categories::match(self::SERVICES, $new);
            $found = Db::one('SELECT id, archived FROM gf_vehicle_services WHERE workspace_id = ? AND (name = ? OR std = ?) LIMIT 1', [$ws, $new, $std]);
            if ($found && $found['archived']) {
                throw new UserError('Reative antes {nome}, que está arquivado.', ['nome' => $new]);
            }
            $id = $found['id'] ?? self::saveService($ws, 0, 0, $new);
            if (!array_key_exists($id, $out)) {
                $names[] = $new;
            }
            $out[$id] = $value('new_price') ?? $out[$id] ?? null;
        }
        if (!$out) {
            throw new UserError('Escolha pelo menos um serviço.');
        }
        $sum = array_sum($out);
        $total = $value('total');
        if ($total === null) {
            if (in_array(null, $out, true)) {
                throw new UserError('Informe o total da nota ou o valor de cada serviço.');
            }
            $total = $sum;
        }
        if ($sum > $total || ($sum !== $total && !in_array(null, $out, true))) {
            throw new UserError('Os valores dos serviços somam {soma}, e o total da nota é {total}. Confira os dois.', ['soma' => Money::format($sum, $currency), 'total' => Money::format($total, $currency)]);
        }
        return [$out, $total, implode(', ', $names)];
    }

    /**
     * Põe os lançamentos do registro iguais ao formulário: aproveita os que existem, cria os que faltam e tira os que
     * sobram. Sem valor, ou com "não lançar nas contas", o registro fica sem lançamento.
     *
     * @param list<array<string,mixed>> $old
     */
    private static function post(int $ws, int $log, array $old, string $title, int $cents, string $currency): void
    {
        $rows = [];
        if ($cents > 0 && Request::raw('outside') !== '1') {
            // A conferência dos campos é a mesma dos lançamentos.
            $_POST['description'] = $title;
            $_POST['amount'] = Money::plain($cents, $currency);
            $d = Ledger::read($ws, 'despesa', $old[0] ?? null);
            if (Ledger::currency($d) !== $currency || ($d['account_id'] !== null && Voucher::is(Ledger::item('conta', $ws, $d['account_id'])))) {
                throw new UserError('Escolha uma conta ou um cartão em {moeda}, a moeda deste veículo.', ['moeda' => $currency]);
            }
            $parts = $d['card_id'] === null ? 1 : max(1, Request::int('parts'));
            if ($parts > 99 || $cents < $parts) {
                throw new UserError('Confira o número de parcelas.');
            }
            $group = $parts > 1 ? $old[0]['group_key'] ?? bin2hex(random_bytes(8)) : null;
            foreach (Money::split($cents, $parts) as $i => $x) {
                $rows[] = ['amount_cents' => $x, 'invoice_month' => $d['invoice_month'] === null ? null : Month::add($d['invoice_month'], $i),
                    'group_key' => $group, 'part' => $group ? $i + 1 : null, 'parts' => $group ? $parts : null] + $d;
            }
        }
        foreach ($rows as $i => $r) {
            if (isset($old[$i])) {
                $set = implode(', ', array_map(static fn (string $c): string => "$c = ?", array_keys($r)));
                Db::run("UPDATE gf_entries SET $set, updated_by = ?, updated_at = UTC_TIMESTAMP(), version = version + 1 WHERE id = ? AND workspace_id = ?", [...array_values($r), Session::userId(), $old[$i]['id'], $ws]);
            } else {
                Ledger::insert($ws, ['type' => 'despesa', 'vehicle_log_id' => $log] + $r);
            }
        }
        foreach (array_slice($old, count($rows)) as $e) {
            Db::run('DELETE FROM gf_entries WHERE id = ? AND workspace_id = ?', [$e['id'], $ws]);
        }
    }

    /** @param array<string,mixed> $l @param array<string,mixed> $v */
    private static function describe(array $l, array $v): string
    {
        return t(self::KINDS[$l['kind']]) . ", {$v['name']}" . ($l['odometer'] === null ? '' : ', ' . Lang::number($l['odometer']) . ' km') . ($l['kind'] === 'odometro' ? '' : ', ' . Money::format($l['amount_cents'], $v['currency'])) . ', ' . Lang::date($l['date']);
    }

    /** @return int id do veículo */
    public static function deleteLog(int $ws, int $id, int $version): int
    {
        return Db::tx(static function () use ($ws, $id, $version): int {
            $l = self::log($ws, $id);
            $v = Ledger::item('veiculo', $ws, $l['vehicle_id'], true);
            if (Db::run('UPDATE gf_vehicle_logs SET deleted_at = UTC_TIMESTAMP(), updated_by = ?, updated_at = UTC_TIMESTAMP(), version = version + 1 WHERE id = ? AND workspace_id = ? AND version = ? AND deleted_at IS NULL',
                [Session::userId(), $id, $ws, $version])->rowCount() !== 1) {
                throw new UserError('Outra pessoa alterou este registro. Confira os valores atuais antes de excluir.');
            }
            Db::run('UPDATE gf_entries SET deleted_at = UTC_TIMESTAMP(), updated_by = ?, updated_at = UTC_TIMESTAMP(), version = version + 1 WHERE workspace_id = ? AND vehicle_log_id = ? AND deleted_at IS NULL', [Session::userId(), $ws, $id]);
            Audit::log('veiculo.registro_excluido', Auth::user(), $ws, self::describe($l, $v));
            return $v['id'];
        });
    }

    /** @return int id do veículo */
    public static function restoreLog(int $ws, int $id): int
    {
        return Db::tx(static function () use ($ws, $id): int {
            $l = Db::one('SELECT * FROM gf_vehicle_logs WHERE id = ? AND workspace_id = ? AND deleted_at IS NOT NULL', [$id, $ws]) ?? throw HttpError::notFound();
            $v = Ledger::item('veiculo', $ws, $l['vehicle_id'], true);
            if ($l['odometer'] !== null) {
                self::checkOdometer($v['id'], $id, $l['date'], $l['odometer']);
            }
            Db::run('UPDATE gf_vehicle_logs SET deleted_at = NULL, updated_by = ?, updated_at = UTC_TIMESTAMP(), version = version + 1 WHERE id = ?', [Session::userId(), $id]);
            Db::run('UPDATE gf_entries SET deleted_at = NULL, updated_by = ?, updated_at = UTC_TIMESTAMP(), version = version + 1 WHERE workspace_id = ? AND vehicle_log_id = ? AND deleted_at IS NOT NULL', [Session::userId(), $ws, $id]);
            Audit::log('veiculo.registro_restaurado', Auth::user(), $ws, self::describe($l, $v));
            return $v['id'];
        });
    }

    /** Falso se algum registro não bate com os combustíveis ou com os lançamentos dele. Serve para conferir um backup, que pode ter sido alterado. */
    public static function valid(int $ws): bool
    {
        return !Db::value("SELECT 1 FROM gf_vehicle_logs l WHERE l.workspace_id = ? AND l.kind = 'abastecimento' AND l.amount_cents <> COALESCE((SELECT SUM(f.amount_cents) FROM gf_vehicle_fuels f WHERE f.log_id = l.id), 0) LIMIT 1", [$ws])
            && !Db::value('SELECT 1 FROM gf_entries e JOIN gf_vehicle_logs l ON l.id = e.vehicle_log_id WHERE e.workspace_id = ? GROUP BY l.id, l.amount_cents HAVING SUM(e.amount_cents) <> l.amount_cents LIMIT 1', [$ws])
            && !Db::value('SELECT 1 FROM gf_entries e JOIN gf_vehicle_logs l ON l.id = e.vehicle_log_id JOIN gf_vehicles v ON v.id = l.vehicle_id LEFT JOIN gf_accounts a ON a.id = e.account_id LEFT JOIN gf_cards k ON k.id = e.card_id
                WHERE e.workspace_id = ? AND COALESCE(a.currency, k.currency) <> v.currency LIMIT 1', [$ws])
            && array_all(Db::all('SELECT std FROM gf_vehicle_services WHERE workspace_id = ? AND std IS NOT NULL', [$ws]), static fn (array $s): bool => in_array($s['std'], self::SERVICES, true));
    }
}
