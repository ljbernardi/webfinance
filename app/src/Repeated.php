<?php
declare(strict_types=1);

namespace Gf;

/** O mesmo envio de um formulário chegou de novo. Nada é gravado, e a pessoa vai para onde o primeiro a levaria. */
final class Repeated extends \RuntimeException
{
    /** @param array<string,scalar> $q */
    public function __construct(public readonly string $route, public readonly array $q)
    {
        parent::__construct('envio repetido');
    }
}
