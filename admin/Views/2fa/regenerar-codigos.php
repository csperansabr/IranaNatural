<?php
/** @var array $user */
/** @var string|null $erro */
$pageTitle = 'Regenerar Códigos de Recuperação';
?>

<div class="adm-card" style="max-width: 500px;">
    <div class="adm-card-header">
        <h2>↻ Regenerar Códigos de Recuperação</h2>
    </div>
    <div class="adm-card-body">

        <div class="adm-alert adm-alert-warning" style="margin-bottom:1.5rem">
            ⚠️ Ao regenerar, todos os códigos anteriores serão revogados imediatamente. Os novos códigos serão exibidos apenas uma vez.
        </div>

        <?php if (!empty($erro)): ?>
        <div class="adm-alert adm-alert-error"><?= htmlspecialchars($erro, ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>

        <form action="/admin/2fa/regenerar-codigos" method="POST">
            <input type="hidden" name="_csrf" value="<?= \App\Core\Session::csrfToken() ?>">

            <div class="adm-form-group">
                <label for="senha">Confirme sua senha para continuar *</label>
                <input type="password" id="senha" name="senha" required
                       autofocus placeholder="••••••••" autocomplete="current-password">
            </div>

            <div style="display: flex; gap: 1rem; margin-top: 1.5rem;">
                <button type="submit" class="adm-btn adm-btn-primary">
                    ↻ Regenerar Códigos
                </button>
                <a href="/admin/2fa/status" class="adm-btn adm-btn-secondary">Cancelar</a>
            </div>
        </form>
    </div>
</div>
