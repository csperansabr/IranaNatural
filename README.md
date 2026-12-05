# Iraná Natural — irananatural.com.br

E-commerce de produtos naturais com painel administrativo. PHP 8 (MVC próprio, sem framework), MySQL 8, Apache, hospedado na HostGator.

## Rodar localmente (Laragon)

1. Copie `.env.example` para `.env` e preencha (use `APP_ENV=development`).
2. Crie o banco e aplique `database/schema.sql` e, em ordem, `database/migrations/*.sql` (ou `scripts/setup/install.php`).
3. Aponte o vhost para a pasta do projeto (ou, preferencialmente, para `public/`).
4. Acesse `/` (loja) e `/admin` (painel).

## Estrutura

| Pasta | Conteúdo |
|---|---|
| `public/` | Único diretório servido pela web: front controllers, assets, uploads |
| `app/` | Código da aplicação (Core, Controllers, Models, Services, Views, Admin) |
| `bootstrap/`, `config/`, `routes/` | Inicialização, configuração (caminhos em `config/paths.php`) e rotas |
| `storage/` | Logs, temporários e rate limit (gerado em runtime, fora do Git) |
| `database/` | Schema, migrations, seeds e scripts SQL |
| `scripts/` | CLI de desenvolvimento, instaladores e deploy |
| `docs/` | Documentação técnica (`docs/PROJETO.md`) e runbooks |

## Deploy

`.\scripts\deploy\ftp-sync.ps1 -DryRun` e depois `.\scripts\deploy\ftp-sync.ps1`. Detalhes em `docs/deploy-reestruturacao.md` e `docs/interno/FTP_DEPLOY.md`.

Guia para o Claude: `CLAUDE.md`.
