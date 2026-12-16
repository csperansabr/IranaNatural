# CLAUDE.md — Iraná Natural (irananatural.com.br)

Guia de contexto para o Claude trabalhar neste repositório. Documentação técnica completa e histórico de sprints: `docs/PROJETO.md` (fonte de verdade funcional). Deploy da nova estrutura: `docs/deploy-reestruturacao.md`.

## O que é

E-commerce artesanal de produtos naturais (incensos, chás, banhos de erva, escalda-pés) com painel administrativo integrado (pedidos, vendas, clientes, produtos, estoque, insumos, ficha técnica, produção, compras, importação CSV/XLSX).

- Versão atual: **8.9** (imagens otimizadas: JPEG mestre + WebP, pipeline de upload e conversão em lote; ver histórico de sprints em `docs/PROJETO.md`).
- Idioma do código, comentários, UI e commits: **português (pt-BR)**. Responder sempre em português.

## Stack e ambientes

| Item | Valor |
|---|---|
| Linguagem | PHP 8.x, `declare(strict_types=1)` nos front controllers |
| Arquitetura | MVC artesanal, **sem framework e sem Composer** (autoloader próprio em `index.php` e `admin/index.php`) |
| Banco | MySQL 8 / Percona 8.0 (PDO, `utf8mb4_unicode_ci`, `emulate_prepares=false`) |
| Web | Apache + mod_rewrite (`.htaccess`) |
| Frontend | HTML + CSS + JS vanilla, sem build step. Google Fonts (Cormorant Garamond + Lato) |
| Dev | Laragon no Windows 11 |
| Produção | HostGator compartilhada (cPanel). Docroot do domínio: `/irananatural.com.br` (raiz do projeto; o `.htaccess` da raiz encaminha para `public/`) |
| Deploy | FTP via WinSCP CLI (`scripts/deploy/ftp-sync.ps1`), sem CI/CD |

Restrições de hospedagem compartilhada: sem Composer no servidor, sem Redis/APCu garantidos, sem cron confiável, sem acesso root. Tudo precisa funcionar em PHP puro.

## Estrutura

```
public/              ÚNICO diretório servido pela web (docroot)
  index.php          front controller do site → bootstrap + routes/web.php
  admin/index.php    front controller do admin → bootstrap + routes/admin.php
  .htaccess          rewrite, HTTPS, headers; admin/.htaccess; uploads/.htaccess (sem PHP)
  assets/            css/js/images (URLs /assets/...)
  uploads/           imagens enviadas pelo admin — existem SÓ no servidor, nunca apagar
.htaccess            (raiz) encaminha tudo para public/ — o docroot da HostGator é a raiz do projeto
bootstrap/app.php    ROOT, .env, configs, política de erros (APP_ENV), autoloader único
config/              env.php (primeiro), paths.php (TODOS os caminhos físicos), database, app, mail, payment, frete
routes/web.php       rotas públicas ($router->get/post)
routes/admin.php     roteamento do admin (/admin/{modulo}/{seg1}/{seg2}/{seg3}) + guard de autenticação
app/Core/            Router, Controller, Model, Database (PDO singleton), Session, Helper, Mailer, SmtpClient, InfinitePayProvider,
                     WebhookGuard, RateLimit, SecurityHeaders, Totp, Crypto, CsvParser, XlsxParser, Importador
app/Controllers/     App\Controllers — site público, herdam App\Core\Controller
app/Models/          App\Models — herdam App\Core\Model (findAll, findById, insert, update, delete, query, queryOne, exec, transações)
app/Services/        FreteService + MelhorEnvioService
app/Views/           templates do site; layout em app/Views/layouts/default.php
app/Admin/Controllers/  Admin\Controllers — herdam AdminController (render, flash, RBAC)
app/Admin/Views/     views do admin; layout em app/Admin/Views/layouts/default.php
storage/             runtime, gitignored, criado sob demanda: logs/, tmp/ (importação), ratelimit/
database/            schema.sql, migrations/ (migration_vX_Y_descricao.sql), seeds/, scripts/ de manutenção, dumps/ (gitignored)
scripts/dev/         CLI: simular_webhook, testes InfinitePay, gerar-webhook-secret, opcache_reset
scripts/setup/       instaladores de uso único (arquivos novos aqui são gitignored)
scripts/deploy/      ftp-sync/list/delete (WinSCP, gitignored)
docs/                PROJETO.md (referência técnica + sprints), plano e runbook; docs/interno/ (padrões de segurança, gitignored)
```

Caminhos físicos só via constantes de `config/paths.php`: `ROOT, PUBLIC_DIR, APP_DIR, APP_VIEWS_DIR, ADMIN_DIR, ADMIN_VIEWS_DIR, STORAGE_DIR, LOG_DIR, TMP_DIR, RATELIMIT_DIR` (+ `UPLOAD_DIR` em `config/app.php`). Nunca montar caminho com `ROOT . '/pasta'` direto no código.

## Convenções de código

