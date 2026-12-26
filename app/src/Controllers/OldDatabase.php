<?php
declare(strict_types=1);

namespace Gf\Controllers;

final class OldDatabase extends \RuntimeException
{
    /** @param array<string,scalar|null> $args */
    public function __construct(string $message, array $args = [])
    {
        parent::__construct(t($message, $args));
    }
}
