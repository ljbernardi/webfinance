<?php
declare(strict_types=1);

namespace Gf;

/** Lembretes de manutenção por data, por quilometragem ou pelos dois: vale o que chegar primeiro. */
final class Reminders
{
    /** Antecedência do aviso. */
    private const int DAYS = 15;
    private const int KM = 500;

    private const string FROM = ' FROM gf_vehicle_reminders r JOIN gf_vehicles v ON v.id = r.vehicle_id AND v.archived = 0 JOIN gf_workspaces w ON w.id = r.workspace_id JOIN gf_orgs o ON o.id = w.org_id AND o.suspended_at IS NULL';
    private const string ODOMETER = '(SELECT MAX(l.odometer) FROM gf_vehicle_logs l WHERE l.vehicle_id = r.vehicle_id AND l.deleted_at IS NULL)';
    /** 0: ainda longe; 1: chegando; 2: atrasada. Os dois ? são a data de hoje. O último dia ainda não é atraso. */
    private const string LEVEL = 'IF(r.due_date < ? OR ' . self::ODOMETER . ' > r.due_km, 2, IF(r.due_date <= ? + INTERVAL ' . self::DAYS . ' DAY OR ' . self::ODOMETER . ' + ' . self::KM . ' >= r.due_km, 1, 0))';
    private const string WAITING = ' r.done = 0 AND r.mail = 1 AND (r.mail_failed_at IS NULL OR r.mail_failed_at < UTC_TIMESTAMP() - INTERVAL 1 HOUR)';
    private const string COLUMNS = 'SELECT r.*, v.name AS vehicle, w.name AS space, ' . self::ODOMETER . ' AS km, ' . self::LEVEL . ' AS level';

    /** @param list<array<string,mixed>> $rows @return list<array<string,mixed>> */
    private static function sorted(array $rows): array
    {
        $rows = array_map(static fn (array $r): array => Categories::show($r, 'name', 'std'), $rows);
        usort($rows, static fn (array $a, array $b): int => [$b['level'], $a['due_date'] ?? '9999', $a['due_km'] ?? PHP_INT_MAX, $a['id']] <=> [$a['level'], $b['due_date'] ?? '9999', $b['due_km'] ?? PHP_INT_MAX, $b['id']]);
        return $rows;
    }

