<?php
declare(strict_types=1);

namespace Gf;

/** A mudança é permitida, mas mexe em faturas que já têm pagamento, e a pessoa precisa confirmar antes. */
final class AskFirst extends \RuntimeException
{
    /** Campo do formulário com a confirmação. */
    public const string FIELD = 'faturas_pagas';

    /** @param string $list cartão e mês de cada fatura */
    private function __construct(public readonly string $list)
    {
        parent::__construct(t('Esta mudança mexe em faturas que já têm pagamento: {lista}. O que ficar pago a mais abate a fatura seguinte, e o que faltar volta a ficar em aberto. Nada foi gravado. Para salvar assim mesmo, marque a confirmação no fim da página.', ['lista' => $list]));
    }

    /**
     * Para a gravação se alguma fatura com pagamento muda de valor e a pessoa ainda não confirmou. Chame dentro de
     * Db::tx, com a versão já conferida.
     *
     * @param list<array<string,mixed>> $old lançamentos de hoje
     * @param list<array<string,mixed>> $new como vão ficar; vazio em uma exclusão
     */
    public static function check(int $ws, array $old, array $new): void
    {
        if (Request::raw(self::FIELD) !== '1' && ($list = Ledger::paidChanges($ws, $old, $new))) {
            throw new self(implode('; ', $list));
        }
    }
}
