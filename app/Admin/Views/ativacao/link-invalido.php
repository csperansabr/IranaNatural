<!DOCTYPE html>
<html lang="pt-BR">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Link Inválido — <?= APP_NAME ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Lato:wght@300;400;700&display=swap" rel="stylesheet">
  <style>
    *, *::before, *::after { box-sizing: border-box; }
    body { margin: 0; font-family: 'Lato', sans-serif; background: #f4f4f4; min-height: 100vh; display: flex; align-items: center; justify-content: center; }
    .card { background: #fff; border-radius: 12px; box-shadow: 0 4px 20px rgba(0,0,0,0.1); padding: 48px 40px; max-width: 480px; width: 90%; text-align: center; }
    .icon { font-size: 3.5rem; margin-bottom: 16px; }
    h1 { margin: 0 0 16px; font-size: 1.4rem; color: #1a202c; }
    p { margin: 0 0 24px; color: #718096; line-height: 1.6; font-size: 0.95rem; }
    .btn { display: inline-block; padding: 12px 28px; background: #2C5F2E; color: #fff; text-decoration: none; border-radius: 6px; font-size: 0.9rem; font-weight: 700; }
    .logo { font-weight: 700; color: #2C5F2E; font-size: 1rem; margin-bottom: 32px; display: block; }
  </style>
    <link rel="icon" type="image/png" href="<?= APP_URL ?>/assets/images/favicon.png">
</head>
<body>
<div class="card">
  <span class="logo"><?= htmlspecialchars(APP_NAME, ENT_QUOTES, 'UTF-8') ?></span>
  <div class="icon">❌</div>
  <h1>Link Inválido</h1>
  <p><?= htmlspecialchars($motivo ?? 'Este link de ativação é inválido ou expirou.', ENT_QUOTES, 'UTF-8') ?></p>
  <p style="font-size:0.82rem; color:#a0aec0;">
    Se você precisa de um novo convite, entre em contato com o administrador responsável.
  </p>
  <a href="/admin/login" class="btn">Ir para o Login</a>
</div>
</body>
</html>
