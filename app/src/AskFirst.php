<?php
declare(strict_types=1);

namespace Gf;

/** A mudança é permitida, mas tem uma consequência que a pessoa precisa confirmar antes. A mensagem pode ir para a tela. */
final class AskFirst extends \RuntimeException
{
    /** @param array<string,scalar|null> $args */
    public function __construct(string $message, array $args = [])
    {
        parent::__construct(t($message, $args));
    }
}
