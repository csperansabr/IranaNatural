<?php
declare(strict_types=1);


define('ROOT', dirname(__DIR__));

require_once ROOT . '/config/env.php';
require_once ROOT . '/config/database.php';
require_once ROOT . '/config/app.php';
require_once ROOT . '/config/payment.php';
require_once ROOT . '/config/frete.php';

// Exibição de erros controlada por APP_ENV (.env). Produção nunca exibe.
error_reporting(E_ALL);
ini_set('log_errors', '1');
ini_set('display_errors', env('APP_ENV', 'production') === 'production' ? '0' : '1');


// Autoloader PSR-4 para App\Core, App\Models e Admin\Controllers
spl_autoload_register(function (string $class): void {
    $map = [
        'App\\Core\\'          => ROOT . '/app/Core/',
        'App\\Models\\'        => ROOT . '/app/Models/',
        'App\\Services\\'      => ROOT . '/app/Services/',
        'Admin\\Controllers\\' => ROOT . '/admin/Controllers/',
    ];
    foreach ($map as $prefix => $dir) {
        if (str_starts_with($class, $prefix)) {
            $file = $dir . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
            if (file_exists($file)) require_once $file;
            return;
        }
    }
});

use App\Core\SecurityHeaders;
use App\Core\Session;
use Admin\Controllers\AuthController;

Session::start();
SecurityHeaders::sendAdmin();

// Parsear URL: /admin/{module}/{seg1}/{seg2}/{seg3}
$url    = trim($_GET['url'] ?? '', '/');
$parts  = $url !== '' ? explode('/', $url) : [];
$module = $parts[0] ?? 'dashboard';
$seg1   = $parts[1] ?? null;
$seg2   = $parts[2] ?? null;
$seg3   = $parts[3] ?? null;
$method = $_SERVER['REQUEST_METHOD'];

// ── Logout (shortcut sem instanciar controller) ────────────────
if ($module === 'logout') {
    (new AuthController())->logout();
    exit;
}

// ── Módulos completamente públicos (sem sessão) ────────────────
$modulosPublicos = ['login', 'recuperar-senha', 'nova-senha', 'ativar-conta'];

// ── Módulos 2FA durante login (requerem _admin_2fa_pending) ───
$modulos2FaPendente = [];
if ($module === 'login' && in_array($seg1, ['verificar-2fa', 'recuperar-acesso'], true)) {
    $modulos2FaPendente[] = $seg1;
}

// ── Guard principal de autenticação ───────────────────────────
if (!in_array($module, $modulosPublicos, true)) {

    // Verificar se é rota de 2FA pendente
    $is2FaPendente = !empty($modulos2FaPendente) && Session::has('_admin_2fa_pending');

    if (!$is2FaPendente && !Session::has(ADMIN_SESSION)) {
        header('Location: /admin/login');
        exit;
    }

    // Se está autenticado mas tentando acessar rota 2FA pendente → redirecionar
    if ($is2FaPendente && Session::has(ADMIN_SESSION)) {
        header('Location: /admin/dashboard');
        exit;
    }
}

// ── Mapa de módulos → controllers ────────────────────────────
$map = [
    // Autenticação
    'login'           => 'Admin\\Controllers\\AuthController',
    'recuperar-senha' => 'Admin\\Controllers\\AuthController',
    'nova-senha'      => 'Admin\\Controllers\\AuthController',
    'alterar-senha'   => 'Admin\\Controllers\\AuthController',

    // Dashboard
    'dashboard'       => 'Admin\\Controllers\\DashboardController',

    // 2FA (admin autenticado)
    '2fa'             => 'Admin\\Controllers\\DoisFatoresController',

    // Gestão de administradores + convites (SUPER_ADMIN)
    'administradores' => 'Admin\\Controllers\\AdministradoresController',
    'convites'        => 'Admin\\Controllers\\ConvitesController',

    // Ativação de conta (público — sem autenticação)
    'ativar-conta'    => 'Admin\\Controllers\\AtivacaoController',

    // Site
    'categorias'      => 'Admin\\Controllers\\CategoriasController',
    'produtos'        => 'Admin\\Controllers\\ProdutosAdminController',
    'banners'         => 'Admin\\Controllers\\BannersController',
    'depoimentos'     => 'Admin\\Controllers\\DepoimentosController',

    // E-commerce
    'pedidos'         => 'Admin\\Controllers\\PedidosAdminController',
    'clientes'        => 'Admin\\Controllers\\ClientesAdminController',
    'webhook_logs'    => 'Admin\\Controllers\\WebhookLogsController',

    // Operação
    'insumos'         => 'Admin\\Controllers\\InsumosController',
    'compras'         => 'Admin\\Controllers\\ComprasController',
    'producao'        => 'Admin\\Controllers\\ProducaoController',
    'vendas'          => 'Admin\\Controllers\\VendasController',
    'estoque'         => 'Admin\\Controllers\\EstoqueController',

    // Ferramentas
    'importacao'      => 'Admin\\Controllers\\ImportacaoController',
    'configuracoes'   => 'Admin\\Controllers\\ConfiguracoesController',
];

