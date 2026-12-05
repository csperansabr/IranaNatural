<?php
/**
 * DIAGNÓSTICO v4 — IranaNatural — Redirect + Checkout URL test
 * DEPLOY: Faça upload para a RAIZ do site (mesma pasta do index.php)
 * ACESSO: https://irananatural.com.br/teste-infinitepay-v4.php?key=diagnostico2026
 * REMOVA imediatamente após usar!
 */

define('DIAG_KEY', 'diagnostico2026');
if (($_GET['key'] ?? '') !== DIAG_KEY) { http_response_code(403); die('Acesso negado.'); }

error_reporting(E_ALL);
ini_set('display_errors', '1');
header('Content-Type: text/plain; charset=utf-8');

echo "=================================================================\n";
echo "DIAGNÓSTICO v4 — IranaNatural — Redirect & Checkout URL Test\n";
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
    try { require_once ROOT . '/' . $inc; } catch (\Throwable $e) { echo "ERRO {$inc}: " . $e->getMessage() . "\n"; }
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
// SEÇÃO 1: Schema de pagamentos.metodo — migration v3.2 foi aplicada?
// ─────────────────────────────────────────────────────────────────────────────
echo "── 1. SCHEMA pagamentos.metodo ─────────────────────────────────────\n";
try {
    $col = $pdo->query("SHOW COLUMNS FROM pagamentos WHERE Field = 'metodo'")->fetch();
    echo "  Campo 'metodo': Type={$col['Type']} | Default='" . ($col['Default'] ?? 'NULL') . "' | Null={$col['Null']}\n";
    if (stripos($col['Type'], 'varchar') !== false) {
        echo "  ✓ Migration v3.2 APLICADA — tipo VARCHAR (aceita 'pendente')\n";
    } elseif (stripos($col['Type'], 'enum') !== false) {
        echo "  ✗ Migration v3.2 NÃO APLICADA — ainda é ENUM({$col['Type']})\n";
        echo "    → Verificar se MySQL está em strict mode: INSERT com 'pendente' pode falhar silenciosamente\n";
        // Testar strict mode
        try {
            $sm = $pdo->query("SELECT @@sql_mode")->fetchColumn();
            echo "  MySQL sql_mode: {$sm}\n";
            if (stripos($sm, 'STRICT') !== false) {
                echo "  ✗ STRICT MODE ATIVO — INSERT com 'pendente' causa PDOException → catch bloco dispara → redirect para confirmar\n";
            } else {
                echo "  ✓ Strict mode inativo — INSERT com ENUM inválido armazena '' silenciosamente (não causa erro)\n";
            }
        } catch (\Throwable $e2) {
            echo "  Não foi possível ler sql_mode: " . $e2->getMessage() . "\n";
        }
    }
} catch (\Throwable $e) {
    echo "  ERRO: " . $e->getMessage() . "\n";
}

// Verificar também pedidos.forma_pagamento
try {
    $col2 = $pdo->query("SHOW COLUMNS FROM pedidos WHERE Field = 'forma_pagamento'")->fetch();
    echo "  Campo 'forma_pagamento' (pedidos): Type={$col2['Type']}\n";
} catch (\Throwable $e) {
    echo "  forma_pagamento: " . $e->getMessage() . "\n";
}
echo "\n";

