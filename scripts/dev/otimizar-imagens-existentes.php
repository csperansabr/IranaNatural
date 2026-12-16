<?php
declare(strict_types=1);

/**
 * v8.9 — Conversão em lote das fotos de produtos que já estão no servidor.
 *
 * Roda no PC (Laragon), a partir do BACKUP de public/uploads/. Não toca no servidor,
 * no banco nem nos arquivos de origem: só lê o backup e grava numa pasta de saída nova.
 *
 * Passo a passo:
 *   1. No phpMyAdmin de produção, rode a consulta abaixo e exporte o resultado em CSV
 *      (com a primeira linha de nomes de colunas):
 *
 *        SELECT i.id, i.caminho, p.slug
 *          FROM imagens_produtos i
 *          JOIN produtos p ON p.id = i.produto_id
 *         ORDER BY p.id, i.principal DESC, i.ordem;
 *
 *   2. php scripts/dev/otimizar-imagens-existentes.php ^
 *        --origem="E:\Backups\irana-uploads-20261216" ^
 *        --csv="E:\Backups\imagens_produtos.csv" ^
 *        --saida="E:\Backups\irana-otimizadas-20261216"
 *
 *      --origem  pasta do backup que contém a subpasta produtos/
 *      --saida   pasta NOVA (o script recusa uma pasta que já tenha arquivos)
 *
 *   3. Revise a pasta de saída e o relatorio.csv. Envie a subpasta produtos/ da saída
 *      para public/uploads/produtos/ no servidor (só arquivos novos, nada é sobrescrito).
 *   4. No phpMyAdmin rode atualizar-imagens.sql. Para desfazer: rollback-imagens.sql.
 *
 * Requer a extensão GD com WebP no PHP do PC (php -m | findstr gd).
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__, 2) . '/bootstrap/app.php';

use App\Core\Imagem;

$opt    = getopt('', ['origem:', 'csv:', 'saida:']);
$origem = rtrim((string) ($opt['origem'] ?? ''), '/\\');
$csv    = (string) ($opt['csv'] ?? '');
$saida  = rtrim((string) ($opt['saida'] ?? ''), '/\\');

if ($origem === '' || $csv === '' || $saida === '') {
    fwrite(STDERR, "Uso: php scripts/dev/otimizar-imagens-existentes.php --origem=PASTA_BACKUP --csv=ARQUIVO.csv --saida=PASTA_NOVA\n");
    exit(2);
}
if (!is_dir($origem . '/produtos')) { fwrite(STDERR, "Não achei {$origem}/produtos\n"); exit(2); }
if (!is_file($csv))                 { fwrite(STDERR, "CSV não encontrado: {$csv}\n"); exit(2); }
if (is_dir($saida) && count(array_diff(scandir($saida), ['.', '..'])) > 0) {
    fwrite(STDERR, "A pasta de saída já tem arquivos. Use uma pasta nova (nada é sobrescrito).\n");
    exit(2);
}
if (!Imagem::disponivel()) { fwrite(STDERR, "Extensão GD indisponível neste PHP.\n"); exit(2); }
if (!Imagem::suportaWebp()) {
    fwrite(STDERR, "Aviso: este PHP não grava WebP; serão gerados só os JPEGs.\n");
}
// Saída em pasta separada; o realpath garante que não é a própria origem.
@mkdir($saida, 0755, true);
if (realpath($saida) === realpath($origem)) { fwrite(STDERR, "Saída não pode ser a pasta de origem.\n"); exit(2); }

// ── Lê o CSV (vírgula ou ponto e vírgula, aspas opcionais) ───────────────────
$fh = fopen($csv, 'r');
$primeira = (string) fgets($fh);
$sep = substr_count($primeira, ';') > substr_count($primeira, ',') ? ';' : ',';
rewind($fh);
$cab = array_map(fn($c) => strtolower(trim((string) $c, " \t\n\r\0\x0B\"\xEF\xBB\xBF")), fgetcsv($fh, 0, $sep, '"', '\\') ?: []);
$iId = array_search('id', $cab, true);
$iCa = array_search('caminho', $cab, true);
$iSl = array_search('slug', $cab, true);
if ($iId === false || $iCa === false || $iSl === false) {
    fwrite(STDERR, "O CSV precisa das colunas id, caminho e slug (com cabeçalho).\n");
    exit(2);
}
$linhas = [];
while (($r = fgetcsv($fh, 0, $sep, '"', '\\')) !== false) {
    if (count($r) < 3 || trim((string) $r[$iId]) === '') continue;
    $linhas[] = ['id' => (int) $r[$iId], 'caminho' => trim((string) $r[$iCa]), 'slug' => trim((string) $r[$iSl])];
}
fclose($fh);

// ── Converte ─────────────────────────────────────────────────────────────────
$q = fn(string $s) => "'" . str_replace(["\\", "'"], ["\\\\", "''"], $s) . "'";
$sql  = ["-- Gerado por otimizar-imagens-existentes.php em " . date('Y-m-d H:i'), 'SET NAMES utf8mb4;', 'START TRANSACTION;'];
$rb   = ["-- Desfaz atualizar-imagens.sql (volta para os arquivos originais)", 'SET NAMES utf8mb4;', 'START TRANSACTION;'];
$rel  = fopen($saida . '/relatorio.csv', 'w');
fputcsv($rel, ['id', 'caminho_antigo', 'caminho_novo', 'kb_antes', 'kb_depois_jpeg', 'kb_depois_webp800', 'largura', 'altura', 'situacao'], ';', '"', '\\');
$usados = [];
$tot = ['ok' => 0, 'erro' => 0, 'antes' => 0, 'jpeg' => 0, 'webp' => 0];

foreach ($linhas as $l) {
    $arq = $origem . '/' . str_replace('\\', '/', ltrim($l['caminho'], '/\\'));
    $usados[basename($l['caminho'])] = true;
    if (str_contains($l['caminho'], '..') || !is_file($arq)) {
        fputcsv($rel, [$l['id'], $l['caminho'], '', '', '', '', '', '', 'arquivo não encontrado no backup'], ';', '"', '\\');
        $tot['erro']++;
        continue;
    }
    $r = Imagem::processar($arq, 'produtos', $l['slug'], $erro, $saida);
    if (!$r) {
        fputcsv($rel, [$l['id'], $l['caminho'], '', '', '', '', '', '', 'erro: ' . $erro], ';', '"', '\\');
        $tot['erro']++;
        continue;
    }
    $kbAntes = filesize($arq) / 1024;
    $kbJpeg  = filesize($saida . '/' . $r['caminho']) / 1024;
    $kbWebp  = isset($r['variantes'][800]) ? filesize($saida . '/' . $r['variantes'][800]) / 1024 : 0;
    $tot['ok']++; $tot['antes'] += $kbAntes; $tot['jpeg'] += $kbJpeg; $tot['webp'] += $kbWebp;
    $situacao = Imagem::$avisos ? 'ok, ' . implode('; ', Imagem::$avisos) : 'ok';
    fputcsv($rel, [$l['id'], $l['caminho'], $r['caminho'], round($kbAntes), round($kbJpeg), round($kbWebp), $r['largura'], $r['altura'], $situacao], ';', '"', '\\');

    $sql[] = sprintf(
        'UPDATE imagens_produtos SET caminho_original = caminho, caminho = %s, largura = %d, altura = %d WHERE id = %d AND caminho = %s;',
        $q($r['caminho']), $r['largura'], $r['altura'], $l['id'], $q($l['caminho'])
    );
    $rb[] = sprintf(
        'UPDATE imagens_produtos SET caminho = caminho_original, caminho_original = NULL, largura = NULL, altura = NULL WHERE id = %d AND caminho = %s;',
        $l['id'], $q($r['caminho'])
    );
    echo "#{$l['id']} {$l['caminho']} → {$r['caminho']} (" . round($kbAntes) . ' KB → ' . round($kbJpeg) . " KB)\n";
}

// Arquivos do backup que nenhuma linha do banco usa (só listados; não são convertidos)
foreach (glob($origem . '/produtos/*') ?: [] as $f) {
    if (is_file($f) && !isset($usados[basename($f)])) {
        fputcsv($rel, ['', 'produtos/' . basename($f), '', round(filesize($f) / 1024), '', '', '', '', 'sem vínculo no banco (não convertido)'], ';', '"', '\\');
    }
}
fclose($rel);

$sql[] = 'COMMIT;';
$sql[] = '-- Conferência: SELECT id, caminho, caminho_original, largura, altura FROM imagens_produtos ORDER BY produto_id, ordem;';
$rb[]  = 'COMMIT;';
file_put_contents($saida . '/atualizar-imagens.sql', implode("\n", $sql) . "\n");
file_put_contents($saida . '/rollback-imagens.sql', implode("\n", $rb) . "\n");

printf(
    "\nConvertidas: %d · com problema: %d\nAntes: %.1f MB · JPEG mestre: %.1f MB · WebP 800: %.1f MB\nSaída: %s\n",
    $tot['ok'], $tot['erro'], $tot['antes'] / 1024, $tot['jpeg'] / 1024, $tot['webp'] / 1024, $saida
);
exit($tot['erro'] > 0 ? 1 : 0);
