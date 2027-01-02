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
    public const array KINDS = ['abastecimento' => 'Abastecimento', 'manutencao' => 'Manutenção', 'despesa' => 'Outra despesa', 'odometro' => 'Odômetro'];
    /** Combustíveis diferentes em um abastecimento. */
    public const int MAX_FUELS = 3;
    /** Tipos de serviço que vêm prontos. Aparecem no idioma de cada pessoa, como as categorias padrão. */
    public const array SERVICES = ['Ar Condicionado', 'Bateria', 'Correias', 'Discos de Freio', 'Filtro de Ar', 'Filtro de Combustível', 'Filtro de Óleo', 'Fluido de Freio', 'Lava-rápido', 'Luzes', 'Mão de obra',
        'Pastilha de Freio', 'Pneus', 'Pneus - Alinhamento/Balanceamento', 'Pneus - Calibragem', 'Pneus - Rodízio', 'Revisão', 'Suspensão/Amortecedores', 'Troca de Óleo'];
    /** Outras despesas do veículo. */
    public const array EXPENSES = ['IPVA', 'Licenciamento', 'Seguro', 'Multa', 'Pedágio', 'Estacionamento'];
    /** Nas contas, todo gasto de veículo aparece com esta categoria. O detalhe fica só no veículo. */
    private const string CATEGORY = 'Veículo';
    /** Campo do formulário em que a pessoa aceita mudar faturas que já têm pagamento. */
    public const string AGREED = 'faturas_pagas';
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

    /** Preço por litro em milésimos da moeda, como na bomba. A vírgula e o ponto são sempre a casa decimal. */
    private static function price(string $s, string $currency): int
    {
        $s = (string) preg_replace('/US\$|R\$|€|£|\s|\x{00A0}|' . preg_quote(Currency::symbol($currency), '/') . '|' . preg_quote($currency, '/') . '/iu', '', $s);
        if (!preg_match('/^(\d{1,9})(?:[.,](\d{1,3}))?$/D', $s, $m) || ($x = (int) $m[1] * 1000 + (int) str_pad($m[2] ?? '', 3, '0')) === 0) {
            throw new UserError('Informe o preço por litro como {exemplo}.', ['exemplo' => Lang::number(5.799, 3)]);
        }
        return $x;
    }

    /** Preço por litro para um campo do formulário, sem separador de milhar. */
    public static function unit(int $ml, int $cents, string $currency): string
    {
        $x = round($cents * 1000 / $ml / 10 ** Currency::digits($currency), 3);
        return $x > 0 ? number_format($x, 3, Lang::point(), '') : '';
    }

    /** Último preço por litro de cada combustível no espaço, em qualquer veículo da mesma moeda. @return array<string,string> */
    public static function lastPrices(int $ws, string $currency): array
    {
        $rows = Db::all('SELECT fuel, volume_ml, amount_cents FROM (SELECT f.*, ROW_NUMBER() OVER (PARTITION BY f.fuel ORDER BY l.date DESC, l.id DESC) AS n
            FROM gf_vehicle_fuels f JOIN gf_vehicle_logs l ON l.id = f.log_id JOIN gf_vehicles v ON v.id = l.vehicle_id
            WHERE l.workspace_id = ? AND v.currency = ? AND l.deleted_at IS NULL) x WHERE n = 1', [$ws, $currency]);
        return array_filter(array_map(static fn (array $f): string => self::unit($f['volume_ml'], $f['amount_cents'], $currency), array_column($rows, null, 'fuel')));
    }

    /**
     * Litros e valor de um combustível, com dois dos três campos preenchidos. Com os três, o preço precisa bater com os
     * outros dois, a menos do arredondamento. A tela já faz esta conta (assets/app.js); aqui ela vale também sem JavaScript.
     *
     * @return array{int,int} mililitros e centavos
     */
    private static function fuelValues(int $i, string $currency): array
    {
        [$liters, $unit, $value] = [Request::text("liters$i"), Request::text("unit$i"), Request::text("value$i")];
        if (count(array_filter([$liters, $unit, $value], static fn (string $s): bool => $s !== '')) < 2) {
            throw new UserError('Preencha dois destes campos: litros, preço por litro e valor total.');
        }
        $ml = $liters === '' ? null : self::volume($liters);
        $price = $unit === '' ? null : self::price($unit, $currency);
        $cents = $value === '' ? null : Money::parse($value, $currency);
        // Centavos de um mililitro que custa um milésimo por litro.
        $scale = 10 ** Currency::digits($currency) / 1_000_000;
        if ($ml === null) {
            $n = (int) round($cents / $scale / $price);
            $ml = self::volume(sprintf('%d.%03d', intdiv($n, 1000), $n % 1000));
        } elseif ($cents === null) {
            $cents = Money::parse(Money::plain((int) round($ml * $price * $scale), $currency), $currency);
        } elseif ($price !== null && abs($ml * $price * $scale - $cents) > ($ml + $price) * $scale + 1) {
            throw new UserError('Litros, preço por litro e valor total não combinam. Confira os três ou deixe um deles vazio.');
        }
        return [$ml, $cents];
    }

    /** Quilômetros inteiros, com ou sem separador de milhar. */
    public static function odometer(string $s): int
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
                if ($km !== null) {
                    Db::run("INSERT INTO gf_vehicle_logs (workspace_id, vehicle_id, kind, date, odometer, updated_by, updated_at) VALUES (?, ?, 'odometro', ?, ?, ?, UTC_TIMESTAMP())", [$ws, $new, Month::today(), $km, Session::userId()]);
                }
            }
            Audit::log($id ? 'veiculo.alterado' : 'veiculo.criado', Auth::user(), $ws, $name);
            return $new;
        });
    }

    /** Tipos de serviço do sistema, no idioma da pessoa. @return list<array<string,mixed>> */
    public static function types(bool $archived = false): array
    {
        return Categories::sorted(Db::all('SELECT * FROM gf_vehicle_services' . ($archived ? '' : ' WHERE archived = 0')));
    }

    /** Cria (id 0), renomeia ou arquiva um tipo de serviço, para todas as organizações. */
    public static function saveType(int $id, int $version, ?string $name): void
    {
        $old = $id ? Db::one('SELECT * FROM gf_vehicle_services WHERE id = ?', [$id]) ?? throw HttpError::notFound() : null;
        $std = $name === null ? $old['std'] : Categories::match(self::SERVICES, $name);
        try {
            if (!$old) {
                Db::run('INSERT INTO gf_vehicle_services (name, std) VALUES (?, ?)', [$std ?? $name, $std]);
            } elseif (Db::run('UPDATE gf_vehicle_services SET name = ?, std = ?, archived = ?, version = version + 1 WHERE id = ? AND version = ?',
                [$name === null ? $old['name'] : $std ?? $name, $std, $name === null ? 1 - $old['archived'] : $old['archived'], $id, $version])->rowCount() !== 1) {
                throw new UserError('Outra pessoa alterou este cadastro enquanto você editava. Confira os valores atuais e salve de novo.');
            }
        } catch (\PDOException $e) {
            throw ($e->errorInfo[1] ?? 0) === 1062 ? new UserError('Já existe um cadastro com este nome.') : $e;
        }
        Audit::log($name === null && !$old['archived'] ? 'sistema.servico_arquivado' : 'sistema.servico', Auth::user(), null, $name ?? $old['name']);
    }

    /** Nome digitado ou escolhido, como fica gravado: o padrão em português, se for um deles. @return array{name:string,std:?string,amount_cents:?int} */
    public static function item(string $name, array $known, ?int $cents): array
    {
        if ($name === '') {
            throw new UserError('Escolha o tipo.');
        }
        $std = Categories::match($known, $name);
        return ['name' => $std ?? $name, 'std' => $std, 'amount_cents' => $cents];
    }

    /** @param list<array<string,mixed>> $items @return list<array<string,mixed>> */
    private static function shown(array $items): array
    {
        return array_map(static fn (array $x): array => Categories::show($x, 'name', 'std'), $items);
    }

    /** Categoria dos gastos de veículo. Espaço de negócio não a tem de início, então ela nasce no primeiro gasto. */
    private static function category(int $ws): int
    {
        return Db::value("SELECT id FROM gf_categories WHERE workspace_id = ? AND type = 'despesa' AND (std = ? OR name = ?) ORDER BY std IS NULL LIMIT 1", [$ws, self::CATEGORY, self::CATEGORY])
            ?? Ledger::saveItem('categoria', $ws, 0, 0, ['type' => 'despesa', 'name' => self::CATEGORY, 'std' => self::CATEGORY]);
    }

    // ---------------------------------------------------------------- registros

    /** @return array<string,mixed> registro com fuels, services e entries */
    public static function log(int $ws, int $id): array
    {
        $l = Db::one('SELECT l.*, u.name AS updated_name FROM gf_vehicle_logs l LEFT JOIN gf_users u ON u.id = l.updated_by WHERE l.id = ? AND l.workspace_id = ? AND l.deleted_at IS NULL', [$id, $ws]) ?? throw HttpError::notFound();
        $l['fuels'] = Db::all('SELECT * FROM gf_vehicle_fuels WHERE log_id = ? ORDER BY volume_ml DESC, fuel', [$id]);
        $l['items'] = self::shown(Db::all('SELECT name, std, amount_cents FROM gf_vehicle_items WHERE log_id = ? ORDER BY name', [$id]));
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
        $fuels = $items = [];
        foreach (Db::all("SELECT f.* FROM gf_vehicle_fuels f JOIN gf_vehicle_logs l ON l.id = f.log_id WHERE $where ORDER BY f.volume_ml DESC, f.fuel", [$ws, $vehicle]) as $f) {
            $fuels[$f['log_id']][] = $f;
        }
        foreach (Db::all("SELECT x.* FROM gf_vehicle_items x JOIN gf_vehicle_logs l ON l.id = x.log_id WHERE $where ORDER BY x.name", [$ws, $vehicle]) as $s) {
            $items[$s['log_id']][] = Categories::show($s, 'name', 'std');
        }
        return array_map(static fn (array $l): array => $l + ['fuels' => $fuels[$l['id']] ?? [], 'items' => $items[$l['id']] ?? []],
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

    /** Gastos e quilômetros de um ano ou, com o ano vazio, de todos. @return array{abastecimento:int,manutencao:int,despesa:int,odometro:int,km:?int} */
    public static function year(array $logs, string $year): array
    {
        $out = ['abastecimento' => 0, 'manutencao' => 0, 'despesa' => 0, 'odometro' => 0, 'km' => null];
        $before = null;
        $in = [];
        foreach ($logs as $l) {
            $y = $year === '' ? '' : substr($l['date'], 0, 4);
            if ($y === $year) {
                $out[$l['kind']] += $l['amount_cents'];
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

    /** O que o registro foi, em uma linha: os combustíveis, os serviços ou a despesa. */
    public static function label(array $l): string
    {
        return match ($l['kind']) {
            'abastecimento' => implode(' + ', array_map(static fn (array $f): string => t(self::FUELS[$f['fuel']]) . (count($l['fuels']) > 1 ? ' ' . liters($f['volume_ml']) : ''), $l['fuels'])),
            'odometro' => t('Odômetro'),
            default => implode(', ', array_column($l['items'], 'name')),
        };
    }

    /**
     * Gráficos do veículo. Cada mês é um ponto; em mais de três anos, cada ano.
     *
     * @param int $months quantos meses, até o atual; 0 desde o primeiro registro
     * @return list<Chart>
     */
    public static function charts(array $logs, array $use, string $currency, int $months): array
    {
        $logs = array_values(array_filter($logs, static fn (array $l): bool => $l['kind'] !== 'odometro'));
        if (!$logs) {
            return [];
        }
        $now = Month::current();
        $first = Month::of($logs[0]['date']);
        $from = $months ? max($first, Month::add($now, 1 - $months)) : $first;
        $byYear = $from < Month::add($now, -35);
        $slots = [];
        for ($m = $from; $m <= $now; $m = Month::add($m, 1)) {
            $slots[substr($m, 0, $byYear ? 4 : 7)] ??= ['label' => $byYear ? substr($m, 0, 4) : Lang::short((int) substr($m, 5, 2)), 'name' => $byYear ? substr($m, 0, 4) : Month::label($m)];
        }
        $empty = array_fill_keys(array_keys($slots), 0);
        $cost = ['abastecimento' => $empty, 'manutencao' => $empty, 'despesa' => $empty];
        $run = $paid = [];
        foreach ($logs as $l) {
            $k = substr($l['date'], 0, $byYear ? 4 : 7);
            if (!isset($slots[$k])) {
                continue;
            }
            $cost[$l['kind']][$k] += $l['amount_cents'];
            if ($s = $use['segments'][$l['id']] ?? null) {
                $run[$k] = ['km' => ($run[$k]['km'] ?? 0) + $s['km'], 'ml' => ($run[$k]['ml'] ?? 0) + $s['ml']];
            }
            foreach ($l['fuels'] as $f) {
                $paid[$f['fuel']][$k] = ['cents' => ($paid[$f['fuel']][$k]['cents'] ?? 0) + $f['amount_cents'], 'ml' => ($paid[$f['fuel']][$k]['ml'] ?? 0) + $f['volume_ml']];
            }
        }
        $unit = 10 ** Currency::digits($currency);
        $symbol = Currency::symbol($currency);
        $axis = [array_column($slots, 'label'), array_column($slots, 'name')];
        $values = static fn (array $by): array => array_values(array_map(static fn (int $c): float => $c / $unit, $by));
        $at = static fn (array $by, \Closure $f): array => array_map(static fn (string|int $k): ?float => isset($by[$k]) ? $f($by[$k]) : null, array_keys($slots));
        $money = static fn (float $v): string => Money::format((int) round($v * $unit), $currency);
        $out = [];
        if (array_sum($cost['abastecimento'])) {
            $out[] = new Chart(t('Gasto com combustível ({moeda})', ['moeda' => $symbol]), ...$axis, series: [t('Combustível') => $values($cost['abastecimento'])], format: $money);
        }
        if (array_sum(array_map(array_sum(...), $cost))) {
            $out[] = new Chart(t('Todas as despesas ({moeda})', ['moeda' => $symbol]), ...$axis, series: [t('Abastecimento') => $values($cost['abastecimento']), t('Manutenção') => $values($cost['manutencao']), t('Outras despesas') => $values($cost['despesa'])], format: $money);
        }
        if ($run) {
            $out[] = new Chart(t('Consumo (km/l)'), ...$axis, series: [t('Consumo') => $at($run, static fn (array $s): float => $s['km'] * 1000 / $s['ml'])], format: static fn (float $v): string => Lang::number($v, 1) . ' km/l', line: true, tone: 'ink');
        }
        foreach (array_intersect_key(self::FUELS, $paid) as $k => $name) {
            $out[] = new Chart(t('Preço por litro, {combustivel} ({moeda})', ['combustivel' => mb_strtolower(t($name)), 'moeda' => $symbol]), ...$axis, series: [t($name) => $at($paid[$k], static fn (array $s): float => $s['cents'] * 1000 / $s['ml'] / $unit)],
                format: static fn (float $v): string => $symbol . ' ' . Lang::number($v, 3), line: true);
        }
        return $out;
    }

    /**
     * Quanto o etanol rende diante da gasolina neste veículo e os últimos preços pagos. Nulo se ele não usa os dois.
     *
     * @return array{ratio:?float,etanol:array{date:string,price:float},gasolina:array{date:string,price:float}}|null price é por litro
     */
    public static function flex(array $logs, array $use): ?array
    {
        $kml = $last = [];
        foreach ($use['fuels'] as $k => $s) {
            $k = explode('_', $k)[0];
            $kml[$k] = ['km' => ($kml[$k]['km'] ?? 0) + $s['km'], 'ml' => ($kml[$k]['ml'] ?? 0) + $s['ml']];
        }
        foreach ($logs as $l) {
            foreach ($l['fuels'] as $f) {
                $last[explode('_', $f['fuel'])[0]] = ['date' => $l['date'], 'price' => $f['amount_cents'] * 1000 / $f['volume_ml']];
            }
        }
        if (!isset($last['etanol'], $last['gasolina'])) {
            return null;
        }
        $ratio = isset($kml['etanol'], $kml['gasolina']) ? ($kml['etanol']['km'] / $kml['etanol']['ml']) / ($kml['gasolina']['km'] / $kml['gasolina']['ml']) : null;
        return ['ratio' => $ratio, 'etanol' => $last['etanol'], 'gasolina' => $last['gasolina']];
    }

    // ---------------------------------------------------------------- gravação

    /** Cria (id 0) ou altera um registro e os lançamentos dele. @return int id do veículo */
    public static function saveLog(int $ws, string $kind, int $vehicle, int $id, int $version): int
    {
        return Db::tx(static function () use ($ws, $kind, $vehicle, $id, $version): int {
            if (!$id) {
                Once::take('veiculos', ['e' => $ws, 'v' => $vehicle]);
            }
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
            if (in_array($kind, ['abastecimento', 'odometro'], true) || Request::text('odometer') !== '') {
                $d['odometer'] = self::odometer(Request::text('odometer'));
                self::checkOdometer($v['id'], $id, $date, $d['odometer']);
            }
            $fuels = $items = [];
            if ($kind === 'abastecimento') {
                $fuels = self::readFuels($v);
                $d['amount_cents'] = array_sum(array_column($fuels, 'amount_cents'));
                $d['full_tank'] = (int) (Request::raw('full') === '1');
                $d['missed'] = (int) (Request::raw('missed') === '1');
            } elseif ($kind === 'manutencao') {
                [$items, $d['amount_cents']] = self::readServices($v['currency']);
            } elseif ($kind === 'despesa') {
                $d['amount_cents'] = Money::parse(Request::text('total'), $v['currency']);
                $items = [self::item(Request::text('expense') === 'outra' ? Request::name('expense_name', 'o nome da despesa', 60) : Request::text('expense'), self::EXPENSES, null)];
            }
            if ($old) {
                $set = implode(', ', array_map(static fn (string $c): string => "$c = ?", array_keys($d)));
                if (Db::run("UPDATE gf_vehicle_logs SET $set, updated_by = ?, updated_at = UTC_TIMESTAMP(), version = version + 1 WHERE id = ? AND workspace_id = ? AND version = ? AND deleted_at IS NULL",
                    [...array_values($d), Session::userId(), $id, $ws, $version])->rowCount() !== 1) {
                    throw new UserError('Outra pessoa alterou este registro enquanto você editava. Nada foi gravado. Abra o registro de novo para ver os valores atuais.');
                }
                Db::run('DELETE FROM gf_vehicle_fuels WHERE log_id = ?', [$id]);
                Db::run('DELETE FROM gf_vehicle_items WHERE log_id = ?', [$id]);
            } else {
                $d += ['workspace_id' => $ws, 'vehicle_id' => $v['id'], 'updated_by' => Session::userId()];
                Db::run('INSERT INTO gf_vehicle_logs (' . implode(', ', array_keys($d)) . ', updated_at) VALUES (' . str_repeat('?, ', count($d)) . 'UTC_TIMESTAMP())', array_values($d));
            }
            $log = $id ?: Db::id();
            foreach ($fuels as $f) {
                Db::run('INSERT INTO gf_vehicle_fuels (log_id, fuel, volume_ml, amount_cents) VALUES (?, ?, ?, ?)', [$log, $f['fuel'], $f['volume_ml'], $f['amount_cents']]);
            }
            foreach ($items as $x) {
                Db::run('INSERT INTO gf_vehicle_items (log_id, name, std, amount_cents) VALUES (?, ?, ?, ?)', [$log, $x['name'], $x['std'], $x['amount_cents']]);
            }
            self::post($ws, $log, $old['entries'] ?? [], $d['amount_cents'], $v['currency']);
            if (!$old && $items) {
                Reminders::settle($ws, $v['id'], $log, $date, $d['odometer'], $items, Request::int('reminder'));
            }
            Audit::log($old ? 'veiculo.registro_alterado' : 'veiculo.registro_criado', Auth::user(), $ws, ($old ? self::describe($old, $v) . ' → ' : '') . self::describe($d, $v));
            return $v['id'];
        });
    }

    /** Maior odômetro registrado. */
    public static function km(int $vehicle): ?int
    {
        return Db::value('SELECT MAX(odometer) FROM gf_vehicle_logs WHERE vehicle_id = ? AND deleted_at IS NULL', [$vehicle]);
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
            if ($i > 1 && $fuel === '' && Request::text("liters$i") . Request::text("unit$i") . Request::text("value$i") === '') {
                continue;
            }
            if (!isset(self::FUELS[$fuel])) {
                throw new UserError('Escolha o combustível.');
            }
            if (isset($out[$fuel])) {
                throw new UserError('O mesmo combustível está duas vezes. Junte os litros e os valores.');
            }
            [$ml, $cents] = self::fuelValues($i, $v['currency']);
            $out[$fuel] = ['fuel' => $fuel, 'volume_ml' => $ml, 'amount_cents' => $cents];
        }
        // A folga cobre o gargalo do tanque, que sempre aceita um pouco mais do que a capacidade informada.
        if (array_sum(array_column($out, 'volume_ml')) > $v['tank_ml'] * 1.2) {
            throw new UserError('São mais litros do que cabem no tanque, que é de {litros} litros. Confira os litros ou a capacidade no cadastro do veículo.', ['litros' => Lang::number(round($v['tank_ml'] / 1000))]);
        }
        return array_values($out);
    }

    /** Serviços marcados na lista e os digitados em "Outro", que valem só nesta nota. @return array{list<array{name:string,std:?string,amount_cents:?int}>,int} itens e total */
    private static function readServices(string $currency): array
    {
        $value = static fn (string $k): ?int => Request::text($k) === '' ? null : Money::parse(Request::text($k), $currency, false, true);
        $out = [];
        $add = static function (array $x) use (&$out): void {
            $k = Categories::fold($x['name']);
            if (isset($out[$k])) {
                throw new UserError('O serviço {nome} está duas vezes na nota.', ['nome' => Lang::text($x['name'])]);
            }
            $out[$k] = $x;
        };
        foreach (self::types() as $s) {
            if (Request::raw("service{$s['id']}") === '1') {
                $add(['name' => $s['std'] ?? $s['name'], 'std' => $s['std'], 'amount_cents' => $value("price{$s['id']}")]);
            }
        }
        for ($i = 1; $i <= 60 && (isset($_POST["other$i"]) || isset($_POST["other_price$i"])); $i++) {
            if (Request::text("other$i") !== '') {
                $add(self::item(Request::name("other$i", 'o nome do serviço', 60), self::SERVICES, $value("other_price$i")));
            } elseif (Request::text("other_price$i") !== '') {
                throw new UserError('Escreva o nome do outro serviço.');
            }
        }
        if (!$out) {
            throw new UserError('Escolha pelo menos um serviço.');
        }
        $cents = array_column($out, 'amount_cents');
        $sum = array_sum($cents);
        $total = $value('total');
        if ($total === null) {
            if (in_array(null, $cents, true)) {
                throw new UserError('Informe o total da nota ou o valor de cada serviço.');
            }
            $total = $sum;
        }
        if ($sum > $total || ($sum !== $total && !in_array(null, $cents, true))) {
            throw new UserError('Os valores dos serviços somam {soma}, e o total da nota é {total}. Confira os dois.', ['soma' => Money::format($sum, $currency), 'total' => Money::format($total, $currency)]);
        }
        return [array_values($out), $total];
    }

    /**
     * Põe os lançamentos do registro iguais ao formulário: aproveita os que existem, cria os que faltam e tira os que
     * sobram. Sem valor, ou com "não lançar nas contas", o registro fica sem lançamento.
     *
     * @param list<array<string,mixed>> $old
     */
    private static function post(int $ws, int $log, array $old, int $cents, string $currency): void
    {
        $rows = [];
        if ($cents > 0 && Request::raw('outside') !== '1') {
            // A conferência dos campos é a mesma dos lançamentos.
            $_POST['description'] = t('Veículos');
            $_POST['category'] = (string) $category = self::category($ws);
            $_POST['amount'] = Money::plain($cents, $currency);
            $d = Ledger::read($ws, 'despesa', ['category_id' => $category] + ($old[0] ?? []));
            if (Ledger::currency($d) !== $currency || ($d['account_id'] !== null && Voucher::is(Ledger::item('conta', $ws, $d['account_id'])))) {
                throw new UserError('Escolha uma conta ou um cartão em {moeda}, a moeda deste veículo.', ['moeda' => $currency]);
            }
            $parts = $d['card_id'] === null ? 1 : max(1, Request::int('parts'));
            if ($parts > 99 || $cents < $parts) {
                throw new UserError('Confira o número de parcelas.');
            }
            $group = $parts > 1 ? $old[0]['group_key'] ?? bin2hex(random_bytes(8)) : null;
            foreach (Money::split($cents, $parts) as $i => $x) {
                $rows[] = ['amount_cents' => $x, 'invoice_month' => $d['invoice_month'] === null ? null : Month::installment($d['invoice_month'], $i),
                    'group_key' => $group, 'part' => $group ? $i + 1 : null, 'parts' => $group ? $parts : null] + $d;
            }
        }
        if (Request::raw(self::AGREED) !== '1' && ($paid = self::paidInvoices($ws, $old, $rows))) {
            throw new AskFirst('Esta mudança mexe em faturas que já têm pagamento: {lista}. O que ficar pago a mais abate a fatura seguinte, e o que faltar volta a ficar em aberto. Nada foi gravado. Para salvar assim mesmo, marque a confirmação no fim da página.', ['lista' => implode('; ', $paid)]);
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

    /**
     * Faturas com algum pagamento que mudariam de valor. Como a soma das parcelas é sempre o valor do registro, aqui não
     * dá para pular as que já foram pagas, como nas compras parceladas.
     *
     * @param list<array<string,mixed>> $old lançamentos de hoje
     * @param list<array<string,mixed>> $new como vão ficar
     * @return list<string> cartão e mês, para mostrar
     */
    private static function paidInvoices(int $ws, array $old, array $new): array
    {
        $sums = [];
        foreach ([-1 => $old, 1 => $old ? $new : []] as $sign => $rows) {
            foreach ($rows as $r) {
                if ($r['card_id'] !== null) {
                    $sums[$r['card_id']][$r['invoice_month']] = ($sums[$r['card_id']][$r['invoice_month']] ?? 0) + $sign * $r['amount_cents'];
                }
            }
        }
        ksort($sums);
        $out = [];
        foreach ($sums as $id => $months) {
            $card = Ledger::item('cartao', $ws, $id, true);
            ksort($months);
            foreach (array_keys(array_filter($months)) as $m) {
                if (Ledger::hasPayment($id, $m)) {
                    $out[] = "{$card['name']}, " . Month::label($m);
                }
            }
        }
        return $out;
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
            Reminders::reopen($ws, $id);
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
            foreach (Db::all('SELECT account_id, to_account_id, card_id, date FROM gf_entries WHERE workspace_id = ? AND vehicle_log_id = ? AND deleted_at IS NOT NULL', [$ws, $id]) as $e) {
                Ledger::ready($ws, $e);
            }
            Db::run('UPDATE gf_vehicle_logs SET deleted_at = NULL, updated_by = ?, updated_at = UTC_TIMESTAMP(), version = version + 1 WHERE id = ?', [Session::userId(), $id]);
            Db::run('UPDATE gf_entries SET deleted_at = NULL, updated_by = ?, updated_at = UTC_TIMESTAMP(), version = version + 1 WHERE workspace_id = ? AND vehicle_log_id = ? AND deleted_at IS NOT NULL', [Session::userId(), $ws, $id]);
            Reminders::settle($ws, $v['id'], $id, $l['date'], $l['odometer'], Db::all('SELECT name, std FROM gf_vehicle_items WHERE log_id = ?', [$id]), 0);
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
            && !Db::value('SELECT 1 FROM gf_vehicle_items x JOIN gf_vehicle_logs l ON l.id = x.log_id WHERE l.workspace_id = ? GROUP BY l.id, l.amount_cents HAVING SUM(x.amount_cents) > l.amount_cents LIMIT 1', [$ws])
            && array_all(Db::all('SELECT x.std FROM gf_vehicle_items x JOIN gf_vehicle_logs l ON l.id = x.log_id WHERE l.workspace_id = ? AND x.std IS NOT NULL UNION SELECT std FROM gf_vehicle_reminders WHERE workspace_id = ? AND std IS NOT NULL', [$ws, $ws]),
                static fn (array $s): bool => in_array($s['std'], [...self::SERVICES, ...self::EXPENSES], true));
    }
}
