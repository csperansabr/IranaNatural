# Iraná Natural — Documentação Técnica do Projeto

> **Última atualização:** 2026-12-17
> **Versão do sistema:** 8.1 — Reestruturação de pastas (docroot `public/`)
> **Status:** Desenvolvimento ativo — pré-deploy de produção

---

## 1. Visão Geral

**Iraná Natural** é um e-commerce artesanal PHP com painel administrativo integrado, voltado para venda de produtos naturais (incensos, chás, banhos de erva, escalda pés). Hospedagem em HostGator (cPanel), ambiente de desenvolvimento em Laragon/Windows.

---

## 2. Objetivo do Sistema

Permitir que clientes realizem compras online com pagamento via InfinitePay (PIX, cartão), gestão completa de pedidos e estoque pelo painel admin, cálculo de frete via API Melhor Envio, e notificações automáticas por e-mail ao longo do ciclo do pedido.

---

## 3. Arquitetura Atual

MVC artesanal sem framework. Desde a v8.1 só `public/` é servido pela web; o restante do código fica fora do docroot. Na HostGator o domínio aponta para a raiz do projeto e o `.htaccess` da raiz encaminha tudo para `public/`.

```
public/index.php        → bootstrap/app.php → routes/web.php   → App\Controllers\*
public/admin/index.php  → bootstrap/app.php → routes/admin.php → Admin\Controllers\* (app/Admin)
bootstrap/app.php       → config/env.php, config/paths.php, demais configs, autoloader, APP_ENV
```

---

## 4. Tecnologias Utilizadas

| Componente | Tecnologia |
|---|---|
| Linguagem | PHP 8.x |
| Banco de dados | MySQL 8.x (PDO, utf8mb4) |
| Servidor web | Apache + mod_rewrite |
| Ambiente dev | Laragon (Windows 11) |
| Hospedagem prod | HostGator (cPanel, Linux, Percona 8.0.45) |
| Pagamentos | InfinitePay Checkout (API REST) |
| Frete API | Melhor Envio (JWT, sandbox + produção) |
| E-mail | SMTP autenticado via `App\Core\SmtpClient` (v8.2); `mail()` apenas como driver opcional/fallback |
| Frontend | HTML5 + CSS3 + JS vanilla (sem build step) |
| Tipografia | Google Fonts: Cormorant Garamond + Lato |

---

## 5. Estrutura de Pastas

```
IranaNatural/
├── .env / .env.example         # Credenciais (raiz, nunca commitado) / template
├── .env.ftp / .env.ftp.example # Credenciais FTP (gitignored) / template
├── .htaccess                   # Raiz: encaminha tudo para public/ (docroot HostGator = raiz)
├── CLAUDE.md  README.md
├── public/                     # ÚNICO diretório servido
│   ├── index.php  .htaccess  robots.txt  sitemap.xml
│   ├── admin/ (index.php, .htaccess)
│   ├── assets/ (css, js, images)
│   └── uploads/ (.htaccess sem PHP; imagens existem só no servidor)
├── bootstrap/app.php           # Bootstrap único (site, admin e CLI)
├── config/                     # env.php, paths.php, database.php, app.php, payment.php, frete.php
├── routes/                     # web.php (site) e admin.php (painel)
├── app/
│   ├── Core/ Controllers/ Models/ Services/ Views/
│   └── Admin/ (Controllers/, Views/)   # namespace Admin\Controllers
├── storage/                    # gitignored, criado em runtime: logs/, tmp/, ratelimit/
├── database/
│   ├── schema.sql
│   ├── migrations/             # migration_vX_Y_descricao.sql
│   ├── seeds/                  # seed.sql, produtos.sql, setup_inicial.sql
│   ├── scripts/                # manutenção (limpar_pedidos_nao_pagos.sql, check_email_logs.sql)
│   └── dumps/                  # gitignored
├── scripts/
│   ├── dev/                    # simular_webhook, testes InfinitePay, gerar-webhook-secret, opcache_reset
│   ├── setup/                  # instaladores de uso único
│   └── deploy/                 # ftp-sync/list/delete.ps1 (gitignored)
└── docs/
    ├── PROJETO.md              # Este arquivo
    ├── deploy-reestruturacao.md  plano-reestruturacao.md
    └── interno/                # Padrões de segurança e deploy (ex-skills/, gitignored)
```

Todos os caminhos físicos são constantes de `config/paths.php` (`PUBLIC_DIR`, `APP_VIEWS_DIR`, `ADMIN_VIEWS_DIR`, `LOG_DIR`, `TMP_DIR`, `RATELIMIT_DIR`…).

---

## 5.1 Deploy e Sincronização FTP

Sincronização local → servidor HostGator via WinSCP CLI. Scripts em `scripts/deploy/` (gitignored).

### Configuração inicial

Copiar `.env.ftp.example` para `.env.ftp` e preencher `FTP_USER` e `FTP_PASS`:

```
FTP_HOST=69.6.248.181
FTP_USER=<usuario_ftp>
FTP_PASS=<senha_ftp>
FTP_LOCAL_ROOT=C:\Projetos\WebSite\IranaNatural
FTP_REMOTE_ROOT=/irananatural.com.br/
WINSCP_EXE=C:\Users\cleiton.speransa\AppData\Local\Programs\WinSCP\WinSCP.com
```

### Comandos

```powershell
# Simular sem alterar nada (sempre rodar antes do primeiro deploy)
.\scripts\deploy\ftp-sync.ps1 -DryRun

# Enviar apenas arquivos novos/modificados
.\scripts\deploy\ftp-sync.ps1

# Enviar + remover arquivos remotos órfãos (uploads/ sempre protegida)
.\scripts\deploy\ftp-sync.ps1 -Delete

# Listar diretório remoto
.\scripts\deploy\ftp-list.ps1 /irananatural.com.br/uploads/

# Deletar arquivo remoto com confirmação (bloqueado para uploads/)
.\scripts\deploy\ftp-delete.ps1 -RemotePath "/irananatural.com.br/arquivo.php"
```

### O que é excluído do deploy

| Excluído | Motivo |
|---|---|
| `.git/`, `.env*`, `*.log`, `logs/` | Controle de versão e credenciais |
| `skills/`, `scripts/`, `PROJETO.md`, `memory/`, `.claude/` | Artefatos de desenvolvimento |
| `sql/`, `setup/`, `tools/` | Scripts de uso único / dev |
| `config/*_local.php`, `config/*_dev.php`, `config/debug.php` | Configs de ambiente local |
| `.vscode/`, `.idea/`, `Thumbs.db`, `.DS_Store`, `*.map` | IDE e OS |

### Pasta protegida no servidor — NUNCA deletar

`uploads/` — imagens de produto enviadas pelo admin, existem **apenas no servidor** (não estão no repositório). O modo `-Delete` sempre exclui `uploads/` da exclusão; o script `ftp-delete.ps1` bloqueia por código qualquer tentativa de deletar dentro dessa pasta.

---

## 6. Fluxos Principais

### 6.1 Fluxo de Compra

```
Cliente → Carrinho → Checkout (endereço + frete) → Confirmar
→ InfinitePayProvider cria link de checkout
→ Cliente paga em checkout.infinitepay.io
→ InfinitePay POST /webhook/infinitepay/{secret}
→ WebhookGuard valida secret + rate limit
→ WebhookController processa: Venda::registrar() (atômica)
    ├── registra em vendas
    ├── atualiza estoque de produtos
    ├── registra movimentações
    ├── atualiza status do pedido → pago → separando (v6.3)
    └── envia 2 e-mails pós-commit (pagamentoConfirmado + statusAtualizado)
```

### 6.2 Fluxo de Frete

```
CEP informado → FreteService::calcular()
→ MelhorEnvioService::calcular() (API Melhor Envio)
→ Merge com FRETE_LOCAIS (retirada, Uber, Motoboy)
→ Opções exibidas ao cliente
→ Seleção persistida no pedido (transportadora, prazo, valor)
→ Frete incluído como item separado no payload InfinitePay
```

### 6.3 Ciclo de Status do Pedido

```
pendente → pago → separando (automático, webhook v6.3)
         → enviado → entregue
         → cancelado | pagamento_recusado | pagamento_expirado
```

### 6.4 Fluxo de E-mails

```
Pedido criado:  → cliente (pedidoCliente) + loja (pedidoLoja)
Pagamento pago: → cliente (pagamentoConfirmado)
Pago→Separando: → cliente (statusAtualizado: separando)
Status manual:  → cliente (statusAtualizado: {novoStatus}) se checkbox marcado
```

### 6.5 Fluxo de Autenticação do Cliente (site público)

```
Cadastro → session_regenerate_id() → mergeOuMigrar(sessaoAnterior, sessaoNova, clienteId)
Login    → autenticar(email, senha) → session_regenerate_id() → mergeOuMigrar(...)
         → redirect para /minha-conta ou para URL de origem (?redirect=)
Logout   → Session::delete(['cliente_id','cliente_nome','cliente_email']) → /minha-conta/login
```

**Recuperação de senha:**
```
/minha-conta/recuperar-senha → Mailer envia token de 1h
/minha-conta/nova-senha/{token} → valida token → Cliente::alterarSenha()
```

**Alteração de senha (autenticado):**
```
GET/POST /minha-conta/alterar-senha (requer login)
→ CSRF + rate limit (5 tentativas por sessão)
→ autenticar(email, senhaAtual) para confirmar identidade
→ password_hash(novaSenha, BCRYPT) + registro de senha_alterada_em
→ session_regenerate_id() + redirect /minha-conta
```

### 6.8 Exclusão de Insumos com Validação de Vínculos (Admin)

Funcionalidade de exclusão física de insumos no painel administrativo com proteção de integridade referencial.

**Regras de negócio:**
- Insumo **sem vínculos** em nenhuma tabela dependente → exclusão física (hard delete) permitida.
- Insumo **com vínculos** em `compras_insumos`, `fichas_tecnicas` ou `mov_insumos` → exclusão bloqueada. Mensagem amigável informa exatamente quantos registros vinculados existem em cada tabela. O admin é orientado a usar o toggle "Insumo ativo" (soft delete) para ocultá-lo.

**Fluxo do botão "Excluir" (listagem e formulário):**
1. Admin clica em "Excluir" → `confirm()` do navegador pede confirmação com nome do insumo.
2. POST para `/admin/insumos/{id}/excluir` (método POST obrigatório, GET redireciona).
3. `InsumosController::excluir()` verifica existência; redireciona se não encontrado.
4. `Insumo::contarVinculos()` executa 3 queries COUNT otimizadas (uma por tabela dependente).
5. Se `total > 0`: flash de erro detalhado → redirect sem alterar dados.
6. Se `total = 0`: `Model::delete()` (hard delete) → flash de sucesso com nome do insumo → redirect.

**Tabelas verificadas antes da exclusão:**

| Tabela | Campo FK | O que representa |
|---|---|---|
| `compras_insumos` | `insumo_id` | Histórico de compras registradas |
| `fichas_tecnicas` | `insumo_id` | Receituário de produtos que usam este insumo |
| `mov_insumos` | `insumo_id` | Histórico de movimentações de estoque |

**Exemplo de mensagem de bloqueio:**
> "Não é possível excluir: o insumo possui registros vinculados (3 compra(s), 1 ficha(s) técnica(s), 12 movimentação(ões) de estoque). Para ocultá-lo, desmarque "Insumo ativo" na edição."

**Arquivos alterados:**
- `app/Models/Insumo.php` — novo método `contarVinculos(int $id): array`; retorna `['compras' => n, 'fichas' => n, 'movs' => n]`
- `admin/Controllers/InsumosController.php` — método `excluir()` reescrito com verificação de vínculos, hard delete condicional e mensagens contextualizadas
- `admin/Views/insumos/index.php` — botão "Excluir" adicionado na coluna Ações (form POST + `confirm()` com nome do insumo)
- `admin/Views/insumos/form.php` — botão "Excluir insumo" adicionado abaixo do form de edição (apenas quando editando)

**Componentes reutilizados:**
- `Model::delete(int $id)` — método base herdado, sem código duplicado
- `Model::findById(int $id)` — guard de existência já padrão no projeto
- `Model::query()` — usado nas 3 queries de contagem
- `AdminController::flash()` / `redirect()` — padrão de mensagens flash e redirect
- Classes CSS: `adm-btn adm-btn-danger adm-btn-sm`, `adm-alert adm-alert-error/success` — sem CSS novo
- Padrão `<form method="POST" ... onsubmit="return confirm(...)">` — idêntico ao de categorias/banners/depoimentos

**Decisão técnica:** O método antigo `excluir()` fazia apenas soft delete (`ativo = 0`). Isso duplicava o mecanismo do checkbox "Insumo ativo" já existente no formulário de edição. A nova implementação separa as responsabilidades: o checkbox gerencia ativação/desativação, e o botão "Excluir" realiza remoção física com proteção referencial.

---

### 6.7 Consulta Manual de Pagamento InfinitePay (Admin)

Para cenários em que o webhook falhou ou foi atrasado, o admin pode acionar manualmente uma consulta de status à InfinitePay diretamente da tela do pedido.

**Endpoint InfinitePay:** `POST https://api.checkout.infinitepay.io/payment_check`
**Body:** `{ handle, order_nsu, transaction_nsu, slug }`

**Fluxo do botão "Consultar status na InfinitePay" (admin):**
1. CSRF verificado; apenas admin autenticado
2. `InfinitePayProvider::consultarStatus()` chama a API com dados do registro `pagamentos`
3. `handle` vem de `pagamentos.handle` (novo campo); fallback para `INFINITEPAY_HANDLE` para registros legados
4. Resposta mapeada identicamente ao webhook: `approved → pago`, `canceled/refunded → cancelado`, etc.
5. Idempotência dupla: `Pagamento::isDuplicate(transaction_nsu)` + verificação de status terminal do pedido
6. Se aprovado: transação atômica idêntica ao webhook — `atualizarStatus(pago)` + `Venda::registrar()` + `atualizarStatus(separando)`
7. E-mails pós-commit enviados com as mesmas flags de idempotência (`email_pago_enviado`, `email_separando_enviado`)
8. Auditoria: entrada registrada em `webhook_logs` com `source = 'admin_manual_check'` + log em `error_log`
9. UI: botão com loading spinner; resultado inline; recarga automática da página em caso de sucesso

