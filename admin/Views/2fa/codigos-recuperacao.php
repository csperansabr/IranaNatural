<?php
/** @var array $user */
/** @var array $codigos */
$pageTitle = 'Códigos de Recuperação';
$pageStyles = '<style>
    .recovery-codes-grid {
        display: grid; grid-template-columns: repeat(2, 1fr); gap: 0.75rem;
        margin: 1.5rem 0;
    }
    .recovery-code {
        background: #1a1a1a; color: #7FFF7F; font-family: monospace;
        font-size: 1.1rem; font-weight: bold; letter-spacing: 0.2em;
        padding: 0.75rem 1rem; border-radius: 6px; text-align: center;
        user-select: all; cursor: pointer;
    }
    .recovery-code:hover { background: #2C5F2E; }
    .warning-box {
        background: #FFF3CD; border: 2px solid #F6C842; border-radius: 10px;
        padding: 1.25rem 1.5rem; margin-bottom: 1.5rem;
    }
    .warning-box p { margin: 0 0 0.5rem; font-size: 0.9rem; }
    .warning-box p:last-child { margin: 0; }
    .print-section { margin-top: 2rem; }
    @media print {
        .adm-sidebar, .adm-topbar, .no-print { display: none !important; }
        .adm-main { margin: 0 !important; }
        .recovery-code { border: 1px solid #333 !important; background: white !important; color: #333 !important; }
    }
</style>';
?>

<div class="adm-card">
    <div class="adm-card-header">
        <h2>🔑 Seus Códigos de Recuperação</h2>
    </div>
    <div class="adm-card-body">

        <?php if (!empty($flash['msg'])): ?>
        <div class="adm-alert adm-alert-<?= htmlspecialchars($flash['type'] ?? 'info', ENT_QUOTES, 'UTF-8') ?>">
            <?= htmlspecialchars($flash['msg'], ENT_QUOTES, 'UTF-8') ?>
        </div>
        <?php endif; ?>

        <div class="warning-box">
            <p><strong>⚠️ Atenção — Exibição Única</strong></p>
            <p>Estes códigos são exibidos apenas <strong>uma vez</strong>. Salve-os agora em local seguro (gerenciador de senhas, cofre físico, arquivo criptografado).</p>
            <p>Cada código só pode ser usado <strong>uma vez</strong> para recuperar acesso quando você não tiver o dispositivo autenticador.</p>
            <p>Você tem <strong><?= count($codigos) ?> códigos</strong>. Guarde todos.</p>
        </div>

        <div class="recovery-codes-grid no-print" id="codes-grid">
            <?php foreach ($codigos as $codigo): ?>
            <div class="recovery-code" title="Clique para copiar" onclick="copiarCodigo(this)">
                <?= htmlspecialchars($codigo, ENT_QUOTES, 'UTF-8') ?>
            </div>
            <?php endforeach; ?>
        </div>

        <!-- Versão para impressão -->
        <div class="print-section" id="print-area" style="display:none">
            <h3 style="font-family:monospace"><?= APP_NAME ?> — Códigos de Recuperação 2FA</h3>
            <p style="font-family:monospace; font-size:0.8rem">Administrador: <?= htmlspecialchars($user['email'] ?? '', ENT_QUOTES, 'UTF-8') ?></p>
            <p style="font-family:monospace; font-size:0.8rem">Data: <?= date('d/m/Y H:i') ?></p>
            <br>
            <?php foreach ($codigos as $codigo): ?>
            <div class="recovery-code"><?= htmlspecialchars($codigo, ENT_QUOTES, 'UTF-8') ?></div>
            <?php endforeach; ?>
        </div>

        <div style="display: flex; gap: 1rem; margin-top: 1.5rem; flex-wrap: wrap;" class="no-print">
            <button onclick="copiarTodos()" class="adm-btn adm-btn-secondary">
                📋 Copiar todos
            </button>
            <button onclick="imprimirCodigos()" class="adm-btn adm-btn-secondary">
                🖨️ Imprimir
            </button>
            <button onclick="baixarCodigos()" class="adm-btn adm-btn-secondary">
                ⬇️ Baixar como .txt
            </button>
        </div>

        <div style="margin-top: 2rem; padding-top: 1.5rem; border-top: 1px solid #eee;" class="no-print">
            <p style="font-size: 0.9rem; color: #555; margin-bottom: 1rem;">
                Confirmo que salvei meus códigos de recuperação em local seguro:
            </p>
            <form action="/admin/2fa/codigos/confirmar" method="POST">
                <input type="hidden" name="_csrf" value="<?= \App\Core\Session::csrfToken() ?>">
                <button type="submit" class="adm-btn adm-btn-primary adm-btn-lg">
                    ✓ Confirmar e Ir para o Painel
                </button>
            </form>
        </div>
    </div>
</div>

<script>
var codigos = <?= json_encode($codigos) ?>;
var email   = <?= json_encode($user['email'] ?? '') ?>;

function copiarCodigo(el) {
    var txt = el.textContent.trim();
    navigator.clipboard.writeText(txt).then(function() {
        var orig = el.style.background;
        el.style.background = '#2C5F2E';
        setTimeout(function() { el.style.background = orig; }, 800);
    });
}

function copiarTodos() {
    var txt = '<?= APP_NAME ?> — Códigos de Recuperação 2FA\n';
    txt += 'Admin: ' + email + '\n';
    txt += 'Data: <?= date('d/m/Y H:i') ?>\n\n';
    codigos.forEach(function(c) { txt += c + '\n'; });
    navigator.clipboard.writeText(txt).then(function() {
        alert('Todos os códigos copiados!');
    });
}

function baixarCodigos() {
    var txt = '<?= APP_NAME ?> — Códigos de Recuperação 2FA\n';
    txt += 'Administrador: ' + email + '\n';
    txt += 'Data de geração: <?= date('d/m/Y H:i') ?>\n\n';
    txt += 'GUARDE ESTES CÓDIGOS EM LOCAL SEGURO\n';
    txt += 'Cada código pode ser usado apenas UMA VEZ.\n\n';
    codigos.forEach(function(c) { txt += c + '\n'; });
    var blob = new Blob([txt], { type: 'text/plain' });
    var a = document.createElement('a');
    a.href = URL.createObjectURL(blob);
    a.download = 'irananatural-admin-recovery-codes.txt';
    a.click();
}

function imprimirCodigos() {
    document.getElementById('print-area').style.display = 'block';
    document.getElementById('codes-grid').style.display = 'none';
    window.print();
    document.getElementById('print-area').style.display = 'none';
    document.getElementById('codes-grid').style.display = 'grid';
}
</script>
