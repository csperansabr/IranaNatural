<?php
/*
 * Caminhos físicos do projeto — ÚNICO lugar onde a estrutura de pastas é definida.
 * Carregado por bootstrap/app.php logo após config/env.php.
 *
 * ROOT        raiz do projeto (definida pelo front controller ou pelo bootstrap)
 * PUBLIC_DIR  diretório servido pela web (docroot)
 * STORAGE_DIR dados gerados em runtime (logs, temporários, rate limit) — nunca público
 */
define('PUBLIC_DIR',      ROOT . '/public');
define('APP_DIR',         ROOT . '/app');
define('APP_VIEWS_DIR',   APP_DIR . '/Views');
define('ADMIN_DIR',       APP_DIR . '/Admin');
define('ADMIN_VIEWS_DIR', ADMIN_DIR . '/Views');
define('STORAGE_DIR',     ROOT . '/storage');
define('LOG_DIR',         STORAGE_DIR . '/logs');
define('TMP_DIR',         STORAGE_DIR . '/tmp');
define('RATELIMIT_DIR',   STORAGE_DIR . '/ratelimit');