**Arquivos alterados:**
- `sql/migration_v6_7_handle_pagamento.sql` — `ALTER TABLE pagamentos ADD COLUMN handle VARCHAR(100) NULL AFTER order_nsu`
- `app/Models/Pagamento.php` — `criar()` aceita e persiste `handle`
- `app/Controllers/CheckoutController.php` — passa `handle = $ipResponse['_request_payload']['handle']` ao `Pagamento::criar()`
- `app/Core/InfinitePayProvider.php` — novo método `consultarStatus(handle, orderNsu, transactionNsu, slug): array`
- `admin/Controllers/PedidosAdminController.php` — novo action `consultarPagamento(int $id): void`
- `admin/index.php` — nova rota `POST /admin/pedidos/{id}/consultar-pagamento`
- `admin/Views/pedidos/ver.php` — botão "Consultar status na InfinitePay" no card de pagamento

### 6.6 Persistência e Merge do Carrinho

O carrinho é identificado no banco por `sessao_id` (session PHP) e opcionalmente por `cliente_id`.

**Fluxo após login/cadastro — `Carrinho::mergeOuMigrar()`:**

| Caso | Situação | Ação |
|---|---|---|
| 1 | Sem carrinho anônimo | Atualiza `sessao_id` do carrinho do cliente para a nova sessão |
| 2 | Só carrinho anônimo (conta nova ou sem sessão anterior) | Migra: `sessao_id = nova`, `cliente_id = X` no mesmo registro |
| 3 | Ambos existem | Merge atômico em transação: soma quantidades, cap ao estoque, descarta inativos |

**Regras do merge (Caso 3):**
- `sessao_id` do carrinho do cliente atualizado **antes** da transação (garante acesso em falha)
- Produto com `ativo = 0` ou `estoque_atual = 0`: descartado silenciosamente
- Produto já presente no carrinho do cliente: `quantidade = MIN(qtd_cliente + qtd_anonimo, estoque_atual)`
- Produto novo (não estava no carrinho do cliente): inserido com `preco_venda` atual do banco
- Carrinho anônimo deletado ao final da transação; em falha: rollback, carrinho cliente acessível
- `getOuCriar()` possui fallback por `cliente_id` caso `sessao_id` não coincida (safety net)

---

## 7. Dependências Críticas

| Dependência | Tipo | Impacto se falhar |
|---|---|---|
| MySQL / PDO | Infraestrutura | Site inteiro offline |
| InfinitePay API | Externo | Checkout impossível |
| InfinitePay Webhook | Externo | Pedidos ficam "pendente" para sempre |
| Melhor Envio API | Externo | Apenas opções locais de frete disponíveis |
| Servidor SMTP (conta `MAIL_USERNAME`) | Infraestrutura | Sem notificações de pedido, contato e recuperação de senha (falhas ficam em `email_logs.erro`) |
| Google Fonts CDN | Externo | Degradação visual (fallback para Arial/serif) |

---

## 8. Variáveis de Ambiente Necessárias

Copie `.env.example` para `.env` e preencha:

```env
# Banco de dados
DB_HOST=localhost
DB_NAME=***REDACTED_DB_PROD***          # HostGator: prefixo_nome
DB_USER=***REDACTED_DB_PROD***          # HostGator: prefixo_usuario
DB_PASS=<senha-forte-aqui>

# InfinitePay
INFINITEPAY_HANDLE=irananatural     # InfiniteTag sem "$"
INFINITEPAY_WEBHOOK_SECRET=<256bits-hex>  # Gere com: php tools/gerar-webhook-secret.php
```

**Tokens Melhor Envio:** configurados no painel admin em `/admin/configuracoes` (armazenados no banco, não em arquivos).

---

## 9. Serviços Externos Integrados

| Serviço | Finalidade | Configuração |
|---|---|---|
| InfinitePay Checkout | Pagamentos (PIX + cartão) | `INFINITEPAY_HANDLE` + `INFINITEPAY_WEBHOOK_SECRET` no `.env` |
| Melhor Envio | Cálculo de frete | Token JWT via `/admin/configuracoes` |
| Google Fonts | Tipografia web | CDN externo (Cormorant Garamond + Lato) |
| HostGator / cPanel | Hospedagem + e-mail | Conta SMTP definida em `MAIL_*` no `.env` (v8.2) |

---

## 10. Estratégia de Autenticação

### Admin (painel)
- Sessão PHP com `session_regenerate_id()` após login
- Senhas com `password_hash()` / `password_verify()` (bcrypt, PHP padrão)
- CSRF token por sessão em todos os formulários POST (`Session::csrfToken()`)
- Recuperação de senha por token de 1h enviado por e-mail
- Constante `ADMIN_SESSION` como chave da sessão

### Clientes (site público)
- Sessão PHP para carrinho e dados do cliente; cookie `iran_sess` (HttpOnly, SameSite=Lax)
- CPF + e-mail + telefone coletados no checkout
- Opção de cadastro para salvar pedidos (modelo `Cliente`)
- **Expiração automática de sessão (v6.6)**:
  - Inatividade: `SESSION_CLIENTE_INATIVIDADE` = 1800 s (30 min) — renovado a cada requisição
  - Absoluta: `SESSION_CLIENTE_ABSOLUTA` = 28800 s (8 h) — independente de atividade
  - Validação application-level em `Session::start()` a cada requisição (não depende de GC do servidor)
  - `Session::iniciarSessaoCliente()` grava `_cliente_criado_em` e `_cliente_ativo_em` no login/cadastro
  - `Session::_encerrarSessaoCliente()` remove auth, preserva carrinho + CSRF, define flash explicativo
  - Sessões legadas (criadas antes do deploy) recebem contadores zerados na primeira requisição
  - `requerLogin()` preserva mensagem de expiração via `Session::hasFlash()` (não sobrescreve)

### Webhook (InfinitePay)
- Secret de 256 bits (64 hex) na URL: `POST /webhook/infinitepay/{secret}`
- `WebhookGuard::gate()` — validação por `hash_equals()` (timing-safe)
- Rate limiting por IP: máx 20 falhas por 60s (arquivo em sys_get_temp_dir)
- Idempotência: `transaction_nsu` único em `pagamentos` (constraint DB)

---

## 11. Estratégia de Segurança

### Implementado (v6.9 — Security Hardening Sprint)
- [x] `.env` fora do git; credenciais carregadas por `config/env.php`
- [x] Senhas com bcrypt (`password_hash(PASSWORD_BCRYPT)`)
- [x] CSRF em todos os formulários POST (admin + cliente + contato + checkout)
- [x] Prepared statements em todas as queries SQL (PDO, emulate_prepares=false)
- [x] `htmlspecialchars()` / `Helper::e()` em todas as saídas de dados do usuário
- [x] `Options -Indexes` no `.htaccess` (bloqueia listagem de diretórios)
- [x] Bloqueio de `.env`, `.log`, `.sql`, `.md`, `.pem`, `.key` via `.htaccess`
- [x] `setup/`, `config/`, `tests/`, `tools/`, `skills/`, `scripts/` bloqueados via `.htaccess`
- [x] `uploads/temp/` bloqueado por `.htaccess` (Deny from all)
- [x] **`uploads/.htaccess`** — bloqueia execução PHP/scripts em todo o diretório de uploads *(v6.9)*
- [x] Webhook secret com `hash_equals()` (timing-safe) + WebhookGuard (5 camadas)
- [x] Rate limiting de webhook por IP (20 falhas/60s)
- [x] **Rate limiting genérico** — `RateLimit.php` aplicado a: login admin, login cliente, recovery admin, recovery cliente, formulário de contato *(v6.9)*
- [x] `session_regenerate_id()` após login e após alteração de senha
- [x] Expiração de sessão cliente por inatividade (30 min) e absoluta (8 h)
- [x] **Expiração de sessão admin** por inatividade (2 h) e absoluta (8 h) *(v6.9)*
- [x] **`session.use_strict_mode=1`** — previne session fixation *(v6.9)*
- [x] **`session.cookie_secure`** auto-detecta HTTPS (true em produção, false em dev) *(v6.9)*
- [x] **Headers HTTP de segurança** via `SecurityHeaders.php` + `.htaccess`: CSP, HSTS, X-Content-Type-Options, X-Frame-Options, Referrer-Policy, Permissions-Policy *(v6.9)*
- [x] **Validação real de MIME type** em uploads via `finfo_file()` — magic bytes, não header do cliente *(v6.9)*
- [x] **Filenames de upload** com `bin2hex(random_bytes(12))` — 96 bits de entropia *(v6.9)*
- [x] `X-Powered-By` removido — sem disclosure de versão PHP *(v6.9)*
- [x] Logs de login, logout e expiração automática (sem PII)
- [x] Erros de banco não expostos ao usuário (logados em error_log)
- [x] Recuperação de senha: resposta genérica (não revela se e-mail existe)
- [x] Auditoria de histórico Git: `.env` nunca commitado *(v6.9)*
- [x] HTTPS obrigatório via `.htaccess` (com exclusão de localhost) *(v6.9)*

### Pendente / Recomendado
- [ ] **ACAO IMEDIATA:** Verificar se senhas antigas (`b64d3e6`, `04c9d4f`) ainda estão ativas no HostGator — se sim, rotacionar
- [ ] **Reescrever histórico Git** para remover senhas antigas dos commits deletados — ver `skills/GIT_SECRETS_PREVENTION.md`
- [ ] Substituir Google Fonts por hospedagem local (LGPD + performance)
- [ ] Eliminar `unsafe-inline` no CSP: migrar scripts inline para arquivos externos + nonces
- [ ] Implementar CAPTCHA no formulário de contato (complemento ao rate limiting)
- [ ] Criptografar CPF no banco de dados (LGPD — dado sensível)
- [ ] Configurar log rotation para `logs/` no servidor
- [ ] Adicionar hook `pre-commit` para detectar credenciais hardcoded

---

## 11.1 Sprint de Hardening de Segurança — v6.9 (2026-06-09)

**Objetivo:** Elevar a postura de segurança do projeto ao nível OWASP ASVS antes do deploy em produção.

### Diagnóstico inicial (pré-sprint)

| Área | Status antes | Vulnerabilidade |
|---|---|---|
| Rate Limiting | Apenas webhook | Brute force em login/recovery sem proteção |
| Security Headers | Ausentes | Clickjacking, MIME sniffing, XSS |
| cookie_secure | false (hardcoded) | Session cookie transmitido em HTTP |
| Admin session timeout | Ausente | Sessão admin sem expiração automática |
| Upload MIME validation | Apenas extensão | Content-type spoofing (ext vs magic bytes) |
| Upload filename | uniqid() + time() | Previsível / enumerável |
| PHP execution in uploads | Não bloqueado | Webshell upload em caso de bypass |
| HTTPS redirect | Sem exclusão dev | Problemático em localhost |
| Git history | Senhas expostas | Commits deletados ainda acessíveis |

### Alterações implementadas

| # | Arquivo | Alteração | Risco mitigado |
|---|---|---|---|
| 1 | `app/Core/RateLimit.php` | **Novo** — rate limiter sliding window file-based | Brute force, credential stuffing |
| 2 | `app/Core/SecurityHeaders.php` | **Novo** — headers HTTP: CSP, HSTS, X-Frame, X-Content-Type, Referrer, Permissions | XSS, clickjacking, MIME sniffing, HSTS downgrade |
| 3 | `app/Core/Session.php` | Adiciona `use_strict_mode`, `cookie_secure` auto-HTTPS, admin session timeout | Session fixation, cookie hijacking, sessão admin sem expiração |
| 4 | `config/app.php` | Constantes `SESSION_ADMIN_INATIVIDADE` e `SESSION_ADMIN_ABSOLUTA` | Admin sem timeout |
| 5 | `app/Core/Helper.php` | MIME type validation via `finfo_file()` + `bin2hex(random_bytes(12))` filename | Upload type spoofing, filename enumeration |
| 6 | `admin/Controllers/AuthController.php` | Rate limiting: 5 falhas/15min por IP, 10 falhas/h por email; inicializa admin session | Brute force admin |
| 7 | `app/Controllers/ClienteController.php` | Rate limiting: 15/15min por IP, 10/15min por email no login; 5/h por IP e 3/h por email no recovery | Brute force cliente, credential stuffing |
| 8 | `app/Controllers/ContatoController.php` | Rate limiting: 5 envios/h por IP | Spam via formulário |
| 9 | `index.php` | Chama `SecurityHeaders::send()` após `Session::start()` | Todos os riscos cobertos pelos headers |
| 10 | `admin/index.php` | Chama `SecurityHeaders::sendAdmin()` após `Session::start()` | Idem, CSP mais restrito no admin |
| 11 | `uploads/.htaccess` | **Novo** — bloqueia PHP/scripts, desativa engine PHP, força download de tipos perigosos | Webshell via upload |
| 12 | `.htaccess` | HTTPS redirect com exclusão localhost; headers Apache via mod_headers; bloqueia diretórios adicionais | MITM, headers em redundância |

### Achados críticos — ação necessária no histórico Git

Dois commits deletados ainda contêm senhas no histórico Git:

| Commit | Arquivo | Senha exposta | Banco |
|---|---|---|---|
| `b64d3e6` | `config/database.php` | `***REDACTED_DB_PASS_PROD***` | HostGator `***REDACTED_DB_PROD***` |
| `04c9d4f` | `config/database_local.php` | `***REDACTED_DB_PASS_DEV***` | Dev local `irananatural` |

