<?php
declare(strict_types=1);

/*
 * Bootstrap compartilhado do site público, do painel admin e dos scripts CLI.
 * Carrega .env, configurações, política de erros e o autoloader.
 *
 * Quem inclui este arquivo pode definir ROOT antes; se não definir, assume a
 * pasta-pai de bootstrap/ (raiz do projeto).
 */

if (!defined('ROOT')) {
    define('ROOT', dirname(__DIR__));
}

require_once ROOT . '/config/env.php';      // primeiro — os demais usam env()
require_once ROOT . '/config/paths.php';
require_once ROOT . '/config/database.php';
require_once ROOT . '/config/app.php';
require_once ROOT . '/config/mail.php';     // depois de app.php (usa EMAIL_NOREPLY/APP_NAME)
require_once ROOT . '/config/payment.php';
require_once ROOT . '/config/frete.php';

// ── Erros: sempre logados; exibidos só fora de produção (APP_ENV no .env) ──────
error_reporting(E_ALL);
ini_set('log_errors', '1');
ini_set('display_errors', env('APP_ENV', 'production') === 'production' ? '0' : '1');

// ── Diretórios de runtime (criados sob demanda) ─────────────────────────────────
foreach ([LOG_DIR, TMP_DIR, RATELIMIT_DIR] as $__dir) {
    if (!is_dir($__dir)) {
        @mkdir($__dir, 0755, true);
    }
}
unset($__dir);

// ── Autoloader PSR-4 simplificado ───────────────────────────────────────────────
spl_autoload_register(function (string $class): void {
    $map = [
        'App\\Core\\'          => APP_DIR . '/Core/',
        'App\\Controllers\\'   => APP_DIR . '/Controllers/',
        'App\\Models\\'        => APP_DIR . '/Models/',
        'App\\Services\\'      => APP_DIR . '/Services/',
        'Admin\\Controllers\\' => ADMIN_DIR . '/Controllers/',
    ];
    foreach ($map as $prefix => $dir) {
        if (str_starts_with($class, $prefix)) {
            $file = $dir . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
            if (file_exists($file)) {
                require_once $file;
            }
            return;
        }
    }
});
