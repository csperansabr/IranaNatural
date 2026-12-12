<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Recuperar Acesso — Admin <?= APP_NAME ?></title>
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@400;500&family=Lato:wght@400;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/admin.css">
    <style>
        body { background: #1a1a1a; display: flex; align-items: center; justify-content: center; min-height: 100vh; }
        .login-box {
            background: white; border-radius: 12px; padding: 3rem;
            width: 100%; max-width: 440px; box-shadow: 0 20px 60px rgba(0,0,0,0.4);
        }
        .login-logo { text-align: center; margin-bottom: 1.5rem; }
        .login-logo img { height: 48px; }
        .login-logo h2 { font-family: 'Cormorant Garamond', serif; font-size: 1.5rem; font-weight: 400; color: #2C5F2E; margin-top: 0.5rem; }
        .tfa-icon { font-size: 2.5rem; display: block; text-align: center; margin-bottom: 1rem; }
        .tfa-desc { font-size: 0.9rem; color: #555; margin-bottom: 1.5rem; line-height: 1.5; }
        .login-submit { width: 100%; padding: 0.8rem; margin-top: 0.5rem; }
        .login-footer { display: flex; justify-content: space-between; margin-top: 1.5rem; font-size: 0.8rem; color: #718096; }
        .login-footer a { text-decoration: none; }
        .login-footer a:hover { text-decoration: underline; }
        input[type="text"].codigo-recovery {
            text-align: center; font-size: 1.3rem; letter-spacing: 0.2em;
            font-weight: bold; color: #333; padding: 0.75rem; text-transform: uppercase;
        }
        .adm-alert-warning { background: #FFF8DC; border: 1px solid #F6C842; color: #7A5B00; border-radius: 6px; padding: 0.85rem 1rem; margin-bottom: 1rem; font-size: 0.87rem; }
    </style>
    <meta name="robots" content="noindex, nofollow">
    <link rel="icon" type="image/png" href="<?= APP_URL ?>/assets/images/favicon.png">
</head>
<body>
<div class="login-box">
    <div class="login-logo">
        <img src="<?= APP_URL ?>/assets/images/logo.png" alt="<?= APP_NAME ?>" onerror="this.style.display='none'">
        <h2><?= APP_NAME ?></h2>
    </div>

    <span class="tfa-icon">🔑</span>
    <p class="tfa-desc">
        Se você perdeu acesso ao seu aplicativo autenticador, insira um dos seus códigos de recuperação.
        Cada código só pode ser usado uma vez.
    </p>

    <div class="adm-alert-warning">
        ⚠️ Após o login, reative o 2FA imediatamente para manter sua conta protegida.
    </div>

    <?php if (!empty($flash['msg'])): ?>
    <div class="adm-alert adm-alert-<?= htmlspecialchars($flash['type'] ?? 'info', ENT_QUOTES, 'UTF-8') ?>">
        <?= htmlspecialchars($flash['msg'], ENT_QUOTES, 'UTF-8') ?>
    </div>
    <?php endif; ?>

    <?php if (!empty($erro)): ?>
    <div class="adm-alert adm-alert-error"><?= htmlspecialchars($erro, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>

    <form action="/admin/login/recuperar-acesso" method="POST">
        <input type="hidden" name="_csrf" value="<?= \App\Core\Session::csrfToken() ?>">

        <div class="adm-form-group">
            <label for="codigo">Código de Recuperação</label>
            <input type="text" id="codigo" name="codigo"
                   class="codigo-recovery"
                   required autofocus
                   maxlength="9" placeholder="XXXX-XXXX"
                   autocomplete="off"
                   style="font-family: monospace">
            <small style="color:#888; font-size:0.78rem">Formato: XXXX-XXXX (8 caracteres alfanuméricos)</small>
        </div>

        <button type="submit" class="adm-btn adm-btn-primary adm-btn-lg login-submit">Usar Código de Recuperação</button>
    </form>

    <div class="login-footer">
        <a href="/admin/login/verificar-2fa">← Voltar ao código 2FA</a>
        <a href="/admin/login">Cancelar login</a>
    </div>
</div>
<script>
// Formatar entrada como XXXX-XXXX automaticamente
document.getElementById('codigo').addEventListener('input', function() {
    let val = this.value.toUpperCase().replace(/[^A-Z0-9]/g, '');
    if (val.length > 4) val = val.slice(0, 4) + '-' + val.slice(4, 8);
    this.value = val;
});
</script>
</body>
</html>