$class = $map[$module] ?? null;
if (!$class) {
    http_response_code(404);
    echo '<h2>Módulo não encontrado.</h2>';
    exit;
}

$ctrl = new $class();

// ════════════════════════════════════════════════════════════════
// ROTEAMENTO
// ════════════════════════════════════════════════════════════════

// ── Autenticação ─────────────────────────────────────────────────

if ($module === 'login') {
    if ($seg1 === 'verificar-2fa') { $ctrl->verificar2fa();     exit; }
    if ($seg1 === 'recuperar-acesso') { $ctrl->recuperarAcesso(); exit; }
    $ctrl->login();
    exit;
}
if ($module === 'recuperar-senha') { $ctrl->recuperarSenha();            exit; }
if ($module === 'nova-senha')      { $ctrl->novaSenha($seg1 ?? '');      exit; }
if ($module === 'alterar-senha')   { $ctrl->alterarSenha();              exit; }

// ── Módulo 2FA ───────────────────────────────────────────────────

if ($module === '2fa') {
    switch ($seg1) {
        case 'configurar':    $ctrl->configurar();             break;
        case 'codigos':
            if ($seg2 === 'confirmar' && $method === 'POST') {
                $ctrl->confirmarCodigos();
            } else {
                $ctrl->codigos();
            }
            break;
        case 'regenerar-codigos': $ctrl->regenerarCodigos();  break;
        case 'desativar':         $ctrl->desativar();          break;
        case 'status':
        default:                  $ctrl->status();             break;
    }
    exit;
}

// ── Módulo Administradores ───────────────────────────────────────

if ($module === 'administradores') {
    if ($seg1 === null || $seg1 === '') { $ctrl->index(); exit; }
    if ($seg1 === 'novo')              { $ctrl->novo();  exit; }
    if ($seg1 === 'auditoria')         { $ctrl->auditoria(); exit; }

    if (is_numeric($seg1)) {
        $id = (int) $seg1;
        switch ($seg2) {
            case 'editar':          $ctrl->editar($id);         break;
            case 'ativar':          if ($method === 'POST') $ctrl->ativar($id);
                                    else header('Location: /admin/administradores'); break;
            case 'desativar':       if ($method === 'POST') $ctrl->desativar($id);
                                    else header('Location: /admin/administradores'); break;
            case 'desbloquear':     if ($method === 'POST') $ctrl->desbloquear($id);
                                    else header('Location: /admin/administradores'); break;
            case 'redefinir-senha': if ($method === 'POST') $ctrl->redefinirSenha($id);
                                    else header('Location: /admin/administradores'); break;
            case 'historico':       $ctrl->historico($id);      break;
            default:                header('Location: /admin/administradores'); break;
        }
        exit;
    }

    $ctrl->index();
    exit;
}

// ── Módulo Ativar Conta (público) ────────────────────────────────

if ($module === 'ativar-conta') {
    // Bloquear acesso se já está autenticado
    if (Session::has(ADMIN_SESSION)) {
        header('Location: /admin/dashboard');
        exit;
    }
    if ($seg1 === 'senha')    { $ctrl->senha();         exit; }
    if ($seg1 === '2fa')      { $ctrl->doisFatores();   exit; }
    if ($seg1 === 'codigos')  { $ctrl->codigos();       exit; }
    if ($seg1 === 'confirmar' && $method === 'POST') { $ctrl->confirmar(); exit; }
    $ctrl->iniciar();
    exit;
}