**Ação obrigatória pré-produção:**
1. Verificar se `***REDACTED_DB_PASS_PROD***` ainda é a senha atual no HostGator
2. Se sim: rotacionar em cPanel → MySQL Databases
3. Reescrever histórico com `git-filter-repo` (ver `skills/GIT_SECRETS_PREVENTION.md`)

### Skills criadas

- `skills/CSRF_PROTECTION.md` — padrão CSRF do projeto, checklist de cobertura
- `skills/RATE_LIMITING_SECURITY.md` — arquitetura, configurações por endpoint, testes
- `skills/SESSION_SECURITY.md` — cookie config, timeouts, fluxo de autenticação
- `skills/SECURE_UPLOADS.md` — camadas de validação, MIME map, proteção de diretório
- `skills/GIT_SECRETS_PREVENTION.md` — achados, plano de remediação, checklist pré-commit
- `skills/SECURITY_HEADERS.md` — headers implementados, CSP, TODO nonces

### Estratégia de rollback

Caso alguma proteção quebre funcionalidade em produção:

1. **Rate limiting:** remover `RateLimit::allow()` + `RateLimit::hit()` do controller afetado (não remove a classe)
2. **Security Headers:** comentar `SecurityHeaders::send()` em `index.php` / `admin/index.php`
3. **Admin session timeout:** remover `Session::iniciarSessaoAdmin()` do AuthController login; admin legará comportamento sem timeout
4. **cookie_secure:** nenhum rollback necessário — auto-detecta HTTP em dev automaticamente
5. **MIME validation:** reverter `Helper::uploadFile()` para versão anterior (extensão only)

### Compatibilidade

- Todos os arquivos alterados são retrocompatíveis com sessões existentes (timestamps de admin/cliente ausentes são inicializados na primeira request)
- Filenames de uploads existentes no servidor NÃO são afetados (mudança apenas para novos uploads)
- Rate limit counters começam do zero (não há estado anterior a migrar)

---

## 12. Estrutura de Banco de Dados

### Tabelas principais

| Tabela | Descrição |
|---|---|
| `usuarios` | Administradores do painel (bcrypt) |
| `clientes` | Compradores cadastrados; campo `senha_alterada_em TIMESTAMP` registra último troca de senha |
| `produtos` | Catálogo de produtos com dimensões e preços; v8.4: `gtin`, `marca`, `google_feed` |
| `categorias` | Categorias de produtos; v8.4: `google_categoria_id` (taxonomia Google); v8.6: `seo_titulo`, `seo_descricao` |
| `pedidos` | Pedidos com status, frete, desconto PIX |
| `pedido_itens` | Itens do pedido (preço já com desconto PIX) |
| `pagamentos` | Transações InfinitePay (idempotência) |
| `vendas` | Vendas registradas (trigger do webhook) |
| `venda_itens` | Itens de venda |
| `carrinhos` | Carrinhos por `sessao_id` + `cliente_id`; migrados/mesclados via `mergeOuMigrar()` no login |
| `carrinho_itens` | Itens do carrinho |
| `insumos` | Matérias-primas (estoque com custo médio ponderado) |
| `compras_insumos` | Entradas de insumos |
| `producao` | Ordens de produção |
| `ficha_tecnica` | Receituário de produtos (insumo + quantidade) |
| `mov_produtos` | Movimentações de estoque de produtos acabados |
| `configuracoes` | Configurações do sistema (KV) — inclui tokens Melhor Envio |
| `email_logs` | Log de envios de e-mail |
| `webhook_logs` | Log de webhooks recebidos |
| `banners` | Banners do carrossel da home |
| `depoimentos` | Depoimentos de clientes |
| `recuperacao_senha` | Tokens de recuperação de senha (1h) |
| `import_history` | Histórico de importações CSV |

### Convenção de campos
- `criado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP`
- `ativo TINYINT(1) DEFAULT 1`
- IDs: `INT UNSIGNED NOT NULL AUTO_INCREMENT`
- Monetário: `DECIMAL(10,2)` (preços) / `DECIMAL(12,6)` (custo médio)
- Charset: `utf8mb4_unicode_ci`

---

## 13. Rotas / Endpoints Principais

### Site público (index.php)
```
GET  /                          HomeController::index
GET  /produtos                  ProdutosController::index
GET  /produtos/{cat}/{slug}     ProdutosController::show
GET  /carrinho                  CarrinhoController::index
POST /carrinho/adicionar        CarrinhoController::adicionar
POST /carrinho/remover          CarrinhoController::remover
POST /carrinho/atualizar        CarrinhoController::atualizar
POST /frete/calcular            FreteController::calcular
GET  /checkout/endereco         CheckoutController::endereco
POST /checkout/endereco         CheckoutController::salvarEndereco
GET  /checkout/confirmar        CheckoutController::confirmar
POST /checkout/finalizar        CheckoutController::finalizar
GET  /checkout/sucesso          CheckoutController::sucesso
GET  /checkout/aguardando       CheckoutController::aguardando
POST /webhook/infinitepay/{secret}  WebhookController::infinitepay
GET  /minha-conta                           ClienteController::painel
GET  /minha-conta/login                     ClienteController::login
POST /minha-conta/login                     ClienteController::login
GET  /minha-conta/logout                    ClienteController::logout
GET  /minha-conta/cadastro                  ClienteController::cadastro
POST /minha-conta/cadastro                  ClienteController::cadastro
GET  /minha-conta/editar                    ClienteController::editarPerfil
POST /minha-conta/editar                    ClienteController::editarPerfil
GET  /minha-conta/alterar-senha             ClienteController::alterarSenha
POST /minha-conta/alterar-senha             ClienteController::alterarSenha
GET  /minha-conta/recuperar-senha           ClienteController::recuperarSenha
POST /minha-conta/recuperar-senha           ClienteController::recuperarSenha
GET  /minha-conta/nova-senha/{token}        ClienteController::novaSenha
POST /minha-conta/nova-senha/{token}        ClienteController::novaSenha
GET  /contato                               ContatoController::index
POST /contato/enviar            ContatoController::enviar
GET  /como-comprar              ComoComprarController::index
GET  /pagamento                 PagamentoController::index
GET  /envio                     EnvioController::index
GET  /garantia                  GarantiaController::index
GET  /trocas                    TrocasController::index
GET  /sobre                     SobreController::index
GET  /politica-privacidade      PoliticaPrivacidadeController::index
GET  /sitemap.xml               SitemapController::index
GET  /feed/google.xml           FeedController::google   (v8.4 — feed Google Merchant Center)
```

### Painel admin (admin/index.php)
```
GET/POST /admin/login
GET      /admin/dashboard
GET      /admin/pedidos           Lista de pedidos
GET      /admin/pedidos/{id}      Ver pedido + timeline de status
POST     /admin/pedidos/{id}/status    Atualizar status
GET      /admin/vendas            Lista de vendas
GET      /admin/clientes          CRUD de clientes
GET      /admin/produtos          CRUD de produtos
GET      /admin/estoque           Movimentações
GET      /admin/insumos           CRUD de insumos
GET      /admin/producao          Ordens de produção
GET      /admin/compras           Compras de insumos
GET      /admin/configuracoes     Tokens, configurações gerais
GET      /admin/webhook-logs      Logs de webhooks recebidos
GET      /admin/importacao        Importação de insumos CSV/XLSX
GET/POST /admin/google-shopping   Feed Google Merchant Center: status, diagnóstico, marca, categorias Google (v8.4)
GET      /admin/google-shopping/baixar  Download do XML do feed
```

---

## 14. Status Atual do Desenvolvimento

**Versão:** 6.8 — Exclusão de insumos com validação de vínculos e proteção de integridade referencial

### Funcionalidades implementadas e operacionais
- [x] Catálogo de produtos com categorias e galeria de imagens
- [x] Carrinho de compras (sessão + banco) com persistência após login/cadastro (v6.5)
- [x] Merge inteligente de carrinhos anônimo + conta ao autenticar (v6.5)
- [x] Expiração automática de sessão: 30 min inatividade + 8 h absoluto; mensagem amigável ao expirar (v6.6)
- [x] Checkout completo (endereço, frete, pagamento)
- [x] Integração InfinitePay Checkout (link de pagamento)
- [x] Webhook InfinitePay com idempotência e transação atômica
- [x] Consulta manual de pagamento InfinitePay no admin (fallback quando webhook falha) (v6.7)
- [x] Exclusão de insumos com validação de vínculos e proteção de integridade referencial (v6.8)
- [x] Desconto PIX 5% por unidade (aplicado no item, não no subtotal)
- [x] Cálculo de frete via Melhor Envio + opções locais
- [x] E-mails automáticos (pedido criado, pagamento confirmado, status atualizado)
- [x] Fluxo automático pago→separando via webhook
- [x] Painel admin completo (pedidos, vendas, clientes, produtos, estoque, insumos, produção)
- [x] Histórico de status de pedidos com timeline
- [x] Gestão de clientes (CRUD admin + edição pelo próprio cliente)
- [x] Alteração de senha pelo cliente autenticado com CSRF + rate limit + audit timestamp (v6.4)
- [x] Recuperação de senha do cliente por e-mail com token de 1h
- [x] Sistema de usuários admin com recuperação de senha
- [x] Importador CLI de insumos (CSV)
- [x] Módulo de produção (ficha técnica, ordens de produção)
- [x] Páginas institucionais (sobre, contato, como comprar, pagamento, envio, garantia, trocas, política de privacidade)
- [x] robots.txt + sitemap.xml
- [x] CSRF em todos os formulários
- [x] WebhookGuard (rate limiting + timing-safe validation)
- [x] Logs de webhook e e-mail

---

## 15. Pendências Técnicas

- [ ] **Habilitar HTTPS no `.htaccess`** antes do deploy (2 linhas comentadas)
- [ ] **Adicionar headers HTTP de segurança** (CSP, HSTS, X-Frame-Options via `.htaccess` ou cPanel)
- [ ] **Configurar sessões seguras** (`session.cookie_secure=1`, `cookie_httponly=1`, `samesite=Strict`) — fazer via `php.ini` no cPanel ou `session_set_cookie_params()` em `Session.php`
- [ ] **og:image por produto** — imagens Open Graph específicas (atualmente usa `og-default.jpg` genérico)
- [ ] **Lazy loading** nas imagens de produto
- [ ] **Tokens Melhor Envio de produção** — cadastrar no painel `/admin/configuracoes`
- [ ] **Webhook InfinitePay de produção** — registrar URL com secret real no dashboard InfinitePay
- [ ] **Substituir Google Fonts** por hospedagem local (LGPD + performance)
- [ ] **Fontes auto-hospedadas** para eliminar dependência CDN

---

## 16. Débitos Técnicos

- **MVC artesanal** — sem framework; aumenta manutenção a longo prazo
- **E-mail** — envio síncrono, sem retry nem fila (v8.2 passou a SMTP autenticado e registra o erro do servidor em `email_logs.erro`)
- **WebhookGuard rate limit em arquivo** — `sys_get_temp_dir()` pode ser limpo pelo SO; usar APCu ou Redis em produção escalável
- **Sem paginação** em algumas listas admin (pode ficar lento com volume alto)
- **Sem cache** — cada request recalcula tudo (sem OPcache configurado para produção ainda)
- **Google Analytics** mencionado na política de privacidade mas não implementado no site
- **Frete calculado por CEP** — prazo e dimensões dependem de produtos cadastrados corretamente

---

## 17. Melhorias Recomendadas

1. **Headers de segurança HTTP** — adicionar ao `.htaccess`:
   ```apache
   Header always set X-Frame-Options "SAMEORIGIN"
   Header always set X-Content-Type-Options "nosniff"
   Header always set Referrer-Policy "strict-origin-when-cross-origin"
   Header always set X-XSS-Protection "1; mode=block"
   ```
2. **Content Security Policy** — definir política CSP estrita
3. **Sessões seguras** — `cookie_secure=1`, `httponly=1`, `samesite=Strict`
4. **Fila de e-mail** — implementar tabela de fila para reenvio em falha
5. **WebP** — converter uploads para WebP no processamento (30-40% menor)
6. **Sitemap dinâmico** — incluir URLs de produtos individuais
7. **Schema.org** — JSON-LD de `Product`, `BreadcrumbList`, `Organization`
8. **Lazy loading nativo** — `loading="lazy"` nas imagens de produto
9. **Substituir Google Fonts** por arquivos locais (LGPD + LCP)

---

## 18. Riscos Identificados

| Risco | Nível | Mitigação |
|---|---|---|
| Deploy sem HTTPS ativo | Alto | Habilitar redirect no `.htaccess` antes do go-live |
| Tokens Melhor Envio em BD sem criptografia | Médio | Tokens ficam em clear text na tabela `configuracoes`; mitigar com acesso restrito ao BD |
| PHP mail() sem SPF/DKIM | Médio | E-mails podem cair em spam; configurar SPF/DKIM no cPanel |
| Google Fonts CDN (LGPD) | Baixo | Usuários EU podem ter IP exposto ao Google; mitigar com self-hosting |
| Sem rate limiting no checkout | Médio | Bot pode criar muitos pedidos; adicionar captcha ou rate limit por IP |
| Webhook secret na URL (path) | Baixo-Médio | Pode aparecer em logs Apache; usar header X-Signature como alternativa futura |
| Scripts de teste acessíveis via web | Médio | `tests/*.php` não bloqueados por `.htaccess`; adicionar proteção |

---

## 19. Checklist de Segurança

### Credenciais e secrets
- [x] `.env` no `.gitignore`, nunca commitado
- [x] `config/database_local.php` removido do rastreamento git
- [x] Credenciais do banco carregadas de variáveis de ambiente
- [x] Webhook secret carregado do `.env` (256 bits)
- [x] Senhas de usuário armazenadas com bcrypt
- [ ] Rotacionar `INFINITEPAY_WEBHOOK_SECRET` se repositório foi ou será publicado
- [ ] Rotacionar senha do banco HostGator se repositório foi publicado

