<?php
/** @var array $user */
/** @var string|null $erro */
$pageTitle = 'Desativar 2FA';
?>

<div class="adm-card" style="max-width: 500px;">
    <div class="adm-card-header">
        <h2>🔓 Desativar Autenticação de Dois Fatores</h2>
    </div>
    <div class="adm-card-body">

        <div class="adm-alert adm-alert-error" style="margin-bottom: 1.5rem;">
            ⚠️ <strong>Atenção:</strong> Desativar o 2FA remove uma camada importante de proteção. Sua conta ficará protegida apenas por senha.
        </div>

        <?php if (!empty($erro)): ?>
        <div class="adm-alert adm-alert-error"><?= htmlspecialchars($erro, ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>

        <form action="/admin/2fa/desativar" method="POST">
            <input type="hidden" name="_csrf" value="<?= \App\Core\Session::csrfToken() ?>">

            <div class="adm-form-group">
                <label for="senha">Senha Atual *</label>
                <input type="password" id="senha" name="senha" required
                       placeholder="••••••••" autocomplete="current-password">
            </div>

            <div class="adm-form-group">
                <label for="codigo_totp">Código 2FA Atual *</label>
                <input type="text" id="codigo_totp" name="codigo_totp"
                       required inputmode="numeric" pattern="\d{6}" maxlength="6"
                       placeholder="000000" autocomplete="one-time-code"
                       style="text-align:center; font-size:1.5rem; letter-spacing:0.3em; font-weight:bold">
                <small style="color:#718096">Código do seu aplicativo autenticador</small>
            </div>

            <div style="display: flex; gap: 1rem; margin-top: 1.5rem;">
                <button type="submit" class="adm-btn adm-btn-danger">
                    Confirmar Desativação
                </button>
                <a href="/admin/2fa/status" class="adm-btn adm-btn-secondary">Cancelar</a>
            </div>
        </form>
    </div>
</div>
