<?php
/*
 * Rotas do site público.
 * Recebe $router (App\Core\Router) do front controller.
 * Padrão: $router->get|post('caminho/{param}', 'NomeController', 'acao');
 */

/** @var \App\Core\Router $router */

// Rotas públicas
$router->get('/',                     'HomeController',    'index');
$router->get('produtos',              'ProdutosController','index');
$router->get('produtos/{cat}',        'ProdutosController','categoria');
$router->get('produtos/{cat}/{slug}', 'ProdutosController','show');
$router->get('sobre',                 'SobreController',   'index');
$router->get('contato',               'ContatoController',    'index');
$router->post('contato/enviar',       'ContatoController',    'enviar');
$router->get('como-comprar',          'ComoComprarController', 'index');
$router->get('politica-privacidade',  'PoliticaPrivacidadeController', 'index');
$router->get('envio',                 'EnvioController',       'index');
$router->get('pagamento',             'PagamentoController',   'index');
$router->get('garantia',              'GarantiaController',    'index');
$router->get('sitemap.xml',           'SitemapController',     'index');
$router->get('feed/google.xml',       'FeedController',        'google');   // v8.4 Google Merchant Center
$router->get('trocas',                 'TrocasController',      'index');

// ── Módulo de Clientes ──────────────────────────────────────────
$router->get('minha-conta',                    'ClienteController', 'painel');
$router->get('minha-conta/login',              'ClienteController', 'login');
$router->post('minha-conta/login',             'ClienteController', 'login');
$router->get('minha-conta/logout',             'ClienteController', 'logout');
$router->get('minha-conta/cadastro',           'ClienteController', 'cadastro');
$router->post('minha-conta/cadastro',          'ClienteController', 'cadastro');
$router->get('minha-conta/recuperar-senha',    'ClienteController', 'recuperarSenha');
$router->post('minha-conta/recuperar-senha',   'ClienteController', 'recuperarSenha');
$router->get('minha-conta/nova-senha/{token}', 'ClienteController', 'novaSenha');
$router->post('minha-conta/nova-senha/{token}','ClienteController', 'novaSenha');
$router->get('minha-conta/editar',             'ClienteController', 'editarPerfil');
$router->post('minha-conta/editar',            'ClienteController', 'editarPerfil');
$router->get('minha-conta/alterar-senha',                        'ClienteController', 'alterarSenha');
$router->post('minha-conta/alterar-senha',                       'ClienteController', 'alterarSenha');
$router->post('minha-conta/pedido/{numero}/cancelar',            'ClienteController', 'cancelarPedido');
$router->post('minha-conta/pedido/{numero}/renovar-link',        'ClienteController', 'renovarLinkPagamento');

// ── Carrinho ────────────────────────────────────────────────────
$router->get('carrinho',              'CarrinhoController', 'index');
$router->post('carrinho/adicionar',   'CarrinhoController', 'adicionar');
$router->post('carrinho/atualizar',   'CarrinhoController', 'atualizar');
$router->post('carrinho/remover',     'CarrinhoController', 'remover');
$router->get('carrinho/mini',         'CarrinhoController', 'mini');
$router->get('carrinho/token',        'CarrinhoController', 'token');   // v8.8 CSRF sob demanda

// ── Checkout ────────────────────────────────────────────────────
$router->get('checkout',                    'CheckoutController', 'index');
$router->get('checkout/endereco',           'CheckoutController', 'endereco');
$router->post('checkout/endereco',          'CheckoutController', 'endereco');
$router->get('checkout/confirmar',          'CheckoutController', 'confirmar');
$router->post('checkout/finalizar',         'CheckoutController', 'finalizar');
$router->get('checkout/sucesso',              'CheckoutController', 'sucesso');
$router->get('checkout/obrigado/{numero}',    'CheckoutController', 'obrigado');
$router->get('checkout/aguardando/{numero}', 'CheckoutController', 'aguardando');
$router->get('checkout/status/{numero}',     'CheckoutController', 'statusCheck');
$router->post('webhook/infinitepay/{secret}','WebhookController',  'infinitepay');
$router->post('api/frete/calcular',          'FreteController',     'calcular');