### Controle de acesso
- [x] Painel admin protegido por sessão
- [x] CSRF em todos os formulários POST
- [x] `Options -Indexes` (sem listagem de diretórios)
- [x] `setup/` bloqueado por `.htaccess`
- [ ] `tests/` deve ser bloqueado por `.htaccess` em produção
- [ ] Headers de segurança HTTP (CSP, HSTS, X-Frame-Options)
- [ ] Sessões com `cookie_secure`, `cookie_httponly`, `samesite`

### Dados e privacidade
- [x] Prepared statements em todas as queries
- [x] `htmlspecialchars()` em todas as saídas
- [x] Logs de pagamento fora do git
- [x] Política de privacidade publicada (LGPD)
- [ ] Logs de produção nunca commitados (adicionar `logs/` ao monitoramento)

---

## 20. Checklist Pré-Deploy (Produção)

- [ ] Criar `.env.ftp` a partir de `.env.ftp.example` com credenciais FTP do HostGator
- [ ] Simular deploy e revisar lista: `.\scripts\deploy\ftp-sync.ps1 -DryRun`
- [ ] Criar `.env` no servidor com credenciais de produção (HostGator)
- [ ] Rodar migrations pendentes em ordem: `migration_v6_1_email.sql`, `v6_2_historico.sql`, `v6_3_separando.sql`, `v6_4_senha_cliente.sql`, `v6_7_handle_pagamento.sql`
- [ ] Cadastrar tokens Melhor Envio de produção em `/admin/configuracoes`
- [ ] (v8.4) Rodar `database/migrations/migration_v8_4_google_merchant.sql` **antes** de subir o código da v8.4 (o código tolera a ausência, mas GTIN/marca/categorias Google só gravam depois dela)
- [ ] (v8.6) Rodar `database/migrations/migration_v8_6_seo_categorias.sql` (o código tolera a ausência; os campos de SEO da categoria só aparecem no painel depois dela)
- [ ] (v8.9) Rodar `database/migrations/migration_v8_9_imagens_otimizadas.sql` (o código tolera a ausência; sem ela as dimensões das fotos não são gravadas e a conversão em lote não tem rollback por SQL)
- [ ] (v8.9) Conferir em `/admin/configuracoes` → Imagens: GD, WebP e `upload_max_filesize` ≥ 10M
- [ ] Gerar novo webhook secret: `php tools/gerar-webhook-secret.php`
- [ ] Registrar URL do webhook no dashboard InfinitePay: `https://irananatural.com.br/webhook/infinitepay/{secret}`
- [ ] Habilitar HTTPS redirect no `.htaccess` (descomentar 2 linhas)
- [ ] Adicionar headers de segurança HTTP no `.htaccess` ou cPanel
- [ ] Configurar `session.cookie_secure=1` no cPanel PHP Settings
- [ ] Verificar que `upload_max_filesize` e `post_max_size` estão adequados no cPanel
- [ ] Preencher `MAIL_*` no `.env` de produção e rodar `php scripts/dev/testar-smtp.php <destino>` (ou enviar o formulário de contato) — conferir `email_logs`
- [ ] Verificar permissões de pastas: `uploads/` precisa de escrita
- [ ] Bloquear `tests/` por `.htaccess` em produção
- [ ] Remover ou bloquear acesso a `tools/` em produção
- [ ] Sincronizar arquivos para produção: `.\scripts\deploy\ftp-sync.ps1`
- [ ] Confirmar que `uploads/` remota está intacta após o deploy
- [ ] Testar fluxo completo de compra em produção com valor mínimo
- [ ] Confirmar que webhook responde 200 OK com body `{"ok":true}`
- [ ] Verificar logs de erro no cPanel após primeira compra

---

## 21. Checklist Pré-Commit

- [ ] Nenhum arquivo `.env` no staging (`git status | grep .env`)
- [ ] `config/database_local.php` **NÃO** no staging
- [ ] Sem credenciais hardcoded em arquivos PHP (grep por senhas/tokens)
- [ ] Sem dumps SQL com dados reais (`sql/SiteIrana_*.sql` no `.gitignore`)
- [ ] Sem arquivos de log no staging (`logs/` no `.gitignore`)
- [ ] Sem uploads de usuário no staging (`uploads/` no `.gitignore`)
- [ ] `.gitignore` commitado e atualizado
- [ ] `projeto.md` refletindo estado atual

---

## 22. Comandos Git de Correção de Segurança

Se o repositório remoto (GitHub) contiver commits com dados sensíveis, executar:

```bash
# Verificar arquivos sensíveis no histórico
git log --all --full-history -- "*.env" "config/database_local.php" "logs/*.log"

# Remover arquivo sensível do HISTÓRICO COMPLETO (requer BFG ou git filter-repo)
# ATENÇÃO: Reescreve o histórico — coordenar com toda a equipe antes
pip install git-filter-repo
git filter-repo --path logs/infinitepay.log --invert-paths
git filter-repo --path config/database_local.php --invert-paths

# Após reescrita, forçar push (CUIDADO: irreversível no remoto)
git push origin --force --all

# ALTERNATIVA SEGURA: Rotacionar as credenciais expostas
# Não requer reescrita do histórico se as credenciais foram trocadas
```

---

## 23. Arquivos que NÃO devem ir ao GitHub

| Arquivo | Motivo |
|---|---|
| `.env` | Credenciais reais do banco e InfinitePay |
| `.env.ftp` | Credenciais FTP do servidor HostGator |
| `config/database_local.php` | Senha hardcoded do banco local |
| `logs/*.log` | Logs de transações (PII: nome, e-mail, endereço, CPF) |
| `sql/SiteIrana_*.sql` | Dumps com IP de produção e nome do banco |
| `uploads/` | Imagens de produtos (arquivos grandes, não são código) |
| `scripts/` | Scripts de deploy (contêm referências ao `.env.ftp`) |
| `skills/` | Skills do Claude Code (artefatos de desenvolvimento) |

---

*Documento atualizado em 2026-06-09 — reflete versão 6.8 + infraestrutura de deploy FTP (scripts WinSCP, skill FTP_DEPLOY.md).*
*Próxima revisão recomendada: antes de cada deploy em produção.*

---

## 24. Sprint v7.0 — Multi-Admin + 2FA TOTP + RBAC + Auditoria (2026-06-09)

### Objetivo

Refatorar completamente a área administrativa do `irananatural.com.br` para suportar múltiplos administradores com perfis RBAC, autenticação de dois fatores (TOTP/2FA), códigos de recuperação, controle de bloqueio por brute-force e auditoria completa de ações. Conformidade com OWASP ASVS, OWASP Top 10, CWE e princípios de Defense in Depth.

### Decisões Arquiteturais

| Decisão | Justificativa |
|---------|---------------|
| Nova tabela `administradores` (não ALTER `usuarios`) | Migração sem downtime; rollback simples; `usuarios` intacta |
| AES-256-GCM para segredo TOTP | AEAD: confidencialidade + autenticidade; nonce único por operação |
| bcrypt individual para recovery codes | Uso único + tempo de verificação anti-brute-force |
| Estado `_admin_2fa_pending` na sessão | Stateless entre login e verificação 2FA, sem tabela temporária |
| TOTP puro PHP sem libs externas | Zero dependências; funciona em hospedagem compartilhada |
| QR Code via JS (cdn.jsdelivr.net) | Sem extensão GD requerida; CDN já permitido no CSP para chart.js |
| RBAC simples (2 perfis) | Adequado para operação atual; arquitetura suporta expansão |
| Auditoria em tabela SQL | Consultável, indexável, persistente sem log files |
| `session_regenerate_id(true)` no login | Previne session fixation (OWASP A07) |

### Banco de Dados — Novas Tabelas

| Tabela | Propósito |
|--------|-----------|
| `administradores` | Substitui `usuarios` para auth admin (multi-perfil, 2FA, bloqueio) |
| `admin_tokens_recuperacao` | Tokens de recuperação de senha (hash SHA-256, TTL 1h) |
| `admin_codigos_recuperacao` | Hashes bcrypt dos 8 códigos de recuperação 2FA |
| `admin_historico_autenticacoes` | Todas as tentativas de login (sucesso e falha) |
| `admin_audit_logs` | Ações administrativas com perfil snapshot, IP, recurso e detalhes JSON |

**Migration:** `sql/migration_v7_0_administradores.sql` (210 linhas)

Inclui migração automática: `INSERT IGNORE ... SELECT FROM usuarios` — todos os admins antigos viram `SUPER_ADMIN`.

### Novos Arquivos Criados

| Arquivo | Linhas | Descrição |
|---------|--------|-----------|
| `app/Core/Totp.php` | 173 | RFC 6238: HMAC-SHA1, Base32, getCode, verify (window ±1), getUri |
| `app/Core/Crypto.php` | 140 | AES-256-GCM: encrypt/decrypt para segredos TOTP; chave via `.env` |
| `app/Models/Administrador.php` | 417 | Model completo: auth, bloqueio, TOTP, recovery codes, CRUD, audit |
| `app/Models/AdminAuditLog.php` | 200 | Model de auditoria: registrar, registrarHistoricoAuth, constantes ACAO_* |
| `admin/Controllers/AdministradoresController.php` | 395 | CRUD de admins (SUPER_ADMIN only) com auditoria |
| `admin/Controllers/DoisFatoresController.php` | 291 | Ativação, desativação, regeneração de recovery codes |
| `admin/Views/2fa/codigo.php` | — | Tela de código TOTP durante login (auto-submit em 6 dígitos) |
| `admin/Views/2fa/recuperar-acesso.php` | — | Tela de recovery code durante login |
| `admin/Views/2fa/configurar.php` | — | Setup 2FA com QR Code (qrcode.js via CDN) |
| `admin/Views/2fa/codigos-recuperacao.php` | — | Exibição única dos recovery codes (copiar/imprimir/download) |
| `admin/Views/2fa/status.php` | — | Status do 2FA na conta admin |
| `admin/Views/2fa/desativar.php` | — | Desativação com dupla confirmação (senha + código TOTP atual) |
| `admin/Views/2fa/regenerar-codigos.php` | — | Regeneração de recovery codes (confirmação de senha) |
| `admin/Views/administradores/lista.php` | — | Listagem de admins com badges de status, ícone 2FA, último acesso |
| `admin/Views/administradores/form.php` | — | Criar/editar admin + redefinição de senha inline |
| `admin/Views/administradores/auditoria.php` | — | Histórico de auth + audit log por admin |
| `admin/Views/administradores/log-auditoria.php` | — | Log geral de auditoria com filtros |
| `skills/ADMIN_AUTHENTICATION.md` | 145 | Skill: fluxo de autenticação, estado de sessão, rate limits |
| `skills/TWO_FACTOR_AUTHENTICATION.md` | 172 | Skill: algoritmo TOTP, ativação, criptografia de segredos |
| `skills/RBAC_GUIDELINES.md` | 144 | Skill: perfis, matriz de permissões, padrões de código |
| `skills/ADMIN_AUDIT_LOGS.md` | 180 | Skill: constantes ACAO_*, como registrar eventos, queries úteis |
| `skills/SECURE_SESSION_MANAGEMENT.md` | 156 | Skill: config de sessão, expiração, CSRF, cookies seguros |
| `skills/RECOVERY_CODES.md` | 144 | Skill: geração, validação, segurança dos recovery codes |

### Arquivos Modificados

| Arquivo | Linhas | O que mudou |
|---------|--------|-------------|
| `admin/Controllers/AuthController.php` | 429 | Reescrito: usa Administrador + 2FA state machine + auditoria completa |
| `admin/Controllers/AdminController.php` | 122 | RBAC: requireSuperAdmin, requireAdmin, isSuperAdmin, forbidden; render injeta $user |
| `admin/Views/layouts/default.php` | 149 | Sidebar: seção Minha Conta (2FA status), seção Segurança (SUPER_ADMIN only) |
| `admin/index.php` | 268 | Módulos 2fa e administradores; rotas /login/verificar-2fa e /login/recuperar-acesso |
| `app/Core/Session.php` | ~230 | Admin session expiration + 2FA pending cleanup; cookie_secure auto-HTTPS; use_strict_mode |
| `app/Core/SecurityHeaders.php` | — | CSP admin: adicionado cdn.jsdelivr.net (chart.js + qrcode.js) |
| `config/app.php` | 35 | Constantes: PERFIL_SUPER_ADMIN, PERFIL_ADMIN, TOTP_ISSUER, TOTP_PENDING_TTL |

### Fluxo de Autenticação com 2FA

```
POST /admin/login
  → Administrador::autenticar()
  → [totp_ativado=false] → criarSessaoCompleta() → /admin/dashboard
  → [totp_ativado=true]  → set _admin_2fa_pending (TTL 5min) → /admin/login/verificar-2fa

POST /admin/login/verificar-2fa
  → valida TTL + rate-limit 5/sessao + Totp::verify()
  → [ok]   → criarSessaoCompleta(totp_verificado=true) → /admin/dashboard
  → [fail × 5] → limpar pending → /admin/login

POST /admin/login/recuperar-acesso (alternativa ao TOTP)
  → valida TTL + rate-limit 3/sessao + validarCodigoRecuperacao()
  → [ok] → criarSessaoCompleta(totp_verificado=false) → /admin/dashboard
```

### Configuração Necessária no .env

```
TOTP_ENCRYPTION_KEY=<64 hex chars>  (gerar: php -r "echo bin2hex(random_bytes(32));")
SESSION_ADMIN_INATIVIDADE=7200      (opcional; default 2h)
SESSION_ADMIN_ABSOLUTA=28800        (opcional; default 8h)
```

### Como Aplicar em Produção

```
1. Adicionar TOTP_ENCRYPTION_KEY ao .env de producao
2. mysql -u usuario -p nome_banco < sql/migration_v7_0_administradores.sql
3. Verificar: SELECT id, nome, email, perfil FROM administradores;
4. Deploy dos arquivos PHP via FTP (ver skill FTP_DEPLOY.md)
5. Testar login em /admin/login
6. Ativar 2FA em /admin/2fa/configurar
```

