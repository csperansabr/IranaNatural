# Plano de Reestruturação de Pastas — Iraná Natural

> Status: **EXECUTADO em 2026-12-05** na branch `refactor/estrutura-pastas` (aprovado pelo Cleiton). Publicação: `docs/deploy-reestruturacao.md`.
> Data: 2026-12-05 · Base analisada: cópia do projeto na pasta compartilhada (sem arquivos ocultos: `.htaccess`, `.env.example`, `.gitignore` e `.git/` não vieram na cópia).

## 1. Diagnóstico

### 1.1 Problemas estruturais

| # | Problema | Impacto |
|---|---|---|
| D1 | Docroot = raiz do projeto. `app/`, `config/`, `sql/`, `setup/`, `tests/`, `tools/`, `skills/`, `logs/`, `PROJETO.md` ficam dentro da área pública e dependem 100% de regras `.htaccess` para não serem servidos | Uma regra `.htaccess` errada ou ignorada (ex.: `AllowOverride` alterado pela HostGator) expõe código, dumps e logs com PII |
| D2 | Bootstrap duplicado: `index.php` e `admin/index.php` repetem os mesmos `require` de config e o mesmo autoloader | Divergência já existe: o autoloader do admin não mapeia `App\Controllers` |
| D3 | `admin/` mistura front controller público (`admin/index.php`) com código de aplicação (`admin/Controllers`, `admin/Views`) | Mesmo risco de D1 para o código do admin |
| D4 | Logs gravados em `ROOT/logs/` (6 pontos no código) e `error_log` de 190 KB solto na raiz | Logs com PII dentro do docroot |
| D5 | Rate limit e WebhookGuard gravam em `sys_get_temp_dir()` | Em hospedagem compartilhada o /tmp pode ser limpo ou compartilhado entre contas |
| D6 | `sql/` mistura schema, seeds, 25 migrations, scripts de manutenção e dumps de ambiente (`SiteIrana_*.sql`) | Difícil saber a ordem de aplicação; dumps não deveriam estar na árvore |
| D7 | Scripts CLI espalhados em `setup/`, `tests/` e `tools/` (os de `tests/` **vão para o servidor**: não estão na exclusão do `ftp-sync.ps1`) | `tests/opcache_reset.php` e `tests/simular_webhook.php` acessíveis em produção se o `.htaccess` falhar |
| D8 | `skills/` (17 documentos de padrões) e `PROJETO.md` (61 KB) na raiz, sem pasta de documentação | Documentação difícil de navegar; `PROJETO.md` repete o histórico de sprints junto com a referência técnica |
| D9 | `setup/setup_inicial.php` aponta para `setup/database/setup_inicial.sql`, que não existe | Instalador quebrado |

### 1.2 Riscos de segurança encontrados (valores não reproduzidos aqui)

| Nível | Achado | Ação recomendada |
|---|---|---|
| Alto | `config/database_local.php` contém usuário e senha do banco local em texto claro | Remover o arquivo, usar só `.env`, rotacionar a senha |
| Alto | `PROJETO.md` §11.1 registra que senhas antigas de produção continuam no histórico Git | Confirmar rotação da senha do banco no cPanel; reescrever histórico só se o repositório for publicado |
| Alto | `admin/index.php` força `ini_set('display_errors', 1)` | Controlar por `APP_ENV` no `.env` (`0` em produção) |
| Médio | Deploy por FTP sem criptografia (porta 21): usuário e senha trafegam em claro | Trocar para FTPS explícito ou SFTP no WinSCP |
| Médio | `tests/` enviado ao servidor | Incluir na exclusão do deploy (resolvido pela nova estrutura) |
| Médio | `error_log` na raiz com 2.085 linhas | Excluir do deploy/Git e rotacionar |
| Baixo | `skills/FTP_DEPLOY.md` e `PROJETO.md` citam IP do servidor FTP e caminho do usuário Windows | Mover para `.env.ftp.example` / documentação privada |

## 2. Árvore atual x proposta

### Atual
```
IranaNatural/                 ← docroot do domínio
├── index.php  .htaccess  robots.txt  sitemap.xml  error_log  PROJETO.md
├── admin/ (index.php, .htaccess, Controllers/, Views/)
├── app/ (Core/, Controllers/, Models/, Services/, Views/)
├── assets/  uploads/  config/  logs/
├── sql/  setup/  tests/  tools/  scripts/  skills/
```

