<?php
declare(strict_types=1);

namespace Gf;

/** Manda toda semana o selo da auditoria a quem administra cada organização, com o carimbo de tempo mais novo em anexo, para haver uma cópia fora do servidor. */
final class SealMail
{
    private const string DUE = 'o.seal_mail = 1 AND o.suspended_at IS NULL AND o.deleted_at IS NULL AND (o.seal_at IS NULL OR o.seal_at < UTC_TIMESTAMP() - INTERVAL 7 DAY)';

    public static function due(): ?int
    {
        return Mailer::enabled() ? Db::value('SELECT o.id FROM gf_orgs o WHERE ' . self::DUE . ' ORDER BY o.id LIMIT 1') : null;
    }

    public static function run(int $max): void
    {
        for ($n = 0; $n < $max && ($id = self::due()) !== null; $n++) {
            // Dois pedidos ao mesmo tempo não mandam em dobro.
            if (Db::run('UPDATE gf_orgs o SET o.seal_at = UTC_TIMESTAMP() WHERE o.id = ? AND ' . self::DUE, [$id])->rowCount() !== 1) {
                continue;
            }
            self::send($id, Db::all('SELECT u.email, u.lang FROM gf_users u JOIN gf_org_members g ON g.user_id = u.id WHERE g.org_id = ? AND g.admin = 1', [$id]),
                'Para não receber mais, desligue o envio na página da organização.');
        }
    }

    /** Manda agora só a quem pediu, sem mudar o dia do próximo envio semanal. */
    public static function now(int $org, array $user): bool
    {
        return self::send($org, [$user], 'Você pediu este envio na página da organização. Ele não muda o envio semanal.');
    }

    /** @param list<array{email:string,lang:string}> $to */
    private static function send(int $id, array $to, string $end): bool
    {
        require_once dirname(__DIR__) . '/views/helpers.php';
        $lang = Lang::now();
        $v = Audit::verify($id);
        $s = $v['ok'] ? Stamp::last($id) : null;
        $file = $s ? Stamp::file($id, $s['seq'], $s['token']) : null;
        $name = Db::value('SELECT name FROM gf_orgs WHERE id = ?', [$id]);
        $sent = true;
        foreach ($to as $u) {
            Lang::use($u['lang']);
            $text = $v['ok']
                ? [t('Este é o selo da auditoria de "{nome}", com {n} registros. Guarde esta mensagem.', ['nome' => $name, 'n' => Lang::number($v['seq'])]), Audit::seal($id, $v),
                    t('Para conferir no futuro, abra Organização > Auditoria e cole o código em "Conferir um selo". Se algum registro até aqui for alterado ou apagado, ele deixa de bater.')]
                : [t('A verificação da auditoria de "{nome}" encontrou um problema no registro nº {n}: {motivo}', ['nome' => $name, 'n' => $v['broken'] ?? '?', 'motivo' => t($v['reason'])]),
                    t('Abra Organização > Auditoria para ver os detalhes e compare com os selos que você já recebeu.')];
            if ($s) {
                array_push($text, t('Em anexo vai o carimbo de tempo de {data}, assinado por um serviço externo. Ele prova que os registros até o nº {n} já existiam assim nesse dia. Guarde o arquivo junto com o código que ele assinou:', ['data' => when($s['at']), 'n' => Lang::number($s['seq'])]), $s['seal']);
            }
            $sent = Mailer::send($u['email'], $v['ok'] ? t('Selo da auditoria') : t('Problema na auditoria'), implode("\n\n", [...$text, t($end)]), $file) && $sent;
        }
        Lang::use($lang);
        return $sent;
    }
}
