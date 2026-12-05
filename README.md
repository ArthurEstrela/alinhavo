# Alinhavo

Sistema de gestão para lojas de moda: PDV, estoque com grade, entrada de mercadoria pela nota do fornecedor e site próprio, tudo no mesmo estoque. Uma instalação atende várias lojas. A M Diniz Multimarcas é a loja piloto.

**Stack:** Laravel 12 (PHP 8.2+) · PostgreSQL · Redis · Inertia + React + TypeScript · Tailwind CSS 4.

## Como rodar no Windows

### 1. Instale as ferramentas (uma vez)

- **[Laravel Herd](https://herd.laravel.com/windows)**: já traz PHP, Composer e Node. (Alternativa: Laragon.)
- **Banco PostgreSQL**, de um destes jeitos:
  - **Docker Desktop** e, na pasta do projeto, `docker compose up -d` (sobe PostgreSQL e Redis com o `docker-compose.yml`); ou
  - o instalador do PostgreSQL 16 para Windows, criando um banco chamado `alinhavo`.
- **Git for Windows.** Ele traz o `openssl` de linha de comando, usado para abrir certificados A1 em formato antigo; confira com `openssl version` no terminal.
- **Extensão SOAP do PHP** (a biblioteca da SEFAZ exige). No Herd: *PHP › Extensions* e ligue `soap`. No Docker de produção: `docker-php-ext-install soap`.

### 2. Prepare o projeto (uma vez)

No terminal, dentro da pasta do projeto:

```bash
composer install
npm install
copy .env.example .env
php artisan key:generate
```

Abra o `.env` e confira o banco. Com o `docker-compose.yml` do projeto, a senha é `postgres`:

```
DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=alinhavo
DB_USERNAME=postgres
DB_PASSWORD=postgres
```

Crie as tabelas e os dados de exemplo:

```bash
php artisan migrate --seed
```

### 3. Rode

Em dois terminais:

```bash
php artisan serve
npm run dev
```

Abra http://localhost:8000.

**Acessos de exemplo** (senha `senha123`):

| E-mail | Loja | Perfil |
|---|---|---|
| admin@mdiniz.test | M Diniz Multimarcas | Administrador |
| juliana@mdiniz.test | M Diniz Multimarcas | Vendedor |
| admin@exemplo.test | Loja Exemplo | Administrador |
| plataforma@alinhavo.test | Painel da plataforma, em http://localhost:8000/plataforma | Operador |

Entre com as duas lojas para ver que uma não enxerga os dados da outra. A M Diniz já vem com categorias, fornecedores, clientes, 9 produtos com estoque e uma nota importada esperando conferência.

**SEFAZ simulada.** O `.env.example` vem com `ALINHAVO_SEFAZ=simulada`: a leitura do DANFE funciona sem certificado, só com a nota de exemplo. Para ver o fluxo, em *Notas de entrada* digite a chave `52261211222333000181550010000005671000567891`. **Em produção use `ALINHAVO_SEFAZ=real`.**

## Comandos úteis

```bash
php artisan test                    # roda os testes
php artisan migrate:fresh --seed    # recria o banco do zero com os dados de exemplo
php artisan alinhavo:criar-loja     # cadastra uma loja nova com o primeiro administrador
php artisan alinhavo:consultar-sefaz # tenta de novo as notas que a SEFAZ ainda não liberou
php artisan schedule:work           # roda as tarefas agendadas no desenvolvimento (em produção: cron com schedule:run a cada minuto)
./vendor/bin/pint                   # formata o PHP
npm run lint && npm run format      # confere e formata o front-end
```

## Produção

Imagem Docker (`Dockerfile`) e `docker-compose.producao.yml` com o sistema, o agendador, PostgreSQL, Redis, HTTPS automático (Caddy) e backup diário. O passo a passo para a VPS e o checklist de implantação de uma loja estão em **[docs/IMPLANTACAO.md](docs/IMPLANTACAO.md)**.

## Regras da arquitetura

**Várias lojas (multi-tenancy).** Uma instalação, um banco, e toda tabela de dados de loja tem `loja_id`.

- Todo modelo com dados de uma loja usa o trait `App\Models\Concerns\PertenceALoja`:
  - as consultas só enxergam a loja atual;
  - o `loja_id` é preenchido sozinho ao criar;
  - **sem loja definida, nada é devolvido** (falha fechada).
- A loja atual fica em `App\Support\LojaAtual`. O middleware `DefinirLojaAtual` a define a partir do usuário logado.
- Comandos e seeders que precisam ver todas as lojas usam `app(LojaAtual::class)->semEscopo(fn () => ...)`. Jobs de uma loja usam `comLoja($id, fn () => ...)`.
- `User` é a exceção (o login precisa achar o usuário antes de saber a loja): telas de usuários sempre partem de `$request->user()->loja->usuarios()`.

**Perfis.** `App\Enums\Perfil` (administrador e vendedor). Nas rotas, use `->middleware('perfil:administrador')`.

**Produtos e variações.**
- A **categoria** define como os produtos variam: até dois atributos (em moda, Tamanho e Cor) e a grade do primeiro (P, M, G, GG). A categoria também pode marcar "controlar validade e lote", preparado para cosméticos no futuro.
- Cada combinação (ex.: M · Preta) é uma **variação** (`Variacao`). É ela que vai ter estoque e etiqueta.
- **Códigos de cada variação:**
  - o código de barras do fabricante (EAN), quando existe;
  - um EAN-13 interno começando com 2 (faixa de uso interno da GS1), gerado sozinho.
  
  A etiqueta usa o do fabricante e, sem ele, o interno.
- Variação que sai da grade fica **inativa**, nunca é apagada, porque o histórico de estoque e vendas aponta para ela.
- Código interno do produto: sequencial por loja (00001, 00002…).
- O preço sugerido segue `App\Support\Dinheiro::precoSugerido` (custo × margem, terminando em ,90). A mesma regra está em `resources/js/lib/formato.ts`.

**Estoque.**
- O saldo fica em `variacoes.quantidade`; cada mudança grava uma linha em `movimentacoes_estoque` (tipo, quantidade, saldo depois, motivo, quem, origem).
- **Toda mudança de saldo passa por `App\Estoque\Estoque::movimentar()`.** Nunca altere `quantidade` direto.
- A baixa é um `UPDATE ... WHERE quantidade >= n`: duas vendas da última peça ao mesmo tempo (balcão e site) nunca deixam negativo; a segunda recebe `EstoqueInsuficiente`. No PostgreSQL ainda há um `CHECK (quantidade >= 0)`.
- Ajuste é sempre por contagem ("quanto tem de fato") e exige motivo (`App\Enums\MotivoAjuste`).
- Estoque mínimo: o do produto ou, em branco, o padrão da loja. Abaixo dele, a variação aparece em alerta.

**Notas de fornecedor.**
- `App\Fiscal\LeitorNfe` lê o XML (com ou sem o protocolo). Recusa NFC-e, XML com DOCTYPE, nota não autorizada e nota emitida para outro CNPJ.
- `App\Fiscal\ImportarNota` grava a nota como **pendente**: o estoque só entra depois da conferência. A mesma chave não entra duas vezes na mesma loja.
- Itens chegam ligados quando o EAN já está cadastrado ou quando o código do fornecedor (`cProd`) já foi ligado numa conferência anterior (`vinculos_fornecedor`).

**SEFAZ** (`App\Fiscal\Sefaz`).
- Interface `Sefaz` com duas implementações: `SefazSpedNfe` (de verdade, biblioteca sped-nfe com o certificado da loja) e `SefazSimulada`. `config/alinhavo.php` escolhe; os testes usam sempre a simulada (`phpunit.xml`).
- `BuscarNotaNaSefaz`: consulta a chave (consChNFe); se vier só o resumo, registra a Ciência da Operação (210210) e consulta de novo; com o XML, importa como se fosse o arquivo. Respeita a NT 2014.002: até 20 consultas por chave por hora, 1 h de espera depois de "nenhum documento" (137) e 1 h de pausa na loja inteira depois de "consumo indevido" (656). O que não dá na hora fica em `consultas_sefaz` e o comando `alinhavo:consultar-sefaz` (agendado a cada 10 min) tenta de novo, no máximo 12 vezes.
- Certificado A1 (`CertificadoDigital`): um por loja, arquivo e senha criptografados com a `APP_KEY` (**trocar a APP_KEY invalida os certificados guardados**). `LeitorCertificado` converte na hora os .pfx em formato antigo (RC2/3DES) que o OpenSSL 3 não abre. O CNPJ base do certificado precisa ser o da loja. Aviso no Início a partir de 30 dias do vencimento.
- `tests/Fixtures/certificado-teste*.pfx` são certificados **de teste** autoassinados (senha `1234`), sem valor nenhum.

**Caixa e vendas** (`App\Vendas`).
- `RegistrarVenda`: preço e custo vêm sempre do cadastro (a tela só manda peça e quantidade). Contas em centavos inteiros (`Centavos`). Desconto do vendedor limitado pela configuração da loja; o administrador não tem limite. A soma dos pagamentos tem que fechar com o total; no dinheiro, o que passa vira troco. Vários pagamentos por venda.
- Tudo numa transação: se uma peça acabar no meio (outro caixa ou o site vendeu), a venda inteira volta. O número da venda é sequencial por loja.
- `CancelarVenda`: só administrador, com motivo; as peças voltam ao estoque.
- O comprovante (`/vendas/{id}/comprovante`) é para bobina de 80 mm. Sem NFC-e, diz "Não é documento fiscal"; com NFC-e, vira o DANFCE (com QR code).
- O custo de cada item fica guardado na venda, então o lucro dos relatórios não muda quando o custo do produto muda depois.

**NFC-e** (`App\Fiscal\Nfce`, modelo 65).
- Só Simples Nacional/MEI (CSOSN). Regime normal (CRT 3) fica bloqueado até a reforma tributária (IBS/CBS) ser tratada. Os códigos (CSOSN, CST de PIS/COFINS) são configuração da loja em **Configurações › Nota fiscal**: confirme com o contador.
- `EmitirNfce` roda depois que a venda está gravada; problema fiscal **nunca desfaz a venda**. O número é reservado com a linha da loja travada; nota rejeitada reaproveita o mesmo número na próxima tentativa ("Emitir de novo" na venda).
- SEFAZ fora do ar: primeiro consulta a chave (a nota pode ter sido autorizada sem resposta); se não, emite em **contingência offline** (tpEmis 9; GO não usa EPEC) e o comando `alinhavo:transmitir-nfce` (a cada 5 min) transmite depois. O prazo legal é 24 h.
- Cancelamento (evento 110111) dentro do prazo configurado (padrão 30 min). Cancelar a venda cancela a NFC-e primeiro; se a SEFAZ recusar, a venda não é cancelada.
- QR code versão 3: CSC opcional (só se a SEFAZ do estado pedir).
- `RequisitosNfce` diz o que falta (certificado, IE, endereço, código IBGE, NCM dos produtos) antes de ligar a NFC-e.
- `ALINHAVO_SEFAZ=simulada` autoriza de mentira (sem certificado) para desenvolvimento e demonstração. Em produção é sempre `real`.
- Responsável técnico (grupo infRespTec): `ALINHAVO_RESP_TEC_CNPJ`, `_CONTATO`, `_EMAIL`, `_FONE` no `.env`. Algumas UFs exigem; preencha com os dados da empresa que desenvolve o sistema.
- Falta: testar com o certificado real em homologação; a mensagem de tributos aproximados da Lei 12.741 ainda não sai no DANFCE.

**Painel da plataforma** (`/plataforma`, `App\Plataforma`).
- Quem entra é o **operador** (tabela `operadores`, guard `plataforma`), separado dos usuários das lojas. Operador só se cria pelo terminal: `php artisan alinhavo:criar-operador`.
- Lista todas as lojas (busca por nome, CNPJ ou e-mail de usuário; vendas dos últimos 30 dias; último acesso), cadastra loja com o primeiro administrador (`NovaLoja`, o mesmo do comando `alinhavo:criar-loja`; opção de já criar as categorias de moda com grades), suspende com motivo e reativa (`SituacaoLoja`), troca a senha de um usuário da loja.
- Loja suspensa: ninguém dela entra e quem estiver logado sai na próxima tela, com a mensagem "O acesso desta loja está suspenso". Nada é apagado.
- Tudo fica registrado em `eventos_plataforma` (o histórico na tela da loja).
- Middlewares da loja usam sempre `$request->user('web')`: nas rotas da plataforma o guard padrão vira `plataforma`.

**Mensalidade** (`App\Cobranca`, RF65).
- `assinaturas` (valor, dia de vencimento 1–28, data da primeira cobrança; antes dela é grátis) e `faturas` (uma por mês, `referencia` 2027-04).
- `Cobranca::processar()` (comando `alinhavo:cobrancas`, todo dia às 07:10): gera a fatura X dias antes do vencimento (`ALINHAVO_COBRANCA_DIAS_ANTES`), cria a cobrança no gateway, manda e-mail aos administradores (criada, vence hoje, vencida, 3 dias antes de suspender, suspensa, paga) e suspende quem passou da carência (`ALINHAVO_COBRANCA_CARENCIA`). Cada aviso sai uma vez só (`faturas.avisos`).
- Suspensão por cobrança (`lojas.suspensa_por = cobranca`) volta sozinha quando a fatura é paga ou cancelada. Suspensão do operador não.
- Gateway (`GatewayCobranca`): `manual` (chave Pix na tela, operador marca como paga) ou `asaas` (cliente + cobrança "UNDEFINED"; webhook `/webhooks/asaas` autenticado pelo cabeçalho `asaas-access-token`, eventos repetidos ignorados por `eventos_gateway`). Se o Asaas falhar, a fatura fica com a mensagem e a rotina tenta de novo no dia seguinte.
- A loja vê tudo em **Configurações › Assinatura** e uma faixa no topo (só administradores) quando a fatura vence em 5 dias ou já venceu.

**Termos e LGPD.**
- Textos em `resources/legal/*.md` (**rascunho, revisar com advogado**), públicos em `/termos` e `/privacidade`. O administrador aceita a versão atual em nome da loja antes de usar o sistema (`ExigirAceiteTermos`); vendedores não são bloqueados. O aceite fica em `aceites_termos` (quem, IP, navegador).
- Ficha do cliente (administrador): **baixar cópia dos dados** (JSON com compras) e **excluir dados pessoais** (anonimiza: as vendas ficam, sem identificação; o CPF continua no XML da NFC-e por obrigação fiscal).
- **Configurações › Exportar dados**: .zip com produtos, clientes, fornecedores, vendas e itens em CSV (Excel brasileiro) e os XML das NFC-e e das notas de entrada.

**Página de vendas e cadastro** (`SiteController`).
- `/` é a página de vendas para quem não entrou (preços vêm de `ALINHAVO_PRECO_*`); quem entrou vai para o Início.
- `/cadastro`: a loja se cadastra sozinha (RF62) com teste grátis de `ALINHAVO_TESTE_DIAS`, aceita os termos ali mesmo e já entra. Já vem com as categorias de moda. Proteções: campo escondido contra robôs e limite de 10 tentativas por hora por IP. `ALINHAVO_CADASTRO_ABERTO=false` fecha o cadastro. Aviso de loja nova por e-mail em `ALINHAVO_AVISAR_CADASTRO`.
- O Início mostra os **primeiros passos** para o administrador de loja nova (dados fiscais, certificado, produtos, vendedores, primeira venda) até tudo estar feito.

**Site da loja – vitrine** (fase 2, `App\Site`, `resources/views/vitrine`).
- Cada loja tem um site em `{slug}.{ALINHAVO_DOMINIO_SITES}` ou no domínio próprio (`lojas.dominio_proprio`). O sistema só responde no host do `APP_URL` (rotas com `domain`); qualquer outro host cai em `routes/vitrine.php`, e `ResolverLojaDaVitrine` acha a loja pelo endereço e define a `LojaAtual`. No teste local: `http://m-diniz-multimarcas.localhost:8000`.
- Vitrine em Blade gerado no servidor (o Google lê), Tailwind próprio (`resources/css/vitrine.css`) e Alpine (`resources/js/vitrine.ts`). Início com banners, destaques e novidades; categoria (um grupo como "Feminino" junta "Feminino › ..."), busca, filtros de tamanho/cor/preço, página do produto com fotos da cor escolhida e disponibilidade por tamanho, dados estruturados (schema.org Product).
- Disponível no site = estoque − **estoque de segurança** da loja (padrão 1: a última peça só vende no balcão). Esgotados somem, salvo "mostrar esgotados".
- Identidade visual (`Tema`): cor principal, destaque e fundo, com o texto em cima de cada cor calculado para contraste WCAG AA e a cor de link escurecida se precisar; cinco pares de fontes (Bunny Fonts); logo; faixa do topo; até 8 banners. Cores inválidas voltam ao padrão (nada de CSS injetado); link de banner só `/...` ou `https://`.
- Fotos (`Imagens`): WebP em 400, 800 e 1600 px no disco `ALINHAVO_DISCO_IMAGENS` (padrão `public`, endereço relativo `/storage/...`, que funciona em qualquer domínio). Cada foto pode ser ligada a uma cor.
- Site desligado só abre com o link de pré-visualização (assinado, vale 2 horas, `noindex`). Só o plano Loja física + site liga o site.

**Site da loja – sacola e checkout** (S9, `App\Site`).
- `Sacola` (sessão do visitante, por loja): confere o disponível (estoque − segurança) ao adicionar, na sacola e de novo ao fechar.
- Checkout numa página (Alpine): dados com CPF, CEP com ViaCEP, opções de entrega (`OpcoesDeEntrega`: Melhor Envio + frete grátis acima de X na opção mais barata + retirar na loja), Pix ou cartão (Card Payment Brick do Mercado Pago).
- `FecharPedido`: trava as variações, confere o estoque, **reserva as peças tirando do estoque na hora** (movimentação "Venda no site"), liga ao cliente da loja física pelo CPF (só completa e-mail/telefone que faltavam), cobra no Mercado Pago com o token **da loja**. Valor e frete sempre calculados no servidor (o frete vem da cotação guardada 20 min). Falha ou recusa: o pedido cai e as peças voltam.
- `SituacaoPedido`: pago vira **venda do canal "site"** (sem vendedor, sem mexer de novo no estoque); recusado/cancelado devolve as peças; Pix vencido (`alinhavo:expirar-pedidos`, a cada minuto) consulta o Mercado Pago antes de devolver. Cartão em análise segura a reserva por 3 dias.
- Aviso do Mercado Pago em `/webhooks/mercadopago/{loja}`: o aviso só traz o id; a situação vem da consulta com o token da loja e o pedido precisa ser daquela loja.
- `ALINHAVO_SITE_INTEGRACOES=simulada`: Pix, cartão (final 0002 recusa) e frete de mentira, com "Simular pagamento" na página do pedido. Usado no Docker de teste.
- Credenciais de cada loja em **Site › Pagamento e entrega** (Access Token e token do Melhor Envio criptografados com a APP_KEY), com "Testar as contas".
- Venda do site não cancela pela tela de vendas: o cancelamento é pelo pedido (S10).

**Site da loja – pedidos** (S10, `GestaoPedido`, `PedidoSiteController`).
- **Pedidos do site** no menu (com o número de pedidos pagos esperando separação): filtros por situação, busca por número, nome, CPF ou e-mail.
- Caminho: pago → em separação → (envio) etiqueta no Melhor Envio (carrinho, compra com o saldo da loja, gerar, imprimir; segue com declaração de conteúdo) → enviado, com o rastreio digitado ou buscado no Melhor Envio → entregue; ou (retirada) pronto para retirar → retirado.
- Cancelar / registrar devolução: estorna no Mercado Pago (se o estorno falhar, nada é cancelado), devolve as peças e cancela a venda do canal site.
- E-mails para quem comprou (RF73, `AvisoPedido`, com o nome da loja como remetente e resposta para o administrador): recebido, pago, enviado (com rastreio), pronto para retirar, cancelado, Pix vencido. A loja recebe e-mail de pedido pago. Falha de e-mail nunca trava o pedido.
- Área do cliente (RF72): **Meus pedidos** no site, sem senha: link por e-mail que vale 30 min (assinado; resposta igual exista ou não pedido com o e-mail).

**Site da loja – domínio e SEO** (S11).
- HTTPS automático para qualquer site de loja: o Caddy usa `on_demand_tls` e pergunta a `/caddy/permitido?domain=` (o sistema, `{slug}.{dominio dos sites}` de loja ativa ou domínio próprio, com ou sem `www`). Para os subdomínios, DNS curinga `*.lojas...`.
- Domínio próprio em Site › Domínio próprio (normaliza `https://www.Loja.com.br/x` para `loja.com.br`, recusa domínio do Alinhavo e repetido) e "Verificar o DNS" (CNAME do www para o endereço padrão ou A para `ALINHAVO_IP_SERVIDOR`).
- SEO: `sitemap.xml` (início, categorias, produtos visíveis) e `robots.txt` por loja (site desligado: `Disallow: /`); `canonical` e prévia de link (Open Graph) sempre no endereço oficial (domínio próprio, se houver); dados estruturados de produto.

**Trocas e vale-troca** (2.5, `App\Vendas\RegistrarTroca`).
- Em **Trocas e vales** (qualquer usuário): digita o número da venda do comprovante, escolhe as peças e quantas voltam, o motivo e o destino. Também pelo botão "Troca / devolução" na venda.
- As peças voltam ao estoque (movimentação "Troca/devolução"). O valor é o que o cliente pagou: preço menos a parte do desconto da venda. Não dá para devolver mais do que foi vendido, somando trocas anteriores.
- Destino **vale-troca** (código `VT` + 6 caracteres, sem 0/O/1/I) com validade configurável (padrão 90 dias), ligado ao cliente da venda. **Dinheiro de volta** só o administrador.
- Prazo de troca da loja (padrão 30 dias, em Configurações da loja): depois dele, só o administrador registra.
- No caixa, "Vale-troca" é uma forma de pagamento: confere o código, usa até o que falta e o saldo fica para outra compra. A baixa do saldo é feita com o vale travado. Na NFC-e sai como tPag 05 (crédito loja).
- Cancelar uma venda paga com vale devolve o saldo. Venda que já teve troca não pode ser cancelada. Venda do site não usa troca no balcão (devolução pelo pedido, com estorno).
- O administrador pode cancelar um vale (perdido, emitido por engano).

**Controle de caixa** (2.5, `App\Caixa\ControleCaixa`).
- Ligado por padrão (Configurações da loja › Controle de caixa). Com ele, o caixa só vende aberto: abre com o troco da gaveta. Um caixa aberto por loja; toda venda do balcão fica ligada a ele.
- Sangria (dinheiro sai: depósito, conta paga) e suprimento (entra: mais troco), com motivo. Sangria maior do que a gaveta tem é recusada.
- Fechamento: conta o dinheiro (obrigatório) e, se quiser, Pix e cartões pelo relatório da maquininha. Esperado do dinheiro = troco + vendas em dinheiro + suprimentos − sangrias − devoluções. **O vendedor fecha às cegas** (não vê o esperado antes); o administrador vê. O esperado fica guardado como retrato da hora do fechamento.
- Venda cancelada no mesmo caixa só sai das contas. Venda de um caixa já fechado devolve o dinheiro da gaveta de hoje (movimento "Devolução"); sem caixa aberto, o cancelamento pede para abrir. Troca com dinheiro de volta também sai da gaveta.
- Resumo do caixa para imprimir na bobina de 80 mm (com linha para assinatura). **Caixas** no menu do administrador: histórico com sobra/falta de cada fechamento.
- `LojaFactory` cria lojas **sem** controle de caixa para os testes venderem direto; use `->comCaixa()` para testá-lo.

**Tributos aproximados – Lei 12.741** (2.5, `App\Fiscal\Ibpt`).
- A loja baixa o CSV do IBPT do seu estado em deolhonoimposto.ibpt.org.br e envia em Configurações › Nota fiscal. Só as linhas de mercadoria (NCM) entram; a tabela nova substitui a anterior. Tabela de outra UF é recusada.
- Valor por item = (valor já com o desconto da venda) × (federal nacional + estadual + municipal)%. Na NFC-e vai em `vTotTrib` por item e no total, e o texto ("Tributos aproximados: R$ x federal, R$ y estadual e R$ z municipal. Fonte: IBPT …") em `infCpl`, no DANFCE e no comprovante.
- A tela mostra a versão, a vigência (avisa quando vence) e os NCMs dos produtos que não estão na tabela (o tributo sai zerado neles). Sem tabela, nada muda.

**Carga inicial** (`App\Importacao\PlanilhaProdutos`): CSV do Excel brasileiro (ponto e vírgula, Windows-1252, vírgula decimal) ou UTF-8 com vírgula. Confere tudo e mostra os erros por linha antes; só grava quando a pessoa confirma.

**Conferência da nota** (`App\Fiscal\ConferenciaNota`).
- Cada item vai para um ou mais **destinos** (`nota_item_destinos`: variação + quantidade). Assim um item "10 camisetas sortidas" pode ser dividido entre P, M e G.
- Item sem produto: vira produto novo junto com os outros tamanhos/cores do mesmo modelo (a tela agrupa pelo nome sugerido por `App\Fiscal\DescricaoItem`), é ligado a um produto que já existe (inclusive criando um tamanho/cor novo) ou sai da entrada.
- Ao confirmar, numa transação com a nota travada: cadastra o fornecedor se faltar (RF14), soma o estoque com o custo por peça (valor do item ÷ peças que chegaram), atualiza preço de venda e, se marcado, o custo; guarda o vínculo `cProd → variação` (só para item não dividido) e o EAN da nota na variação que não tinha.
- A contagem pelo leitor fica só na tela; o botão "Usar a contagem" copia para as quantidades.
- `tests/Fixtures/nfe-exemplo.xml` é uma nota **fictícia** (CNPJs e chave com dígitos válidos, mas inexistentes).

**Outras regras:**
- Configurar, nunca customizar: nada de funcionalidade "só para uma loja".
- CNPJ sempre como texto, porque a SEFAZ já prevê CNPJ alfanumérico. `App\Support\Documento` valida os dois formatos.
- Etiquetas: impressora térmica de 50 × 30 mm ou folha A4 Pimaco (63,5 × 33,9 mm). Na primeira impressão, confira o alinhamento.
- Textos da interface em português.

## Andamento

| Sprint | Entrega | Situação |
|---|---|---|
| S1 | Fundação: várias lojas, login, perfis, usuários, layout | **Feita** |
| S2 | Produtos com variações, categorias, fornecedores, clientes, etiquetas | **Feita** |
| S3 | Estoque, entrada manual, importação do XML | **Feita** |
| S4 | Conferência da nota | **Feita** |
| S5 | Leitura do DANFE na SEFAZ (sped-nfe) | **Feita** (falta testar com certificado e nota reais) |
| S6 | Caixa (PDV), comprovante, vendas e cancelamento | **Feita** |
| S7 | Relatórios, painel do dia, histórico do cliente, carga por planilha, produção em Docker | **Feita** (falta a VPS e a implantação na loja) |
| 1.5a | NFC-e: emissão no caixa, contingência, cancelamento, DANFCE, configuração fiscal | **Feita** (falta testar com certificado real em homologação) |
| 1.5b | Painel da plataforma: cadastro, suspensão e reativação de lojas | **Feita** |
| 1.5c | Cobrança recorrente, termos de uso, LGPD | **Feita** (falta revisar os textos com advogado e testar o Asaas no sandbox) |
| 1.5d | Página de vendas do Alinhavo e cadastro com teste grátis | **Feita** |
| S8 | Site: vitrine, fotos, identidade visual (cores, fontes, logo, banners) | **Feita** |
| S9 | Site: sacola e checkout (Mercado Pago, Melhor Envio) | **Feita** (falta testar com as contas reais da loja) |
| S10 | Site: pedidos, e-mails e área do cliente | **Feita** |
| S11 | Site: domínio próprio, HTTPS automático, SEO | **Feita** |
| 2.5a | Integração contínua no GitHub (lint + testes em SQLite e PostgreSQL) | **Feita** |
| 2.5b | Troca no balcão com vale-troca | **Feita** |
| 2.5c | Controle de caixa: abertura, sangria, suprimento, fechamento | **Feita** |
| 2.5d | Tributos aproximados no cupom (Lei 12.741, tabela IBPT) | **Feita** (confirmar com o contador) |