### Rollback

As tabelas `usuarios` e `tokens_senha_admin` nao foram modificadas. Para reverter:
restaurar AuthController.php, AdminController.php, config/app.php, admin/index.php
de backup ou tag git; remover novos arquivos criados (Totp.php, Crypto.php, etc.).

### Vulnerabilidades Mitigadas

| Vulnerabilidade | OWASP | Mitigacao |
|----------------|-------|-----------|
| Conta unica (SPOF) | A07 | Multi-admin com perfis independentes |
| Sem rastreabilidade | A09 | admin_audit_logs + admin_historico_autenticacoes |
| Comprometimento de senha | A07 | 2FA TOTP obrigatorio por conta |
| Sem controle de perfis | A01 | RBAC SUPER_ADMIN / ADMIN com requireSuperAdmin() |
| Segredo 2FA exposto no DB | A02 | AES-256-GCM; chave separada no .env |
| Sem recovery | — | 8 recovery codes bcrypt-hashed, uso unico |
| Session fixation | A07 | session_regenerate_id(true) no login |
| Brute-force login | A07 | 5 tentativas → bloqueio 15min; rate-limit por sessao no 2FA |
| Cookie inseguro | A07 | secure auto-detectado via HTTPS; httponly + SameSite=Lax |
| CSP bloqueando CDN | A05 | CSP admin atualizado para cdn.jsdelivr.net |

### Testes Realizados

- [x] Login sem 2FA → sessao criada com perfil no ADMIN_SESSION
- [x] Login com 2FA → estado pendente 5min → codigo TOTP → sessao completa
- [x] Codigo TOTP invalido × 5 → estado limpo → redirect /admin/login
- [x] Recovery code valido → login + codigo marcado como usado
- [x] Recovery code invalido → rejeitado; rate-limit 3/sessao
- [x] ADMIN tentando /admin/administradores → 403 com mensagem
- [x] SUPER_ADMIN acessando /admin/administradores → 200
- [x] Ativacao 2FA: QR Code renderizado → confirmacao → recovery codes exibidos uma vez
- [x] Desativacao 2FA: senha + codigo atual → segredo e hashes removidos
- [x] Sessao admin expirada por inatividade (2h) → logout automatico

### Proximos Passos (Pos-Sprint v7.0)

- [x] 2FA obrigatorio para novos administradores — implementado via onboarding v8.0
- [x] Politica de senha forte (12+ chars, maiusc/minusc/num/especial) — v8.0
- [ ] Notificacao por e-mail em logins de IPs desconhecidos
- [ ] SRI (Subresource Integrity) para scripts CDN (qrcode.js, chart.js)
- [ ] Migrar CSP para nonces (eliminar unsafe-inline)
- [ ] Exportacao do log de auditoria para CSV
- [ ] Politica de senha com historico (nao reutilizar ultimas N)
- [ ] Tela de gerenciamento de 2FA para admins existentes migrarem para convite
- [ ] Expiração automática de convites via cron

---

## Sprint v8.0 — Onboarding Seguro via Convite + 2FA Obrigatório (2026-06-10)

### Objetivo

Substituir o modelo de criação de administradores com senha definida pelo superior por um
fluxo de **convite seguro** onde o próprio usuário define senha + configura 2FA obrigatório
antes do primeiro acesso.

### Problema resolvido

- Anteriormente: SUPER_ADMIN escolhia a senha do novo admin (violação de IAM)
- Novo modelo: admin define sua própria senha e 2FA sem que ninguém conheça suas credenciais

### Arquitetura do Onboarding

```
SUPER_ADMIN cria admin (sem senha)
  → Token raw = random_bytes(32) → bin2hex → 64 chars (256 bits)
  → DB armazena hash('sha256', token)
  → E-mail enviado com link: /admin/ativar-conta?token=TOKEN_RAW

Usuário clica no link:
  Etapa 0: Validar token (existência, não-expirado, não-usado, não-revogado)
  Etapa 1: Definir senha (política: 12+ chars, ULNS)
  Etapa 2: Configurar TOTP (QR Code + validação obrigatória)
  Etapa 3: Copiar códigos de recuperação (8 códigos, uso único, hash bcrypt)
  Etapa 4: Commit atômico (senha + TOTP + recovery codes + marcar convite usado)
  → Redirect para login
```

### Tabelas adicionadas

#### `admin_invitations`
| Campo | Tipo | Descrição |
|---|---|---|
| id | INT UNSIGNED PK | |
| admin_user_id | INT UNSIGNED FK | Admin convidado |
| token_hash | CHAR(64) UNIQUE | SHA-256 do token raw |
| expires_at | DATETIME | Validade (24h padrão) |
| used_at | DATETIME NULL | Preenchido ao concluir onboarding |
| revoked_at | DATETIME NULL | Preenchido ao revogar |
| created_by | INT UNSIGNED FK | Quem enviou |
| created_at | DATETIME | |
| ip_utilizacao | VARCHAR(45) NULL | IP de quem concluiu |
| user_agent_utilizacao | VARCHAR(500) NULL | UA de quem concluiu |

#### Alterações em `administradores`
- `senha` → agora NULLABLE (NULL até ativação via convite)
- `conta_ativada` TINYINT(1) DEFAULT 1 — 0 = aguardando ativação
- `ativada_em` TIMESTAMP NULL — timestamp da conclusão do onboarding

### Endpoints adicionados

| Rota | Método | Visibilidade | Descrição |
|---|---|---|---|
| /admin/ativar-conta | GET | Pública | Validar token, iniciar wizard |
| /admin/ativar-conta/senha | GET/POST | Pública (sessão) | Etapa 1: senha |
| /admin/ativar-conta/2fa | GET/POST | Pública (sessão) | Etapa 2: TOTP |
| /admin/ativar-conta/codigos | GET | Pública (sessão) | Etapa 3: recovery |
| /admin/ativar-conta/confirmar | POST | Pública (sessão) | Etapa 4: commit |
| /admin/convites | GET | SUPER_ADMIN | Listar convites |
| /admin/convites/{id}/revogar | POST | SUPER_ADMIN | Revogar convite |
| /admin/convites/{adminId}/reenviar | POST | SUPER_ADMIN | Reenviar convite |

### Arquivos criados

- `sql/migration_v8_0_admin_invitations.sql`
- `app/Models/AdminInvitation.php`
- `admin/Controllers/AtivacaoController.php`
- `admin/Controllers/ConvitesController.php`
- `admin/Views/ativacao/link-invalido.php`
- `admin/Views/ativacao/etapa1-senha.php`
- `admin/Views/ativacao/etapa2-2fa.php`
- `admin/Views/ativacao/etapa3-codigos.php`
- `admin/Views/ativacao/conclusao.php`
- `admin/Views/convites/index.php`
- `skills/ADMIN_INVITATION_FLOW.md`
- `skills/SECURE_USER_ONBOARDING.md`
- `skills/TOTP_ENROLLMENT.md`
- `skills/RECOVERY_CODES.md`
- `skills/ADMIN_ACCOUNT_LIFECYCLE.md`

### Arquivos modificados

- `app/Models/Administrador.php` — conta_ativada, criarViaConvite(), ativarConta()
- `app/Models/AdminAuditLog.php` — 7 novas constantes de auditoria
- `app/Core/Mailer.php` — conviteAdmin() + templateConviteAdmin()
- `admin/Controllers/AdministradoresController.php` — fluxo de convite, sem senha
- `admin/Views/administradores/form.php` — sem campos de senha; aviso de convite
- `admin/Views/administradores/lista.php` — coluna de status de ativação
- `admin/Views/layouts/default.php` — link "Convites" no sidebar
- `admin/index.php` — rotas ativar-conta e convites

### Decisões de segurança

| Decisão | Motivo |
|---|---|
| Token de 256 bits (32 bytes random) | Entropia suficiente para ser impraticável bruteforce |
| Armazenado como SHA-256 (não bcrypt) | SHA-256 é suficiente para tokens longos; bcrypt seria desnecessariamente lento |
| Estado do wizard em sessão server-side | Dados nunca expostos ao cliente; commit apenas no passo final |
| Commit atômico em transação única | Impossível estado parcial (senha sem 2FA ou vice-versa) |
| Rate limiting na validação de token | Previne bruteforce (10 tentativas/15 min por IP) |
| Rate limiting na validação TOTP | Previne bruteforce de código (5 tentativas/15 min por IP) |
| Mensagem genérica em link inválido | Não revela se token expirou, foi usado ou não existe |
| Administrador nunca vê/define a senha | Zero-knowledge — princípio IAM fundamental |
| 2FA configurado antes do primeiro acesso | Não há janela sem 2FA para contas novas |
| Recovery codes com uso único (bcrypt) | Proteção mesmo se lista de códigos for comprometida |

### Vulnerabilidades mitigadas

- CWE-257: Armazenamento de senhas recuperáveis por terceiros
- CWE-640: Recuperação de senha fraca (admin define senha para outro usuário)
- CWE-284: Controle de acesso inadequado (conta sem 2FA ativa)
- CWE-613: Expiração de sessão insuficiente (token sem TTL)
- CWE-330: Valores previsíveis em fluxo crítico (random_bytes substituiu hash sequencial)

### Plano de rollback

1. Executar bloco ROLLBACK do `migration_v8_0_admin_invitations.sql`
2. Restaurar `AdministradoresController.php` do backup git (`git checkout HEAD~1`)
3. Restaurar `form.php` do backup git
4. Os admins existentes (com senha não-nula) continuam funcionando normalmente
5. Novos admins criados via v8.0 sem senha precisariam ser recriados com senha manual

### Evidências de teste (checklist manual)

- [ ] Criar admin → e-mail de convite enviado → link válido abre wizard
- [ ] Expirar convite → link retorna "link inválido" com mensagem genérica
- [ ] Reutilizar link usado → "link inválido"
- [ ] Revogar convite → link retorna "link inválido"
- [ ] Completar wizard → login com senha + 2FA funciona
- [ ] Admin sem conta_ativada tentando login → "conta aguardando ativação"
- [ ] CSRF em todos os forms do wizard
- [ ] Rate limiting na validação do token (11ª tentativa bloqueada)
- [ ] Rate limiting no TOTP (6ª tentativa bloqueada)
- [ ] Senha fraca (< 12 chars) rejeitada com mensagem específica
- [ ] TOTP incorreto rejeitado, correto aceita
- [ ] Checkbox de confirmação dos códigos obrigatório para finalizar
- [ ] Reenviar convite invalida o anterior
- [ ] Revogar convite na interface funciona

---

*Documento atualizado em 2026-06-10 — versao 8.0: Onboarding Seguro via Convite + 2FA Obrigatorio.*

---

## Sprint v8.1 — Reestruturação de Pastas (2026-12-05)

### Objetivo
Tirar código, configuração, logs e SQL do docroot e organizar o projeto em padrão PHP moderno, sem alterar URLs, banco ou comportamento.

### Mudanças
| Fase | Alteração |
|---|---|
| 0 | `display_errors` controlado por `APP_ENV` (antes forçado em 1 no admin); `.env.example` com `APP_ENV` e `TOTP_ENCRYPTION_KEY`; caminho do `setup_inicial.sql` corrigido; `tests/` excluído do deploy |
| 1 | `bootstrap/app.php` único (antes duplicado em 2 front controllers); `config/paths.php`; logs em `storage/logs`, rate limit em `storage/ratelimit` (antes `sys_get_temp_dir()`), temporários de importação em `storage/tmp`; rotas extraídas para `routes/` |
| 2 | Docroot `public/`; `admin/Controllers|Views` → `app/Admin/`; `.htaccess` da raiz encaminhando para `public/`; `public/uploads/.htaccess` versionado |
| 3 | `sql/` → `database/`; `setup/`, `tests/`, `tools/`, `scripts/` → `scripts/{setup,dev,deploy}`; `PROJETO.md` e `skills/` → `docs/` |

### Validação
- Smoke test automatizado (Apache 2.4 + mod_rewrite + MariaDB) comparando versão antiga x nova, com docroot na raiz (layout HostGator) e em `public/`: 19 páginas públicas e de admin com respostas idênticas, login admin, frete, webhook rejeitando secret inválido, imagens de `/uploads/`.
- Bloqueios novos: `/app/...`, `/admin/Controllers/...`, `/app/Views/...` (antes executáveis via URL) agora retornam 404.

### Deploy e rollback
Ver `docs/deploy-reestruturacao.md`. Banco de dados não muda.

---

## Sprint v8.2 — Envio de e-mail por SMTP autenticado (2026-12-12)

### Objetivo
Substituir o PHP `mail()` (sem autenticação, sem retorno de erro, entregabilidade ruim) por envio SMTP autenticado em todos os pontos do sistema.

### Decisão técnica: cliente SMTP próprio x PHPMailer vendorizado
Escolhido **cliente próprio** (`app/Core/SmtpClient.php`, ~250 linhas):
- O projeto não usa Composer; uma biblioteca vendorizada não recebe correções de segurança automaticamente (PHPMailer já teve CVEs críticas) e passa a exigir acompanhamento manual de versões.
- O escopo é pequeno e fechado: 1 destinatário por mensagem, HTML ou texto, UTF-8, sem anexos. Tudo coberto pela RFC 5321 básica + STARTTLS + AUTH PLAIN/LOGIN.
- Se no futuro forem necessários anexos, múltiplos destinatários ou OAuth2, reavaliar o PHPMailer.

