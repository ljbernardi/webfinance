<?php
declare(strict_types=1);

namespace Gf;

/** Erro de preenchimento ou de regra, com mensagem segura para mostrar à pessoa. */
final class UserError extends \RuntimeException
{
    /** @param array<string,scalar|null> $args */
    public function __construct(string $message, array $args = [])
    {
        parent::__construct(t($message, $args));
    }
}