// ── Módulo Convites (SUPER_ADMIN) ─────────────────────────────────

if ($module === 'convites') {
    if ($seg1 === null || $seg1 === '') { $ctrl->index(); exit; }
    if (is_numeric($seg1)) {
        $id = (int) $seg1;
        if ($seg2 === 'revogar'  && $method === 'POST') { $ctrl->revogar($id);  exit; }
        if ($seg2 === 'reenviar' && $method === 'POST') { $ctrl->reenviar($id); exit; }
    }
    $ctrl->index();
    exit;
}

// ── Módulo de Importação ──────────────────────────────────────────

if ($module === 'importacao') {
    if ($seg1 === null || $seg1 === '') { $ctrl->index(); exit; }
    if ($seg1 === 'historico') { $ctrl->historico(); exit; }

    $entidade = in_array($seg1, ['produtos', 'insumos', 'estoque'], true) ? $seg1 : null;
    if ($entidade === null) { http_response_code(404); echo '<h2>Não encontrado.</h2>'; exit; }

    if ($seg2 === 'preview'   && $method === 'POST') { $ctrl->preview($entidade); exit; }
    if ($seg2 === 'processar' && $method === 'POST') { $ctrl->processar($entidade); exit; }
    if ($seg2 === 'modelo')                          { $ctrl->modelo($entidade); exit; }
    $ctrl->form($entidade); exit;
}

// ── Pedidos (rotas especiais) ────────────────────────────────────

if ($module === 'pedidos' && $seg1 === 'status' && $method === 'POST') {
    $ctrl->atualizarStatus(); exit;
}
if ($module === 'pedidos' && is_numeric($seg1) && $seg2 === 'consultar-pagamento' && $method === 'POST') {
    $ctrl->consultarPagamento((int) $seg1); exit;
}
if ($module === 'pedidos' && is_numeric($seg1) && $seg2 === 'reenviar-link' && $method === 'POST') {
    $ctrl->reenviarLink((int) $seg1); exit;
}

// ── Roteamento genérico ──────────────────────────────────────────

if ($seg1 === null || $seg1 === '') { $ctrl->index(); exit; }

if (in_array($seg1, ['nova', 'novo'], true)) { $ctrl->novo(); exit; }

if ($seg1 === 'ajuste') {
    if ($method === 'POST') { $ctrl->salvarAjuste(); }
    else                    { $ctrl->ajuste($seg2); }
    exit;
}

if ($seg1 === 'verificar' && $seg2 !== null) {
    $ctrl->verificarInsumos((int) $seg2, (int) ($seg3 ?? 1));
    exit;
}

if (is_numeric($seg1)) {
    $id = (int) $seg1;
    switch ($seg2) {
        case null:           $ctrl->ver($id);       break;
        case 'editar':       $ctrl->editar($id);    break;
        case 'excluir':
            if ($method === 'POST') $ctrl->excluir($id);
            else header('Location: /admin/' . $module);
            break;
        case 'ficha':
            if ($method === 'POST') $ctrl->salvarFicha($id);
            else $ctrl->ficha($id);
            break;
        case 'ficha-excluir':
            if ($method === 'POST') $ctrl->excluirFichaItem($id, (int) ($seg3 ?? 0));
            else header('Location: /admin/' . $module . "/{$id}/ficha");
            break;
        case 'imagem-principal':
            if ($method === 'POST') $ctrl->setPrincipalImagem($id, (int) ($seg3 ?? 0));
            else header('Location: /admin/' . $module . "/{$id}/editar");
            break;
        case 'imagem-excluir':
            if ($method === 'POST') $ctrl->excluirImagemProduto($id, (int) ($seg3 ?? 0));
            else header('Location: /admin/' . $module . "/{$id}/editar");
            break;
        case 'imagem-mover':
            if ($method === 'POST') $ctrl->moverImagem($id, (int) ($seg3 ?? 0));
            else header('Location: /admin/' . $module . "/{$id}/editar");
            break;
        default:
            $ctrl->index(); break;
    }
    exit;
}

$ctrl->index();
