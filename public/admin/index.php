<?php
declare(strict_types=1);

// Front controller do painel administrativo.
define('ROOT', dirname(__DIR__, 2));

require_once ROOT . '/bootstrap/app.php';

use App\Core\SecurityHeaders;
use App\Core\Session;

Session::start();
SecurityHeaders::sendAdmin();

require ROOT . '/routes/admin.php';
