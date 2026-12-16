<?php
namespace Admin\Controllers;

use App\Core\Mailer;
use App\Core\RateLimit;
use App\Core\Session;
use App\Models\AdminAuditLog;
use App\Models\Configuracao;

class ConfiguracoesController extends AdminController
{
    public function index(): void
    {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $this->salvar();
            return;
        }

        $config = (new Configuracao())->getAll();
        $flash  = $this->getFlash();
        $user   = $this->currentUser();
        $mail   = [
            'driver'     => MAIL_DRIVER,
            'host'       => MAIL_HOST,
            'porta'      => MAIL_PORT,
            'criptografia' => MAIL_ENCRYPTION,
            'usuario'    => MAIL_USERNAME,
            'remetente'  => MAIL_FROM_ADDRESS,
            'senha_ok'   => (string) env('MAIL_PASSWORD', '') !== '',
            'fallback'   => MAIL_FALLBACK_MAIL,
        ];
        $csrf = Session::csrfToken();
        // Resultado do teste de e-mail: exibido dentro do card #email (o redirect
        // rola a página até o card, e o flash do topo ficaria fora da vista).
        $flashEmail = [
            'type' => Session::flash('email_teste_tipo'),
            'msg'  => Session::flash('email_teste_msg'),
        ];
        $imagem = \App\Core\Imagem::suporte(); // v8.9: diagnóstico GD/WebP (somente leitura)
        $this->render('configuracoes/index', compact('config', 'flash', 'user', 'mail', 'csrf', 'flashEmail', 'imagem'));
    }

    private function salvar(): void
    {
        $model = new Configuracao();

        // ── Frete — Melhor Envio ──────────────────────────────────
        $cepRaw  = preg_replace('/\D/', '', trim($_POST['frete_cep_origem'] ?? ''));
        $timeout = max(5, min(60, (int)($_POST['frete_timeout'] ?? 15)));

        // Serviços: valida que são IDs conhecidos
        $servicosPermitidos = [1, 2, 9, 10];
        $servicosSelecionados = array_filter(
            array_map('intval', $_POST['frete_services'] ?? []),
            fn($s) => in_array($s, $servicosPermitidos, true)
        );
        $services = implode(',', $servicosSelecionados) ?: '1,2';

        $campos = [
            'frete_ativo'      => isset($_POST['frete_ativo']) ? '1' : '0',
            'frete_sandbox'    => ($_POST['frete_sandbox'] ?? '1') === '0' ? '0' : '1',
            'frete_cep_origem' => $cepRaw,
            'frete_timeout'    => (string)$timeout,
            'frete_services'   => $services,
            'frete_ssl_verify' => isset($_POST['frete_ssl_verify']) ? '1' : '0',
        ];

        $erros = [];
        if ($cepRaw !== '' && strlen($cepRaw) !== 8) {
            $erros[] = 'CEP de origem inválido — informe os 8 dígitos.';
        }

        if ($erros) {
            $this->flash('error', implode(' ', $erros));
            header('Location: /admin/configuracoes');
            exit;
        }

        foreach ($campos as $chave => $valor) {
            $model->set($chave, $valor);
        }

        // Tokens: só atualiza se o campo não veio vazio (keep-if-blank)
        $tokenSandbox  = trim($_POST['frete_token_sandbox']  ?? '');
        $tokenProducao = trim($_POST['frete_token_producao'] ?? '');
        if ($tokenSandbox  !== '') $model->set('frete_token_sandbox',  $tokenSandbox);
        if ($tokenProducao !== '') $model->set('frete_token_producao', $tokenProducao);

        Configuracao::resetCache();

        $this->flash('success', 'Configurações salvas com sucesso.');
        header('Location: /admin/configuracoes');
        exit;
    }

    /**
     * POST /admin/configuracoes/testar-email — envia um e-mail de teste com a
     * configuração MAIL_* atual e mostra o resultado (ou o erro do servidor).
     * Só SUPER_ADMIN; CSRF; limite de 5 envios por hora por administrador.
     */
    public function testarEmail(): void
    {
        $this->requireSuperAdmin();

        if (!Session::verifyCsrf($_POST['_csrf'] ?? '')) {
            $this->flashEmail('error', 'Sessão expirada. Recarregue a página e tente novamente.');
            header('Location: /admin/configuracoes#email');
            exit;
        }

        $user    = $this->currentUser();
        $chaveRl = 'admin_' . (int) ($user['id'] ?? 0);
        if (!RateLimit::allow('teste_email', $chaveRl, 5, 3600)) {
            $this->flashEmail('error', 'Limite de 5 testes por hora atingido. Tente mais tarde.');
            header('Location: /admin/configuracoes#email');
            exit;
        }
        RateLimit::hit('teste_email', $chaveRl, 3600);

        $destino = trim($_POST['destino'] ?? '') ?: (string) ($user['email'] ?? '');
        if (!filter_var($destino, FILTER_VALIDATE_EMAIL)) {
            $this->flashEmail('error', 'Informe um e-mail de destino válido.');
            header('Location: /admin/configuracoes#email');
            exit;
        }

        $assunto = 'Teste de envio — ' . APP_NAME . ' — ' . date('d/m/Y H:i:s');
        $html    = '<p>Teste de envio do painel administrativo do <strong>'
                 . htmlspecialchars(APP_NAME, ENT_QUOTES, 'UTF-8') . '</strong>.</p>'
                 . '<p>Se você recebeu este e-mail, a configuração de envio está correta.</p>';

        $ok   = Mailer::enviar($destino, $assunto, $html);
        $erro = Mailer::ultimoErro();
        Mailer::registrarLog('teste_smtp', 0, $destino, $assunto, $ok);

        (new AdminAuditLog())->registrar(
            'email.teste',
            AdminAuditLog::getIp(),
            (int) ($user['id'] ?? 0),
            $user['nome'] ?? null,
            $user['perfil'] ?? null,
            null,
            ['destino' => $destino, 'driver' => MAIL_DRIVER, 'ok' => $ok]
        );

        if ($ok) {
            $msg = "E-mail de teste aceito pelo servidor (driver " . MAIL_DRIVER . "). Confira a caixa de entrada e o spam de {$destino}.";
            if ($erro !== '') $msg .= ' Aviso: ' . $erro;
            $this->flashEmail('success', $msg);
        } else {
            $this->flashEmail('error', 'Falha no envio: ' . ($erro !== '' ? $erro : 'erro desconhecido'));
        }
        header('Location: /admin/configuracoes#email');
        exit;
    }

    /** Flash próprio do card de e-mail (lido em index() e exibido dentro do card). */
    private function flashEmail(string $tipo, string $msg): void
    {
        Session::flash('email_teste_tipo', $tipo);
        Session::flash('email_teste_msg', $msg);
    }

    /** Formata string de 8 dígitos como XXXXX-XXX para exibição. */
    public function formatarCep(string $cep): string
    {
        $digits = preg_replace('/\D/', '', $cep);
        if (strlen($digits) === 8) {
            return substr($digits, 0, 5) . '-' . substr($digits, 5);
        }
        return $cep;
    }
}
