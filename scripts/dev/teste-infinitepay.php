<?php
/**
 * DIAGNÓSTICO v2 — IranaNatural — InfinitePay
 * DEPLOY: Faça upload para a RAIZ do site (mesma pasta do index.php)
 * ACESSO: https://irananatural.com.br/teste-infinitepay.php?key=diagnostico2026
 * REMOVA imediatamente após usar!
 */

define('DIAG_KEY', 'diagnostico2026');
if (($_GET['key'] ?? '') !== DIAG_KEY) { http_response_code(403); die('Acesso negado.'); }

error_reporting(E_ALL);
ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');
header('Content-Type: text/plain; charset=utf-8');

echo "=================================================================\n";
echo "DIAGNÓSTICO v2 — IranaNatural — InfinitePay\n";
echo "Data/hora: " . date('d/m/Y H:i:s T') . "\n";
echo "=================================================================\n\n";

// ── Detecção de ROOT ─────────────────────────────────────────────────────────
$possiveisRoot = [dirname(__DIR__, 2), __DIR__, dirname(__DIR__)];
$ROOT = null;
foreach ($possiveisRoot as $c) {
    if (file_exists($c . '/config/env.php')) { $ROOT = $c; break; }
}
if (!$ROOT) { echo "ERRO FATAL: config/env.php não encontrado.\n"; exit(1); }

// CRÍTICO: define ROOT antes de carregar os configs (env.php usa essa constante)
define('ROOT', $ROOT);

echo "ROOT: {$ROOT}\n\n";

// ── Bootstrap correto ────────────────────────────────────────────────────────
echo "── BOOTSTRAP ─────────────────────────────────────────────────────\n";
foreach (['config/env.php','config/database.php','config/app.php','config/payment.php'] as $inc) {
    try {
        require_once ROOT . '/' . $inc;
        echo "OK  : {$inc}\n";
    } catch (\Throwable $e) {
        echo "ERR : {$inc} — " . $e->getMessage() . " (L" . $e->getLine() . ")\n";
    }
}
echo "\n";

// ── 1. Constantes críticas ────────────────────────────────────────────────────
echo "── 1. CONSTANTES ─────────────────────────────────────────────────\n";
echo "APP_URL                : " . (defined('APP_URL') ? APP_URL : '(não definida)') . "\n";
echo "INFINITEPAY_HANDLE     : " . (defined('INFINITEPAY_HANDLE') ? INFINITEPAY_HANDLE : '(não definida)') . "\n";
echo "INFINITEPAY_API_URL    : " . (defined('INFINITEPAY_API_URL') ? INFINITEPAY_API_URL : '(não definida)') . "\n";
echo "INFINITEPAY_SUCCESS_URL: " . (defined('INFINITEPAY_SUCCESS_URL') ? INFINITEPAY_SUCCESS_URL : '(não definida)') . "\n";
$wsecLen = defined('INFINITEPAY_WEBHOOK_SECRET') ? strlen(INFINITEPAY_WEBHOOK_SECRET) : 0;
echo "WEBHOOK_SECRET vazio?  : " . ($wsecLen === 0 ? 'SIM ← ERRO — produção não enviará confirmações de pagamento!' : "Não ($wsecLen chars) ✓") . "\n";
echo "APP_URL scheme OK?     : " . (defined('APP_URL') && str_starts_with(APP_URL, 'https') ? 'HTTPS ✓' : 'HTTP ← ERRO') . "\n";
echo "\n";

// ── 2. Banco de dados — verificação de schema ─────────────────────────────────
echo "── 2. BANCO DE DADOS — SCHEMA CRÍTICO ───────────────────────────\n";

try {
    // Bootstraps a minimal PDO connection using loaded constants
    $pdo = new PDO(
        'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
        DB_USER, DB_PASS,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
    );
    echo "Conexão MySQL: OK ✓\n\n";

    // Verifica colunas da tabela pagamentos
    echo "Tabela pagamentos — colunas existentes:\n";
    $cols = $pdo->query("SHOW COLUMNS FROM pagamentos")->fetchAll();
    $colNames = array_column($cols, 'Field');
    foreach ($colNames as $c) { echo "  {$c}\n"; }

    // Colunas obrigatórias para o CheckoutController funcionar
    $required = ['id','pedido_id','order_nsu','handle','checkout_url','metodo','status','payload_criacao'];
    echo "\nColunas obrigatórias:\n";
    foreach ($required as $col) {
        $ok = in_array($col, $colNames, true);
        echo "  " . ($ok ? "✓" : "✗ AUSENTE ← MIGRATION NÃO APLICADA") . "  {$col}\n";
    }

    // Verifica tabela pedidos — colunas críticas
    echo "\nTabela pedidos — colunas críticas:\n";
    $pedidoCols = $pdo->query("SHOW COLUMNS FROM pedidos")->fetchAll();
    $pedidoColNames = array_column($pedidoCols, 'Field');
    $pedidoRequired = ['tipo_frete','transportadora','prazo_entrega','codigo_transportadora','resp_entrega_cliente',
                       'email_pedido_enviado','email_pago_enviado','email_separando_enviado'];
    foreach ($pedidoRequired as $col) {
        $ok = in_array($col, $pedidoColNames, true);
        echo "  " . ($ok ? "✓" : "✗ AUSENTE ← MIGRATION NÃO APLICADA") . "  {$col}\n";
    }

    // Último pedido + seu pagamento (status e erro recente)
    echo "\nÚltimos 3 pedidos (mais recentes):\n";
    $stmt = $pdo->query("SELECT id, numero, status, forma_pagamento, criado_em FROM pedidos ORDER BY id DESC LIMIT 3");
    foreach ($stmt->fetchAll() as $p) {
        echo "  [{$p['criado_em']}] #{$p['numero']} — status: {$p['status']} — pagto: {$p['forma_pagamento']}\n";
        // Busca pagamento associado
        $pg = $pdo->prepare("SELECT id, checkout_url, status, handle FROM pagamentos WHERE pedido_id = ?");
        $pg->execute([$p['id']]);
        $pag = $pg->fetch();
        if ($pag) {
            echo "    → pagamentos.id={$pag['id']} status={$pag['status']} handle={$pag['handle']}\n";
            echo "    → checkout_url: " . ($pag['checkout_url'] ? substr($pag['checkout_url'],0,60).'...' : '(vazio)') . "\n";
        } else {
            echo "    → SEM REGISTRO em pagamentos ← Pagamento::criar() falhou?\n";
        }
    }

} catch (\PDOException $e) {
    echo "ERRO DB: " . $e->getMessage() . "\n";
} catch (\Throwable $e) {
    echo "ERRO: " . $e->getMessage() . "\n";
}
echo "\n";