- **Rotas públicas**: adicionar em `routes/web.php` (`$router->get('padrao/{param}', 'XController', 'acao')`). Parâmetros chegam como argumentos posicionais da action.
- **Rotas admin**: registrar o módulo em `$map` e o roteamento em `routes/admin.php`; módulos sem login ficam em `$modulosPublicos`.
- **Views**: `$this->render('pasta/arquivo', compact(...))`. Escapar toda saída com `Helper::e()` / `htmlspecialchars(..., ENT_QUOTES, 'UTF-8')`.
- **Formulários POST**: sempre com `<input type="hidden" name="_csrf" value="<?= Session::csrfToken() ?>">` e `Session::verifyCsrf()` no controller.
- **Imagens** (v8.9): upload só por `Helper::uploadImagem($file, $pasta, $textoDoNome)` (gera JPEG mestre + WebP via `App\Core\Imagem`, perfis em `Imagem::PERFIS`); nas páginas use `Helper::uploadOtimizado($caminho, 1200|800|400)`; feed do Google, JSON-LD e og:image ficam em `Helper::upload($caminho)` (JPEG mestre).
- **SQL**: sempre prepared statements via `Model::query/queryOne/exec`. Nada de concatenar input.
- **E-mail**: todo envio passa por `Mailer::enviar()` (nunca `mail()` direto) e registra em `email_logs` via `Mailer::registrarLog()`. Comunicados (pedido, status, pagamento, contato) levam `cc: Mailer::copiaLoja()`; e-mail com link/token/código de acesso (senha, convite, 2FA) **nunca** leva cópia.
- **Operações financeiras/estoque**: em transação (`beginTransaction/commit/rollback`); e-mails só depois do commit.
- **Exclusão**: soft delete via `ativo = 0`; hard delete apenas quando `contarVinculos()` (ou equivalente) retornar zero.
- **Campos padrão de tabela**: `id INT UNSIGNED AUTO_INCREMENT`, `ativo TINYINT(1) DEFAULT 1`, `criado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP`, dinheiro `DECIMAL(10,2)`, custo médio `DECIMAL(12,6)`.
- **Migrations**: novo arquivo `database/migrations/migration_vX_Y_descricao.sql`, idempotente quando possível, com bloco de ROLLBACK comentado. Registrar no `docs/PROJETO.md` e no checklist de deploy.
- **Rate limit**: `RateLimit::allow()` antes e `RateLimit::hit()` na falha, em login, recuperação de senha, contato e validações de token.
- **Auditoria admin**: ações sensíveis registram em `admin_audit_logs` via `AdminAuditLog` (constantes `ACAO_*`).
- **RBAC**: `requireSuperAdmin()` para gestão de admins/convites/auditoria; perfis `SUPER_ADMIN` e `ADMIN`.

## Regras de negócio essenciais

- **Desconto PIX 5%** aplicado por unidade no item (não no subtotal); `pedido_itens` já guarda preço com desconto.
- **Ciclo do pedido**: `pendente → pago → separando` (automático no webhook) `→ enviado → entregue`; terminais `cancelado | pagamento_recusado | pagamento_expirado`.
- **Webhook InfinitePay**: `POST /webhook/infinitepay/{secret}` → `WebhookGuard::gate()` (hash_equals + rate limit por IP) → `Venda::registrar()` atômico (venda, estoque, movimentações, status). Idempotência por `transaction_nsu` único em `pagamentos` e flags `email_pago_enviado` / `email_separando_enviado`.
- **Consulta manual de pagamento** no admin (`POST /admin/pedidos/{id}/consultar-pagamento`) reutiliza exatamente a lógica do webhook e grava em `webhook_logs` com `source = 'admin_manual_check'`.
- **Frete**: Melhor Envio (token JWT sandbox/produção na tabela `configuracoes`, editado em `/admin/configuracoes`) + opções locais `FRETE_LOCAIS` (retirada, Uber, motoboy). Frete vai como item separado no payload InfinitePay.
- **Carrinho**: identificado por `sessao_id` + `cliente_id`; no login/cadastro `Carrinho::mergeOuMigrar()` soma quantidades limitadas ao estoque e descarta inativos.
- **Insumos**: custo médio ponderado; ficha técnica liga produto → insumos; produção baixa insumos.
- **Sessão do site sob demanda** (v8.8): `public/index.php` só chama `Session::start()` com cookie `iran_sess` ou nas rotas `minha-conta|carrinho|checkout|contato|api`. Rota pública nova que precise de sessão/CSRF entra nessa lista; formulário em página pública sem sessão busca o token em `/carrinho/token` (ver `main.js`).
- **Sessão cliente**: 30 min inatividade / 8 h absoluta. **Sessão admin**: 2 h / 8 h. 2FA TOTP com segredo cifrado AES-256-GCM (`TOTP_ENCRYPTION_KEY`) e 8 códigos de recuperação bcrypt.
- **Novo admin**: criado sem senha → convite por e-mail (token 256 bits, SHA-256 no banco, 24 h) → wizard senha (12+ ULNS) + 2FA + códigos → commit atômico.

## Integrações

