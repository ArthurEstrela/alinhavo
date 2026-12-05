# Implantação do Alinhavo

Guia para colocar o sistema no ar numa VPS e implantar uma loja (a primeira é a M Diniz). Tudo roda em Docker: o sistema, o agendador, o banco PostgreSQL, o Redis, o HTTPS (Caddy) e o backup diário.

> Testado em 04/12/2026: imagem montada do zero, migrations, criação de loja, carga por planilha, certificado A1 em formato antigo, importação de XML, venda, relatórios e backup. **Não testado ainda:** consulta real à SEFAZ (precisa do certificado A1 verdadeiro da loja e de uma nota real).

## 1. Servidor

- VPS com **Ubuntu 24.04**, 2 vCPU e **4 GB de RAM** já atendem as primeiras lojas (8 GB a partir de ~10 lojas). Disco de 50 GB.
- Um domínio ou subdomínio para o sistema (ex.: `sistema.alinhavo.com.br`) com um registro **A** apontando para o IP da VPS.
- Para os sites das lojas: um registro **A curinga** `*.lojas.alinhavo.com.br` → IP da VPS. Cada loja fica em `{slug}.lojas.alinhavo.com.br` (use esse domínio em `ALINHAVO_DOMINIO_SITES` e o IP em `ALINHAVO_IP_SERVIDOR`). O Caddy emite o HTTPS de cada site no primeiro acesso, depois de perguntar ao sistema se a loja existe (`/caddy/permitido`).
- Instale o Docker:

```bash
curl -fsSL https://get.docker.com | sh
sudo usermod -aG docker $USER   # saia e entre de novo no SSH
```

- Firewall: só as portas 22, 80 e 443.

```bash
sudo ufw allow OpenSSH && sudo ufw allow 80 && sudo ufw allow 443 && sudo ufw enable
```

## 2. Primeira instalação

```bash
git clone <repositório privado> alinhavo && cd alinhavo
cp .env.producao.example .env
nano .env        # preencha APP_URL, ALINHAVO_DOMINIO, DB_PASSWORD e o e-mail
```

Gere a chave do sistema e cole em `APP_KEY` no `.env`:

```bash
docker compose -f docker-compose.producao.yml build
docker compose -f docker-compose.producao.yml run --rm --no-deps app php artisan key:generate --show
```

> **Guarde a APP_KEY num lugar seguro (gerenciador de senhas).** Os certificados A1 das lojas são criptografados com ela. Perdeu ou trocou a chave, todas as lojas precisam reenviar o certificado.

Suba tudo:

```bash
docker compose -f docker-compose.producao.yml up -d
docker compose -f docker-compose.producao.yml ps      # tudo "Up"; o app fica "healthy"
```

As migrations rodam sozinhas quando o app sobe. O Caddy pede o certificado HTTPS na primeira visita ao domínio (leva alguns segundos).

## 3. Criar seu acesso ao painel e cadastrar lojas

Uma vez só, crie o seu acesso de operador da plataforma (senha com pelo menos 12 caracteres):

```bash
docker compose -f docker-compose.producao.yml exec app php artisan alinhavo:criar-operador
```

Depois entre em `https://SEU-DOMINIO/plataforma`. Lá você cadastra cada loja com o primeiro administrador, acompanha o uso, suspende e reativa.

Pelo terminal também dá (`php artisan alinhavo:criar-loja`). Depois do cadastro, o resto a própria loja faz pela tela.

### Mensalidade

- Preencha no `.env` os preços, a chave Pix (`ALINHAVO_PIX_CHAVE`) e o contato financeiro. Com `ALINHAVO_COBRANCA=manual`, a loja vê a chave Pix na fatura e você marca como paga no painel.
- Para cobrar pelo **Asaas**: crie a conta, gere a chave da API, use `ALINHAVO_COBRANCA=asaas` e `ASAAS_API_KEY`. Em **Integrações › Webhooks** do Asaas, cadastre `https://SEU-DOMINIO/webhooks/asaas` com os eventos `PAYMENT_RECEIVED` e `PAYMENT_CONFIRMED` e o mesmo token de `ASAAS_WEBHOOK_TOKEN`. Teste primeiro no sandbox. A loja precisa ter CNPJ cadastrado.
- O `agendador` roda `alinhavo:cobrancas` todo dia às 07:10: gera as faturas 10 dias antes do vencimento, manda os e-mails (por isso o SMTP precisa estar configurado), avisa 3 dias antes de suspender e suspende depois da carência. Quando a fatura é paga, a loja volta sozinha.

### Termos de Uso e Política de Privacidade

Os textos ficam em `resources/legal/`. São um **rascunho**: revise com um advogado e preencha `ALINHAVO_EMPRESA_*` e `ALINHAVO_FORO` no `.env`. Ao mudar o texto, mude `ALINHAVO_TERMOS_VERSAO`; os administradores aceitam de novo no próximo acesso.

