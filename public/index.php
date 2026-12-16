<?php
declare(strict_types=1);

// Front controller do site público.
define('ROOT', dirname(__DIR__));

require_once ROOT . '/bootstrap/app.php';

use App\Core\Router;
use App\Core\SecurityHeaders;
use App\Core\Session;

$rota = trim(is_string($_GET['url'] ?? null) ? $_GET['url'] : '', '/');

// Sessão só quando é necessária (v8.8): visitante que já tem o cookie da sessão
// ou rota que depende dela (conta, carrinho, checkout, contato, API de frete).
// Páginas públicas de quem ainda não tem sessão não criam cookie nem arquivo de
// sessão, e o HTML pode ser revalidado em vez de "no-store" (bfcache, Cloudflare).
// O badge do carrinho (/carrinho/mini) só lê a sessão se ela já existir.
$precisaSessao = isset($_COOKIE['iran_sess'])
    || (preg_match('#^(minha-conta|carrinho|checkout|contato|api)(/|$)#', $rota)
        && $rota !== 'carrinho/mini');
if ($precisaSessao) {
    Session::start();
} else {
    header('Cache-Control: no-cache');
}
SecurityHeaders::send();

// Áreas privadas/transacionais: fora do índice do Google. O robots.txt NÃO as
// bloqueia (v8.8), para o Google conseguir ler este noindex.
if (preg_match('#^(minha-conta|carrinho|checkout)(/|$)#', $rota)) {
    header('X-Robots-Tag: noindex, nofollow');
}

$router = new Router();
require ROOT . '/routes/web.php';

$router->dispatch($rota, $_SERVER['REQUEST_METHOD']);
