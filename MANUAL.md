# Manual do Gerenciador Financeiro

[English](MANUAL.en.md) · [Español](MANUAL.es.md)

O manual também aparece dentro do sistema, em "Manual", no menu da sua conta.

1. [Usar no dia a dia](#1-usar-no-dia-a-dia)
2. [Usar no celular](#2-usar-no-celular)
3. [Acesso e segurança](#3-acesso-e-segurança)
4. [Backup](#4-backup)
5. [Instalar](#5-instalar)
6. [Atualizar](#6-atualizar)
7. [Quando algo dá errado](#7-quando-algo-dá-errado)

## 1. Usar no dia a dia

### Organizações

A organização fica acima dos espaços e funciona como um sistema à parte, com suas pessoas, espaços, backups e auditoria. Só o administrador do sistema cria organizações, em Administração, e define quem administra cada uma. Quem atualizou de uma versão anterior encontra tudo na organização "Principal", que pode ser renomeada.

- **Administrador da organização:** entra em todos os espaços, cria, altera e apaga espaços, cuida das pessoas e dos backups. Pode haver mais de um, e precisa haver pelo menos um. Ele não exclui a organização.
- **Membro:** só entra nos espaços em que recebeu acesso.

A mesma pessoa pode estar em várias organizações, com um login só. Nesse caso, escolha a organização e depois o espaço. A página da organização fica no menu da conta. Convidar outras pessoas é opcional.

### Espaços

Cada espaço tem suas contas, cartões e pessoas. Use um para a casa e outro para o negócio, por exemplo. Só quem administra a organização cria espaços, em Espaços > "Criar espaço".

### Primeiros passos

Em Contas, cadastre cada conta com o saldo de hoje. Em Cartões, informe o dia de fechamento e o de vencimento (um apelido basta, não digite o número do cartão). Depois, cadastre em Contas fixas o que se repete todo mês e lance o resto conforme acontece.

### Contas

Informe o nome, o tipo, o saldo inicial e a data dele. Só entram no saldo os lançamentos dessa data em diante. Se a conta estiver no negativo, use o sinal de menos.

### Mês

Mostra o saldo no início, as entradas, as saídas e o saldo no fim (ou o previsto, no mês atual e nos próximos). Compra no cartão conta como saída no mês em que a fatura vence. Pagar a fatura e transferir entre contas não são entrada nem saída. Para ver só uma parte, filtre por conta, categoria ou pessoa. O que está pendente tem o botão "Marcar pago" (ou "Marcar recebido"), e o mês atual avisa o que ficou sem pagamento nos meses anteriores.

### Lançar

Escolha despesa, receita ou transferência. O valor aceita somas, como `70+138,50`. Compras no cartão podem ser parceladas e entram na fatura certa pelo dia de fechamento. Datas futuras ficam pendentes até alguém marcar como pagas. "Salvar e lançar outro" abre o próximo na mesma hora.

### Corrigir ou excluir

Clique no lançamento, na tela do mês ou na fatura, mude o que precisar e salve. Em compra parcelada, escolha se a mudança vale só para aquela parcela ou também para as próximas. Data, cartão e mês da fatura mudam só na parcela aberta. Uma próxima parcela que está em fatura com algum pagamento fica como está, e o sistema avisa quantas ficaram. Mudar ou excluir uma compra de uma fatura que já tem pagamento pede a sua confirmação, com o nome da fatura. Uma compra nova nela, ou uma exclusão desfeita, é gravada direto, e o sistema avisa quanto falta pagar ou quanto virou crédito.

Para apagar, use "Excluir lançamento". Se foi sem querer, clique em "Desfazer", que aparece logo depois. Ele não aparece quando você exclui também as próximas parcelas. Se a conta foi arquivada ou passou a começar depois dele, o sistema pede para acertar a conta antes de desfazer.

Se outra pessoa salvar o mesmo lançamento enquanto você edita, o sistema avisa, mostra o que está salvo e só troca pelos seus valores se você salvar de novo.

### Contas fixas

Repetem todo mês. Ao mudar o valor ou o vencimento, a mudança vale da data informada em diante e não altera o que já foi pago nem o que foi editado à mão. As de conta bancária ficam pendentes até alguém marcar como pagas, e as de cartão entram direto na fatura. "Encerrar" para a repetição.

### Cartões e faturas

Em Cartões, clique no nome do cartão para abrir a fatura e use a barra de meses para ver as outras. Compras feitas a partir do dia de fechamento vão para a fatura seguinte. Ao mudar os dias do cartão, as compras que já existem ficam na fatura em que estão.

Para pagar, abra a fatura, escolha a conta, a data e o valor e clique em "Pagar". A conta precisa ter a mesma moeda do cartão. Dá para pagar só uma parte, e o que falta continua em aberto. Se o pagamento ou os estornos passam das compras, a sobra vira crédito e abate as próximas faturas do mesmo cartão, até acabar. Se errou, exclua o pagamento na própria fatura e registre de novo.

### Vale-alimentação

Em Cartões, escolha "Vale-alimentação", informe o valor mensal e o dia do depósito e, se já houver saldo no cartão, o saldo inicial. O depósito entra sozinho no saldo todo mês (no último dia, se o mês for mais curto), sem precisar do Cron. Para descontar uma compra, lance uma despesa e escolha o vale: ela sai do saldo no dia da compra, sem fatura. O que sobra fica para o mês seguinte. Ao mudar o valor ou o dia, os depósitos que já caíram ficam como estão. Se um depósito vier diferente, corrija só ele na tela do mês. O vale não faz transferências nem paga fatura, e na tela do mês fica em uma tabela separada, fora dos totais. Nos relatórios ele entra, com um aviso de quanto é. No resumo do IRPF os depósitos não contam como receita. Para arquivar, o saldo precisa estar zerado, e os depósitos param.

### Categorias

Cada espaço tem as suas, separadas em despesas e receitas. Em Categorias dá para criar, renomear e arquivar.

As categorias padrão (as que vêm com o sistema e as que a importação de planilha cria sozinha) aparecem no idioma de cada pessoa, em todas as telas e nos arquivos exportados. As personalizadas ficam como foram digitadas. Renomear uma categoria padrão a torna personalizada, e voltar ao nome padrão desfaz isso.

### Arquivar

Conta, carteira, cartão, categoria, empréstimo ou investimento que você não usa mais pode ser arquivado. Ele some das listas de escolha, e os lançamentos antigos ficam. Contas e carteiras precisam estar com o saldo zerado, e contas fixas ativas que usam o cadastro precisam ser encerradas ou alteradas antes. "Reativar" desfaz.

### Empréstimos e investimentos

O valor principal não conta como entrada nem saída, só os juros contam. Nos investimentos, informe o valor atual de vez em quando para ver o resultado. No resumo do IRPF, o investimento aparece pelo custo: cada resgate leva a parte proporcional dele, pelo último valor informado, então informe o valor antes de resgatar.

Em um empréstimo, clique no nome e use "Registrar movimento" a cada pagamento, informando quanto dele é juros. Para algo antigo, escolha "Não mexer no saldo das contas". O valor emprestado só pode ser excluído depois dos pagamentos que dependem dele, e um pagamento não pode ter data anterior ao dinheiro que ele paga.

### Veículos

Em Veículos, cadastre cada carro ou moto com o nome, o fabricante, o modelo, a placa e a capacidade do tanque. Com mais de um, escolha qual ver no topo da página.

- **Abastecimento:** informe a data, o odômetro, o combustível e dois destes valores: litros, preço por litro e valor total. O terceiro é calculado na hora. Se você mudar o que foi calculado, o preço por litro se ajusta; se mudar o próprio preço, os litros se ajustam. O preço já vem preenchido com o do último abastecimento do espaço com o mesmo combustível, então basta digitar o total ou os litros. Se usou mais de um combustível, abra "Outro combustível na mesma abastecida" (até três). Marque "Completei o tanque" quando encher.
- **Manutenção:** marque um ou mais serviços da mesma nota. O total da nota é a soma dos valores e se preenche enquanto você digita. O valor de cada serviço é opcional: se algum ficar sem valor, digite o total. Para um serviço que não está na lista, digite o nome em "Outro serviço": ele vale só naquela nota. Os tipos da lista são os mesmos em todo o sistema, e quem os cria, renomeia e arquiva é o [administrador do sistema](#administração-do-sistema).
- **Outra despesa:** IPVA, licenciamento, seguro, multa, pedágio, estacionamento ou outro nome que você digitar.
- **Odômetro:** use "Anotar odômetro" para guardar a quilometragem sem gasto. O número precisa caber entre os registros de antes e os de depois.

**Contas:** qualquer gasto do veículo aparece nas contas com o nome Veículos, na categoria Veículo, e o detalhe fica só aqui. Ele vira uma despesa na conta ou no cartão que você escolher, com parcelas se for no cartão, e entra uma vez só no mês e nos relatórios. Para corrigir ou excluir, abra o registro do veículo (clicar no lançamento, na tela do mês, leva até ele). Se a mudança mexe em parcela de fatura que já tem pagamento, o sistema mostra quais são e pede a sua confirmação antes de gravar ou excluir. Um registro novo, ou uma exclusão desfeita, é gravado direto, com um aviso do que falta pagar na fatura. Marque "Não lançar nas contas" para um gasto antigo ou que já foi lançado de outro jeito.

**Média:** é calculada entre dois tanques completos, dividindo os quilômetros pelos litros que entraram depois do primeiro. Abastecimentos parciais somam no trecho. Se esqueceu de lançar um abastecimento, marque isso no seguinte: só aquele trecho fica sem média. A média de cada combustível usa só os trechos em que pelo menos 95% do que foi gasto era dele, pela conta do que havia no tanque. Por isso, depois de trocar de combustível, o primeiro trecho costuma ficar de fora.

**Custo por km:** no resumo do ano, é a soma de todos os gastos dividida pelos quilômetros rodados. O "Combustível por km", no topo, conta só o combustível.

**Etanol ou gasolina:** quando o veículo tem a média dos dois, a página mostra quanto o etanol rende diante da gasolina nele e diz qual compensa pelos últimos preços que você pagou.

**Gráficos:** em "Ao longo do tempo", veja por mês o gasto com combustível, todas as despesas, o consumo e o preço por litro de cada combustível, nos últimos 12 ou 24 meses ou desde o começo (em mais de três anos, por ano). Passe ou toque no gráfico para ler os valores.

**PDF:** "Baixar PDF" leva as médias, os gráficos, os lembretes e os registros do ano escolhido. Com "Todos", vai o histórico inteiro.

**Lembretes:** em "Criar lembrete", escolha o serviço e informe a data, o odômetro ou os dois (vale o que chegar primeiro). Dá para repetir a cada tantos meses ou quilômetros. O aviso aparece 15 dias ou 500 km antes, sempre que alguém do espaço entra no sistema, e passa a "Manutenção atrasada" depois do dia ou da quilometragem. "Registrar manutenção", no próprio aviso, abre o cadastro daquele veículo com o serviço marcado. Ao salvar, o lembrete termina ou passa para a próxima vez. Quem pode lançar no espaço também recebe um e-mail quando a manutenção está chegando e outro se ela atrasar, se o [e-mail](#e-mail-opcional) estiver configurado. O aviso por quilometragem depende dos odômetros que você registra.

### Relatórios

Filtre por período, tipo, categoria, conta, pessoa ou texto e baixe em CSV ou PDF. O resumo para o IRPF usa só as receitas e os gastos em reais, conta as compras do cartão depois que a fatura foi paga por inteiro, mostra sem conversão os bens em outra moeda e traz as criptomoedas pelo custo em reais, com o código do grupo 08. Ele é um apoio: valem os informes de rendimentos e os recibos.

Também têm "Baixar PDF": o mês (com os filtros escolhidos), a fatura do cartão, os empréstimos e os investimentos (a lista e cada um), o custo e as vendas de criptomoedas, os veículos, o registro de alterações do espaço e a auditoria da organização.

### Moedas

A moeda escolhida em Idioma, moeda e aparência vale para as contas, carteiras, cartões, empréstimos e investimentos que você criar dali em diante. O que já existe fica na moeda em que nasceu, e ela não muda. Cada lançamento segue a moeda da conta ou do cartão. O sistema não converte valores nem soma moedas diferentes: o mês mostra a sua moeda em destaque e as outras em uma tabela, e o relatório é de uma moeda por vez.

### Transferir entre moedas

Informe o valor que sai e o valor que entra, já convertido por você. Exemplo: saem R$ 1.000,00 e entram BTC 0,002.

### Carteiras

Servem para dinheiro em espécie ou criptomoedas e recebem lançamentos e transferências como as contas. Com a caixa "É uma carteira de criptomoeda" marcada, escolha uma das dez da lista. Desmarcada, a carteira usa a sua moeda. O tipo e a moeda não mudam depois: se errar, crie outra e arquive a errada (com o saldo zerado). Valores em cripto aceitam até 8 casas decimais.

### Custo das criptomoedas

Para o IRPF, informe em reais o custo do que entra nas carteiras de cripto, com as taxas da compra. Compra paga com uma conta em reais já usa o valor que saiu, e dá para trocar. Em compra com outra moeda, em troca por outra cripto ou em recebimento, digite quanto valia em reais no dia. O campo pode ficar vazio e ser preenchido depois: em Carteiras, clique no custo para ver cada movimento e o que falta. O sistema usa o custo médio de cada criptomoeda, juntando as carteiras do espaço. Venda, gasto e taxa em cripto levam a parte proporcional; passar entre carteiras da mesma cripto não muda nada. Ele não apura o imposto sobre ganho na venda ou na troca.

### Cotação das criptomoedas

Em Carteiras, cada carteira de cripto mostra o valor atual na sua moeda. O sistema busca a cotação quando alguém abre a página e a guardada tem mais de uma hora, e mostra a data e a hora dela. Se o serviço não responder, continua valendo a última. Os preços vêm da Kraken e o câmbio, da Coinbase. O servidor só pede a lista de preços: nenhum dado seu é enviado. Seis moedas não têm câmbio nesse serviço (KPW, SLE, STN, VED, XCG e ZWG), e para elas o valor aparece em dólar. A cotação não muda custos nem lançamentos.

### Vendas de cripto no mês

Em Carteiras > Ver vendas por mês, o sistema soma em reais o que saiu por venda, troca ou pagamento e compara com o limite de isenção de R$ 35.000,00 por mês. Venda para conta em reais usa o valor que entrou, e troca usa o custo da cripto que entrou. Nas outras saídas, digite o valor em reais do dia (zero para taxa de rede). O limite é por pessoa e não vale para corretora no exterior.

### Pessoas

O leitor só consulta. O editor também lança e altera valores. O administrador do espaço também convida pessoas, importa planilhas e faz backup. Convidar ou promover um administrador pede a sua senha. Para sair de um espaço, abra Pessoas e clique em "Sair do espaço".

Quem administra a organização entra em todos os espaços dela, e o papel dessa pessoa só muda na página da organização. Para as outras, em Pessoas, escolha alguém da organização em "Dar acesso" ou convide por e-mail.

### Convites

O link vai só para o e-mail convidado e vale 7 dias, enquanto quem convidou administrar o espaço ou a organização. Quem já tem conta também encontra o convite em Espaços, sem precisar do link. O convite para um espaço também coloca a pessoa na organização dele. Se o e-mail não sair, o administrador do sistema gera o link em Administração > Convites sem e-mail.

### Registro de alterações

Em Pessoas > Registro de alterações, quem administra o espaço vê o que cada pessoa fez nele e quando. Os detalhes ficam no idioma de quem fez a ação.

### Auditoria da organização

Na página da organização, clique em "Auditoria". Ela junta os registros de todos os espaços, das pessoas e dos backups. Quem administra a organização vê tudo. O administrador do sistema vê a auditoria de todas as organizações, mas no lugar de valores e descrições de lançamentos aparece "dado financeiro". Entradas, senhas e ajustes gerais ficam na auditoria do sistema, em Administração.

Cada registro leva um código calculado com o conteúdo dele, o código do registro anterior e uma chave que só existe em `app/config/config.php`. A página refaz as contas toda vez que abre. Se alguém mudar, apagar, incluir ou trocar a ordem de um registro no banco, ela mostra em que ponto isso aconteceu. O sistema guarda uma cópia do último código em `app/storage/auditoria`, para perceber também se os registros mais novos forem apagados.

- **O que a corrente não impede:** quem tem acesso ao banco e também aos arquivos do servidor consegue refazer a corrente inteira. Para perceber isso, guarde o selo fora do servidor.
- **Selo:** é o código do último registro. Copie na página de auditoria ou receba por e-mail toda semana (só quem administra a organização recebe, e dá para desligar na página dela). O botão "Enviar agora", na mesma página, manda o e-mail na hora só para você, para testar. Se já houver carimbo de tempo, o arquivo do mais novo vai em anexo, com o código que ele assinou. Para conferir, cole o selo em "Conferir um selo". Se algo anterior a ele tiver mudado, ele não bate.
- **Carimbo de tempo:** uma vez por dia, o sistema manda à DigiCert, um serviço externo, um resumo do selo de cada auditoria que mudou, e ela o devolve assinado com a data. Nenhum nome, valor ou descrição é enviado. Assim, quem refizer a corrente não consegue um carimbo com data antiga. A página mostra o mais novo e o mais antigo, e em "Ver os carimbos" você confere e baixa cada um. Quem controla o servidor pode apagar os carimbos, então guarde fora os que chegam no e-mail semanal do selo ou baixe alguns. O administrador do sistema liga e desliga em Administração > Carimbo de tempo da auditoria.
- **Conferir um carimbo guardado:** primeiro cole em "Conferir um selo" o código que veio com ele. Para conferir a assinatura sem depender do sistema, use o programa OpenSSL. Salve o código em `selo.txt`, sem espaço nem linha a mais, copie o arquivo `app/certs/digicert-trusted-root-g4.pem` para a mesma pasta e rode `openssl ts -verify -data selo.txt -in carimbo-2-45.tst -token_in -CAfile digicert-trusted-root-g4.pem`, com o nome do seu arquivo. A resposta certa é "Verification: OK".
- **Filtros e CSV:** filtre por pessoa, espaço e período, e baixe o resultado em CSV. O arquivo traz o código de cada registro e segue a mesma regra da tela: quem não vê os dados financeiros também não os recebe no arquivo.
- **Registros antigos:** os que já existiam ao instalar a versão 0.12.0 entraram na corrente como estavam. A página mostra quantos são e desde quando a garantia vale.

### Importar planilha

No espaço, abra Pessoas > Importar planilha (só administrador). O arquivo vai para uma prévia e nada é gravado até você clicar em Importar. Na mesma página há "Desfazer importação", que apaga tudo o que veio da planilha, inclusive o que você corrigiu depois. Um lançamento de conta fixa que você passou para outra conta continua, como um lançamento comum.

### Apagar um espaço

Quem administra a organização apaga, na página Pessoas do espaço, em "Apagar este espaço". A tela mostra quem perde o acesso e pede a sua senha e a frase "confirmo que quero apagar o espaço" seguida do nome. Os lançamentos e os backups automáticos do espaço somem. A auditoria da organização continua, sem os detalhes financeiros dele, que não voltam nem com a restauração.

Antes, o sistema guarda um último backup em `app/storage/backups` e testa a restauração dele. Se algo falhar, nada é apagado. Em um espaço com muitos lançamentos, isso pode levar cerca de um minuto. Esse backup aparece em Espaços > "Restaurar um backup", para quem administra a organização e para o administrador do sistema. Só o administrador do sistema pode excluí-lo, com a senha e uma frase, e isso não tem volta. Se o espaço for restaurado, ele volta para as pessoas que participavam e continuam na organização, com os mesmos papéis.

### Suspender ou excluir uma organização

Só o administrador do sistema faz, na página da organização. As duas ações pedem a senha.

- **Suspender:** ninguém abre os espaços, os backups automáticos param e os convites não valem. Os dados ficam guardados, e "Reativar organização" devolve tudo como estava.
- **Excluir:** pede também uma frase e apaga todos os espaços. Antes, o sistema guarda em `app/storage/backups` um backup da organização inteira e, se ele falhar, nada é apagado.

Em Administração > Organizações excluídas você restaura a organização, com os mesmos espaços, pessoas e papéis, ou exclui o backup dela de vez. Restaurar não dá acesso a quem não tinha. Se um espaço tem senha nos backups, ele volta como espaço apagado, e quem administra a organização o restaura com a senha. A auditoria da organização excluída continua em Administração. O backup da organização só pode ser restaurado nesta instalação.

### Idioma, moeda e aparência

Cada pessoa escolhe o idioma (português, inglês ou espanhol), a moeda, a cor e o fundo claro ou escuro. Ao trocar o idioma, a moeda vai junto: real em português, dólar americano em inglês e, em espanhol, você escolhe na lista. Depois disso, qualquer moeda funciona com qualquer idioma. Em todos os temas, receitas ficam em azul, despesas em vermelho e investimentos em turquesa.

- O que você digitou não é traduzido, e os valores de cada conta continuam na moeda dela.
- Em inglês, os valores usam ponto para os centavos (`1,234.56`), e o CSV sai separado por vírgula.

### Manual e Sobre

O link "Ajuda", no alto das telas, abre o manual em outra aba, já no assunto da tela. O menu da sua conta tem este manual e a tela Sobre, com a versão instalada, a autoria, a licença e as bibliotecas usadas.

## 2. Usar no celular

O sistema funciona no navegador do celular e pode ser instalado na tela inicial, sem loja de aplicativos.

- **Android (Chrome):** abra o sistema, toque no menu do navegador (três pontos) e em "Adicionar à tela inicial" ou "Instalar app".
- **iPhone (Safari):** abra o sistema, toque em Compartilhar e em "Adicionar à Tela de Início".
- **Computador (Chrome ou Edge):** use o ícone de instalar na barra de endereço.

No celular, os atalhos Mês, Lançar, Cartões e Relatórios ficam na parte de baixo, e o resto fica em "Menu". No campo de valor, o botão "+" ajuda a somar, porque o teclado numérico não tem esse sinal.

O sistema precisa de internet. Nenhuma tela e nenhum dado financeiro ficam guardados no aparelho. Sem conexão, aparece só um aviso.

## 3. Acesso e segurança

### Entrar

O login pede a senha e o código de seis números do aplicativo autenticador. Sem o celular, digite um código de recuperação no lugar dele. Cada um funciona uma vez.

Se esquecer a senha, clique em "Esqueci minha senha" na tela de entrada. O link chega por e-mail e vale 1 hora. Isso só funciona se o envio de e-mail estiver configurado.

### Senha e códigos de recuperação

Em Segurança você troca a senha (pelo menos 12 caracteres) e gera novos códigos de recuperação. As duas ações pedem a senha atual e um código do aplicativo. Trocar a senha encerra os outros acessos, e gerar códigos novos cancela os anteriores. Com o [e-mail](#e-mail-opcional) configurado, o sistema avisa você quando a senha muda ou quando a verificação em duas etapas é desligada pela hospedagem. A mesma tela mostra os acessos abertos e a atividade recente da sua conta.

Na mesma tela você troca o e-mail da conta, com a senha atual e um código do aplicativo. O sistema manda um link para o endereço novo, que vale 1 hora e precisa ser aberto com a sua conta conectada. A troca só acontece depois dessa confirmação, encerra os outros acessos e avisa o endereço antigo. Ela depende do [e-mail](#e-mail-opcional) configurado.

### Sessões

Há dois tipos de sessão. **Administrador do sistema** é quem instalou. **Usuários** são todas as outras pessoas, inclusive quem administra uma organização ou um espaço.

- **Usuários:** a sessão dura o prazo definido em Administração > Sessão dos usuários (8 horas de padrão, no máximo 42 dias) e continua depois de fechar o sistema ou o app do celular. Em um computador que outras pessoas usam, clique em "Sair" no fim.
- **Administrador do sistema:** a sessão dura 8 horas, com ou sem uso, e fechar a última aba desconecta. Com duas abas abertas, fechar uma mantém a outra. Ir para outro site na mesma aba também desconecta, depois de uns 30 segundos. No celular, trocar de aplicativo não desconecta, mas fechar o app na lista de recentes sim. O iPhone também pode encerrar sozinho um app que ficou em segundo plano.
- Faltando 10 minutos para o fim de qualquer sessão, aparece um aviso com o botão "Renovar por 2 horas". Ele volta 10 minutos antes do fim de cada renovação. As renovações somam no máximo 24 horas além do prazo da sessão, e depois disso é preciso entrar de novo. Renovar não apaga o que você está digitando.
- Se alguém perder o celular, o administrador do sistema abre Administração > Usuários do sistema e clica em "Encerrar acessos".
- Se o navegador travar ou o aparelho desligar de repente, use Segurança > "Encerrar os outros acessos".
- O navegador precisa estar com JavaScript ligado.
- `app/config/config.php` guarda a senha do banco e a chave que protege o autenticador. Não publique nem envie esse arquivo. Sem ele, uma cópia do banco não restaura os logins.

### Administração do sistema

A tela Administração só aparece para quem instalou o sistema. Nela ficam as [organizações](#organizações) e a auditoria do sistema, a [duração da sessão](#sessões) dos usuários, quantos [backups automáticos](#automático) guardar e o agendamento deles, os [convites](#convites) sem e-mail, os tipos de serviço dos [veículos](#veículos) e os usuários do sistema.

Administrar o sistema não dá acesso aos dados financeiros. Para entrar em uma organização, o administrador do sistema precisa ser adicionado a ela. Ele mesmo pode se adicionar, com a senha, e isso fica na auditoria da organização, à vista de quem a administra.

Em "Usuários do sistema", o administrador do sistema exclui a conta de uma pessoa, com a senha e uma frase. Ela sai de todas as organizações e espaços na hora, e isso não tem volta. Os lançamentos ficam, sem responsável. O nome na auditoria e o e-mail nos backups já feitos também ficam: a auditoria é encadeada e não pode ser alterada, e os backups somem conforme são substituídos ou excluídos. Quem é o único administrador de uma organização só pode ser excluído depois que outra pessoa assumir.

## 4. Backup

### Automático

Quem administra a organização escolhe a frequência de cada espaço na página dela: desligado, todo dia, toda semana (padrão) ou todo mês. O sistema guarda os 10 mais recentes de cada espaço, e o administrador do sistema pode mudar esse número (de 1 a 60) em Administração > Backup automático. Diminuir o número apaga na hora os backups que passam dele, em todas as organizações. Por isso pede a senha e fica na auditoria do sistema.

O backup é feito no primeiro acesso depois do prazo. Se ninguém entrar, nada acontece. Para fazer mesmo sem acesso, agende no cPanel:

1. Em Administração > Agendamento no cPanel, clique em "Copiar comando".
2. No cPanel, abra "Cron Jobs" e escolha "Once Per Day".
3. Cole o comando e salve. No dia seguinte, o painel mostra quando o agendamento rodou.

O comando leva uma chave, que só serve para disparar essas tarefas. Até a versão 0.14.2 ela ia no endereço, que a hospedagem guarda nos registros de acesso. Um agendamento antigo continua funcionando, mas é melhor trocar: clique em "Gerar chave nova", copie o comando de novo e substitua no cPanel. A chave anterior deixa de valer na hora.

Os arquivos ficam em `app/storage/backups`, fechada para a web. Quem administra o espaço baixa em Pessoas > Fazer backup. Baixar pede a sua senha de acesso. Eles estão na mesma hospedagem do sistema, então não protegem contra a perda da conta: baixe um de vez em quando e guarde em outro lugar.

### Senha dos automáticos (opcional)

Em Pessoas > Fazer backup, quem administra o espaço define uma senha para os backups automáticos dele. Ela vale também para o último backup, feito se o espaço for apagado. O sistema não guarda essa senha: **se você esquecer, ninguém consegue abrir os backups feitos com ela**. Anote em um lugar seguro. Ao definir, você escolhe se os backups já guardados sem senha também passam a ter. Trocar a senha vale para os próximos, e cada arquivo antigo continua abrindo com a senha da época dele.

### Manual

No espaço, abra Pessoas > Fazer backup (só administrador), digite a sua senha de acesso, escolha uma senha para o arquivo (opcional, mas recomendada) e guarde o arquivo fora da hospedagem. O arquivo é de um espaço: se você usa vários, baixe um de cada. O sistema lembra quando passam 30 dias sem nenhum backup, nem automático.

### Restaurar

Abra Espaços > "Restaurar um backup" (só quem administra a organização). A tela lista os backups guardados no servidor, dos espaços da organização, e aceita também um arquivo do computador. Escolha um, digite a sua senha de acesso e escreva "restaurar backup" para confirmar. Se o backup tiver senha, a tela pede também a dele. O backup vira um espaço novo, com "_restaurado" no fim do nome, e nada do que existe muda. Dê acesso às outras pessoas de novo. O arquivo funciona também em outra instalação. Backup com senha deixa o espaço novo com a mesma senha nos backups automáticos. Um backup aberto, guardado no servidor, segue a senha atual do espaço de onde saiu. A frequência dos automáticos também é mantida.

### Copiar o sistema inteiro

Para guardar tudo de uma vez, com logins e auditoria, copie o banco pelo cPanel ("Backup") junto com o arquivo `app/config/config.php`. Sem esse arquivo, os logins não voltam e a auditoria não confere. Se um dia restaurar essa cópia do banco, veja [A auditoria não confere](#a-auditoria-não-confere).

## 5. Instalar

Você precisa de PHP 8.4 ou mais novo, MariaDB 12.3.2 ou mais novo e HTTPS ativo no domínio. Nada aqui usa SSH ou linha de comando.

### PHP

No cPanel, abra "MultiPHP Manager" ou "Selecionar versão do PHP" e escolha 8.4 ou mais novo. Deixe ativas as extensões `pdo_mysql` e `openssl`. A `mbstring` é recomendada; sem ela, o sistema usa uma substituta, que precisa da `iconv`. Para importar planilhas, ative também `xmlreader` (em alguns servidores aparece só como `xml`).

### Banco

Abra "Bancos de dados MySQL" (o nome é esse mesmo quando o servidor é MariaDB).

1. Crie um banco vazio.
2. Crie um usuário com uma senha gerada pelo cPanel.
3. Adicione o usuário ao banco com "Todos os privilégios".
4. Anote os três dados completos, com o prefixo da sua conta (por exemplo, `conta_financeiro`).

### Arquivos

Há dois caminhos. Escolha um.

- **ZIP:** no Gerenciador de Arquivos, entre em `public_html`, envie o ZIP e use "Extrair". Isso cria a pasta `public_html/financeiro`, que você pode renomear antes de instalar. Apague o ZIP do servidor depois de extrair.
- **Git do cPanel:** abra "Git Version Control" e clique em "Create". Deixe "Clone a Repository" ligado, informe `https://github.com/ljbernardi/webfinance.git` em "Clone URL" e `public_html/financeiro` em "Repository Path". A pasta precisa estar vazia ou não existir. Por esse caminho o repositório precisa ser público, porque o cPanel só clona repositório privado com uma chave configurada por SSH.

### Instalador

Abra `https://seudominio/financeiro/`, copie a chave que está em `app/storage/chave-instalacao.php` e preencha o formulário. Ao terminar, o instalador se bloqueia. No primeiro acesso, ligue o aplicativo autenticador e guarde os códigos de recuperação.

### E-mail (opcional)

Sem ele, a recuperação de senha fica desligada e o sistema não entrega convites: quem administra o sistema gera o link em Administração > Convites sem e-mail e o entrega. Para configurar depois de instalar, edite `app/config/config.php` e troque a parte `'smtp'` por:

```php
'smtp' => ['host' => 'mail.seudominio.com', 'port' => 465, 'security' => 'ssl',
           'user' => 'conta@seudominio.com', 'pass' => 'senha', 'from' => 'conta@seudominio.com'],
```

### Nginx e outros servidores

No Apache e no LiteSpeed, que são os do cPanel, o arquivo `.htaccess` fecha as pastas internas para a web. O Nginx ignora esse arquivo. Nele, inclua estas linhas antes do bloco que passa os arquivos `.php` para o PHP, com o caminho da sua instalação, e recarregue o servidor:

```nginx
location ~ ^/financeiro/(app|tests|tools)(/|$) { deny all; }
location ~ ^/financeiro/(.*/)?(\.|error_log$|[^/]*\.(md|json|lock|sql|log|txt|dist)$) { deny all; }
```

O instalador e a tela Administração mostram um aviso se a pasta `app` estiver aberta.

### Atrás de um proxy ou CDN (opcional)

Se o site passa por um proxy (Cloudflare, por exemplo), o sistema enxerga o endereço do proxy no lugar do endereço de cada pessoa, e os limites de tentativas de login passam a valer para todos juntos. Informe em `app/config/config.php` os endereços ou as faixas do proxy, e só os dele:

```php
'proxy' => ['10.0.0.5', '173.245.48.0/20'],
```

Com essa chave preenchida, o aviso de conexão segura (`X-Forwarded-Proto`) também só vale se vier de um desses endereços. Se faltar algum, o navegador fica em um redirecionamento sem fim: complete a lista ou retire a chave.

## 6. Atualizar

Antes de qualquer atualização, faça uma cópia do banco (cPanel > "Backup") e da pasta `app/config`. Suas configurações, os registros e os backups automáticos continuam onde estão, porque nem o ZIP nem o Git mexem neles.

### Pelo Git do cPanel

1. Em "Git Version Control", clique em "Manage" no repositório.
2. Na aba "Pull or Deploy", clique em "Update from Remote". Não precisa usar "Deploy HEAD Commit".
3. Abra o sistema. O banco se atualiza sozinho no primeiro acesso.

Não edite os arquivos do sistema no servidor, senão o Git pode recusar a atualização. O `app/config/config.php` pode ser editado.

### Pelo ZIP

1. Envie o ZIP novo para a pasta acima de `financeiro` (em geral `public_html`) e extraia por cima, aceitando substituir os arquivos. Se você renomeou a pasta, extraia em outro lugar e copie o conteúdo.
2. Abra o sistema. O banco se atualiza sozinho no primeiro acesso.
3. Apague o ZIP do servidor.

### Passar do ZIP para o Git, sem perder dados

1. Faça a cópia do banco e de `app/config`, como acima.
2. No Gerenciador de Arquivos, mova a pasta `financeiro` para fora de `public_html` e mude o nome para `financeiro-antigo`.
3. Clone o repositório em `public_html/financeiro`, o mesmo endereço de antes, como na [instalação](#5-instalar). Não preencha o instalador.
4. Copie de `financeiro-antigo` para a pasta nova o arquivo `app/config/config.php` e, se existirem, as pastas `app/storage/backups`, `app/storage/auditoria` e `app/storage/logs`.
5. Abra o sistema e entre com o mesmo login. Quando tudo estiver certo, apague `financeiro-antigo`.

## 7. Quando algo dá errado

### Perdi o celular e os códigos de recuperação

No Gerenciador de Arquivos, crie o arquivo `app/storage/redefinir-2fa.txt` contendo só o e-mail da conta. Entre com sua senha: o sistema apaga o arquivo e pede para ligar o autenticador de novo.

### "Arquivos incompletos"

Falta a pasta `app/vendor`. Se usa o Git do cPanel, clique em "Update from Remote" (a partir da versão 0.7.1 ela vem no repositório). Se usa o ZIP, envie e extraia o arquivo inteiro de novo.

### O sistema parou depois de trocar a versão do PHP, ou aparece "Faltam extensões do PHP"

Cada versão tem a sua própria lista de extensões. No cPanel, em "Selecionar versão do PHP", ative na versão nova `pdo_mysql` e `openssl` (e `xmlreader`, para importar planilhas). Se a tela não existir, ou se a extensão já aparece como ativa, peça ao suporte da hospedagem.

### O instalador apareceu em um sistema que já funcionava

Falta o arquivo `app/config/config.php`. Copie-o da pasta antiga ou da sua cópia, e não instale de novo.

### A auditoria não confere

A página mostra o número do registro em que a corrente deixa de bater. Compare com os selos guardados: o que confere garante os registros até o número dele.

- **Se o banco foi restaurado de uma cópia antiga:** o aviso é esperado, porque os registros feitos depois da cópia sumiram. No Gerenciador de Arquivos, apague a pasta `app/storage/auditoria`. O sistema a cria de novo no próximo registro.
- **Se o arquivo de configuração (config.php) foi trocado:** a chave mudou, e nada mais confere. Volte o arquivo original.
- **Se nenhum dos dois aconteceu:** alguém mexeu no banco. Troque a senha dele e a da hospedagem e veja quem tem acesso.

### Apareceu um código de erro

Procure o código nos arquivos de `app/storage/logs`.

### O código do autenticador não funciona

Confira se o relógio do celular está no horário automático.