| Serviço | Onde | Configuração |
|---|---|---|
| InfinitePay Checkout | `app/Core/InfinitePayProvider.php`, `WebhookController`, `config/payment.php` | `INFINITEPAY_HANDLE`, `INFINITEPAY_WEBHOOK_SECRET` (.env) |
| Melhor Envio | `app/Services/*` | Tokens no banco (`configuracoes`) |
| E-mail | `app/Core/Mailer.php` → `SmtpClient` (SMTP autenticado, sem dependências; `mail()` só se `MAIL_DRIVER=mail` ou fallback), log em `email_logs` | `MAIL_*` (.env), `config/mail.php`; teste: `php scripts/dev/testar-smtp.php destino@...` |
| WhatsApp admin | CallMeBot | `CALLMEBOT_PHONE`, `CALLMEBOT_APIKEY` (.env) |
| QR Code / gráficos | qrcode.js e chart.js via cdn.jsdelivr.net (liberados no CSP admin) | — |

Variáveis do `.env`: `APP_ENV (production|development), APP_URL (URL canônica; em produção o padrão é https://irananatural.com.br), DB_HOST, DB_NAME, DB_USER, DB_PASS, INFINITEPAY_HANDLE, INFINITEPAY_WEBHOOK_SECRET, TOTP_ENCRYPTION_KEY, SESSION_ADMIN_INATIVIDADE, SESSION_ADMIN_ABSOLUTA, CALLMEBOT_PHONE, CALLMEBOT_APIKEY, MAIL_DRIVER, MAIL_HOST, MAIL_PORT, MAIL_ENCRYPTION, MAIL_USERNAME, MAIL_PASSWORD, MAIL_FROM_ADDRESS, MAIL_FROM_NAME, MAIL_TIMEOUT, MAIL_FALLBACK_MAIL, MAIL_CC_LOJA`. Valores de servidor (SetEnv) têm precedência sobre o `.env`.

- **URLs**: sempre `APP_URL` (nunca `$_SERVER['HTTP_HOST']`). Domínio canônico `https://irananatural.com.br`; www e http redirecionam 301 em `public/.htaccess` e `public/admin/.htaccess`.
- **Sitemap**: gerado por `SitemapController` em `/sitemap.xml` (não existe arquivo estático).
- **Google Merchant Center** (v8.4): feed RSS 2.0 `g:` gerado por `App\Services\GoogleMerchantFeed` em `/feed/google.xml` (FeedController); diagnóstico e configuração em `/admin/google-shopping`. Mudou campo de produto exposto ao Google? Atualize o mapeamento no serviço e na seção v8.4 do PROJETO.md.

## Segurança — regras inegociáveis

1. **Nunca** escrever credencial, token, senha ou chave em arquivo versionado, em documentação ou em resposta. Use `env('CHAVE')` e cite só o nome da variável.
2. Não ler nem exibir o conteúdo de `.env`, `.env.ftp`, `config/*_local.php`, dumps em `database/dumps/` ou `storage/logs/` além do estritamente necessário; nunca copiá-los para outro lugar.
3. Só `public/` é servido. Nada sensível entra em `public/`; não executar PHP em `public/uploads/`. Logs e temporários vão para `storage/`.
4. `public/uploads/` existe só no servidor: nenhuma operação pode apagá-la ou sobrescrevê-la (o `ftp-sync.ps1 -Delete` já a protege).
5. Mudanças em autenticação, sessão, webhook ou headers seguem os documentos em `docs/interno/` (ex.: `SESSION_SECURITY.md`, `TWO_FACTOR_AUTHENTICATION.md`).

## Como trabalhar aqui

- Antes de alterar comportamento, ler a seção correspondente do `docs/PROJETO.md` e o controller/model envolvido; preservar idempotência e transações.
- Não existe suíte de testes automatizada. Validar com `php -l` nos arquivos alterados, `scripts/dev/simular_webhook.php` para fluxo de pagamento e roteiro manual no Laragon.
- Mudanças de banco: sempre migration nova + atualizar `docs/PROJETO.md` (seção 12 e checklist pré-deploy).
- Toda entrega relevante atualiza `docs/PROJETO.md` (nova seção de sprint com objetivo, arquivos alterados, rollback, testes).
- Deploy: sempre `.\scripts\deploy\ftp-sync.ps1 -DryRun` antes do envio real; nunca deploy sem a aprovação do Cleiton.

## Riscos conhecidos (abertos)

- A senha que estava em `config/database_local.php` (arquivo removido em 2026-12-05) deve ser rotacionada no MySQL local.
- Senhas antigas expostas no histórico Git (commits citados no `docs/PROJETO.md` §11.1) — confirmar rotação no HostGator.
- Deploy por FTP sem TLS (porta 21) — preferir FTPS/SFTP no WinSCP.
- `app/Admin/Views/produtos/form.php` linhas 163/166 geram warning "array offset on null" em `/admin/produtos/novo` (pré-existente).
- Usuário de teste ou dados de demonstração nunca devem ir para produção (`database/seeds/` é só para dev).