// ─────────────────────────────────────────────────────────────────────────────
// SEÇÃO 2: Último pedido completo + pagamento
// ─────────────────────────────────────────────────────────────────────────────
echo "── 2. ÚLTIMO PEDIDO + PAGAMENTO ────────────────────────────────────\n";
try {
    $stmt = $pdo->query("SELECT p.id, p.numero, p.status, p.total, p.criado_em,
                                p.forma_pagamento,
                                pg.id AS pg_id, pg.metodo, pg.status AS pg_status,
                                pg.checkout_url, pg.handle, pg.invoice_slug,
                                pg.criado_em AS pg_criado_em
                           FROM pedidos p
                      LEFT JOIN pagamentos pg ON pg.pedido_id = p.id
                          ORDER BY p.id DESC
                          LIMIT 1");
    $r = $stmt->fetch();
    if (!$r) {
        echo "  Nenhum pedido encontrado.\n";
    } else {
        echo "  Pedido #{$r['numero']} (id={$r['id']})\n";
        echo "    status        : {$r['status']}\n";
        echo "    forma_pagamento: {$r['forma_pagamento']}\n";
        echo "    total         : R$ {$r['total']}\n";
        echo "    criado_em     : {$r['criado_em']}\n";
        if ($r['pg_id']) {
            echo "  Pagamento id={$r['pg_id']}\n";
            echo "    metodo        : '{$r['metodo']}'\n";
            echo "    status        : {$r['pg_status']}\n";
            echo "    handle        : {$r['handle']}\n";
            echo "    invoice_slug  : " . ($r['invoice_slug'] ?? '(null)') . "\n";
            echo "    criado_em     : {$r['pg_criado_em']}\n";
            echo "    checkout_url  : " . ($r['checkout_url'] ?: '(sem URL)') . "\n";
        } else {
            echo "  ✗ Sem registro em pagamentos para este pedido!\n";
        }
    }
} catch (\Throwable $e) {
    echo "  ERRO: " . $e->getMessage() . "\n";
}
echo "\n";

// ─────────────────────────────────────────────────────────────────────────────
// SEÇÃO 3: Testar a checkout_url do último pedido — InfinitePay retorna o quê?
// ─────────────────────────────────────────────────────────────────────────────
echo "── 3. TESTE DA CHECKOUT URL (cURL GET → InfinitePay) ───────────────\n";
try {
    $row = $pdo->query("SELECT pg.checkout_url, p.numero, p.criado_em
                          FROM pagamentos pg
                          JOIN pedidos p ON p.id = pg.pedido_id
                         WHERE pg.checkout_url IS NOT NULL AND pg.checkout_url != ''
                         ORDER BY pg.id DESC LIMIT 1")->fetch();

    if (!$row || !$row['checkout_url']) {
        echo "  Nenhuma checkout_url encontrada no banco.\n";
    } else {
        echo "  Testando URL do pedido #{$row['numero']} (criado {$row['criado_em']}):\n";
        echo "  URL: {$row['checkout_url']}\n\n";

        $ch = curl_init($row['checkout_url']);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_FOLLOWLOCATION => false, // não seguir redirect — ver o HTTP code direto
            CURLOPT_HEADER         => true,
            CURLOPT_USERAGENT      => 'Mozilla/5.0 (diagnostic)',
            CURLOPT_SSL_VERIFYPEER => true,
        ]);
        $resp    = curl_exec($ch);
        $http    = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr = curl_error($ch);
        $hdrSize = (int)curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        curl_close($ch);

        if ($curlErr) {
            echo "  cURL ERRO: {$curlErr}\n";
        } else {
            echo "  HTTP status: {$http}\n";
            $headers = substr($resp, 0, $hdrSize);
            $body    = substr($resp, $hdrSize);

            // Mostrar Location se for redirect
            if (preg_match('/^Location:\s*(.+)$/im', $headers, $m)) {
                echo "  Location: " . trim($m[1]) . "\n";
            }

            // Classificar a resposta
            if ($http >= 200 && $http < 400) {
                echo "  ✓ InfinitePay respondeu com HTTP {$http} — página de checkout acessível\n";
                // Verificar se parece uma página de pagamento válida
                if (stripos($body, 'pagamento') !== false || stripos($body, 'payment') !== false) {
                    echo "  ✓ Conteúdo parece ser uma página de pagamento\n";
                } elseif (stripos($body, 'expirado') !== false || stripos($body, 'expired') !== false) {
                    echo "  ✗ Página indica LINK EXPIRADO\n";
                } elseif (stripos($body, 'erro') !== false || stripos($body, 'error') !== false || stripos($body, '404') !== false) {
                    echo "  ✗ Página indica ERRO: " . substr(strip_tags($body), 0, 200) . "\n";
                } else {
                    echo "  ? Conteúdo indefinido (primeiros 300 chars):\n";
                    echo "    " . substr(strip_tags(preg_replace('/\s+/', ' ', $body)), 0, 300) . "\n";
                }
            } else {
                echo "  ✗ HTTP {$http} — possível problema\n";
                echo "  Resposta (primeiros 400 chars): " . substr(strip_tags($body), 0, 400) . "\n";
            }
        }
    }
} catch (\Throwable $e) {
    echo "  ERRO: " . $e->getMessage() . "\n";
}
echo "\n";

