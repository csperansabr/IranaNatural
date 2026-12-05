<?php
declare(strict_types=1);

// Front controller do site público.
define('ROOT', dirname(__DIR__));

require_once ROOT . '/bootstrap/app.php';

use App\Core\Router;
use App\Core\SecurityHeaders;
use App\Core\Session;

Session::start();
SecurityHeaders::send();

$router = new Router();
require ROOT . '/routes/web.php';

$router->dispatch(trim($_GET['url'] ?? '', '/'), $_SERVER['REQUEST_METHOD']);