    /** O que a pessoa conectada precisa ver: chegando ou atrasada, em um espaço ou em todos em que ela entra. @return list<array<string,mixed>> */
    public static function alerts(?int $ws = null): array
    {
        $t = Month::today();
        return self::sorted(Db::all(self::COLUMNS . ", IF(g.admin = 1, 'admin', m.role) AS role" . self::FROM . '
            JOIN gf_org_members g ON g.org_id = w.org_id AND g.user_id = ? LEFT JOIN gf_members m ON m.workspace_id = w.id AND m.user_id = g.user_id
            WHERE r.done = 0 AND (g.admin = 1 OR m.user_id IS NOT NULL)' . ($ws === null ? '' : ' AND r.workspace_id = ?') . ' HAVING level > 0', [$t, $t, Session::userId(), ...($ws === null ? [] : [$ws])]));
    }

    /** Lembretes abertos de um veículo, mesmo arquivado. @return list<array<string,mixed>> */
    public static function of(int $ws, int $vehicle): array
    {
        $t = Month::today();
        return self::sorted(Db::all(self::COLUMNS . str_replace(' AND v.archived = 0', '', self::FROM) . ' WHERE r.workspace_id = ? AND r.vehicle_id = ? AND r.done = 0', [$t, $t, $ws, $vehicle]));
    }

    /** @return array<string,mixed> */
    public static function one(int $ws, int $id): array
    {
        return Categories::show(Db::one('SELECT * FROM gf_vehicle_reminders WHERE id = ? AND workspace_id = ? AND done = 0', [$id, $ws]) ?? throw HttpError::notFound(), 'name', 'std');
    }

    /** Nomes oferecidos no formulário, no idioma da pessoa. @return list<string> */
    public static function names(): array
    {
        return [...array_column(Vehicles::types(), 'name'), ...array_map(t(...), Vehicles::EXPENSES)];
    }

    // ---------------------------------------------------------------- textos

    /** @param array<string,mixed> $r */
    public static function when(array $r): string
    {
        return implode(t(' ou '), array_filter([$r['due_date'] === null ? '' : ($r['due_date'] === Month::today() ? t('hoje') : Lang::date($r['due_date'])),
            $r['due_km'] === null ? '' : Lang::number($r['due_km']) . ' km' . ($r['km'] === null ? '' : ' (' . ($r['km'] > $r['due_km'] ? t('passou {n} km', ['n' => Lang::number($r['km'] - $r['due_km'])]) : t('faltam {n} km', ['n' => Lang::number($r['due_km'] - $r['km'])])) . ')')]));
    }

    /** @param array<string,mixed> $r */
    public static function repeats(array $r): string
    {
        return implode(t(' ou '), array_filter([$r['every_months'] === null ? '' : t($r['every_months'] === 1 ? 'todo mês' : 'a cada {n} meses', ['n' => $r['every_months']]), $r['every_km'] === null ? '' : t('a cada {n} km', ['n' => Lang::number($r['every_km'])])])) ?: t('uma vez');
    }

    /** Endereço do cadastro já com o veículo e o serviço. @return array{string,array<string,scalar>} */
    private static function target(array $r): array
    {
        return ['veiculo.registro', ['e' => $r['workspace_id'], 'v' => $r['vehicle_id'], 'tipo' => in_array($r['std'], Vehicles::EXPENSES, true) ? 'despesa' : 'manutencao', 'lembrete' => $r['id']]];
    }

    /** Pronto para um href. */
    public static function link(array $r): string
    {
        return htmlspecialchars(App::url(...self::target($r)), ENT_QUOTES, 'UTF-8');
    }

    // ---------------------------------------------------------------- gravação

    /** @param array<string,mixed> $v @param array<string,mixed>|null $old */
    public static function save(int $ws, array $v, ?array $old, int $version): void
    {
        $name = Request::text('what') === 'outro' ? Request::name('what_name', 'o nome do serviço', 60) : Request::text('what');
        ['name' => $name, 'std' => $std] = Vehicles::item($name, [...Vehicles::SERVICES, ...Vehicles::EXPENSES], null);
        $number = static function (string $k, int $max, string $error): ?int {
            if (Request::text($k) === '') {
                return null;
            }
            $n = Vehicles::odometer(Request::text($k));
            return $n >= 1 && $n <= $max ? $n : throw new UserError($error);
        };
        $d = ['name' => $name, 'std' => $std, 'due_date' => Request::text('due_date') === '' ? null : Month::date(Request::text('due_date')), 'due_km' => $number('due_km', 9_999_999, 'Confira a quilometragem do lembrete.'),
            'every_months' => $number('every_months', 240, 'A repetição pode ser de 1 a 240 meses.'), 'every_km' => $number('every_km', 1_000_000, 'A repetição pode ser de 1 a 1.000.000 de quilômetros.'), 'mail' => (int) (Request::raw('mail') === '1')];
        // Sem a primeira data ou quilometragem, a repetição conta a partir de agora.
        $d['due_date'] ??= $d['every_months'] === null ? null : self::later(Month::today(), $d['every_months']);
        $km = Vehicles::km($v['id']);
        $d['due_km'] ??= $d['every_km'] === null || $km === null ? null : min(9_999_999, $km + $d['every_km']);
        if ($d['due_date'] === null && $d['due_km'] === null) {
            throw new UserError('Informe a data ou a quilometragem do lembrete.');
        }
        Db::tx(static function () use ($ws, $v, $old, $version, $d): void {
            if ($old) {
                $d['mailed'] = $old['due_date'] === $d['due_date'] && $old['due_km'] === $d['due_km'] ? $old['mailed'] : 0;
                $set = implode(', ', array_map(static fn (string $c): string => "$c = ?", array_keys($d)));
                if (Db::run("UPDATE gf_vehicle_reminders SET $set, last_log_id = NULL, updated_by = ?, updated_at = UTC_TIMESTAMP(), version = version + 1 WHERE id = ? AND workspace_id = ? AND version = ?", [...array_values($d), Session::userId(), $old['id'], $ws, $version])->rowCount() !== 1) {
                    throw new UserError('Outra pessoa alterou este cadastro enquanto você editava. Confira os valores atuais e salve de novo.');
                }
            } else {
                Once::take('veiculos', ['e' => $ws, 'v' => $v['id']]);
                $d += ['workspace_id' => $ws, 'vehicle_id' => $v['id'], 'created_on' => Month::today(), 'updated_by' => Session::userId()];
                Db::run('INSERT INTO gf_vehicle_reminders (' . implode(', ', array_keys($d)) . ', updated_at) VALUES (' . str_repeat('?, ', count($d)) . 'UTC_TIMESTAMP())', array_values($d));
            }
            Audit::log($old ? 'veiculo.lembrete_alterado' : 'veiculo.lembrete_criado', Auth::user(), $ws, "{$v['name']}, " . Lang::text($d['name']));
        });
    }

    /** @param array<string,mixed> $r */
    public static function delete(int $ws, array $r): void
    {
        Db::tx(static function () use ($ws, $r): void {
            Db::run('DELETE FROM gf_vehicle_reminders WHERE id = ? AND workspace_id = ?', [$r['id'], $ws]);
            Audit::log('veiculo.lembrete_excluido', Auth::user(), $ws, $r['name']);
        });
    }

    /** Mesmo dia, meses depois, recuando para o último dia de um mês mais curto. */
    private static function later(string $date, int $months): string
    {
        return Month::day(Month::add(Month::of($date), $months), (int) substr($date, 8, 2));
    }

    /**
     * Dá baixa nos lembretes dos serviços de um registro novo: os que repetem passam para a próxima vez, os outros
     * terminam. Um registro antigo, lançado só para o histórico, não mexe neles. Chame dentro de Db::tx, com o veículo travado.
     *
     * @param list<array{name:string,std:?string}> $items
     * @param int $chosen lembrete de onde a pessoa veio
     */
    public static function settle(int $ws, int $vehicle, int $log, string $date, ?int $km, array $items, int $chosen): void
    {
        $names = array_map(static fn (array $i): string => Categories::fold($i['name']), $items);
        foreach (Db::all('SELECT * FROM gf_vehicle_reminders WHERE workspace_id = ? AND vehicle_id = ? AND done = 0 FOR UPDATE', [$ws, $vehicle]) as $r) {
            if ($r['id'] !== $chosen && (!in_array(Categories::fold($r['name']), $names, true) || $date < $r['created_on'])) {
                continue;
            }
            $km ??= Vehicles::km($vehicle);
            $nextDate = $r['every_months'] === null ? null : max((string) $r['due_date'], self::later($date, $r['every_months']));
            $nextKm = $r['every_km'] === null || ($km === null && $r['due_km'] === null) ? null : min(9_999_999, max((int) $r['due_km'], ($km ?? $r['due_km']) + $r['every_km']));
            $done = $nextDate === null && $nextKm === null;
            Db::run('UPDATE gf_vehicle_reminders SET last_log_id = ?, last_date = due_date, last_km = due_km, due_date = ?, due_km = ?, done = ?, mailed = 0, updated_at = UTC_TIMESTAMP(), version = version + 1 WHERE id = ?',
                [$log, $done ? $r['due_date'] : $nextDate, $done ? $r['due_km'] : $nextKm, (int) $done, $r['id']]);
        }
    }

    /** O registro foi excluído: o lembrete volta a como estava antes dele. */
    public static function reopen(int $ws, int $log): void
    {
        Db::run('UPDATE gf_vehicle_reminders SET due_date = last_date, due_km = last_km, done = 0, last_log_id = NULL, mailed = 0, updated_at = UTC_TIMESTAMP(), version = version + 1 WHERE workspace_id = ? AND last_log_id = ?', [$ws, $log]);
    }

    // ---------------------------------------------------------------- e-mail

    /** Espaço com aviso a mandar: um quando está chegando e outro quando atrasa. */
    public static function due(): ?int
    {
        $t = Month::today();
        return Mailer::enabled() ? Db::value('SELECT r.workspace_id' . self::FROM . ' WHERE' . self::WAITING . ' AND r.mailed < ' . self::LEVEL . ' ORDER BY r.workspace_id LIMIT 1', [$t, $t]) : null;
    }

    /** Uma mensagem por espaço, para quem pode registrar a manutenção. */
    public static function run(int $max): void
    {
        $t = Month::today();
        for ($n = 0; $n < $max && ($ws = self::due()) !== null; $n++) {
            $mine = [];
            foreach (Db::all(self::COLUMNS . self::FROM . ' WHERE r.workspace_id = ? AND' . self::WAITING . ' HAVING level > r.mailed', [$t, $t, $ws]) as $r) {
                // Dois pedidos ao mesmo tempo não mandam em dobro.
                if (Db::run('UPDATE gf_vehicle_reminders SET mailed = ?, mail_failed_at = NULL WHERE id = ? AND mailed = ?', [$r['level'], $r['id'], $r['mailed']])->rowCount() === 1) {
                    $mine[] = $r;
                }
            }
            if ($mine && !self::send($ws, $mine)) {
                foreach ($mine as $r) {
                    Db::run('UPDATE gf_vehicle_reminders SET mailed = ?, mail_failed_at = UTC_TIMESTAMP() WHERE id = ? AND mailed = ?', [$r['mailed'], $r['id'], $r['level']]);
                }
            }
        }
    }

    /** Falso se ninguém recebeu. @param list<array<string,mixed>> $rows */
    private static function send(int $ws, array $rows): bool
    {
        $lang = Lang::now();
        $sent = [];
        foreach (Workspaces::people($ws) as $p) {
            if ($p['role'] === 'leitor') {
                continue;
            }
            Lang::use($p['lang']);
            $text = [t('Manutenções no espaço "{nome}":', ['nome' => $rows[0]['space']])];
            foreach (self::sorted($rows) as $r) {
                $text[] = t($r['level'] === 2 ? 'ATRASADA: {veiculo}, {servico}, {quando}.' : '{veiculo}, {servico}, {quando}.', ['veiculo' => $r['vehicle'], 'servico' => $r['name'], 'quando' => self::when($r)])
                    . "\n" . t('Registrar:') . ' ' . App::fullUrl(...self::target($r));
            }
            $text[] = t('Para não receber mais, abra o lembrete em Veículos e desmarque o aviso por e-mail.');
            $sent[] = Mailer::send($p['email'], t(max(array_column($rows, 'level')) === 2 ? 'Manutenção de veículo atrasada' : 'Manutenção de veículo chegando'), implode("\n\n", $text));
        }
        Lang::use($lang);
        return !$sent || in_array(true, $sent, true);
    }
}
