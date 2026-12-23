<?php
declare(strict_types=1);

namespace Gf\Controllers;

use Gf\{HttpError, RateLimit, Request, Session};

/** Recebe do navegador o aviso de página aberta e de página fechada. */
final class TabController
{
    public function open(): void
    {
        Session::pageOpened($this->page());
        http_response_code(204);
    }

    public function close(): void
    {
        Session::pageClosed($this->page());
        http_response_code(204);
    }

    private function page(): string
    {
        RateLimit::hit('pagina:' . Session::userId(), 6000, 3600);
        $p = Request::raw('pagina');
        return preg_match('/^[0-9a-f]{32}$/D', $p) ? $p : throw new HttpError(400, 'Pedido inválido.');
    }
}