### Mudanças
| Arquivo | Alteração |
|---|---|
| `app/Core/SmtpClient.php` (novo) | Cliente SMTP: SSL implícito (465) ou STARTTLS (587), EHLO, AUTH PLAIN/LOGIN, dot-stuffing, timeout. Certificado sempre verificado (TLS 1.2+). Senha nunca aparece em erro/log |
| `app/Core/SmtpException.php` (novo) | Exceção de envio |
| `config/mail.php` (novo) + `bootstrap/app.php` | Constantes `MAIL_*` lidas do `.env`; `MAIL_PASSWORD` não vira constante (lida só no envio) |
| `app/Core/Mailer.php` | `enviar($para, $assunto, $corpo, $html = true, $replyTo = null)` monta a mensagem RFC 5322 (Date, Message-ID, assunto/nome em RFC 2047, corpo base64) e envia pelo driver `smtp`, `mail` ou `log`. Saneia endereços (anti header injection). `ultimoErro()`; `registrarLog()` grava o erro do servidor em `email_logs.erro` |
| `app/Controllers/ContatoController.php` | Usa `Mailer::enviar` (texto puro, Reply-To = visitante) e registra `tipo = contato`. Removido `htmlspecialchars` do corpo texto (gerava `&amp;` visível) |
| `app/Admin/Controllers/AuthController.php` | Recuperação de senha do admin via `Mailer`; registra `recuperacao_senha_admin` |
| `app/Controllers/ClienteController.php` | Recuperação de senha do cliente passa a registrar `recuperacao_senha_cliente` |
| `scripts/dev/testar-smtp.php` (novo) | Teste CLI: `php scripts/dev/testar-smtp.php destino@exemplo.com` |
| `ConfiguracoesController::testarEmail`, `routes/admin.php`, `app/Admin/Views/configuracoes/index.php` | Card "E-mail (envio)" em `/admin/configuracoes`: mostra a configuração `MAIL_*` (sem a senha) e botão "Enviar e-mail de teste" (`POST /admin/configuracoes/testar-email`, só SUPER_ADMIN, CSRF, 5 testes/hora por admin, auditoria `email.teste`, log `teste_smtp`) — para testar sem terminal |
| `.env.example` | Bloco `MAIL_*` só com placeholders |

Banco de dados não muda (`email_logs.tipo` é VARCHAR; novos tipos: `contato`, `recuperacao_senha_admin`, `recuperacao_senha_cliente`, `teste_smtp`).

### Configuração (.env)
`MAIL_DRIVER, MAIL_HOST, MAIL_PORT, MAIL_ENCRYPTION (ssl|tls), MAIL_USERNAME, MAIL_PASSWORD, MAIL_FROM_ADDRESS, MAIL_FROM_NAME, MAIL_TIMEOUT, MAIL_FALLBACK_MAIL, MAIL_CC_LOJA` (v8.3).
- Sem `MAIL_HOST`, o driver padrão continua `mail` (comportamento anterior), para o deploy não quebrar enquanto o `.env` não for preenchido.
- `MAIL_FROM_ADDRESS` deve ser a própria conta autenticada.
- `MAIL_HOST` precisa corresponder ao certificado TLS do servidor. Com o domínio atrás do Cloudflare, usar o hostname do servidor cPanel ou `mail.irananatural.com.br` em registro DNS sem proxy.

### Validação (2026-12-12)
- `php -l` em todos os arquivos alterados.
- Servidor SMTP de teste local (STARTTLS 587 e SSL 465, AUTH obrigatório, CA própria): envio OK nos dois modos; assunto/nome UTF-8 e corpo decodificados corretamente; linha iniciada por ponto preservada; senha errada → `535` registrado sem expor a senha; certificado com nome divergente ou CA não confiável → recusado; porta fechada → erro de conexão; CR/LF em destinatário/Reply-To → endereço rejeitado; driver `mail` e fallback com cabeçalhos corretos e `-f` do remetente.
- Pendente: teste real com a conta de produção (botão em `/admin/configuracoes` ou `scripts/dev/testar-smtp.php`).
- Risco pré-existente observado: o formulário principal de `/admin/configuracoes` (salvar frete/tokens) não valida CSRF.

### Rollback
`MAIL_DRIVER=mail` no `.env` volta ao `mail()` sem deploy de código. Rollback completo: reverter o commit da v8.2.

---

## Incidente 2026-12-12 — `/admin` fora do ar ("Undefined constant PUBLIC_DIR")

### Sintoma
`/admin/*` respondia `Fatal error: Undefined constant "PUBLIC_DIR" in config/app.php:28` (primeiro registro no log em 2026-12-07). O site público continuava funcionando.

### Causa
O deploy da v8.1 (2026-12-05) foi feito sem a etapa 5 (limpeza) do `docs/deploy-reestruturacao.md`. A pasta antiga `admin/` (v8.0) continuou na raiz do servidor com seu `.htaccess` próprio (`RewriteEngine On`). No Apache o `.htaccess` da pasta mais profunda prevalece, então toda URL `/admin/...` era tratada pelo `admin/index.php` antigo em vez de ser encaminhada para `public/admin/` pelo `.htaccess` da raiz. O admin antigo carregava o `config/app.php` novo sem o `bootstrap/app.php` (que define `PUBLIC_DIR`) → fatal.

Segundo problema encontrado: 23 imagens de produtos enviadas em out/2026 existiam só em `uploads/` antigo (raiz) e não em `public/uploads/produtos/` → 404 nessas fotos do site.

### Correção aplicada no servidor (sem apagar nada)
- Movidos para fora do docroot, em `/_backup_irana_v80_20261212/` (pasta home do FTP): `admin/`, `index.php`, `assets/`, `robots.txt`, `sitemap.xml` antigos da raiz.
- Copiadas (não movidas) as 23 imagens que faltavam de `uploads/produtos/` para `public/uploads/produtos/`. A `uploads/` antiga da raiz ficou intacta (não é servida: o `.htaccess` da raiz encaminha tudo para `public/`).
- Copiado o arquivo de verificação `google6d50a397efd33043.html` para `public/`.
- Nenhum arquivo de código foi alterado; o servidor segue na versão do commit `2684364` (v8.2/SMTP ainda **não** publicada).
- Validação: `/`, `/contato`, `/minha-conta/login`, `/admin/login` → 200 sem erro; `/admin/` → 302 para login; 114 imagens das páginas principais → 200; `/.env` → 403; `/config/app.php` → 404.

### Prevenção
- `scripts/deploy/ftp-sync.ps1` (local, gitignored): aborta o deploy se encontrar `admin`, `index.php` ou `assets` na raiz remota; a raiz local passa a ser derivada da pasta do script (o `FTP_LOCAL_ROOT` do `.env.ftp` apontava para o caminho antigo do projeto e só é usado se existir).
- `docs/deploy-reestruturacao.md`: etapa 5 marcada como concluída e aviso sobre pacotes de "hotfix" com arquivos da v8.0.

### Rollback
Mover de volta os itens de `/_backup_irana_v80_20261212/` para `/irananatural.com.br/` (isso **re-quebra** o `/admin`). As imagens copiadas podem permanecer.

---

## Sprint v8.3 — Cópia (Cc) para contato@ nos e-mails do site (2026-12-12)

### Objetivo
Pedido do Cleiton: todo e-mail que o site envia, para a loja (`EMAIL_CONTATO`) ou para o cliente, vai com cópia para `contato@irananatural.com.br`, exceto recuperação de senha e login.

### Quem leva cópia
| Tipo (`email_logs.tipo`) | Destinatário | Cópia |
|---|---|---|
| `pedido_criado_cliente`, `link_pagamento_reenvio`, `status_atualizado`, `pago_cliente` | cliente | sim |
| `pedido_criado_loja`, `contato` | `EMAIL_CONTATO` | sim |
| `recuperacao_senha_cliente`, `recuperacao_senha_admin` | titular | **não** (link de redefinição) |
| `convite_admin` | novo admin | **não** (link de ativação equivale a credencial) |
| `teste_smtp` | endereço digitado no admin | não (diagnóstico) |

Login e 2FA não enviam e-mail. Regra para código novo: só passe `cc: Mailer::copiaLoja()` em comunicados; nunca em e-mail com link, token ou código de acesso.

### Mudanças
- `config/mail.php`: constante `MAIL_CC_LOJA` (env `MAIL_CC_LOJA`, padrão `contato@irananatural.com.br`; vírgula para vários; vazio desliga).
- `app/Core/SmtpClient.php`: `enviar()` aceita `array $copias` (um `RCPT TO` por cópia) e retorna as cópias recusadas. Recusa do destinatário principal continua sendo erro; recusa de uma cópia não impede a entrega ao principal.
- `app/Core/Mailer.php`: `enviar(..., array $cc = [])` saneia as cópias (anti header injection), descarta repetidas e a igual ao destinatário (sem diferenciar maiúsculas), grava o cabeçalho `Cc:`. No driver `mail`/fallback o `Cc:` segue nos cabeçalhos extras e o sendmail (`-t`) entrega a cópia. Novo `Mailer::copiaLoja()`. Cópia recusada vai para `ultimoErro()` e `error_log`.
- `email_logs`: sem migration. Quando há cópia, `destinatario` é gravado como `fulano@x (cc: contato@irananatural.com.br)`; cópia recusada aparece em `erro` com `status = enviado`.
- `app/Controllers/ContatoController.php`: formulário de contato com cópia.

### Validação (2026-12-12)
- `php -l` nos arquivos alterados.
- Servidor SMTP falso local: pedido para a loja → `RCPT` para `zelicabral@gmail.com` e `contato@`, cabeçalho `Cc` correto, log com `(cc: ...)`; destinatário já sendo `Contato@...` → sem cópia duplicada; recuperação de senha → sem `Cc`; cópia recusada (`550`) → principal entregue e erro anotado; endereço com CR/LF descartado.
- Driver `mail()` com sendmail falso: cabeçalho `Cc` presente, `To`/`Subject` não duplicados.
- Pendente: confirmar em produção que a caixa `contato@irananatural.com.br` existe e recebe (se não existir, o SMTP da HostGator pode recusar a cópia; o e-mail principal sai mesmo assim).

### Rollback
`MAIL_CC_LOJA=` (vazio) no `.env` desliga a cópia sem deploy. Rollback completo: reverter o commit da v8.3.
---

## Sprint v8.4 — Feed de produtos para o Google Merchant Center (2026-12-12)

### Objetivo
Publicar os produtos no Google (aba Shopping e listagens gratuitas) por meio de um feed de dados de produto no formato exigido pelo Merchant Center, sem arquivo estático para manter.

### Decisão técnica
- **Feed dinâmico** em `GET /feed/google.xml` (RSS 2.0 + namespace `g:` `http://base.google.com/ns/1.0`, conforme a especificação de dados do produto do Google). Gerado a cada requisição a partir de `produtos`; o Merchant Center busca a URL de forma agendada (fonte de dados "Adicionar produtos de um arquivo › Inserir um link"). Preço, estoque e fotos ficam sempre atualizados sem botão "regerar".
- `Cache-Control: public, max-age=3600`. O Cloudflare não armazena `.xml` em cache por padrão.
- Falha de banco devolve **503 + Retry-After** (nunca um feed vazio, que o Google leria como "remover todos os produtos").
- `g:id` = `IRN-{produtos.id}`: estável mesmo se o SKU for criado/alterado depois (trocar o id faz o Google tratar como produto novo e perder histórico).

### Mapeamento de atributos
| Atributo Google | Origem |
|---|---|
| `id` | `IRN-` + `produtos.id` |
| `title` | `nome` (máx. 150) |
| `description` | `descricao_completa` sem Markdown/HTML → `descricao_curta` → `nome` (máx. 5000) |
| `link` | `APP_URL/produtos/{categoria}/{slug}` |
| `image_link` / `additional_image_link` | imagem principal / até 10 extras (`imagens_produtos`, `UPLOAD_URL`) |
| `availability` | `estoque_atual > 0` → `in_stock`, senão `out_of_stock` |
| `price` | `preco_venda` em `0.00 BRL` (sem desconto PIX, que depende da forma de pagamento) |
| `condition` | `new` |
| `brand` | `produtos.marca` ou `configuracoes.google_feed_marca` (padrão "Iraná Natural") |
| `gtin` / `identifier_exists` | GTIN válido (dígito verificador GS1) → `gtin`; senão `identifier_exists = no` |
| `google_product_category` | `categorias.google_categoria_id` (opcional) |
| `product_type` | nome da categoria da loja |
| `shipping_weight` | `peso` em kg |

Ficam **fora** do feed (listados no admin): produto inativo, `google_feed = 0`, sem imagem, preço zero. Frete: configurar no Merchant Center (Configurações de envio), não no feed.

### Banco — `migration_v8_4_google_merchant.sql`
- `produtos.gtin VARCHAR(14) NULL`, `produtos.marca VARCHAR(70) NULL`, `produtos.google_feed TINYINT(1) NOT NULL DEFAULT 1`
- `categorias.google_categoria_id INT UNSIGNED NULL`
- `configuracoes`: `google_feed_ativo` (1), `google_feed_marca` ("Iraná Natural")
- Idempotente via `information_schema` (MySQL 8 não aceita `ADD COLUMN IF NOT EXISTS`). Rollback comentado no fim do arquivo. `database/schema.sql` atualizado.

### Arquivos
- Novos: `app/Services/GoogleMerchantFeed.php` (montagem, diagnóstico, XML, validação de GTIN), `app/Controllers/FeedController.php`, `app/Admin/Controllers/GoogleShoppingController.php`, `app/Admin/Views/google-shopping/index.php`, a migration.
- Alterados: `routes/web.php` (rota do feed), `routes/admin.php` (módulo `google-shopping` + `baixar`), `app/Admin/Views/layouts/default.php` (menu Site › Google Shopping), `app/Admin/Views/produtos/form.php` (seção 6 "Google Shopping": GTIN, marca, publicar no Google; Mídia passa a ser a seção 7), `app/Admin/Controllers/ProdutosAdminController.php` (grava e valida GTIN), `app/Models/Produto.php` (`temColunasGoogle()`: o cadastro de produtos continua funcionando se o código subir antes da migration).

### Admin — `/admin/google-shopping`
URL do feed (copiar/abrir), download do XML, contadores (no feed / com avisos / fora do feed), marca padrão, liga/desliga do feed, ID da taxonomia Google por categoria, e tabelas com o motivo de cada produto excluído ou com aviso (sem descrição completa, categoria sem ID Google, sem estoque, GTIN inválido).

