<!DOCTYPE html>
<html lang="pt-BR">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= htmlspecialchars($pageTitle ?? 'Configurar 2FA', ENT_QUOTES, 'UTF-8') ?> — <?= APP_NAME ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Lato:wght@300;400;700&display=swap" rel="stylesheet">
  <meta name="robots" content="noindex, nofollow">
  <style>
    *, *::before, *::after { box-sizing: border-box; }
    body { margin: 0; font-family: 'Lato', sans-serif; background: #f4f4f4; min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 24px; }
    .card { background: #fff; border-radius: 12px; box-shadow: 0 4px 20px rgba(0,0,0,0.08); padding: 40px; max-width: 560px; width: 100%; }
    .brand { text-align: center; margin-bottom: 28px; }
    .brand-name { font-size: 1.1rem; font-weight: 700; color: #2C5F2E; }
    .steps { display: flex; gap: 0; margin-bottom: 32px; border-radius: 6px; overflow: hidden; border: 1px solid #e2e8f0; }
    .step { flex: 1; padding: 10px 4px; text-align: center; font-size: 0.72rem; font-weight: 700; color: #a0aec0; background: #f7fafc; border-right: 1px solid #e2e8f0; }
    .step:last-child { border-right: none; }
    .step.active { background: #2C5F2E; color: #fff; }
    .step.done { background: #c6f6d5; color: #276749; }
    h2 { margin: 0 0 8px; font-size: 1.3rem; color: #1a202c; }
    .subtitle { margin: 0 0 24px; color: #718096; font-size: 0.88rem; line-height: 1.5; }
    .qr-section { display: flex; gap: 24px; align-items: flex-start; margin-bottom: 24px; background: #f7fafc; padding: 20px; border-radius: 8px; }
    .qr-section img { border-radius: 4px; border: 4px solid #fff; box-shadow: 0 1px 4px rgba(0,0,0,.1); flex-shrink: 0; }
    .qr-info { flex: 1; }
    .qr-info h3 { margin: 0 0 8px; font-size: 0.9rem; color: #4a5568; }
    .qr-info p { margin: 0 0 10px; font-size: 0.82rem; color: #718096; line-height: 1.5; }
    .manual-key { background: #fff; border: 1px dashed #cbd5e0; border-radius: 4px; padding: 8px 12px; font-family: monospace; font-size: 0.82rem; color: #2d3748; word-break: break-all; cursor: pointer; }
    .erros { background: #fff5f5; border: 1px solid #fed7d7; border-radius: 6px; padding: 12px 16px; margin-bottom: 20px; }
    .erros p { margin: 0 0 4px; color: #c53030; font-size: 0.85rem; }
    .erros p:last-child { margin: 0; }
    label { display: block; font-size: 0.85rem; font-weight: 700; color: #4a5568; margin-bottom: 6px; }
    .totp-input { width: 100%; padding: 14px; border: 2px solid #cbd5e0; border-radius: 8px; font-size: 1.4rem; font-family: monospace; text-align: center; letter-spacing: 8px; transition: border-color .2s; }
    .totp-input:focus { outline: none; border-color: #2C5F2E; box-shadow: 0 0 0 3px rgba(44,95,46,.12); }
    .btn { display: block; width: 100%; padding: 13px; background: #2C5F2E; color: #fff; border: none; border-radius: 6px; font-size: 1rem; font-weight: 700; cursor: pointer; font-family: inherit; margin-top: 20px; transition: background .2s; }
    .btn:hover { background: #276749; }
    .apps { display: flex; gap: 12px; margin-bottom: 16px; flex-wrap: wrap; }
    .app-badge { background: #f0f4f8; border-radius: 6px; padding: 6px 12px; font-size: 0.75rem; color: #4a5568; font-weight: 700; }
    .copy-tip { font-size: 0.72rem; color: #a0aec0; margin-top: 4px; }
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
    <div class="step done">1. Senha</div>
    <div class="step active">2. Autenticador</div>
    <div class="step">3. Recuperação</div>
    <div class="step">4. Concluído</div>
  </div>

  <h2>Configure o autenticador 2FA</h2>
  <p class="subtitle">
    A autenticação em dois fatores é obrigatória para todos os administradores.
    Use um app compatível para escanear o QR Code abaixo.
  </p>

  <div class="apps">
    <span class="app-badge">Google Authenticator</span>
    <span class="app-badge">Microsoft Authenticator</span>
    <span class="app-badge">Authy</span>
  </div>

  <div class="qr-section">
    <div style="flex-shrink:0;">
      <img id="qr-img" width="160" height="160" alt="QR Code 2FA"
           style="border-radius:4px;border:4px solid #fff;box-shadow:0 1px 4px rgba(0,0,0,.1);display:block;">
    </div>
    <div class="qr-info">
      <h3>1. Escaneie o QR Code</h3>
      <p>Abra seu app autenticador e escaneie o código ao lado.</p>
      <h3>2. Ou insira a chave manual:</h3>
      <div class="manual-key" onclick="copiarChave(this)" title="Clique para copiar">
        <?= htmlspecialchars($totpRaw, ENT_QUOTES, 'UTF-8') ?>
      </div>
      <div class="copy-tip" id="copyTip">Clique na chave para copiar</div>
    </div>
  </div>

  <?php if (!empty($erros)): ?>
  <div class="erros">
    <?php foreach ($erros as $e): ?>
    <p><?= htmlspecialchars($e, ENT_QUOTES, 'UTF-8') ?></p>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

  <form action="/admin/ativar-conta/2fa" method="POST">
    <input type="hidden" name="_csrf" value="<?= \App\Core\Session::csrfToken() ?>">

    <label for="totp_code">3. Digite o código de 6 dígitos gerado pelo app:</label>
    <input type="text" id="totp_code" name="totp_code"
           class="totp-input"
           inputmode="numeric" pattern="[0-9]{6}" maxlength="6" minlength="6"
           placeholder="000000" required autocomplete="one-time-code"
           oninput="this.value = this.value.replace(/\D/g,'')">

    <button type="submit" class="btn">Verificar e Continuar →</button>
  </form>
</div>

<script src="/assets/js/qrcode.min.js"></script>
<script>
QRCode.toDataURL(<?= json_encode($totpUri) ?>, { width: 160, margin: 2, color: { dark: '#000000', light: '#ffffff' } }, function(err, url) {
  if (!err) { document.getElementById('qr-img').src = url; }
  else { document.getElementById('qr-img').alt = 'Erro ao gerar QR Code'; }
});
function copiarChave(el) {
  var texto = el.textContent.trim();
  navigator.clipboard.writeText(texto).then(function() {
    document.getElementById('copyTip').textContent = 'Copiado!';
    setTimeout(function() {
      document.getElementById('copyTip').textContent = 'Clique na chave para copiar';
    }, 2000);
  });
}
document.getElementById('totp_code').focus();
</script>
</body>
</html>
