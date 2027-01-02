<?php
declare(strict_types=1);

// Índice pelo mês da fatura, para o relatório e os totais de um mês não lerem todos os lançamentos do espaço. Nenhum dado muda.
return [
    'ALTER TABLE gf_entries ADD KEY IF NOT EXISTS gf_entries_invoice (workspace_id, invoice_month)',
];
