# Gerenciador Financeiro Web

[English](README.en.md) · [Español](README.es.md)

Controle de finanças de casa ou de um pequeno negócio, para duas ou mais pessoas ao mesmo tempo. Feito em PHP e MariaDB para hospedagem cPanel, com instalação pelo navegador, sem SSH.

## O que faz

- Contas bancárias, transferências e contas fixas, com saldo previsto para o fim do mês.
- Carteiras de dinheiro em espécie e de criptomoedas, e contas em qualquer moeda oficial, sem misturar os totais.
- Cartões com fatura, parcelas e limite, e vale-alimentação com depósito mensal.
- Empréstimos tomados e fornecidos, e investimentos.
- Veículos: abastecimentos, manutenções, outras despesas, média de consumo, custo por km e lembretes, ligados às contas.
- Relatórios com filtros, exportação em CSV e PDF e resumo para o IRPF.
- Importação de planilha mensal do Excel, com prévia e opção de desfazer.
- Backup automático por espaço (diário, semanal ou mensal), backup manual com senha e restauração.
- Painel de administração com a duração da sessão dos usuários, até 42 dias.
- Organizações, cada uma com seus espaços, pessoas e auditoria.
- Espaços separados, com papéis de administrador, editor e leitor.
- Funciona no celular e pode ser instalado na tela inicial (Android e iPhone).
- Português, inglês e espanhol, e oito temas de cor em claro ou escuro, escolhidos por cada pessoa.

## Segurança

Login em duas etapas obrigatório, sessões guardadas no servidor, limite de tentativas, política de conteúdo restrita (CSP) e auditoria encadeada, que mostra se algum registro foi alterado ou apagado. Nenhum dado financeiro fica guardado no aparelho.

## Instalar

Requisitos: PHP 8.4+, MariaDB 12.3.2+ e HTTPS. O repositório já vem com as bibliotecas. Instale pelo Git do cPanel ou por ZIP (gerado com `tools/build.sh`), seguindo o [manual](MANUAL.md#5-instalar).

## Desenvolver

| Pasta | Conteúdo |
| --- | --- |
| `app/src` | Regras e controladores |
| `app/views` | Telas |
| `app/textos.php` | Traduções (português, inglês, espanhol) |
| `app/migrations` | Mudanças do banco, aplicadas no primeiro acesso |
| `assets`, `sw.js` | Estilo, scripts, ícones e página sem internet |
| `tests` | Testes de ponta a ponta |

Para testar, com Docker, Composer e Python 3:

```sh
tools/build.sh && tests/run.sh
```

Os testes instalam o ZIP em três ambientes (PHP 8.4 e 8.6 com MariaDB 12.3.2 e PHP 8.5 com MariaDB 10.11) e usam só dados fictícios.

As bibliotecas ficam em `app/vendor`, dentro do repositório. Para atualizá-las, mude o `composer.lock` com o Composer, rode `tools/bibliotecas.sh` e inclua `app/vendor` no commit.

Para traduzir um texto novo, escreva-o em português dentro de `t()` ou `h()` e acrescente a linha em `app/textos.php`. O `tests/idiomas.php` aponta o que falta.

Nunca envie ao repositório `app/config/config.php`, planilhas ou cópias do banco. O `.gitignore` já os exclui.

Bibliotecas de terceiros e suas licenças: [LICENCAS.txt](LICENCAS.txt).

Licença: [GPL-3.0](LICENSE).

Desenvolvido por [Lucas José Bernardi](https://carreira.bernardi.inf.br/).
