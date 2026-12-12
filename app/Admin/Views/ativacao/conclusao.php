<!DOCTYPE html>
<html lang="pt-BR">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Conta Ativada — <?= APP_NAME ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Lato:wght@300;400;700&display=swap" rel="stylesheet">
  <meta name="robots" content="noindex, nofollow">
  <style>
    *, *::before, *::after { box-sizing: border-box; }
    body { margin: 0; font-family: 'Lato', sans-serif; background: #f4f4f4; min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 24px; }
    .card { background: #fff; border-radius: 12px; box-shadow: 0 4px 20px rgba(0,0,0,0.08); padding: 48px 40px; max-width: 480px; width: 100%; text-align: center; }
    .brand-name { font-size: 1.1rem; font-weight: 700; color: #2C5F2E; display: block; margin-bottom: 32px; }
    .steps { display: flex; gap: 0; margin-bottom: 40px; border-radius: 6px; overflow: hidden; border: 1px solid #e2e8f0; }
    .step { flex: 1; padding: 10px 4px; text-align: center; font-size: 0.72rem; font-weight: 700; background: #c6f6d5; color: #276749; border-right: 1px solid #e2e8f0; }
    .step:last-child { border-right: none; background: #2C5F2E; color: #fff; }
    .icon { font-size: 4rem; margin-bottom: 16px; }
    h2 { margin: 0 0 12px; font-size: 1.5rem; color: #1a202c; }
    p { margin: 0 0 16px; color: #718096; font-size: 0.92rem; line-height: 1.6; }
    .checklist { text-align: left; background: #f0f9f0; border-radius: 8px; padding: 16px 20px; margin: 0 0 28px; }
    .checklist li { list-style: none; font-size: 0.85rem; color: #276749; margin-bottom: 6px; display: flex; align-items: center; gap: 8px; }
    .checklist li::before { content: '✓'; font-weight: 700; }
    .btn { display: inline-block; padding: 13px 36px; background: #2C5F2E; color: #fff; text-decoration: none; border-radius: 6px; font-size: 1rem; font-weight: 700; transition: background .2s; }
    .btn:hover { background: #276749; }
    .note { font-size: 0.8rem; color: #a0aec0; margin-top: 16px; }
  </style>
    <link rel="icon" type="image/png" href="<?= APP_URL ?>/assets/images/favicon.png">
</head>
<body>
<div class="card">
  <span class="brand-name"><?= htmlspecialchars(APP_NAME, ENT_QUOTES, 'UTF-8') ?></span>

  <!-- Stepper — todos concluídos -->
  <div class="steps">
    <div class="step">1. Senha</div>
    <div class="step">2. Autenticador</div>
    <div class="step">3. Recuperação</div>
    <div class="step">4. Concluído</div>
  </div>

  <div class="icon">🎉</div>
  <h2>Conta ativada!</h2>
  <p>Seu perfil de administrador está pronto. Você configurou com sucesso:</p>

  <ul class="checklist">
    <li>Senha pessoal segura</li>
    <li>Autenticação em dois fatores (2FA)</li>
    <li>Códigos de recuperação (8 códigos)</li>
  </ul>

  <p>
    Agora você pode fazer login com seu e-mail, senha e o código gerado
    pelo seu autenticador.
  </p>

  <a href="/admin/login" class="btn">Fazer Login</a>

  <p class="note">
    Lembre-se de ter o aplicativo autenticador disponível a cada login.
  </p>
</div>
</body>
</html>
