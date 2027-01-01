<?php
declare(strict_types=1);

namespace Gf\Controllers;

use Gf\{HttpError, RateLimit, Request, Session};

/** Atende o script das páginas: página aberta, página fechada, tempo restante e renovação da sessão. */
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

    public function time(): void
    {
        header('Content-Type: application/json');
        echo json_encode(['resta' => Session::secondsLeft(), 'renova' => Session::renewable()], JSON_THROW_ON_ERROR);
    }

    public function extend(): void
    {
        RateLimit::hit('renovar:' . Session::userId(), 60, 3600);
        Session::extend();
        $this->time();
    }

    private function page(): string
    {
        RateLimit::hit('pagina:' . Session::userId(), 6000, 3600);
        $p = Request::raw('pagina');
        return preg_match('/^[0-9a-f]{32}$/D', $p) ? $p : throw new HttpError(400, 'Pedido inválido.');
    }
}