// ── 3. Chamada real à API ─────────────────────────────────────────────────────
echo "── 3. CHAMADA REAL À API INFINITEPAY ─────────────────────────────\n";
if (!extension_loaded('curl') || !defined('INFINITEPAY_HANDLE')) {
    echo "PULADO — cURL ou INFINITEPAY_HANDLE não disponível.\n\n";
} else {
    $endpoint = INFINITEPAY_API_URL . '/links';
    $nsu      = 'DIAG2-' . strtoupper(bin2hex(random_bytes(3)));

    $payload = [
        'handle'       => INFINITEPAY_HANDLE,
        'order_nsu'    => $nsu,
        'redirect_url' => INFINITEPAY_SUCCESS_URL,
        'webhook_url'  => APP_URL . '/webhook/infinitepay/' . INFINITEPAY_WEBHOOK_SECRET,
        'items'        => [['description' => 'Produto Teste', 'quantity' => 1, 'price' => 5000]],
        'customer'     => ['name' => 'Teste', 'email' => 'teste@irananatural.com.br', 'phone_number' => '+5551999999999'],
        'address'      => ['cep' => '90450-070', 'street' => 'Rua Teste', 'neighborhood' => 'Bairro', 'number' => '1'],
    ];
    $payloadLog = $payload; unset($payloadLog['webhook_url']);
    echo "Payload (sem webhook_url):\n" . json_encode($payloadLog, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n\n";

    $ch = curl_init($endpoint);
    curl_setopt_array($ch, [CURLOPT_POST=>true, CURLOPT_POSTFIELDS=>json_encode($payload, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),
        CURLOPT_RETURNTRANSFER=>true, CURLOPT_HTTPHEADER=>['Content-Type: application/json','Accept: application/json'],
        CURLOPT_TIMEOUT=>30, CURLOPT_SSL_VERIFYPEER=>true]);
    $response = curl_exec($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr  = curl_error($ch);
    curl_close($ch);

    echo "HTTP: {$httpCode} | cURL erro: " . ($curlErr ?: 'Nenhum ✓') . "\n";
    $data = json_decode($response, true);
    if (!empty($data['url'])) {
        echo "✓ URL RETORNADA: " . $data['url'] . "\n";
        echo "✓ API funcionando — problema está no fluxo PHP após a chamada.\n";
    } else {
        echo "✗ URL não retornada. Resposta: {$response}\n";
    }
}
echo "\n";

// ── 4. PHP error_log (40 últimas linhas) ──────────────────────────────────────
echo "── 4. PHP ERROR_LOG (40 últimas linhas) ─────────────────────────\n";
$logFile = ROOT . '/error_log';
if (file_exists($logFile) && is_readable($logFile)) {
    $lines = file($logFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    echo "Total de linhas no error_log: " . count($lines) . "\n";
    foreach (array_slice($lines, -40) as $l) {
        echo $l . "\n";
    }
} else {
    echo "error_log não encontrado: {$logFile}\n";
}
echo "\n";

// ── 5. infinitepay.log completo (todas as linhas) ─────────────────────────────
echo "── 5. INFINITEPAY.LOG COMPLETO ───────────────────────────────────\n";
$ipLog = ROOT . '/storage/logs/infinitepay.log';
if (file_exists($ipLog)) {
    $lines = file($ipLog, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    echo "Total de entradas: " . count($lines) . "\n";
    foreach ($lines as $rawLine) {
        $e = json_decode($rawLine, true);
        if ($e) {
            $status = ($e['http_code'] == 200) ? '✓' : '✗';
            echo "  {$status} [{$e['ts']}] event={$e['event']} http={$e['http_code']} order={$e['order_nsu']}\n";
            if (!empty($e['curl_error'])) echo "    cURL: {$e['curl_error']}\n";
            $resp = json_decode($e['response'] ?? '', true);
            if (!empty($resp['errors'])) echo "    API errors: " . json_encode($resp['errors']) . "\n";
            if (!empty($resp['message']) && $e['http_code'] != 200) echo "    API msg: {$resp['message']}\n";
        }
    }
} else {
    echo "Não encontrado.\n";
}
echo "\n";

echo "=================================================================\n";
echo "FIM DO DIAGNÓSTICO v2 — REMOVA ESTE ARQUIVO DO SERVIDOR!\n";
echo "=================================================================\n";
