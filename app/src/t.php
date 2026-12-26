<?php
declare(strict_types=1);

/** Texto na língua da pessoa. O português é a própria chave; inglês e espanhol ficam em app/textos.php. */
function t(string $text, array $args = []): string
{
    return Gf\Lang::text($text, $args);
}
