<?php
/**
 * Envio de e-mail — valores vêm do .env (nunca versionar credenciais).
 *
 * MAIL_DRIVER
 *   smtp  envio autenticado via App\Core\SmtpClient (padrão quando MAIL_HOST está preenchido)
 *   mail  PHP mail() do servidor (comportamento anterior à v8.2; padrão se MAIL_HOST estiver vazio)
 *   log   não envia; grava a mensagem em storage/logs/mail.log (uso em dev/Laragon)
 *
 * A senha (MAIL_PASSWORD) NÃO vira constante: é lida com env() só no momento do envio.
 */
define('MAIL_HOST',       trim((string) env('MAIL_HOST', '')));
define('MAIL_DRIVER',     strtolower(trim((string) env('MAIL_DRIVER', MAIL_HOST !== '' ? 'smtp' : 'mail'))));
define('MAIL_PORT',       (int) env('MAIL_PORT', 465));
define('MAIL_ENCRYPTION', strtolower(trim((string) env('MAIL_ENCRYPTION', 'ssl'))));   // ssl (465) | tls (587) | none
define('MAIL_USERNAME',   trim((string) env('MAIL_USERNAME', '')));
define('MAIL_TIMEOUT',    (int) env('MAIL_TIMEOUT', 15));

// Remetente: deve ser a própria conta autenticada (a HostGator/Gmail rejeitam ou
// reescrevem um From diferente). Padrão: EMAIL_NOREPLY de config/app.php.
define('MAIL_FROM_ADDRESS', trim((string) env('MAIL_FROM_ADDRESS', EMAIL_NOREPLY)));
define('MAIL_FROM_NAME',    (string) env('MAIL_FROM_NAME', APP_NAME));

// Se o SMTP falhar, tentar PHP mail() antes de desistir? (0 = não, 1 = sim)
define('MAIL_FALLBACK_MAIL', filter_var(env('MAIL_FALLBACK_MAIL', '0'), FILTER_VALIDATE_BOOLEAN));

// Cópia (Cc) automática para a caixa da loja nos e-mails de pedido, status,
// pagamento e contato. Recuperação de senha, login, 2FA, convite de admin e o
// teste de SMTP NUNCA levam cópia (decidido em Mailer, não aqui).
// Vários endereços separados por vírgula; vazio desliga a cópia.
define('MAIL_CC_LOJA', trim((string) env('MAIL_CC_LOJA', 'contato@irananatural.com.br')));
