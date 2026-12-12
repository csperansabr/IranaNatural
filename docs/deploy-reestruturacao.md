# Runbook — Publicar a nova estrutura de pastas (v8.1)

> Vale para a primeira publicação depois da reestruturação (branch `refactor/estrutura-pastas`).
> Nenhuma URL muda: site, `/admin`, `/uploads/...` e o webhook `/webhook/infinitepay/{secret}` continuam iguais. Nada a alterar na InfinitePay nem no Melhor Envio.

## O que muda no servidor

| Antes (raiz `/irananatural.com.br/`) | Depois |
|---|---|
| `index.php`, `assets/`, `robots.txt`, `sitemap.xml` | `public/...` |
| `admin/index.php` + `admin/Controllers` + `admin/Views` | `public/admin/index.php` + `app/Admin/...` |
| `uploads/` (imagens do admin) | `public/uploads/` — **mover manualmente** |
| `logs/` | `storage/logs/` (criado automaticamente) |
| `.htaccess` (rewrite para index.php) | `.htaccess` novo que encaminha tudo para `public/` |
| `.env` na raiz | **continua na raiz**, sem mudança (pode acrescentar `APP_ENV=production`) |

## 1. Antes (local, Laragon)

1. `git checkout refactor/estrutura-pastas`.
2. No `.env` local acrescente `APP_ENV=development` (exibe erros só no dev) e `APP_URL=http://irananatural.test` (ou a URL do seu vhost). Sem isso, os links e assets apontam para o domínio de produção.
3. O vhost do Laragon pode continuar apontando para a raiz (o `.htaccess` da raiz encaminha para `public/`). Opcional e mais fiel: apontar para `...\WebSite - IranaNatural\public`.
4. Mover as imagens locais: `uploads\*` → `public\uploads\` (já feito pelo Claude se o repositório local foi reestruturado por ele).
5. Teste rápido: home, produto com foto, carrinho, frete por CEP, `/minha-conta/login`, `/admin/login` + 2FA, upload de imagem de produto, importação CSV.

## 2. Backup (cPanel)

1. cPanel → Backup → baixar **backup da pasta inicial** (ou ao menos `/irananatural.com.br/`) e **dump do MySQL**.
2. Baixar cópia de `/irananatural.com.br/uploads/` por FTP: `.\scripts\deploy\ftp-list.ps1 /irananatural.com.br/uploads/` para conferir o conteúdo.

## 3. Publicação (janela de baixo movimento, ~10 min)

1. Simular: `.\scripts\deploy\ftp-sync.ps1 -DryRun` e revisar a lista (não deve aparecer `database/`, `docs/`, `scripts/`, `storage/`, `.env`).
2. Enviar: `.\scripts\deploy\ftp-sync.ps1` (sem `-Delete`).
3. **Imediatamente**, no Gerenciador de Arquivos do cPanel: abrir `/irananatural.com.br/uploads/`, selecionar `produtos`, `banners`, `depoimentos` → **Mover** para `/irananatural.com.br/public/uploads/`. (Mover, não copiar e apagar.)
4. Cloudflare → Caching → **Purge Everything** (o site passa pelo Cloudflare).
5. Conferir que `storage/` foi criado na raiz após o primeiro acesso (o PHP cria `storage/logs`, `storage/tmp`, `storage/ratelimit`). Se não criar, criar manualmente com permissão 755.

## 4. Validação em produção

- [ ] `http://www.irananatural.com.br/sobre` redireciona (301) para `https://irananatural.com.br/sobre`
- [ ] `/sitemap.xml` lista os produtos; reenviar no Search Console

- [ ] Home, listagem, página de produto **com foto**
- [ ] Carrinho, cálculo de frete, checkout até o link da InfinitePay (pode cancelar no link)
- [ ] `/minha-conta/login` e `/admin/login` + 2FA; dashboard e pedidos abrem
- [ ] Upload de imagem em um produto de teste e exibição no site
- [ ] Consulta manual de pagamento em um pedido existente (admin)
- [ ] Bloqueios: `/config/app.php`, `/app/Core/Database.php`, `/storage/logs/x.log`, `/.env`, `/public/index.php`, `/database/schema.sql` devem responder 403/404
- [ ] cPanel → Erros: sem novos erros fatais

## 5. Limpeza (depois de validado)

> **Feita em 2026-12-12** (ver `docs/PROJETO.md`, "Incidente 2026-12-12"): `admin/`, `index.php`, `assets/`, `robots.txt` e `sitemap.xml` antigos foram **movidos** para `/_backup_irana_v80_20261212/` (fora do docroot) e as fotos que só existiam em `uploads/` foram copiadas para `public/uploads/`. A `uploads/` antiga da raiz continua lá, intacta.
>
> **Por que esta etapa é obrigatória:** a pasta `admin/` antiga tem `.htaccess` próprio e, enquanto existir na raiz, captura todas as URLs `/admin` e executa o admin v8.0 com o config novo (`Fatal error: Undefined constant "PUBLIC_DIR"`). O `ftp-sync.ps1` agora aborta se encontrar `admin`, `index.php` ou `assets` na raiz remota.
>
> **Nunca** enviar ao servidor arquivos da v8.0 (commit `bc98230`) ou pacotes "hotfix" montados a partir dela: o servidor está na estrutura nova e esses arquivos derrubam o site.

1. `.\scripts\deploy\ftp-sync.ps1 -DryRun -Delete` → revisar: devem aparecer como órfãos os antigos `index.php`, `admin/`, `assets/`, `robots.txt`, `sitemap.xml`, `tests/` da raiz. `uploads/` nunca é apagada pelo script.
2. `.\scripts\deploy\ftp-sync.ps1 -Delete`.
3. Apagar manualmente a pasta antiga `/irananatural.com.br/uploads/` **somente se estiver vazia**.
4. (Opcional) Copiar o histórico de `/irananatural.com.br/logs/` para `storage/logs/` e apagar `logs/`.
5. (Opcional, recomendado) Se o cPanel permitir alterar a raiz do domínio, apontar para `/irananatural.com.br/public`. O `.htaccess` da raiz deixa de ser usado.

## Rollback

1. Restaurar o `.htaccess` da raiz anterior e os arquivos antigos a partir do backup do passo 2, **ou** `git checkout main` local e `.\scripts\deploy\ftp-sync.ps1`.
2. Mover as imagens de volta: `public/uploads/*` → `uploads/`.
3. Banco de dados não é alterado por esta mudança: nenhum rollback de SQL é necessário.
