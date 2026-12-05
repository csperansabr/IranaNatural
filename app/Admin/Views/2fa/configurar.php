<?php
/** @var array $user */
/** @var string $totpUri */
/** @var string $segredo */
/** @var string $segredoFormatado */
/** @var string|null $erro */
$pageTitle = 'Configurar 2FA';
$pageStyles = '<style>
    .tfa-setup-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 2rem; }
    @media (max-width: 768px) { .tfa-setup-grid { grid-template-columns: 1fr; } }
    .qr-box { background: #f8f9fa; border-radius: 12px; padding: 1.5rem; text-align: center; }
    #qr-canvas { margin: 0 auto; display: block; }
    .secret-box { font-family: monospace; font-size: 1.1rem; background: #1a1a1a; color: #7FFF7F;
                  padding: 0.75rem 1rem; border-radius: 6px; letter-spacing: 0.2em; word-break: break-all; }
    .steps { counter-reset: step; }
    .step { display: flex; gap: 1rem; margin-bottom: 1rem; align-items: flex-start; }
    .step-num { background: #2C5F2E; color: white; width: 28px; height: 28px; border-radius: 50%;
                display: flex; align-items: center; justify-content: center; font-weight: bold;
                font-size: 0.85rem; flex-shrink: 0; }
    .step-text { font-size: 0.9rem; color: #444; line-height: 1.5; padding-top: 4px; }
    .codigo-input-2fa { text-align: center; font-size: 2rem; letter-spacing: 0.5em; font-weight: bold;
                        color: #2C5F2E; max-width: 220px; margin: 0 auto; }
</style>';
?>

<div class="adm-card">
    <div class="adm-card-header">
        <h2>🔐 Ativar Autenticação de Dois Fatores (2FA)</h2>
        <p style="color:#666; margin-top:0.25rem; font-size:0.9rem">Proteja sua conta com TOTP compatível com Google Authenticator, Microsoft Authenticator e Authy.</p>
    </div>
    <div class="adm-card-body">

        <?php if (!empty($flash['msg'])): ?>
        <div class="adm-alert adm-alert-<?= htmlspecialchars($flash['type'] ?? 'info', ENT_QUOTES, 'UTF-8') ?>">
            <?= htmlspecialchars($flash['msg'], ENT_QUOTES, 'UTF-8') ?>
        </div>
        <?php endif; ?>

        <?php if (!empty($erro)): ?>
        <div class="adm-alert adm-alert-error"><?= htmlspecialchars($erro, ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>

        <div class="tfa-setup-grid">
            <!-- Coluna esquerda: QR Code + Chave manual -->
            <div>
                <div class="qr-box">
                    <p style="font-weight:600; margin-bottom:1rem; color:#2C5F2E">Escaneie o QR Code</p>
                    <canvas id="qr-canvas"></canvas>
                    <p style="font-size:0.78rem; color:#888; margin-top:0.75rem">
                        Use Google Authenticator, Microsoft Authenticator ou Authy
                    </p>
                </div>

                <div style="margin-top:1.25rem">
                    <p style="font-size:0.85rem; color:#555; margin-bottom:0.5rem">
                        <strong>Ou insira a chave manualmente:</strong>
                    </p>
                    <div class="secret-box"><?= htmlspecialchars($segredoFormatado, ENT_QUOTES, 'UTF-8') ?></div>
                    <p style="font-size:0.75rem; color:#999; margin-top:0.5rem">
                        Tipo: TOTP · Dígitos: 6 · Período: 30s · Algoritmo: SHA1
                    </p>
                </div>
            </div>

            <!-- Coluna direita: Instruções + Formulário de confirmação -->
            <div>
                <div class="steps" style="margin-bottom:1.5rem">
                    <div class="step">
                        <div class="step-num">1</div>
                        <div class="step-text">Instale um aplicativo autenticador no seu celular (Google Authenticator, Authy ou similar).</div>
                    </div>
                    <div class="step">
                        <div class="step-num">2</div>
                        <div class="step-text">Abra o aplicativo e escaneie o QR Code ao lado, ou adicione manualmente com a chave secreta.</div>
                    </div>
                    <div class="step">
                        <div class="step-num">3</div>
                        <div class="step-text">Insira o código de 6 dígitos gerado pelo aplicativo para confirmar a ativação.</div>
                    </div>
                    <div class="step">
                        <div class="step-num">4</div>
                        <div class="step-text">Guarde os <strong>códigos de recuperação</strong> em local seguro. Eles serão necessários se você perder o acesso ao aplicativo.</div>
                    </div>
                </div>

                <form action="/admin/2fa/configurar" method="POST">
                    <input type="hidden" name="_csrf" value="<?= \App\Core\Session::csrfToken() ?>">

                    <div class="adm-form-group">
                        <label for="codigo" style="text-align:center; display:block; font-weight:600">Código de Confirmação</label>
                        <input type="text" id="codigo" name="codigo"
                               class="codigo-input-2fa adm-form-control"
                               required
                               inputmode="numeric" pattern="\d{6}" maxlength="6"
                               placeholder="000000" autocomplete="one-time-code"
                               style="text-align:center; font-size:1.8rem; letter-spacing:0.4em; font-weight:bold">
                    </div>

                    <button type="submit" class="adm-btn adm-btn-primary adm-btn-lg" style="width:100%">
                        ✓ Confirmar e Ativar 2FA
                    </button>
                </form>

                <p style="margin-top:1rem; font-size:0.82rem; color:#999; text-align:center">
                    <a href="/admin/2fa/status" style="color:#718096">Cancelar ativação</a>
                </p>
            </div>
        </div>
    </div>
</div>

<script>
// Carregar qrcode.js do CDN e gerar o QR Code no canvas
(function() {
    var uri = <?= json_encode($totpUri) ?>;
    var script = document.createElement('script');
    script.src = '<?= APP_URL ?>/assets/js/qrcode.min.js';
    script.onload = function() {
        QRCode.toCanvas(document.getElementById('qr-canvas'), uri, {
            width: 200, margin: 2,
            color: { dark: '#1a1a1a', light: '#f8f9fa' }
        }, function(err) {
            if (err) {
                document.getElementById('qr-canvas').parentElement.innerHTML =
                    '<p style="color:#c53030; font-size:0.85rem">QR Code não pôde ser gerado.<br>Use a chave manual abaixo.</p>';
            }
        });
    };
    script.onerror = function() {
        document.getElementById('qr-canvas').parentElement.innerHTML =
            '<p style="color:#c53030; font-size:0.85rem">QR Code indisponível.<br>Use a chave manual abaixo.</p>';
    };
    document.head.appendChild(script);
})();

// Auto-submit quando 6 dígitos forem inseridos
document.getElementById('codigo').addEventListener('input', function() {
    if (this.value.replace(/\D/g, '').length === 6) {
        this.value = this.value.replace(/\D/g, '');
    }
});
document.getElementById('codigo').addEventListener('keypress', function(e) {
    if (!/\d/.test(e.key)) e.preventDefault();
});
</script>