### Proposta
```
IranaNatural/
├── public/                         ← NOVO docroot (único diretório servido)
│   ├── index.php                   front controller do site (enxuto, só require bootstrap + routes)
│   ├── .htaccess                   rewrite + HTTPS + headers (sem regras de "deny" de pastas internas)
│   ├── admin/
│   │   ├── index.php               front controller do admin
│   │   └── .htaccess
│   ├── assets/ (css, js, images)
│   ├── uploads/ (+ .htaccess sem PHP)   ← imagens de produto, existem só no servidor
│   ├── robots.txt
│   └── sitemap.xml
├── app/
│   ├── Core/  Controllers/  Models/  Services/  Views/
│   └── Admin/
│       ├── Controllers/            (namespace Admin\Controllers mantido)
│       └── Views/
├── bootstrap/
│   └── app.php                     ROOT, env, configs, autoloader único, Session/headers
├── routes/
│   ├── web.php                     rotas públicas (hoje dentro de index.php)
│   └── admin.php                   mapa de módulos + roteamento (hoje dentro de admin/index.php)
├── config/                         app.php, database.php, env.php, frete.php, payment.php (sem *_local.php)
├── database/
│   ├── schema.sql
│   ├── seeds/ (seed.sql, produtos.sql, setup_inicial.sql)
│   ├── migrations/ (migration_v1_1.sql … migration_v8_0_admin_invitations.sql)
│   ├── scripts/ (limpar_pedidos_nao_pagos.sql, check_email_logs.sql)
│   └── dumps/                      gitignored, nunca versionado
├── storage/                        gitignored, gravável pelo PHP
│   ├── logs/ (app, infinitepay, melhorenvio, webhook_security)
│   ├── ratelimit/
│   └── tmp/ (importação CSV/XLSX, hoje uploads/temp)
├── scripts/
│   ├── deploy/ (ftp-sync.ps1, ftp-list.ps1, ftp-delete.ps1)
│   ├── setup/ (install.php, migrate_v1_*.php, setup_inicial.php, importar-insumos/)
│   └── dev/ (simular_webhook.php, teste-infinitepay*.php, gerar-webhook-secret.php, opcache_reset.php)
├── docs/
│   ├── PROJETO.md                  referência técnica (movido da raiz)
│   ├── plano-reestruturacao.md
│   └── seguranca/                  os 17 documentos de skills/
├── .env.example  .env.ftp.example  .gitignore
├── CLAUDE.md
└── README.md                       como rodar no Laragon e como fazer deploy
```

Benefício central: só `public/` é alcançável pela web. As regras de bloqueio de pastas do `.htaccess` deixam de ser a única barreira.

## 3. Impactos no código (levantados por busca em `ROOT`, `__DIR__`, `dirname`)

