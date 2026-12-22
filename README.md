# Gerenciador financeiro web

Controle de finanças de casa ou de um pequeno negócio, para duas ou mais pessoas ao mesmo tempo. Feito em PHP e MariaDB para hospedagem cPanel, com instalação pelo navegador.

Versão 0.2.0: contas bancárias, cartões com fatura e parcelas, contas fixas, transferências e lançamentos com aviso de edição simultânea, além do login em duas etapas e dos espaços com permissões da 0.1.0.

- Instalar: use o ZIP gerado por `tools/build.sh` e siga o `MANUAL.txt`.
- Testar: `tools/build.sh && tests/run.sh` (precisa de Docker, Composer e Python 3).
- Requisitos: PHP 8.4+ e MariaDB 12.3.2+.

Nunca envie ao repositório `app/config/config.php`, planilhas ou cópias do banco. O `.gitignore` já os exclui.
