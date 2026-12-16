<?php
define('APP_NAME',       'Iraná Natural');

// URL canônica do site. NUNCA derivar do cabeçalho Host em produção:
// isso gera conteúdo duplicado (www x sem www) e permite Host header injection
// em links de e-mail (recuperação de senha, convites).
//   - APP_URL no .env tem prioridade (ex.: http://irananatural.test no Laragon)
//   - Sem APP_URL: produção usa o domínio oficial; dev detecta pelo Host
define('APP_URL_PRODUCAO', 'https://irananatural.com.br');
(function (): void {
    $url = rtrim((string) env('APP_URL', ''), '/');
    if ($url === '') {
        $emProducao = env('APP_ENV', 'production') === 'production';
        if ($emProducao || !isset($_SERVER['HTTP_HOST'])) {
            $url = APP_URL_PRODUCAO;
        } else {
            $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
            $url   = ($https ? 'https' : 'http') . '://' . $_SERVER['HTTP_HOST'];
        }
    }
    define('APP_URL', $url);
})();
define('APP_SLOGAN',     'Natureza em cada detalhe');
define('WHATSAPP',       '5551992296036');
define('WHATSAPP_MSG',   'Olá! Gostaria de saber mais sobre os produtos da Iraná Natural.');
define('EMAIL_CONTATO',  'zelicabral@gmail.com');
define('EMAIL_NOREPLY',  'noreply@irananatural.com.br');
define('UPLOAD_DIR',     PUBLIC_DIR . '/uploads/');
define('UPLOAD_URL',     APP_URL . '/uploads/');
define('ADMIN_SESSION',  'iran_admin_user');
define('INSTAGRAM_URL',  'https://www.instagram.com/irana.natural/'); // URL final (sem redirect), igual ao sameAs do JSON-LD
define('TIMEZONE',       'America/Sao_Paulo');

// ── Política de sessão do cliente (site público) ────────────────
// Tempo máximo de inatividade (sem nenhuma requisição autenticada)
define('SESSION_CLIENTE_INATIVIDADE', 1800);   // 30 minutos
// Tempo máximo absoluto da sessão independentemente da atividade
define('SESSION_CLIENTE_ABSOLUTA',   28800);   // 8 horas

date_default_timezone_set(TIMEZONE);

// ── Multi-admin e 2FA (v7.0) ────────────────────────────────────
define('PERFIL_SUPER_ADMIN',  'SUPER_ADMIN');
define('PERFIL_ADMIN',        'ADMIN');
define('TOTP_ISSUER',          APP_NAME);
define('TOTP_PENDING_TTL',     300);   // 5 min para o usuário inserir o código 2FA

// ── CallMeBot — notificação WhatsApp do admin ────────────────────
define('CALLMEBOT_PHONE',  env('CALLMEBOT_PHONE', ''));
define('CALLMEBOT_APIKEY', env('CALLMEBOT_APIKEY', ''));
