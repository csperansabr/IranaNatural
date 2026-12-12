<!DOCTYPE html>
<html lang="pt-BR">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= htmlspecialchars($pageTitle ?? 'Códigos de Recuperação', ENT_QUOTES, 'UTF-8') ?> — <?= APP_NAME ?></title>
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
    .aviso { background: #fff8e1; border: 1px solid #f59e0b; border-radius: 8px; padding: 14px 16px; margin-bottom: 24px; }
    .aviso p { margin: 0; font-size: 0.84rem; color: #92400e; line-height: 1.5; }
    .aviso strong { display: block; margin-bottom: 4px; font-size: 0.88rem; }
    .codigo-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin-bottom: 24px; }
    .codigo { background: #f0f4f8; border-radius: 6px; padding: 12px; font-family: monospace; font-size: 1.05rem; font-weight: 700; color: #2d3748; text-align: center; letter-spacing: 2px; user-select: all; }
    .acoes { display: flex; gap: 10px; margin-bottom: 24px; flex-wrap: wrap; }
    .btn-acao { padding: 9px 16px; border: 1px solid #cbd5e0; border-radius: 6px; background: #f7fafc; color: #4a5568; font-size: 0.82rem; cursor: pointer; font-family: inherit; font-weight: 700; transition: all .2s; }
    .btn-acao:hover { background: #edf2f7; }
    .checkbox-area { display: flex; align-items: flex-start; gap: 12px; margin-bottom: 24px; padding: 16px; background: #f0f9f0; border: 1px solid #c6f6d5; border-radius: 8px; }
    .checkbox-area input[type=checkbox] { width: 18px; height: 18px; margin-top: 2px; flex-shrink: 0; accent-color: #2C5F2E; cursor: pointer; }
    .checkbox-area label { font-size: 0.87rem; color: #276749; font-weight: 700; cursor: pointer; line-height: 1.5; }
    .erros { background: #fff5f5; border: 1px solid #fed7d7; border-radius: 6px; padding: 12px 16px; margin-bottom: 20px; }
    .erros p { margin: 0; color: #c53030; font-size: 0.85rem; }
    .btn { display: block; width: 100%; padding: 13px; background: #2C5F2E; color: #fff; border: none; border-radius: 6px; font-size: 1rem; font-weight: 700; cursor: pointer; font-family: inherit; transition: background .2s; }
    .btn:hover { background: #276749; }
    .btn:disabled { background: #a0aec0; cursor: not-allowed; }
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
    <div class="step done">2. Autenticador</div>
    <div class="step active">3. Recuperação</div>
    <div class="step">4. Concluído</div>
  </div>

  <h2>Códigos de recuperação</h2>
  <p class="subtitle">
    Estes códigos permitem acesso à sua conta caso você perca o dispositivo autenticador.
    Cada código pode ser usado <strong>apenas uma vez</strong>.
  </p>

  <div class="aviso">
    <p>
      <strong>Guarde estes códigos em local seguro agora!</strong>
      Eles não serão exibidos novamente. Você pode anotá-los, imprimi-los ou salvá-los
      em um gerenciador de senhas seguro. Nunca compartilhe estes códigos.
    </p>
  </div>

  <div class="codigo-grid" id="codigoGrid">
    <?php foreach ($codigosTxt as $c): ?>
    <div class="codigo"><?= htmlspecialchars($c, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endforeach; ?>
  </div>

  <div class="acoes">
    <button class="btn-acao" onclick="copiarTodos()">Copiar Todos</button>
    <button class="btn-acao" onclick="window.print()">Imprimir</button>
  </div>

  <?php if (!empty($_SESSION['_ativ_erro_codigos'] ?? '')): ?>
  <div class="erros">
    <p><?= htmlspecialchars($_SESSION['_ativ_erro_codigos'], ENT_QUOTES, 'UTF-8') ?></p>
  </div>
  <?php unset($_SESSION['_ativ_erro_codigos']); ?>
  <?php endif; ?>

  <form action="/admin/ativar-conta/confirmar" method="POST">
    <input type="hidden" name="_csrf" value="<?= \App\Core\Session::csrfToken() ?>">
    <input type="hidden" name="confirmar_leitura" value="1">

    <div class="checkbox-area">
      <input type="checkbox" id="leitura" required onchange="document.getElementById('btnFinalizar').disabled = !this.checked">
      <label for="leitura">
        Confirmo que anotei ou salvei os 8 códigos de recuperação acima em local seguro.
        Entendo que eles não serão exibidos novamente.
      </label>
    </div>

    <button type="submit" class="btn" id="btnFinalizar" disabled>
      Finalizar Ativação da Conta
    </button>
  </form>
</div>

<script>
function copiarTodos() {
  var codigos = <?= json_encode($codigosTxt) ?>;
  var texto = codigos.join('\n');
  navigator.clipboard.writeText(texto).then(function() {
    var btn = document.activeElement;
    var orig = btn.textContent;
    btn.textContent = 'Copiado!';
    setTimeout(function() { btn.textContent = orig; }, 2000);
  });
}
</script>

<style media="print">
  .acoes, form { display: none !important; }
  .card { box-shadow: none; }
</style>
</body>
</html>
