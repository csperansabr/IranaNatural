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

// Áreas privadas/transacionais: fora do índice do Google (o robots.txt também
// as bloqueia). Vale para /minha-conta*, /carrinho* e /checkout*.
if (preg_match('#^(minha-conta|carrinho|checkout)(/|$)#', trim($_GET['url'] ?? '', '/'))) {
    header('X-Robots-Tag: noindex, nofollow');
}

$router = new Router();
require ROOT . '/routes/web.php';

$router->dispatch(trim($_GET['url'] ?? '', '/'), $_SERVER['REQUEST_METHOD']);
