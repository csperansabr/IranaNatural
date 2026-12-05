<?php
/**
 * DIAGNÓSTICO v3 — IranaNatural — Webhook + Checkout URL
 * DEPLOY: Faça upload para a RAIZ do site (mesma pasta do index.php)
 * ACESSO: https://irananatural.com.br/teste-infinitepay-v3.php?key=diagnostico2026
 * REMOVA imediatamente após usar!
 */

define('DIAG_KEY', 'diagnostico2026');
if (($_GET['key'] ?? '') !== DIAG_KEY) { http_response_code(403); die('Acesso negado.'); }

error_reporting(E_ALL);
ini_set('display_errors', '1');
header('Content-Type: text/plain; charset=utf-8');

echo "=================================================================\n";
echo "DIAGNÓSTICO v3 — IranaNatural — Webhook & Checkout URL\n";
echo "Data/hora: " . date('d/m/Y H:i:s T') . "\n";
echo "=================================================================\n\n";

// ── ROOT detection ────────────────────────────────────────────────────────────
$ROOT = null;
foreach ([dirname(__DIR__, 2), __DIR__, dirname(__DIR__)] as $c) {
    if (file_exists($c . '/config/env.php')) { $ROOT = $c; break; }
}
if (!$ROOT) { echo "ERRO FATAL: config/env.php não encontrado.\n"; exit(1); }
define('ROOT', $ROOT);

// ── Bootstrap ─────────────────────────────────────────────────────────────────
foreach (['config/env.php','config/database.php','config/app.php','config/payment.php'] as $inc) {
    try {
        require_once ROOT . '/' . $inc;
    } catch (\Throwable $e) {
        echo "ERRO bootstrap {$inc}: " . $e->getMessage() . "\n";
    }
}

// ── DB connection ─────────────────────────────────────────────────────────────
try {
    $pdo = new PDO(
        'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
        DB_USER, DB_PASS,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
    );
} catch (\Throwable $e) {
    echo "ERRO DB: " . $e->getMessage() . "\n";
    exit(1);
}

