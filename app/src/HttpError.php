<?php
declare(strict_types=1);

namespace Gf;

final class HttpError extends \RuntimeException
{
    public function __construct(public readonly int $status, string $message)
    {
        parent::__construct(t($message));
    }

    public static function notFound(): self
    {
        return new self(404, 'Página não encontrada.');
    }
}