// ─────────────────────────────────────────────────────────────────────────────
// SEÇÃO 4: infinitepay.log — últimas entradas (foco nas mais recentes)
// ─────────────────────────────────────────────────────────────────────────────
echo "── 4. INFINITEPAY.LOG (últimas 5 entradas) ─────────────────────────\n";
$ipLog = ROOT . '/storage/logs/infinitepay.log';
if (!file_exists($ipLog)) {
    echo "  Não encontrado.\n";
} else {
    $lines = file($ipLog, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    $last  = array_slice($lines, -5);
    foreach ($last as $raw) {
        $e = json_decode($raw, true);
        if (!$e) { echo "  (linha inválida)\n"; continue; }
        $ok = ($e['http_code'] == 200) ? '✓' : '✗';
        echo "  {$ok} [{$e['ts']}] event={$e['event']} http={$e['http_code']} order={$e['order_nsu']}\n";
        if (!empty($e['curl_error'])) echo "    cURL: {$e['curl_error']}\n";
        $resp = json_decode($e['response'] ?? '', true);
        if (!empty($resp['errors'])) echo "    API errors: " . json_encode($resp['errors']) . "\n";
        if (!empty($resp['message']) && $e['http_code'] != 200) echo "    API msg: {$resp['message']}\n";
        if (!empty($resp['url']))          echo "    response.url: {$resp['url']}\n";
        if (!empty($resp['checkout_url'])) echo "    response.checkout_url: {$resp['checkout_url']}\n";
    }
}
echo "\n";

// ─────────────────────────────────────────────────────────────────────────────
// SEÇÃO 5: PHP error_log — últimas 30 linhas relevantes ao checkout
// ─────────────────────────────────────────────────────────────────────────────
echo "── 5. PHP ERROR_LOG (últimas entradas relevantes) ──────────────────\n";
$errorLogPath = ini_get('error_log');
echo "  Caminho: " . ($errorLogPath ?: '(não configurado — usando default do servidor)') . "\n\n";

$searched = false;
foreach ([$errorLogPath, ROOT . '/storage/logs/php_errors.log', '/var/log/php_errors.log', ROOT . '/php_errors.log'] as $logPath) {
    if (!$logPath || !file_exists($logPath) || !is_readable($logPath)) continue;
    $lines = file($logPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    // Filtrar apenas linhas relevantes ao checkout/pagamento/infinitepay
    $relevant = array_filter($lines, function($l) {
        return preg_match('/checkout|pagamento|infinitepay|finalizar|pedido|Pagamento|PDOException|Throwable/i', $l);
    });
    $relevant = array_slice(array_values($relevant), -20);
    if (empty($relevant)) {
        echo "  Arquivo '{$logPath}' existe mas sem entradas relevantes a checkout.\n";
        echo "  Últimas 10 linhas brutas:\n";
        foreach (array_slice($lines, -10) as $l) echo "    " . substr($l, 0, 160) . "\n";
    } else {
        echo "  Arquivo: {$logPath} (" . count($lines) . " linhas total)\n";
        foreach ($relevant as $l) echo "  " . substr($l, 0, 200) . "\n";
    }
    $searched = true;
    break;
}
if (!$searched) {
    echo "  Nenhum error_log encontrado nos caminhos padrão.\n";
    echo "  Tente verificar manualmente no cPanel > Errors ou FTP: " . ROOT . "/storage/logs/\n";
}
echo "\n";

// ─────────────────────────────────────────────────────────────────────────────
// SEÇÃO 6: Verificar output buffering + headers já enviados
// ─────────────────────────────────────────────────────────────────────────────
echo "── 6. OUTPUT BUFFERING / HEADERS ───────────────────────────────────\n";
echo "  ob_get_level()         : " . ob_get_level() . "\n";
echo "  output_buffering ini   : " . ini_get('output_buffering') . "\n";
echo "  headers_sent()         : " . (headers_sent($hfile, $hline) ? "SIM (em {$hfile}:{$hline})" : "NÃO") . "\n";
echo "  Cabeçalhos enviados até agora:\n";
foreach (headers_list() as $h) { echo "    {$h}\n"; }
echo "\n";

echo "=================================================================\n";
echo "FIM DO DIAGNÓSTICO v4 — REMOVA ESTE ARQUIVO DO SERVIDOR!\n";
echo "=================================================================\n";
