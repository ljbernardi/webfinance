<?php
declare(strict_types=1);

// E-mails comparados letra por letra. Antes, o banco tratava "é" e "e" como iguais. Os endereços já são gravados em minúsculas.
return [
    'UPDATE gf_users SET email = LOWER(email)',
    'ALTER TABLE gf_users MODIFY email VARCHAR(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL',
];