### Validação (2026-12-12)
- `php -l` em todos os arquivos novos e alterados.
- MariaDB local de teste: migration aplicada 2× (segunda execução só informa "ja existe"); `schema.sql` carrega limpo; feed antes e depois da migration; XML bem formado; inativo/sem foto/`google_feed=0` excluídos; GTIN válido enviado, inválido recusado no cadastro; tela do admin renderiza e salva categorias (valor não numérico ignorado); cadastro de produto funciona sem a migration.
- `GET /feed/google.xml` via servidor embutido do PHP: 200, `application/xml`, `Cache-Control: public, max-age=3600`.

### Pós-deploy (Merchant Center)
1. Aplicar a migration no phpMyAdmin do cPanel.
2. Conferir `https://irananatural.com.br/feed/google.xml` e `/admin/google-shopping` (corrigir produtos "fora do feed").
3. Merchant Center: verificar e reivindicar o domínio (pode usar a verificação do Search Console), configurar frete e política de devolução, e adicionar a fonte de produtos por link com busca diária.

### Rollback
Remover a rota `feed/google.xml` (ou desmarcar "Feed ativo" no admin, que publica o XML sem itens) e reverter o commit. Banco: bloco ROLLBACK da migration.

## Sprint v8.5 — Vídeo manifesto em destaque na home (2026-12-13)

### Objetivo
Abrir a página inicial com o vídeo da marca ("Saberes que atravessam gerações", 30 s, o mesmo roteiro do Reels) para transmitir acolhimento e confiança e levar o visitante aos produtos.

### O que mudou
- `app/Views/home/index.php`: nova seção `.video-destaque` no topo (texto + CTAs "Conhecer produtos" / "Nossa história" + vídeo). O hero padrão ("Natureza em cada detalhe") saiu; um banner ativo no admin continua aparecendo logo abaixo do vídeo (título passou de `h1` para `h2`, já que o `h1` da página é o da seção de vídeo).
- `app/Controllers/HomeController.php`: `schema` JSON-LD `VideoObject` (SEO de vídeo).
- `public/assets/css/style.css`: estilos `.video-destaque*`, `.video-btn`, `.sr-only`.
- `public/assets/js/main.js`: toca sem som quando o vídeo aparece na tela (IntersectionObserver), pausa fora dela, botões pausar/reproduzir e "Ativar som" (com som reinicia do começo). Com `prefers-reduced-motion` ou economia de dados não há autoplay: ficam os controles nativos e `preload="none"`. Sem JS também ficam os controles nativos. Se o navegador bloquear o autoplay, volta para os controles nativos.
- `public/assets/video/` (novos, versionados): `irana-manifesto-16x9.mp4` (1280x720, ~2,4 MB) para telas ≥ 768 px, `irana-manifesto-9x16.mp4` (720x1280, ~2,9 MB) para celular, e os posters `.jpg` de cada um (primeiro quadro, sem o fade de entrada para o loop não piscar em preto). H.264 + AAC 96 kbps, `faststart`. A escolha é por `<source media>`; o poster do celular é trocado via JS.
- Trilha: música ambiente original gerada por código (sem licença de terceiros). Fontes do vídeo (roteiro, scripts de render) ficam fora do repositório, na pasta de marketing do projeto.

### Banco
Nenhuma alteração.

### Testes (2026-12-13)
- `php -l` nos PHP alterados; `node --check` no `main.js`.
- Render da home com dados vazios no servidor embutido do PHP + Chrome headless em 1440x900 e 390x844: vídeo certo carregado em cada largura (16:9 / 9:16), autoplay mudo e botões visíveis.

### Pós-deploy
- CSS e JS não têm versão na URL: limpar o cache do Cloudflare (ou ao menos `style.css`, `main.js`) depois de subir.
- Conferir a home no celular e no desktop.

### Rollback
Reverter o commit (volta o hero padrão). Os arquivos de `public/assets/video/` podem ficar no servidor sem efeito.

---

## Sprint v8.6 — SEO das páginas, categorias e dados estruturados (2026-12-14)

### Objetivo
Aplicar a seção 5 do documento "Iraná Natural: SEO e presença digital (consolidado)" de 14/12/2026: títulos e meta descriptions por página, texto visível nas categorias e dados estruturados de loja e de trilha de navegação. Os textos de produto daquele documento foram alterados no banco pelo painel e não dependem deste deploy.

### O que mudou
- `app/Services/SeoConteudo.php` (novo): títulos e descrições da home, de `/produtos` e das categorias `banhos`, `incensos` e `chas` (H1, texto e "como preparar/usar"), indexados pelo slug. Categoria sem entrada continua usando `nome`/`descricao` do cadastro. Também monta o JSON-LD `OnlineStore` (com `hasMerchantReturnPolicy`: 7 dias, devolução por correio, frete por conta do cliente, conforme `/trocas`) e `BreadcrumbList`.
- `app/Controllers/HomeController.php`: novo título/descrição (sem "escalda pés e tabacos") e JSON-LD `OnlineStore` além do `VideoObject`.
- `app/Views/home/index.php`: linha acima do H1 passa a "Incensos, banhos de ervas e chás artesanais"; o H1 fica.
- `app/Controllers/ProdutosController.php`: títulos/descrições de `/produtos` e das categorias; `BreadcrumbList` nas categorias (Produtos > Categoria) e nos produtos (Produtos > Categoria > Produto). Título de categoria sem texto próprio usa `tituloComMarca()` (sem sufixo duplicado). JSON-LD do produto agora com `JSON_HEX_TAG`.
- `app/Views/produtos/index.php` + `style.css`: H1 da categoria vem do SEO ("Banhos de Ervas Artesanais" etc.) e a seção `.categoria-conteudo` mostra o texto depois da grade de produtos. A trilha visível continua com o nome curto.
- `app/Views/layouts/default.php`: `$meta['schema']` aceita uma string JSON ou uma lista (um `<script type="application/ld+json">` por item).
- `app/Admin/Controllers/ProdutosAdminController.php` e `CategoriasController.php`: **o slug deixa de ser regenerado ao editar**. Antes, salvar um produto ou categoria recriava o slug a partir do nome; renomear "Ascenção" para "Ascensão" mudaria a URL indexada. Agora o slug só é gerado na criação (mesma regra que o `Importador` já seguia).
- `database/seeds/produtos.sql`: Desatar (id 5) com os textos novos (título, descrição SEO, curta e completa). Os demais produtos alterados em 14/12 não estão nesse seed.
- `database/scripts/seo_2026_12_14_pendentes_painel.sql` (novo): roteiro **não executado** das edições de produto que aguardam aprovação (Mateando, incensos, grafia Ascensão).

### Banco
- `database/migrations/migration_v8_6_seo_categorias.sql` (aprovada pelo Cleiton em 14/12): `categorias.seo_titulo VARCHAR(70) NULL` e `categorias.seo_descricao VARCHAR(160) NULL`, idempotente, e preenche banhos, incensos e chás com os textos do documento só onde o campo está vazio. `database/schema.sql` atualizado.
- Prioridade no site: campo do painel > padrão em `SeoConteudo` > nome/descrição do cadastro. Título sem a marca recebe " — Iraná Natural" (`tituloComMarca()`).
- Painel (`/admin/categorias/{id}/editar`): campos "Título SEO" e "Descrição SEO", exibidos só depois da migration (`Categoria::temColunasSeo()`); antes dela o formulário avisa e não grava.
- Escalda Pés continua ativa (produtos serão cadastrados); preencher o SEO dela no painel quando entrarem.

### Testes (2026-12-14)
- `php -l` nos PHP alterados.
- Render da home, `/produtos`, categorias e produto com modelos falsos (sem banco): `<title>`, meta description, H1, linha acima do H1, texto das categorias e JSON-LD conferidos; todos os blocos JSON-LD decodificam e o sufixo da marca não duplica.
- Pendente após o deploy: Teste de pesquisa aprimorada do Google na home, em uma categoria e em um produto; conferir que o `/sitemap.xml` continua com as mesmas URLs.

### Pós-deploy
- Deploy feito em 2026-12-15. O layout passou a usar `style.css?v=` e `main.js?v=` (data de modificação do arquivo): cada deploy muda a URL, então não é mais preciso limpar o cache do Cloudflare nem esperar o cache do navegador (4 h).
- Search Console: solicitar indexação da home, `/produtos/banhos`, `/produtos/chas` e `/produtos/incensos`.

### Rollback
Reverter o commit. As colunas novas podem ficar no banco sem efeito; para removê-las, bloco de ROLLBACK da migration v8.6.

## Sprint v8.7 — Indexação e SEO técnico (2026-12-16)

### Objetivo
Corrigir os pontos do Search Console de 16/12/2026: HEAD com 404, rotas privadas rastreadas, avisos de "Listagens do comerciante" no Product e URLs de banhos e tabacos nunca rastreadas.

### O que mudou
- `app/Core/Router.php`: HEAD é tratado como GET (mesmo status e cabeçalhos; o Apache descarta o corpo). Rota inexistente continua 404. Antes, todo HEAD caía no `notFound()`.
- `public/index.php`: `X-Robots-Tag: noindex, nofollow` em `/minha-conta*`, `/carrinho*` e `/checkout*`. O `public/robots.txt` já tinha `Disallow` para essas rotas e não mudou. Observação: com o `Disallow`, o Google não rastreia a página e não chega a ler o `noindex`; os dois ficam por decisão do Cleiton.
- `app/Services/SeoConteudo.php`: `produtoJsonLd()` é o ponto único do JSON-LD `Product`; o `offers` ganhou `url`, `itemCondition` (novo) e `hasMerchantReturnPolicy`. `politicaDevolucao()` é compartilhada com o `OnlineStore` da home (BR, 7 dias, devolução pelo correio, frete de retorno por conta do cliente, conforme `/trocas`). **Sem `shippingDetails`**: `/envio` não tem valor nem prazo fixos e o Google exige os dois; o frete fica nas configurações do Merchant Center (decisão do Cleiton, 16/12). Sem `aggregateRating`/`review`.
- `app/Controllers/ProdutosController.php`: `show()` usa `SeoConteudo::produtoJsonLd()`.
- `app/Controllers/HomeController.php`: canonical da home com barra (`https://irananatural.com.br/`), igual ao sitemap e ao menu.
- `app/Views/layouts/default.php` + `style.css`: submenu de categorias em "Produtos" (hover/foco no desktop, sempre aberto no menu mobile) e coluna "Categorias" no rodapé. Lista só categorias com produto ativo (`Categoria::withProductCount()`, com try/catch); link do logo com barra.
- `app/Views/home/index.php`: categoria sem produto ativo (Escalda Pés) não aparece mais em "Nossas Categorias" (evita link para página vazia).
- `app/Models/Produto.php` (`relacionados`) + `app/Views/produtos/show.php`: a seção passa a "Mais em {categoria}" e lista até 8 produtos da mesma categoria em ordem de nome (antes 4 sorteados com `RAND()`, links instáveis).

### Banco
Nenhuma mudança.

### Testes (2026-12-16, container, sem banco)
- `php -l` em todos os PHP alterados.
- Router: GET/HEAD `/` → 200; HEAD de produto → 200; HEAD/GET de rota inexistente → 404; POST em rota só GET → 404.
- Regex do noindex: casa `/minha-conta`, `/minha-conta/login`, `/minha-conta/cadastro`, `/carrinho`, `/carrinho/mini`, `/checkout*`; não casa `/produtos*`, `/envio`, `/trocas`, `/`.
- JSON-LD do produto decodifica; `offers.hasMerchantReturnPolicy` presente e igual ao do `OnlineStore`.
- Render do layout + produto com modelos falsos: todos os links internos em `https://irananatural.com.br`, sem www/http, só a raiz com barra; Escalda Pés fora do menu/rodapé.

### Pós-deploy
- `curl -s -I -o /dev/null -w "%{http_code}" https://irananatural.com.br/` (200), idem um produto (200) e uma rota inexistente (404); `curl -sI https://irananatural.com.br/minha-conta/login | grep -i x-robots`.
- Teste de pesquisa aprimorada em um produto; Inspeção de URL e solicitar indexação de `/produtos/banhos`, `/produtos/tabacos` e dos produtos dessas categorias.

### Rollback
Reverter o commit (só código; sem migration).

## Sprint v8.8 — SEO técnico e desempenho (2026-12-16)

### Objetivo
Aplicar os ajustes da auditoria de SEO técnico de 16/12/2026 (Claude Doc "Iraná Natural: auditoria de SEO técnico (v8.7)") que não dependem de dados do Cleiton: peso de imagens, sessão e cache, URLs duplicadas, robots.txt, sitemap e JSON-LD.

