<?php
declare(strict_types=1);

// Vale-alimentação: uma conta pré-paga, com o depósito mensal guardado em gf_recurring. Nada do que já existe muda.
return [
    "ALTER TABLE gf_accounts MODIFY kind ENUM('corrente','poupanca','dinheiro','outra','carteira','cripto','vale') NOT NULL",
];
