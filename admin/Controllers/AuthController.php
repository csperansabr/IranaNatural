<?php
namespace Admin\Controllers;

use App\Core\Session;
use App\Core\Totp;
use App\Models\Administrador;
use App\Models\AdminAuditLog;

class AuthController extends AdminController
{
    private Administrador $adminModel;
    private AdminAuditLog $auditLog;

    public function __construct()
    {
        $this->adminModel = new Administrador();
        $this->auditLog   = new AdminAuditLog();
    }

    // ── Login / Logout ────────────────────────────────────────────────────────

    public function login(): void
    {
        if (Session::has(ADMIN_SESSION)) {
            $this->redirect('/admin/dashboard');
            return;
        }

        $erro = null;

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!Session::verifyCsrf($_POST['_csrf'] ?? '')) {
                $erro = 'Requisição inválida. Recarregue a página e tente novamente.';
            } else {
                $email = trim(strtolower($_POST['email'] ?? ''));
                $senha = $_POST['senha'] ?? '';
                $ip    = AdminAuditLog::getIp();

                $resultado = $this->adminModel->autenticar($email, $senha);

                if ($resultado === null) {
                    // E-mail não encontrado ou senha incorreta (tentativa já registrada no model)
                    $this->auditLog->registrarHistoricoAuth('login_fail_senha', $ip, null, $email);
                    $erro = 'E-mail ou senha inválidos.';
                } elseif ($resultado['erro'] === 'inativo') {
                    $this->auditLog->registrarHistoricoAuth('login_fail_inativo', $ip, null, $email);
                    $erro = 'Conta inativa. Entre em contato com o administrador.';
                } elseif ($resultado['erro'] === 'bloqueado') {
                    $this->auditLog->registrarHistoricoAuth('login_fail_bloqueado', $ip, null, $email);
                    $erro = 'Conta temporariamente bloqueada por excesso de tentativas. Tente novamente em alguns minutos.';
                } elseif ($resultado['erro'] === 'nao_ativada') {
                    $this->auditLog->registrarHistoricoAuth('login_fail_nao_ativada', $ip, null, $email);
                    $erro = 'Conta ainda não ativada. Verifique o e-mail do convite para concluir o cadastro.';
                } elseif ($resultado['admin']) {
                    $admin = $resultado['admin'];

                    if ($admin['totp_ativado']) {
                        // Armazena estado parcial — aguarda 2FA
                        session_regenerate_id(true);
                        Session::set('_admin_2fa_pending', [
                            'admin_id'    => $admin['id'],
                            'nome'        => $admin['nome'],
                            'email'       => $admin['email'],
                            'perfil'      => $admin['perfil'],
                            'valid_until' => time() + TOTP_PENDING_TTL,
                        ]);
                        $this->auditLog->registrarHistoricoAuth('login_ok_aguardando_2fa', $ip, (int)$admin['id'], $email);
                        $this->redirect('/admin/login/verificar-2fa');
                        return;
                    }

                    // Sem 2FA — sessão completa diretamente
                    $this->criarSessaoCompleta($admin, $ip);
                    $this->redirect('/admin/dashboard');
                    return;
                } else {
                    $erro = 'E-mail ou senha inválidos.';
                }
            }
        }

        require ROOT . '/admin/Views/login.php';
    }

    public function verificar2fa(): void
    {
        if (Session::has(ADMIN_SESSION)) {
            $this->redirect('/admin/dashboard');
            return;
        }

        $pending = Session::get('_admin_2fa_pending');
        if (!$pending || ($pending['valid_until'] ?? 0) < time()) {
            Session::delete('_admin_2fa_pending');
            $this->flash('error', 'Sessão de autenticação expirada. Faça login novamente.');
            $this->redirect('/admin/login');
            return;
        }

        $erro = null;

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!Session::verifyCsrf($_POST['_csrf'] ?? '')) {
                $erro = 'Requisição inválida.';
            } else {
                // Rate-limit: máximo 5 tentativas enquanto o estado pendente existir
                $tentativas = Session::get('_admin_2fa_tentativas', 0);
                if ($tentativas >= 5) {
                    Session::delete('_admin_2fa_pending');
                    Session::delete('_admin_2fa_tentativas');
                    $this->auditLog->registrarHistoricoAuth('totp_fail_bloqueado', AdminAuditLog::getIp(), (int)$pending['admin_id'], $pending['email']);
                    $this->flash('error', 'Muitas tentativas. Faça login novamente.');
                    $this->redirect('/admin/login');
                    return;
                }

                $codigo = preg_replace('/\D/', '', $_POST['codigo'] ?? '');
                $ip     = AdminAuditLog::getIp();

                // Buscar segredo criptografado
                $admin   = $this->adminModel->findById((int)$pending['admin_id']);
                $segredo = $admin ? $this->adminModel->getSegredoTotp((int)$admin['id']) : null;
                if ($segredo && Totp::verify($segredo, $codigo)) {
                    Session::delete('_admin_2fa_tentativas');
                    $this->auditLog->registrarHistoricoAuth('totp_ok', $ip, (int)$admin['id'], $admin['email']);
                    $this->criarSessaoCompleta($admin, $ip, totp_verificado: true);
                    $this->redirect('/admin/dashboard');
                    return;
                }

                Session::set('_admin_2fa_tentativas', $tentativas + 1);
                $this->auditLog->registrarHistoricoAuth('totp_fail', $ip, (int)$pending['admin_id'], $pending['email']);
                $erro = 'Código inválido ou expirado.';
            }
        }

        require ROOT . '/admin/Views/2fa/codigo.php';
    }

    public function recuperarAcesso(): void
    {
        if (Session::has(ADMIN_SESSION)) {
            $this->redirect('/admin/dashboard');
            return;
        }

        $pending = Session::get('_admin_2fa_pending');
        if (!$pending || ($pending['valid_until'] ?? 0) < time()) {
            Session::delete('_admin_2fa_pending');
            $this->flash('error', 'Sessão de autenticação expirada. Faça login novamente.');
            $this->redirect('/admin/login');
            return;
        }

        $erro = null;

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!Session::verifyCsrf($_POST['_csrf'] ?? '')) {
                $erro = 'Requisição inválida.';
            } else {
                $tentativas = Session::get('_admin_recovery_tentativas', 0);
                if ($tentativas >= 3) {
                    Session::delete('_admin_2fa_pending');
                    Session::delete('_admin_recovery_tentativas');
                    $this->flash('error', 'Muitas tentativas. Faça login novamente.');
                    $this->redirect('/admin/login');
                    return;
                }

                $codigo = strtoupper(trim($_POST['codigo'] ?? ''));
                $ip     = AdminAuditLog::getIp();

                if ($this->adminModel->validarCodigoRecuperacao((int)$pending['admin_id'], $codigo)) {
                    Session::delete('_admin_recovery_tentativas');
                    $admin = $this->adminModel->findById((int)$pending['admin_id']);
                    $this->auditLog->registrarHistoricoAuth('recuperacao_ok', $ip, (int)$pending['admin_id'], $pending['email']);
                    $this->criarSessaoCompleta($admin, $ip, totp_verificado: false);
                    $this->redirect('/admin/dashboard');
                    return;
                }

                Session::set('_admin_recovery_tentativas', $tentativas + 1);
                $this->auditLog->registrarHistoricoAuth('recuperacao_fail', $ip, (int)$pending['admin_id'], $pending['email']);
                $erro = 'Código de recuperação inválido ou já utilizado.';
            }
        }

        require ROOT . '/admin/Views/2fa/recuperar-acesso.php';
    }

    public function logout(): void
    {
        $user = $this->currentUser();
        if ($user) {
            $this->auditLog->registrar(
                AdminAuditLog::ACAO_LOGOUT,
                AdminAuditLog::getIp(),
                (int)$user['id'],
                $user['nome'] ?? '',
                $user['perfil'] ?? ''
            );
        }
        Session::destroy();
        header('Location: /admin/login');
        exit;
    }

    // ── Recuperação de senha ──────────────────────────────────────────────────

    public function recuperarSenha(): void
    {
        if (Session::has(ADMIN_SESSION)) {
            $this->redirect('/admin/dashboard');
            return;
        }

        $flash = $this->getFlash();

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!Session::verifyCsrf($_POST['_csrf'] ?? '')) {
                $this->flash('error', 'Requisição inválida. Tente novamente.');
                $this->redirect('/admin/recuperar-senha');
                return;
            }

            $email = trim($_POST['email'] ?? '');

            if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $admin = $this->adminModel->findByEmail($email);
                if ($admin && $admin['ativo']) {
                    $token = $this->adminModel->criarTokenRecuperacao((int)$admin['id']);
                    $this->enviarEmailRecuperacao($email, $admin['nome'], $token);
                }
            }

            $this->flash('success', 'Se este e-mail estiver cadastrado, você receberá as instruções em instantes.');
            $this->redirect('/admin/recuperar-senha');
            return;
        }

        require ROOT . '/admin/Views/recuperar-senha.php';
    }

    public function novaSenha(string $token = ''): void
    {
        if (Session::has(ADMIN_SESSION)) {
            $this->redirect('/admin/dashboard');
            return;
        }

        $dados = ($token !== '') ? $this->adminModel->findTokenValido($token) : null;

        if (!$dados) {
            $this->flash('error', 'Link de recuperação inválido ou expirado. Solicite um novo.');
            $this->redirect('/admin/recuperar-senha');
            return;
        }

        $flash = $this->getFlash();
        $erro  = null;

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!Session::verifyCsrf($_POST['_csrf'] ?? '')) {
                $this->flash('error', 'Requisição inválida. Tente novamente.');
                $this->redirect('/admin/nova-senha/' . $token);
                return;
            }

            $dados = $this->adminModel->findTokenValido($token);
            if (!$dados) {
                $this->flash('error', 'Link de recuperação inválido ou expirado. Solicite um novo.');
                $this->redirect('/admin/recuperar-senha');
                return;
            }

            $nova  = $_POST['senha']             ?? '';
            $conf  = $_POST['senha_confirmacao'] ?? '';
            $erros = $this->validarNovaSenha($nova, $conf);

            if ($erros) {
                $erro = implode(' ', $erros);
            } else {
                $this->adminModel->alterarSenha((int)$dados['admin_id'], $nova);
                $this->adminModel->consumirToken($token);
                $this->auditLog->registrar(
                    AdminAuditLog::ACAO_SENHA_REDEFINIDA,
                    AdminAuditLog::getIp(),
                    (int)$dados['admin_id'],
                    '',
                    ''
                );
                $this->flash('success', 'Senha redefinida com sucesso. Faça login com a nova senha.');
                $this->redirect('/admin/login');
                return;
            }
        }

        require ROOT . '/admin/Views/nova-senha.php';
    }

    // ── Alteração de senha (admin autenticado) ────────────────────────────────

    public function alterarSenha(): void
    {
        if (!Session::has(ADMIN_SESSION)) {
            $this->redirect('/admin/login');
            return;
        }

        $user  = $this->currentUser();
        $flash = $this->getFlash();

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!Session::verifyCsrf($_POST['_csrf'] ?? '')) {
                $this->flash('error', 'Requisição inválida. Tente novamente.');
                $this->redirect('/admin/alterar-senha');
                return;
            }

            $senhaAtual = $_POST['senha_atual']      ?? '';
            $nova       = $_POST['senha_nova']        ?? '';
            $conf       = $_POST['senha_confirmacao'] ?? '';

            $erros = $this->validarNovaSenha($nova, $conf);

            $check = $this->adminModel->autenticar($user['email'], $senhaAtual);
            if ($check['erro'] || !$check['admin']) {
                $erros[] = 'Senha atual incorreta.';
            } elseif (empty($erros) && password_verify($nova, $check['admin']['senha'])) {
                $erros[] = 'A nova senha não pode ser igual à senha atual.';
            }

            if ($erros) {
                $this->flash('error', implode(' ', $erros));
                $this->redirect('/admin/alterar-senha');
                return;
            }

            $this->adminModel->alterarSenha((int)$user['id'], $nova);
            $this->auditLog->registrar(
                AdminAuditLog::ACAO_SENHA_REDEFINIDA,
                AdminAuditLog::getIp(),
                (int)$user['id'],
                $user['nome'],
                $user['perfil'] ?? ''
            );
            $this->flash('success', 'Senha alterada com sucesso.');
            $this->redirect('/admin/alterar-senha');
            return;
        }

        $this->render('perfil/alterar-senha', compact('user', 'flash'));
    }

    // ── Helpers privados ──────────────────────────────────────────────────────

    private function criarSessaoCompleta(array $admin, string $ip, bool $totp_verificado = false): void
    {
        session_regenerate_id(true);
        Session::delete('_admin_2fa_pending');
        Session::delete('_admin_2fa_tentativas');
        Session::delete('_admin_recovery_tentativas');

        Session::set(ADMIN_SESSION, [
            'id'              => $admin['id'],
            'nome'            => $admin['nome'],
            'email'           => $admin['email'],
            'perfil'          => $admin['perfil'],
            'totp_verificado' => $totp_verificado,
        ]);

        $this->adminModel->registrarAcesso((int)$admin['id'], $ip);

        $this->auditLog->registrar(
            AdminAuditLog::ACAO_LOGIN_OK,
            $ip,
            (int)$admin['id'],
            $admin['nome'],
            $admin['perfil']
        );
        $this->auditLog->registrarHistoricoAuth('login_ok', $ip, (int)$admin['id'], $admin['email']);
    }

    private function validarNovaSenha(string $senha, string $confirmacao): array
    {
        $erros = [];

        if ($senha === '') {
            $erros[] = 'A nova senha é obrigatória.';
        } elseif (strlen($senha) < 8) {
            $erros[] = 'A senha deve ter no mínimo 8 caracteres.';
        } elseif (!preg_match('/[A-Z]/', $senha)) {
            $erros[] = 'A senha deve conter ao menos uma letra maiúscula.';
        } elseif (!preg_match('/[0-9]/', $senha)) {
            $erros[] = 'A senha deve conter ao menos um número.';
        }

        if ($confirmacao === '') {
            $erros[] = 'A confirmação de senha é obrigatória.';
        } elseif ($senha !== '' && $senha !== $confirmacao) {
            $erros[] = 'As senhas não conferem.';
        }

        return $erros;
    }

    private function enviarEmailRecuperacao(string $para, string $nome, string $token): void
    {
        $link    = APP_URL . '/admin/nova-senha/' . $token;
        $appName = APP_NAME;
        $assunto = '[' . $appName . '] Recuperação de Senha — Painel Admin';

        $corpo = "Olá, {$nome}.\n\n"
               . "Recebemos uma solicitação de redefinição de senha para o painel administrativo do {$appName}.\n\n"
               . "Acesse o link abaixo para criar uma nova senha (válido por 1 hora):\n\n"
               . "{$link}\n\n"
               . "Se você não fez esta solicitação, ignore este e-mail.\n"
               . "Sua senha permanecerá a mesma e nenhuma ação adicional é necessária.\n\n"
               . "Atenciosamente,\n"
               . "{$appName}";

        $headers = implode("\r\n", [
            'From: ' . $appName . ' <' . EMAIL_NOREPLY . '>',
            'Reply-To: ' . EMAIL_CONTATO,
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=UTF-8',
            'X-Mailer: PHP/' . PHP_VERSION,
        ]);

        @mail($para, '=?UTF-8?B?' . base64_encode($assunto) . '?=', $corpo, $headers);
    }
}