// ─────────────────────────────────────────────────────────────────────────────
// SEÇÃO 1: webhook_logs — chegou alguma notificação do InfinitePay?
// ─────────────────────────────────────────────────────────────────────────────
echo "── 1. WEBHOOK_LOGS (últimas 15 entradas) ──────────────────────────\n";
try {
    $rows = $pdo->query("SELECT id, source, order_nsu, transaction_nsu, status,
                                paid_amount, capture_method, processado, erro,
                                ip, criado_em
                           FROM webhook_logs
                          ORDER BY id DESC
                          LIMIT 15")->fetchAll();

    if (empty($rows)) {
        echo "VAZIA — InfinitePay nunca enviou nenhum webhook para este servidor.\n";
        echo "Causas prováveis:\n";
        echo "  A) URL do webhook não está configurada no dashboard InfinitePay\n";
        echo "  B) URL do webhook está errada no código\n";
        echo "  C) InfinitePay está com problemas para entregar (verificar painel deles)\n";
    } else {
        echo "Total de registros: " . count($rows) . "\n\n";
        foreach ($rows as $r) {
            $ok = $r['processado'] ? '✓' : '✗';
            echo "  {$ok} [{$r['criado_em']}] id={$r['id']}\n";
            echo "    order_nsu={$r['order_nsu']} transaction_nsu={$r['transaction_nsu']}\n";
            echo "    status={$r['status']} capture={$r['capture_method']} paid={$r['paid_amount']} ip={$r['ip']}\n";
            if ($r['erro']) echo "    ERRO: {$r['erro']}\n";
        }
    }
} catch (\Throwable $e) {
    echo "Tabela webhook_logs não existe ou erro: " . $e->getMessage() . "\n";
}
echo "\n";

// ─────────────────────────────────────────────────────────────────────────────
// SEÇÃO 2: webhook_security.log — tentativas rejeitadas na porta de segurança
// ─────────────────────────────────────────────────────────────────────────────
echo "── 2. WEBHOOK_SECURITY.LOG ────────────────────────────────────────\n";
$secLog = ROOT . '/storage/logs/webhook_security.log';
if (!file_exists($secLog)) {
    echo "Arquivo não encontrado — nenhuma tentativa inválida registrada.\n";
} else {
    $lines = file($secLog, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if (empty($lines)) {
        echo "Arquivo vazio.\n";
    } else {
        echo "Total de entradas: " . count($lines) . "\n";
        foreach (array_slice($lines, -20) as $raw) {
            $e = json_decode($raw, true);
            if ($e) {
                echo "  [{$e['ts']}] ip={$e['ip']} http={$e['code']} reason={$e['reason']}\n";
            }
        }
    }
}
echo "\n";

// ─────────────────────────────────────────────────────────────────────────────
// SEÇÃO 3: Verificar URL do webhook registrada na última criação de checkout
// ─────────────────────────────────────────────────────────────────────────────
echo "── 3. URL DO WEBHOOK REGISTRADA NA CRIAÇÃO DO CHECKOUT ───────────\n";
$wsecret = defined('INFINITEPAY_WEBHOOK_SECRET') ? INFINITEPAY_WEBHOOK_SECRET : '(não definida)';
$appUrl  = defined('APP_URL') ? APP_URL : '(não definida)';
$webhookUrl = $appUrl . '/webhook/infinitepay/' . $wsecret;
echo "URL que o código envia à InfinitePay:\n";
echo "  APP_URL      : {$appUrl}\n";
echo "  Secret len   : " . strlen($wsecret) . " chars\n";
echo "  WEBHOOK_URL  : " . substr($webhookUrl, 0, 60) . "..." . substr($webhookUrl, -10) . "\n\n";

// Verificar se essa URL responde corretamente quando testada de dentro do servidor
// (self-request para confirmar que a rota existe e não retorna 500)
echo "Teste de alcançabilidade da URL do webhook (self-request GET):\n";
$ch = curl_init($webhookUrl);
curl_setopt_array($ch, [
    CURLOPT_CUSTOMREQUEST  => 'POST',
    CURLOPT_POSTFIELDS     => '{}',
    CURLOPT_HTTPHEADER     => ['Content-Type: application/json', 'Accept: application/json'],
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT        => 10,
    CURLOPT_SSL_VERIFYPEER => false, // relaxar SSL para self-request
    CURLOPT_HEADER         => true,
]);
$resp    = curl_exec($ch);
$http    = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
$curlErr = curl_error($ch);
curl_close($ch);

// Separar cabeçalho do corpo
$headerSize = strpos($resp, "\r\n\r\n");
$respHeader = $headerSize !== false ? substr($resp, 0, $headerSize) : '';
$respBody   = $headerSize !== false ? substr($resp, $headerSize + 4) : $resp;

if ($curlErr) {
    echo "  ERRO cURL: {$curlErr}\n";
} elseif ($http === 400) {
    echo "  HTTP {$http} ✓ — rota existe, WebhookGuard recebeu e rejeitou payload vazio (esperado)\n";
} elseif ($http === 403) {
    echo "  HTTP {$http} ✓ — rota existe, WebhookGuard rejeitou secret inválido (esperado para self-test sem secret real)\n";
} elseif ($http === 500) {
    echo "  HTTP {$http} ✗ — ERRO na rota. Possível Router.php 500 ou outro fatal.\n";
    echo "  Resposta: " . substr($respBody, 0, 200) . "\n";
} elseif ($http === 200) {
    echo "  HTTP {$http} — rota alcançada, resposta: " . substr($respBody, 0, 100) . "\n";
} else {
    echo "  HTTP {$http} — resposta inesperada: " . substr($respBody, 0, 100) . "\n";
}
echo "\n";

// ─────────────────────────────────────────────────────────────────────────────
// SEÇÃO 4: Checkout URL dos últimos pedidos (abrir no browser para testar)
// ─────────────────────────────────────────────────────────────────────────────
echo "── 4. CHECKOUT URLS DOS ÚLTIMOS 3 PEDIDOS ─────────────────────────\n";
echo "Copie estas URLs e abra no browser para verificar se a InfinitePay\n";
echo "exibe o formulário de pagamento ou uma mensagem de erro:\n\n";
try {
    $stmt = $pdo->query("SELECT p.numero, p.status, p.criado_em,
                                pg.checkout_url, pg.status AS pg_status
                           FROM pedidos p
                      LEFT JOIN pagamentos pg ON pg.pedido_id = p.id
                          ORDER BY p.id DESC
                          LIMIT 3");
    foreach ($stmt->fetchAll() as $r) {
        echo "  Pedido #{$r['numero']}\n";
        echo "    Criado: {$r['criado_em']} | Status: {$r['status']} | Pgto: {$r['pg_status']}\n";
        echo "    URL: " . ($r['checkout_url'] ?: '(sem URL)') . "\n\n";
    }
} catch (\Throwable $e) {
    echo "  ERRO: " . $e->getMessage() . "\n";
}

// ─────────────────────────────────────────────────────────────────────────────
// SEÇÃO 5: infinitepay.log — histórico de todas as chamadas à API
// ─────────────────────────────────────────────────────────────────────────────
echo "── 5. INFINITEPAY.LOG (todas as entradas) ─────────────────────────\n";
$ipLog = ROOT . '/storage/logs/infinitepay.log';
if (!file_exists($ipLog)) {
    echo "Não encontrado.\n";
} else {
    $lines = file($ipLog, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    echo "Total de entradas: " . count($lines) . "\n";
    foreach ($lines as $raw) {
        $e = json_decode($raw, true);
        if (!$e) continue;
        $ok = ($e['http_code'] == 200) ? '✓' : '✗';
        echo "  {$ok} [{$e['ts']}] event={$e['event']} http={$e['http_code']} order={$e['order_nsu']}\n";
        if (!empty($e['curl_error'])) echo "    cURL: {$e['curl_error']}\n";
        $resp = json_decode($e['response'] ?? '', true);
        if (!empty($resp['errors'])) echo "    API errors: " . json_encode($resp['errors']) . "\n";
        if (!empty($resp['message']) && $e['http_code'] != 200) echo "    API msg: {$resp['message']}\n";
    }
}
echo "\n";

// ─────────────────────────────────────────────────────────────────────────────
// SEÇÃO 6: email_logs — os e-mails de pedido estão sendo enviados?
// ─────────────────────────────────────────────────────────────────────────────
echo "── 6. EMAIL_LOGS (últimas 10 tentativas) ──────────────────────────\n";
try {
    $rows = $pdo->query("SELECT id, tipo, destinatario, assunto, enviado, erro, criado_em
                           FROM email_logs
                          ORDER BY id DESC
                          LIMIT 10")->fetchAll();
    if (empty($rows)) {
        echo "Nenhum registro (tabela vazia ou não existe).\n";
    } else {
        foreach ($rows as $r) {
            $ok = $r['enviado'] ? '✓' : '✗';
            echo "  {$ok} [{$r['criado_em']}] tipo={$r['tipo']} para={$r['destinatario']}\n";
            if ($r['erro']) echo "    ERRO: {$r['erro']}\n";
        }
    }
} catch (\Throwable $e) {
    echo "  Tabela email_logs não existe ou erro: " . $e->getMessage() . "\n";
}
echo "\n";

echo "=================================================================\n";
echo "FIM DO DIAGNÓSTICO v3 — REMOVA ESTE ARQUIVO DO SERVIDOR!\n";
echo "=================================================================\n";