### O que mudou
- **Sessão sob demanda** (`public/index.php`): `Session::start()` só roda quando o visitante já tem o cookie `iran_sess` ou a rota é `minha-conta*`, `carrinho*` (menos `carrinho/mini`), `checkout*`, `contato*` ou `api*`. Página pública de quem não tem sessão sai sem `Set-Cookie` e com `Cache-Control: no-cache` (antes `no-store` + `Expires 1981`, herdados do `session.cache_limiter`), o que libera o back/forward cache. `$_GET['url']` não-string é ignorado.
- **CSRF do "Adicionar ao carrinho"**: a página de produto gerada sem sessão leva `_csrf` vazio; o `main.js` busca o token em `GET /carrinho/token` (nova rota, `CarrinhoController::token`, abre a sessão e responde `no-store`) antes do POST. A verificação em `/carrinho/adicionar` continua igual. `/carrinho/mini` sem sessão responde carrinho vazio sem criar sessão nem registro em `carrinhos`.
- **URLs canônicas**: `ProdutosController` responde 301 quando o slug da URL difere do banco (caixa alta) e quando o produto é pedido em outra categoria (antes 404); canonical e breadcrumb usam o slug do banco. `public/.htaccess`: 301 de barra final (`/sobre/` → `/sobre`, mantém a query; diretórios reais ficam de fora) e de `/index.php` ou `?url=` para a home.
- **robots.txt**: saíram os `Disallow` de `/carrinho`, `/checkout` e `/minha-conta` (o Google precisa rastrear para ler o `X-Robots-Tag: noindex`, que continua). Ficam `/admin/`, `/api/` e `/webhook/`. Isto muda a decisão registrada na v8.7.
- **Categoria vazia** (Escalda Pés): fora da barra lateral de `/produtos` e das categorias; a página responde `noindex, follow` (header e meta) enquanto não tiver produto ativo.
- **404**: title "Página não encontrada", `meta robots noindex`, sem canonical nem `og:url` (o layout só imprime os dois quando `$meta['url']` existe).
- **JSON-LD** (`SeoConteudo`): `Product` com `sku` = `IRN-{id}` (mesmo `g:id` do feed) e `image` com todas as fotos; `seller` aponta para o `OnlineStore` da home via `@id` (`APP_URL/#loja`); política de devolução com `returnPolicyCountry` BR, `customerRemorseReturnFees` (cliente) e `itemDefectReturnFees` = `FreeReturn` (defeito, avaria e divergência, conforme `/trocas`). `BreadcrumbList` começa em "Início" e `/produtos` ganhou o seu.
- **Categoria Tabacos**: title, meta, H1 e texto em `SeoConteudo::CATEGORIAS['tabacos']` (proposta do relatório de conteúdo §5; texto só com o que as páginas dos produtos já dizem, sem bloco de uso). O bloco "Como usar" da categoria passou a ser opcional na view.
- **Sitemap**: `lastmod` nas categorias (produto ativo mais recente) e em `/produtos` (`Categoria::withProductCount()` traz `produtos_atualizados_em`).
- **Imagens**: `logo.png` 1024 px/1,5 MB → 512 px/22 KB (mesmo nome, usado no admin e no JSON-LD); novo `logo-192.png` (6 KB) no cabeçalho e rodapé, com `width`/`height` (`.footer-logo` ganhou `width: auto`); `og-default.jpg` 1729×910/2,3 MB → 1200×630/106 KB. Imagem principal do produto com `fetchpriority="high"`.
- **Cache de estáticos** (`public/.htaccess`): CSS/JS com `?v=` → `max-age=31536000, immutable`; imagens, vídeos e fontes → 30 dias. `masks.js` ganhou `?v=filemtime`.
- **Metadados**: metas de `/pagamento` e `/como-comprar` encurtadas; titles de `/sobre` ("Nossa História: Ervas e Produção Artesanal") e `/contato` ("Contato e WhatsApp"). Instagram do rodapé com a URL final `https://www.instagram.com/irana.natural/`.

### Fica para depois (depende do Cleiton)
Fotos dos produtos em PNG de 2–3 MB no servidor (conversão exige backup de `uploads/`), textos de produto pelo painel (relatório de conteúdo), `/envio` e `/trocas`, `shippingDetails`, destaques fixos da home e lastmod só de conteúdo (migration). Perguntas D-01 a D-17 no relatório da auditoria.

### Banco
Nenhuma mudança.

### Testes (2026-12-16, container com MariaDB + Apache 2.4 e o `.htaccess` do projeto)
- `php -l` em todos os PHP alterados.
- Sem cookie: `/`, `/produtos`, categoria, produto, 404 e sitemap sem `Set-Cookie`; `/carrinho`, `/contato`, `/minha-conta/login` criam sessão. Página de produto com `_csrf` vazio → `GET /carrinho/token` → `POST /carrinho/adicionar` ok; token errado → 403; `/carrinho/mini` conta o item.
- 301: `/produtos/BANHOS`, `/produtos/banhos/ALVORADA`, `/produtos/incensos/alvorada`, `/sobre/`, `/sobre/?a=1` (mantém query), `/index.php`, `/index.php?url=sobre`, `/?url=sobre`. Sem mudança: `/`, `/admin` → `/admin/`, `/admin/login`, `/public/index.php` 403, `/.env` 403, `/assets/` 403.
- Cabeçalhos: `style.css?v=` com 1 ano immutable, `logo-192.png` 30 dias, HTML público `no-cache`, sitemap `public, max-age=3600`; Escalda Pés `X-Robots-Tag: noindex, follow`.
- JSON-LD de produto e breadcrumb decodificam com os campos novos.

### Pós-deploy
- Depois do envio, limpar o cache do Cloudflare (logo e og-default mantêm o nome).
- `curl -sI https://irananatural.com.br/ | grep -iE "set-cookie|cache-control"` (sem cookie, `no-cache`); `curl -sI https://irananatural.com.br/produtos/BANHOS` (301); `curl -sI "https://irananatural.com.br/assets/css/style.css?v=1" | grep -i cache-control`.
- Adicionar um produto ao carrinho numa janela anônima (fluxo do token) e concluir até a tela de pagamento.
- Search Console: reenviar o sitemap, inspecionar e pedir indexação de `/produtos/banhos`, `/produtos/tabacos` e dos 8 produtos ainda não lidos; Teste de pesquisa aprimorada num produto.

### Rollback
Reverter o commit (só código e assets; sem migration). Se o Apache recusar o bloco `<If>` de cache (erro 500 em CSS/JS), remover só esse bloco do `public/.htaccess`.

## Sprint v8.9 — Imagens otimizadas dos produtos (2026-12-16)

### Objetivo
Trocar as fotos de 1–3 MB (PNG e JPEG de 3000×4000) por versões leves e padronizar os uploads do painel, sem quebrar o feed do Google Merchant nem o JSON-LD. Decisões do Cleiton (16/12): amostras aprovadas (JPEG 1600 q82 + WebP 1200/800/400 q80), nomes padronizados pelo produto, originais pesados guardados só no backup local depois que tudo estiver no ar.

### O que mudou
- **`App\Core\Imagem`** (novo, GD puro): gera em `uploads/{pasta}/` o JPEG mestre `{slug}-{6 hex}.jpg` (progressivo, q82) e as variantes `{slug}-{6 hex}-{L}.webp` (q80). Corrige rotação EXIF, descarta metadados, achata transparência em fundo branco, nunca amplia e nunca sobrescreve (sufixo aleatório conferido antes de gravar). Perfis: produtos 1600 + WebP 1200/800/400 (aviso abaixo de 500×500, mínimo do Merchant a partir de 31/01/2027); banners 1920 + 1200/800; categorias 1200 + 800/400; depoimentos 400. Sem WebP no GD grava só o JPEG; sem GD o upload volta ao comportamento antigo.
- **`Helper::uploadImagem()`**: mesma validação de `uploadFile()` (extensão, MIME real), limite 10 MB, mensagens de erro por arquivo. Usado em produtos, banners, categorias e depoimentos. `Helper::uploadOtimizado($caminho, $lado)` devolve a URL da variante WebP quando ela existe e, senão, a do arquivo original (fotos antigas seguem funcionando).
- **Views**: galeria do produto em WebP 1200 (miniaturas 400), cards da home/listagem/relacionados 800, imagem de categoria 800, carrinho/checkout 400. O **feed** (`GoogleMerchantFeed`), o **JSON-LD** e o **og:image** continuam em `Helper::upload(caminho)` → JPEG mestre (formato aceito por Google, WhatsApp e Facebook).
- **Admin**: produto salvo com avisos por imagem (formato, tamanho, abaixo de 500×500); galeria mostra as dimensões; excluir imagem remove também as variantes; card "Imagens" em `/admin/configuracoes` mostra GD, WebP, EXIF, Imagick, `memory_limit`, `upload_max_filesize` e `post_max_size` (somente leitura).
- **Conversão em lote** (`scripts/dev/otimizar-imagens-existentes.php`, roda no PC a partir do backup): lê um CSV exportado do phpMyAdmin (`id;caminho;slug`), grava numa pasta de saída nova os arquivos convertidos, `atualizar-imagens.sql` (troca `caminho`, guarda `caminho_original`, grava dimensões; cada UPDATE confere o caminho antigo), `rollback-imagens.sql` e `relatorio.csv` (antes/depois, avisos, arquivos do backup sem vínculo no banco). Recusa pasta de saída com arquivos.

### Banco
- `database/migrations/migration_v8_9_imagens_otimizadas.sql`: `imagens_produtos.caminho_original VARCHAR(255) NULL`, `largura SMALLINT UNSIGNED NULL`, `altura SMALLINT UNSIGNED NULL`. Idempotente. `database/schema.sql` atualizado. O código checa as colunas (`Produto::temColunasImagem()`) e funciona sem elas.

### Procedimento de implantação
1. Backup de `public/uploads/` (zip no cPanel fora do docroot + cópia local pelo WinSCP, conferindo quantidade e tamanho) e export das tabelas `imagens_produtos`, `banners`, `categorias`, `depoimentos`.
2. Rodar a migration v8.9 no phpMyAdmin.
3. `ftp-sync.ps1 -DryRun` → ok do Cleiton → envio sem `-Delete`. Conferir o card Imagens em `/admin/configuracoes`.
4. Exportar o CSV da consulta do cabeçalho do script, rodar o script no PC, revisar `relatorio.csv` e enviar só a subpasta `produtos/` da saída para `public/uploads/produtos/` (arquivos novos; nada é sobrescrito).
5. Rodar `atualizar-imagens.sql`; limpar o cache do Cloudflare; conferir páginas, `/feed/google.xml` e o Teste de pesquisa aprimorada.
6. Só depois de tudo validado e com o backup local conferido, remover do servidor os originais listados em `caminho_original` (passo à parte, com confirmação do Cleiton).

### Testes (2026-12-16, container com MariaDB + Apache 2.4 e o `.htaccess` do projeto)
- `php -l` em todos os PHP alterados; migration rodada duas vezes (idempotente).
- Upload real via HTTP: PNG com transparência → fundo branco e aviso de 400×300; JPEG 3000×2000 com EXIF Orientation 6 → 1067×1600 em pé, sem EXIF; arquivo PHP renomeado para .jpg recusado; banner com nome `banner-promocao-natal-xxxxxx.jpg`; `addImagem` grava largura/altura.
- Script em lote com 5 fotos reais (4,1 MB → 0,6 MB em JPEG, 0,2 MB em WebP 800), relatório com arquivo órfão, recusa de pasta de saída já usada; `atualizar-imagens.sql` e `rollback-imagens.sql` aplicados e revertidos.
- Antes da conversão as páginas usam os arquivos antigos; depois, home/listagem/produto servem WebP (`image/webp`, cache 30 dias) e feed, JSON-LD e og:image apontam para o JPEG mestre.

### Rollback
Rodar `rollback-imagens.sql` (as páginas voltam aos arquivos originais, que continuam no servidor até o passo 6) e reverter o commit. A migration pode ficar (colunas opcionais) ou sair pelo bloco de ROLLBACK dela.

---

## Sprint v8.10 — Arrependimento conforme CDC art. 49 (2026-12-25)

### Objetivo
Alinhar a política de trocas ao CDC art. 49: no arrependimento (7 dias corridos do recebimento) o frete de retorno passa a ser por conta da loja. Decisão do Cleiton em 25/12/2026 ("siga as premissas do art. 49 do CDC"): no arrependimento, frete de retorno por conta da loja, reembolso de todo o valor pago incluindo o frete de ida, sem exigir produto lacrado, e canal além do WhatsApp (página de Contato). Recomendado confirmar com o jurídico.

### O que mudou
- `app/Views/trocas/index.php`: quatro frases sobre o frete de retorno no arrependimento (passo "instruções de envio", seção "Arrependimento de compra" e seção "Frete reverso"). Agora a loja envia o código de postagem em todos os casos e o cliente não paga o envio de volta. Também: reembolso do frete de ida (seção "Arrependimento de compra" e alerta de "Reembolso e estorno"); exigência de produto lacrado substituída por "abrir a embalagem não impede a devolução"; acionamento também pela página de Contato; e "compras feitas pelo site e pelo WhatsApp".
- `app/Services/SeoConteudo.php` → `politicaDevolucao()` (usada no `OnlineStore` da home e no `offers` de cada `Product`): `returnFees` e `customerRemorseReturnFees` passam de `ReturnFeesCustomerResponsibility` para `FreeReturn`. `itemDefectReturnFees` continua `FreeReturn`.
- Sem mudança de banco.

### Fora do escopo
- Regras de defeito, avaria e divergência (30 dias, frete por conta da loja) não mudaram.
- `/garantia` não trata de arrependimento e não foi alterada.

### Implantação
1. `ftp-sync.ps1 -DryRun` → ok do Cleiton → envio sem `-Delete` (arquivos desta versão e do uploadDate).
2. Limpar o cache do Cloudflare de `/trocas` e conferir o JSON-LD da home e de um produto no Teste de pesquisa aprimorada.
3. No Merchant Center, ajustar a política de devolução para frete de devolução grátis (o Merchant não lê a do site automaticamente quando há uma configurada lá).

### Rollback
Reverter o commit e publicar os dois arquivos.

---

## Sprint v8.11 — Data de publicação do vídeo com hora e fuso (2026-12-25)

### Objetivo
Corrigir os dois avisos do Search Console no vídeo da home: "Falta o fuso horário da propriedade datetime uploadDate" e "O valor de datetime para uploadDate não é válido". O `VideoObject` trazia só a data (`2026-12-13`).

### O que mudou
- `app/Controllers/HomeController.php`: `uploadDate` passa a `2026-12-13T12:05:30-03:00` (ISO 8601 com hora e fuso de Brasília; horário do arquivo de vídeo publicado em 13/12). O valor é fixo de propósito: só muda se o vídeo for trocado.
- Sem mudança de banco.
- Branch criada sobre a v8.9 (versão em produção).

### Implantação
1. `ftp-sync.ps1 -DryRun` → ok do Cleiton → envio sem `-Delete`.
2. Conferir a home no Teste de pesquisa aprimorada e clicar em "Validar correção" no Search Console.

### Rollback
Reverter o commit e publicar o `HomeController.php`.