| Ponto | Hoje | Depois |
|---|---|---|
| `index.php` / `admin/index.php` | `define('ROOT', __DIR__)` / `dirname(__DIR__)` + requires + autoloader | `public/index.php` → `require dirname(__DIR__).'/bootstrap/app.php'`; `public/admin/index.php` → `dirname(__DIR__, 2)` |
| Autoloader | 2 cópias | 1 cópia em `bootstrap/app.php`; `Admin\Controllers\` → `app/Admin/Controllers/` |
| `AdminController::render` e `AuthController`/`AtivacaoController` | `ROOT . '/admin/Views/...'` (14 ocorrências) | `ROOT . '/app/Admin/Views/...'` — trocar por constante `ADMIN_VIEWS` |
| `config/app.php` | `UPLOAD_DIR = ROOT.'/uploads/'` | `ROOT.'/public/uploads/'` (URL `/uploads/` não muda) |
| `ImportacaoController::TEMP_DIR` | `ROOT.'/uploads/temp/'` | `ROOT.'/storage/tmp/'` |
| Logs (6 pontos: InfinitePayProvider, WebhookGuard, FreteController, FreteService, MelhorEnvioService, tools) | `ROOT.'/logs/...'` | constante `LOG_DIR = ROOT.'/storage/logs/'` |
| RateLimit / WebhookGuard | `sys_get_temp_dir()` | `ROOT.'/storage/ratelimit/'` |
| `config/env.php` | lê `ROOT.'/.env'` | sem mudança (ROOT continua sendo a raiz do projeto) |
| Scripts CLI (`setup/`, `tests/`, `tools/`) | `dirname(__DIR__)` | `dirname(__DIR__, 2)` + correção do caminho do `setup_inicial.sql` |
| URLs públicas | `/assets/...`, `/uploads/...`, `/admin/...`, `/webhook/infinitepay/{secret}` | **sem mudança**. Webhook cadastrado na InfinitePay continua válido |
| `.htaccess` | raiz: rewrite + deny de pastas; `admin/`, `setup/`, `uploads/`, `uploads/temp/` | `public/.htaccess` + `public/admin/.htaccess` + `public/uploads/.htaccess`; os de `setup/` e `uploads/temp/` deixam de ser necessários |
| `ftp-sync.ps1` | exclusões por nome de pasta, protege `uploads/` | exclui `storage/`, `database/dumps/`, `docs/`, `scripts/`, `.env*`; protege `public/uploads/` |
| Laragon | vhost aponta para a raiz | apontar vhost para `public/` |

Nenhuma tabela, rota, namespace ou sessão muda. Sessões ativas e carrinhos não são afetados.

## 4. Riscos e mitigação

| Risco | Prob. | Impacto | Mitigação |
|---|---|---|---|
| HostGator não permitir trocar o docroot do domínio | Média | Alto | Se `irananatural.com.br` for domínio adicional (o caminho `/irananatural.com.br/` indica isso), o cPanel → Domínios permite alterar a raiz. Plano B: `.htaccess` na raiz com `RewriteRule ^(.*)$ public/$1 [L]` + `Require all denied` nas demais pastas |
| Imagens de `uploads/` no servidor não acompanharem a mudança | Média | Alto (produtos sem foto) | Mover no servidor via Gerenciador de Arquivos do cPanel (mover, não copiar/apagar); antes, baixar backup completo da pasta |
| `require` esquecido gerando erro 500 | Média | Alto | Busca automatizada por `ROOT .`/`__DIR__`, `php -l` em todos os arquivos, roteiro de smoke test no Laragon antes do deploy |
| Logs e rate limit sem permissão de escrita em `storage/` | Baixa | Médio | Criar `storage/*` com permissão 755 e `.gitkeep`; checagem no bootstrap com `error_log` |
| Webhook InfinitePay falhar durante a virada | Baixa | Alto | URL não muda; fazer a virada em horário de baixo movimento; a consulta manual de pagamento no admin recupera pedidos pendentes |

## 5. Execução em fases (cada fase entregável e reversível)

**Fase 0 — Higiene sem mudar caminhos (risco baixo)**
- Remover `config/database_local.php`, `error_log` e dumps da árvore versionada; atualizar `.gitignore`.
- `display_errors` controlado por `APP_ENV`.
- Incluir `tests/` na exclusão do deploy; corrigir caminho do `setup_inicial.sql`.
- Trocar o WinSCP para FTPS/SFTP.

**Fase 1 — Centralizar bootstrap e caminhos (risco baixo, ainda no layout atual)**
- Criar `bootstrap/app.php` e constantes `LOG_DIR`, `STORAGE_DIR`, `ADMIN_VIEWS`; trocar os usos de `ROOT.'/logs'`, `sys_get_temp_dir()` e `ROOT.'/admin/Views'`.
- Extrair rotas para `routes/web.php` e `routes/admin.php`.
- Deploy e validação em produção antes de seguir.

**Fase 2 — Docroot `public/` (risco médio, janela de manutenção)**
- Mover front controllers, `assets/`, `uploads/`, `robots.txt`, `sitemap.xml` e `.htaccess` para `public/`; `admin/Controllers|Views` para `app/Admin/`.
- No servidor: backup completo → enviar nova estrutura → mover `uploads/` para `public/uploads/` → trocar docroot no cPanel → smoke test.
- Rollback: voltar o docroot no cPanel para a raiz antiga (arquivos antigos mantidos até a validação).

**Fase 3 — Organização sem impacto em runtime**
- `sql/` → `database/`; `setup/`, `tests/`, `tools/` → `scripts/`; `skills/` → `docs/seguranca/`; `PROJETO.md` → `docs/`; `README.md`.

## 6. Smoke test após cada fase

Home, listagem e página de produto com imagem · carrinho (adicionar/remover) · cálculo de frete por CEP · checkout até gerar link InfinitePay · `tests/simular_webhook.php` (pedido → pago → separando + e-mails) · login cliente e recuperação de senha · login admin com 2FA · upload de imagem de produto · importação CSV · consulta manual de pagamento · checagem de que `/config/app.php`, `/app/Core/Database.php`, `/storage/logs/` e `/.env` retornam 403/404.

## 7. Pré-requisitos para começar

1. Acesso à pasta real do projeto no computador (a cópia compartilhada não tem `.htaccess`, `.env.example`, `.gitignore` nem `.git/`).
2. Confirmar se o projeto está versionado no Git/GitHub (para trabalhar em branch e ter rollback).
3. Confirmar no cPanel se a raiz do domínio `irananatural.com.br` pode ser alterada.
