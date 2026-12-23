# Gerenciador financeiro web

Controle de finanças de casa ou de um pequeno negócio, para duas ou mais pessoas ao mesmo tempo. Feito em PHP e MariaDB para hospedagem cPanel, com instalação pelo navegador.

Versão 0.5.0: contas bancárias, cartões com fatura e parcelas, contas fixas, transferências, empréstimos, investimentos e importação de planilha mensal com prévia e opção de desfazer, relatórios com exportação em CSV e PDF, resumo para o IRPF e backup com restauração. Oito temas de cor, em claro ou escuro, escolhidos por cada pessoa. Login em duas etapas e espaços com permissões.

- Instalar: use o ZIP gerado por `tools/build.sh` e siga o `MANUAL.txt`.
- Testar: `tools/build.sh && tests/run.sh` (precisa de Docker, Composer e Python 3).
- Requisitos: PHP 8.4+ e MariaDB 12.3.2+.

Nunca envie ao repositório `app/config/config.php`, planilhas ou cópias do banco. O `.gitignore` já os exclui.
