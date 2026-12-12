<!DOCTYPE html>
<html lang="pt-BR">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= htmlspecialchars($pageTitle ?? 'Ativar Conta', ENT_QUOTES, 'UTF-8') ?> — <?= APP_NAME ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Lato:wght@300;400;700&display=swap" rel="stylesheet">
  <meta name="robots" content="noindex, nofollow">
  <style>
    *, *::before, *::after { box-sizing: border-box; }
    body { margin: 0; font-family: 'Lato', sans-serif; background: #f4f4f4; min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 24px; }
    .card { background: #fff; border-radius: 12px; box-shadow: 0 4px 20px rgba(0,0,0,0.08); padding: 40px; max-width: 520px; width: 100%; }
    .brand { text-align: center; margin-bottom: 28px; }
    .brand-name { font-size: 1.1rem; font-weight: 700; color: #2C5F2E; }
    .steps { display: flex; gap: 0; margin-bottom: 32px; border-radius: 6px; overflow: hidden; border: 1px solid #e2e8f0; }
    .step { flex: 1; padding: 10px 4px; text-align: center; font-size: 0.72rem; font-weight: 700; color: #a0aec0; background: #f7fafc; border-right: 1px solid #e2e8f0; }
    .step:last-child { border-right: none; }
    .step.active { background: #2C5F2E; color: #fff; }
    .step.done { background: #c6f6d5; color: #276749; }
    h2 { margin: 0 0 8px; font-size: 1.3rem; color: #1a202c; }
    .subtitle { margin: 0 0 24px; color: #718096; font-size: 0.88rem; }
    label { display: block; font-size: 0.85rem; font-weight: 700; color: #4a5568; margin-bottom: 6px; }
    input[type=password] { width: 100%; padding: 11px 14px; border: 1px solid #cbd5e0; border-radius: 6px; font-size: 0.95rem; font-family: inherit; margin-bottom: 16px; transition: border-color .2s; }
    input[type=password]:focus { outline: none; border-color: #2C5F2E; box-shadow: 0 0 0 3px rgba(44,95,46,.12); }
    .erros { background: #fff5f5; border: 1px solid #fed7d7; border-radius: 6px; padding: 12px 16px; margin-bottom: 20px; }
    .erros p { margin: 0 0 4px; color: #c53030; font-size: 0.85rem; }
    .erros p:last-child { margin: 0; }
    .policy { background: #f7fafc; border-radius: 6px; padding: 12px 16px; margin-bottom: 24px; }
    .policy p { margin: 0 0 6px; font-size: 0.8rem; font-weight: 700; color: #4a5568; }
    .policy ul { margin: 0; padding-left: 16px; }
    .policy li { font-size: 0.78rem; color: #718096; margin-bottom: 3px; }
    .btn { display: block; width: 100%; padding: 13px; background: #2C5F2E; color: #fff; border: none; border-radius: 6px; font-size: 1rem; font-weight: 700; cursor: pointer; font-family: inherit; transition: background .2s; }
    .btn:hover { background: #276749; }
    .strength-bar { height: 4px; border-radius: 2px; background: #e2e8f0; margin: -12px 0 16px; transition: all .3s; }
    .strength-bar.weak   { background: #C53030; width: 25%; }
    .strength-bar.fair   { background: #D97706; width: 50%; }
    .strength-bar.good   { background: #2C5F2E; width: 75%; }
    .strength-bar.strong { background: #276749; width: 100%; }
    .strength-label { font-size: 0.72rem; color: #718096; margin-bottom: 16px; margin-top: -12px; }
  </style>
    <link rel="icon" type="image/png" href="<?= APP_URL ?>/assets/images/favicon.png">
</head>
<body>
<div class="card">
  <div class="brand">
    <span class="brand-name"><?= htmlspecialchars(APP_NAME, ENT_QUOTES, 'UTF-8') ?></span>
  </div>

  <!-- Stepper -->
  <div class="steps">
    <div class="step active">1. Senha</div>
    <div class="step">2. Autenticador</div>
    <div class="step">3. Recuperação</div>
    <div class="step">4. Concluído</div>
  </div>

  <h2>Crie sua senha</h2>
  <p class="subtitle">
    Olá, <strong><?= htmlspecialchars($admin['nome'] ?? '', ENT_QUOTES, 'UTF-8') ?></strong>!
    Escolha uma senha segura para sua conta de administrador.
  </p>

  <?php if (!empty($erros)): ?>
  <div class="erros">
    <?php foreach ($erros as $e): ?>
    <p><?= htmlspecialchars($e, ENT_QUOTES, 'UTF-8') ?></p>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

  <div class="policy">
    <p>Política de senha obrigatória:</p>
    <ul>
      <li>Mínimo de 12 caracteres</li>
      <li>Ao menos uma letra maiúscula (A–Z)</li>
      <li>Ao menos uma letra minúscula (a–z)</li>
      <li>Ao menos um número (0–9)</li>
      <li>Ao menos um caractere especial (!@#$%…)</li>
    </ul>
  </div>

  <form action="/admin/ativar-conta/senha" method="POST" autocomplete="off">
    <input type="hidden" name="_csrf" value="<?= \App\Core\Session::csrfToken() ?>">

    <label for="senha">Nova Senha</label>
    <input type="password" id="senha" name="senha" required minlength="12"
           placeholder="Mínimo 12 caracteres" autocomplete="new-password"
           oninput="avaliarSenha(this.value)">
    <div class="strength-bar" id="strengthBar"></div>
    <div class="strength-label" id="strengthLabel"></div>

    <label for="senha_confirmacao">Confirmar Senha</label>
    <input type="password" id="senha_confirmacao" name="senha_confirmacao"
           required minlength="12" placeholder="Repita a senha"
           autocomplete="new-password">

    <button type="submit" class="btn">Próximo: Configurar Autenticador →</button>
  </form>
</div>

<script>
function avaliarSenha(v) {
  var bar = document.getElementById('strengthBar');
  var lbl = document.getElementById('strengthLabel');
  var score = 0;
  if (v.length >= 12)              score++;
  if (/[A-Z]/.test(v))            score++;
  if (/[a-z]/.test(v))            score++;
  if (/[0-9]/.test(v))            score++;
  if (/[^a-zA-Z0-9]/.test(v))    score++;
  var classes = ['', 'weak', 'fair', 'good', 'strong', 'strong'];
  var labels  = ['', 'Muito fraca', 'Fraca', 'Boa', 'Forte', 'Muito forte'];
  bar.className = 'strength-bar ' + (classes[score] || '');
  lbl.textContent = v.length ? labels[score] : '';
}
</script>
</body>
</html>
