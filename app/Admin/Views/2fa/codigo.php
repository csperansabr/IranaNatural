<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verificação 2FA — Admin <?= APP_NAME ?></title>
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@400;500&family=Lato:wght@400;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/admin.css">
    <style>
        body { background: #1a1a1a; display: flex; align-items: center; justify-content: center; min-height: 100vh; }
        .login-box {
            background: white; border-radius: 12px; padding: 3rem;
            width: 100%; max-width: 420px; box-shadow: 0 20px 60px rgba(0,0,0,0.4);
        }
        .login-logo { text-align: center; margin-bottom: 2rem; }
        .login-logo img { height: 48px; }
        .login-logo h2 { font-family: 'Cormorant Garamond', serif; font-size: 1.6rem; font-weight: 400; color: #2C5F2E; margin-top: 0.5rem; }
        .login-logo p { font-size: 0.82rem; color: #718096; margin: 0; }
        .tfa-icon { font-size: 2.5rem; display: block; text-align: center; margin-bottom: 1rem; }
        .tfa-desc { font-size: 0.9rem; color: #555; text-align: center; margin-bottom: 1.5rem; line-height: 1.5; }
        .login-box .adm-form-group { margin-bottom: 1.1rem; }
        .login-submit { width: 100%; padding: 0.8rem; margin-top: 0.5rem; letter-spacing: 0.2em; font-size: 1.2rem; }
        .login-footer { display: flex; justify-content: space-between; align-items: center; margin-top: 1.5rem; font-size: 0.8rem; color: #718096; }
        .login-footer a { text-decoration: none; }
        .login-footer a:hover { text-decoration: underline; }
        input[type="text"].codigo-input {
            text-align: center; font-size: 2rem; letter-spacing: 0.5em;
            font-weight: bold; color: #2C5F2E; padding: 0.75rem;
        }
    </style>
    <meta name="robots" content="noindex, nofollow">
    <link rel="icon" type="image/png" href="<?= APP_URL ?>/assets/images/favicon.png">
</head>
<body>
<div class="login-box">
    <div class="login-logo">
        <img src="<?= APP_URL ?>/assets/images/logo.png" alt="<?= APP_NAME ?>" onerror="this.style.display='none'">
        <h2><?= APP_NAME ?></h2>
        <p>Painel Administrativo</p>
    </div>

    <span class="tfa-icon">🔐</span>
    <p class="tfa-desc">
        Abra seu aplicativo autenticador e insira o código de 6 dígitos para concluir o login.
    </p>

    <?php if (!empty($flash['msg'])): ?>
    <div class="adm-alert adm-alert-<?= htmlspecialchars($flash['type'] ?? 'info', ENT_QUOTES, 'UTF-8') ?>">
        <?= htmlspecialchars($flash['msg'], ENT_QUOTES, 'UTF-8') ?>
    </div>
    <?php endif; ?>

    <?php if (!empty($erro)): ?>
    <div class="adm-alert adm-alert-error"><?= htmlspecialchars($erro, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>

    <form action="/admin/login/verificar-2fa" method="POST">
        <input type="hidden" name="_csrf" value="<?= \App\Core\Session::csrfToken() ?>">

        <div class="adm-form-group">
            <label for="codigo">Código de Verificação</label>
            <input type="text" id="codigo" name="codigo"
                   class="codigo-input"
                   required autofocus
                   inputmode="numeric" pattern="\d{6}"
                   maxlength="6" placeholder="000000"
                   autocomplete="one-time-code">
        </div>

        <button type="submit" class="adm-btn adm-btn-primary adm-btn-lg login-submit">Verificar</button>
    </form>

    <div class="login-footer">
        <a href="/admin/login">← Voltar ao login</a>
        <a href="/admin/login/recuperar-acesso" style="color:#2C5F2E">Usar código de recuperação</a>
    </div>
</div>
<script>
// Auto-submit quando 6 dígitos forem inseridos
document.getElementById('codigo').addEventListener('input', function() {
    if (this.value.replace(/\D/g, '').length === 6) {
        this.value = this.value.replace(/\D/g, '');
        this.form.submit();
    }
});
// Aceitar apenas dígitos
document.getElementById('codigo').addEventListener('keypress', function(e) {
    if (!/\d/.test(e.key)) e.preventDefault();
});
</script>
</body>
</html>