## 4. Checklist de implantação na loja

1. **Configurações da loja:** razão social, CNPJ, margem padrão, desconto máximo do vendedor, parcelas sem juros, estoque mínimo.
2. **Certificado digital:** Configurações › Certificado digital. Enviar o `.pfx` do e-CNPJ A1 e a senha. Conferir estado (GO) e ambiente **Produção**.
3. **Usuários:** um por vendedor (Usuários › Novo).
4. **Categorias e grades** (Categorias): as da loja, com os tamanhos que ela usa.
5. **Carga inicial:** Produtos › Importar planilha. Baixar o modelo, preencher com a contagem da loja (uma linha por tamanho/cor) e importar. O sistema confere tudo antes e só grava quando confirmar.
6. **Etiquetas:** Produtos › selecionar › Etiquetas. Fazer uma folha de teste para acertar o alinhamento da impressora.
7. **Leitor de código de barras:** testar no Caixa (passar uma etiqueta) e em Notas de entrada (passar o código de barras de um DANFE).
8. **Primeira nota real pela SEFAZ:** ler o DANFE de uma nota recente. Se aparecer "Buscando na SEFAZ", o sistema tenta de novo sozinho.
9. **Venda de teste** no Caixa, imprimir o comprovante (impressora térmica de 80 mm) e cancelar a venda (o estoque volta).
10. **Treinamento:** vendedores (Caixa, Clientes, Estoque) e administrador (Notas, Conferência, Relatórios, Cancelamento).

### Site da loja (plano Loja física + site)

1. **Site › Aparência:** logo (PNG transparente), cores, fontes e banners.
2. **Site:** textos (sobre, trocas), WhatsApp, Instagram, estoque de segurança (padrão 1) e prazo da reserva do Pix.
3. **Produtos:** marcar "Exibir no site", enviar as fotos (a primeira é a capa) e ligar cada foto à cor. A tela Site avisa quantos produtos estão sem foto.
4. **Site › Pagamento e entrega:** credenciais de produção do Mercado Pago (Public Key e Access Token), token do Melhor Envio (com saldo para as etiquetas), CEP de origem, embalagem padrão, retirada e frete grátis. Usar **Testar as contas**.
5. **Endereço e telefone** completos em Configurações › Nota fiscal (vão na etiqueta como remetente).
6. **Compra de teste** com Pix de valor baixo, gerar a etiqueta, cancelar o pedido (o valor volta pelo Mercado Pago) e conferir o estoque.
7. Ligar **Site no ar**. Domínio próprio (opcional): Site › Domínio próprio, com CNAME do `www` para `{slug}.lojas...` e registro A do domínio para o IP do servidor.
8. Confirmar com o contador: etiquetas saem com **declaração de conteúdo** (o sistema não emite NF-e modelo 55).

## 5. Atualizar o sistema

```bash
cd alinhavo && git pull
docker compose -f docker-compose.producao.yml up -d --build
```

As migrations novas rodam sozinhas. Faça em horário sem movimento (o app fica fora do ar por poucos segundos).

## 6. Backup

- O serviço `backup` faz um `pg_dump` todo dia às 3h em `./backups` (guarda 7 diários, 4 semanais e 6 mensais).
- **Backup fora da VPS** (obrigatório: se a VPS sumir, o backup some junto). Com o [rclone](https://rclone.org) configurado para um bucket (Cloudflare R2, Backblaze B2…), agende no cron do servidor:

```bash
# crontab -e
30 3 * * * rclone sync /home/ubuntu/alinhavo/backups r2:alinhavo-backups --max-age 40d
```

- Backup na hora:

```bash
docker compose -f docker-compose.producao.yml exec backup /backup.sh
```

### Restaurar

```bash
docker compose -f docker-compose.producao.yml stop app agendador
gunzip -c backups/daily/alinhavo-AAAAMMDD.sql.gz | docker compose -f docker-compose.producao.yml exec -T postgres psql -U alinhavo -d alinhavo
docker compose -f docker-compose.producao.yml start app agendador
```

Restaure num banco vazio (ou recrie o volume do postgres antes). **Teste a restauração uma vez por mês.**

## 7. Dia a dia

- Logs do sistema: `docker compose -f docker-compose.producao.yml logs -f app`
- Notas que a SEFAZ ainda não liberou: o serviço `agendador` roda `alinhavo:consultar-sefaz` a cada 10 minutos.
- NFC-e emitidas em contingência: o mesmo `agendador` roda `alinhavo:transmitir-nfce` a cada 5 minutos. Se alguma ficar parada, veja em **NFC-e › Em contingência** e use "Transmitir agora".
- Certificados perto de vencer: o administrador de cada loja vê o aviso no Início a partir de 30 dias antes.
- Rodar algum comando: `docker compose -f docker-compose.producao.yml exec app php artisan <comando>`
