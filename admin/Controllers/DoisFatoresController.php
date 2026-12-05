<?php
namespace Admin\Controllers;

use App\Core\Crypto;
use App\Core\Session;
use App\Core\Totp;
use App\Models\Administrador;
use App\Models\AdminAuditLog;

/**
 * Gestão de autenticação de dois fatores (2FA/TOTP) para administradores.
 *
 * Disponível para qualquer admin autenticado sobre sua própria conta.
 * SUPER_ADMIN pode desativar 2FA de outros admins via AdministradoresController.
 *
 * Fluxo de ativação:
 *   1. GET /admin/2fa/configurar → exibe QR Code + chave manual
 *   2. POST /admin/2fa/configurar (com código TOTP) → valida + salva segredo
 *   3. GET /admin/2fa/codigos → exibe códigos de recuperação (ÚNICA VEZ)
 *
 * Fluxo de desativação:
 *   1. GET /admin/2fa/desativar → formulário de confirmação com senha
 *   2. POST /admin/2fa/desativar → valida senha + remove 2FA
 */
class DoisFatoresController extends AdminController
{
    private Administrador $model;
    private AdminAuditLog $auditLog;

    public function __construct()
    {
        $this->model    = new Administrador();
        $this->auditLog = new AdminAuditLog();
    }

    // ── Configuração / Ativação ───────────────────────────────────

    /**
     * Exibe a tela de configuração do 2FA com QR Code.
     * Gera um segredo temporário armazenado na sessão até ser confirmado.
     */
    public function configurar(): void
    {
        $user = $this->currentUser();

        // Se já tem 2FA ativo, redirecionar
        $admin = $this->model->findById((int) $user['id']);
        if ($admin && $admin['totp_ativado']) {
            $this->flash('warning', 'O 2FA já está ativado na sua conta. Para reconfigurar, desative primeiro.');
            $this->redirect('/admin/2fa/status');
            return;
        }

        $flash = $this->getFlash();
        $erro  = null;

        // Gerar segredo temporário se não existe na sessão
        if (!Session::has('_totp_setup_secret')) {
            if (!Crypto::isConfigured()) {
                $this->flash('error', 'Configuração de criptografia ausente. Adicione TOTP_ENCRYPTION_KEY no .env.');
                $this->redirect('/admin/dashboard');
                return;
            }
            Session::set('_totp_setup_secret', Totp::generateSecret());
        }

        $segredo    = Session::get('_totp_setup_secret');
        $totpUri    = Totp::getUri(APP_NAME, $user['email'], $segredo);
        $segredoFormatado = implode(' ', str_split($segredo, 4)); // ex: ABCD EFGH...

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!Session::verifyCsrf($_POST['_csrf'] ?? '')) {
                $erro = 'Requisição inválida. Tente novamente.';
                $this->render('2fa/configurar', compact('user', 'flash', 'erro', 'totpUri', 'segredo', 'segredoFormatado'));
                return;
            }

            $codigo = trim($_POST['codigo'] ?? '');

            if (!Totp::verify($segredo, $codigo)) {
                $erro = 'Código inválido. Certifique-se de que o aplicativo escaneou o QR Code corretamente e tente novamente.';
                $this->render('2fa/configurar', compact('user', 'flash', 'erro', 'totpUri', 'segredo', 'segredoFormatado'));
                return;
            }

            // Código válido — ativar 2FA
            $segredoCriptografado = Crypto::encrypt($segredo);
            $this->model->ativarTotp((int) $user['id'], $segredoCriptografado);

            // Gerar códigos de recuperação e salvar na sessão para exibição única
            $codigos = $this->model->gerarCodigosRecuperacao((int) $user['id']);
            Session::set('_totp_recovery_codes', $codigos);
            Session::delete('_totp_setup_secret');

            $this->auditLog->registrar(
                AdminAuditLog::ACAO_TOTP_ATIVADO,
                AdminAuditLog::getIp(),
                (int) $user['id'],
                $user['nome'],
                $user['perfil']
            );
            $this->auditLog->registrar(
                AdminAuditLog::ACAO_CODIGOS_GERADOS,
                AdminAuditLog::getIp(),
                (int) $user['id'],
                $user['nome'],
                $user['perfil'],
                null,
                ['quantidade' => count($codigos)]
            );

            // Atualizar sessão com totp_verificado
            $sessionData               = Session::get(ADMIN_SESSION, []);
            $sessionData['totp_verificado'] = true;
            Session::set(ADMIN_SESSION, $sessionData);

            $this->redirect('/admin/2fa/codigos');
        }

        $this->render('2fa/configurar', compact('user', 'flash', 'erro', 'totpUri', 'segredo', 'segredoFormatado'));
    }

    // ── Exibição de códigos de recuperação (única vez) ────────────

    /**
     * Exibe os códigos de recuperação gerados durante a ativação.
     * Após visualizar, os códigos são removidos da sessão (exibição única).
     */
    public function codigos(): void
    {
        $codigos = Session::get('_totp_recovery_codes');

        if (!$codigos) {
            $this->flash('error', 'Os códigos de recuperação já foram exibidos ou não estão disponíveis.');
            $this->redirect('/admin/2fa/status');
            return;
        }

        $user  = $this->currentUser();
        $flash = $this->getFlash();

        $this->render('2fa/codigos-recuperacao', compact('user', 'flash', 'codigos'));
    }

    /**
     * Confirma que o usuário visualizou os códigos e os remove da sessão.
     */
    public function confirmarCodigos(): void
    {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            Session::delete('_totp_recovery_codes');
            $this->flash('success', '2FA ativado com sucesso! Guarde seus códigos de recuperação em local seguro.');
            $this->redirect('/admin/2fa/status');
        } else {
            $this->redirect('/admin/2fa/codigos');
        }
    }

    // ── Regenerar códigos de recuperação ─────────────────────────

    public function regenerarCodigos(): void
    {
        $user = $this->currentUser();

        $admin = $this->model->findById((int) $user['id']);
        if (!$admin || !$admin['totp_ativado']) {
            $this->flash('error', 'Você precisa ter o 2FA ativo para regenerar os códigos de recuperação.');
            $this->redirect('/admin/2fa/status');
            return;
        }

        $flash = $this->getFlash();
        $erro  = null;

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!Session::verifyCsrf($_POST['_csrf'] ?? '')) {
                $erro = 'Requisição inválida.';
                $this->render('2fa/regenerar-codigos', compact('user', 'flash', 'erro'));
                return;
            }

            // Confirmar senha antes de regenerar
            $senha = $_POST['senha'] ?? '';
            if (!password_verify($senha, $admin['senha'])) {
                $erro = 'Senha incorreta. Confirme sua senha atual para prosseguir.';
                $this->render('2fa/regenerar-codigos', compact('user', 'flash', 'erro'));
                return;
            }

            $codigos = $this->model->gerarCodigosRecuperacao((int) $user['id']);
            Session::set('_totp_recovery_codes', $codigos);

            $this->auditLog->registrar(
                AdminAuditLog::ACAO_CODIGOS_GERADOS,
                AdminAuditLog::getIp(),
                (int) $user['id'],
                $user['nome'],
                $user['perfil'],
                null,
                ['via' => 'regeneracao']
            );

            $this->redirect('/admin/2fa/codigos');
        }

        $this->render('2fa/regenerar-codigos', compact('user', 'flash', 'erro'));
    }

    // ── Desativação ───────────────────────────────────────────────

    public function desativar(): void
    {
        $user = $this->currentUser();

        $admin = $this->model->findById((int) $user['id']);
        if (!$admin || !$admin['totp_ativado']) {
            $this->flash('info', 'O 2FA não está ativo na sua conta.');
            $this->redirect('/admin/2fa/status');
            return;
        }

        $flash = $this->getFlash();
        $erro  = null;

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!Session::verifyCsrf($_POST['_csrf'] ?? '')) {
                $erro = 'Requisição inválida.';
                $this->render('2fa/desativar', compact('user', 'flash', 'erro'));
                return;
            }

            $senha = $_POST['senha'] ?? '';
            $codigoTotp = trim($_POST['codigo_totp'] ?? '');

            if (!password_verify($senha, $admin['senha'])) {
                $erro = 'Senha incorreta.';
                $this->render('2fa/desativar', compact('user', 'flash', 'erro'));
                return;
            }

            // Exigir código TOTP atual para desativar (confirmação dupla)
            try {
                $segredo = Crypto::decrypt($admin['totp_segredo'] ?? '');
                if (!Totp::verify($segredo, $codigoTotp)) {
                    $erro = 'Código 2FA inválido. Informe o código atual do seu aplicativo autenticador.';
                    $this->render('2fa/desativar', compact('user', 'flash', 'erro'));
                    return;
                }
            } catch (\Throwable) {
                $erro = 'Erro ao verificar o código 2FA. Tente novamente.';
                $this->render('2fa/desativar', compact('user', 'flash', 'erro'));
                return;
            }

            $this->model->desativarTotp((int) $user['id']);

            // Atualizar sessão
            $sessionData                    = Session::get(ADMIN_SESSION, []);
            $sessionData['totp_verificado'] = false;
            Session::set(ADMIN_SESSION, $sessionData);

            $this->auditLog->registrar(
                AdminAuditLog::ACAO_TOTP_DESATIVADO,
                AdminAuditLog::getIp(),
                (int) $user['id'],
                $user['nome'],
                $user['perfil']
            );

            $this->flash('success', '2FA desativado. Sua conta agora utiliza apenas senha para autenticação.');
            $this->redirect('/admin/2fa/status');
        }

        $this->render('2fa/desativar', compact('user', 'flash', 'erro'));
    }

    // ── Status ────────────────────────────────────────────────────

    public function status(): void
    {
        $user  = $this->currentUser();
        $admin = $this->model->findById((int) $user['id']);
        $flash = $this->getFlash();

        $codigosRestantes = $admin && $admin['totp_ativado']
            ? $this->model->contarCodigosRestantes((int) $user['id'])
            : 0;

        $this->render('2fa/status', compact('user', 'admin', 'flash', 'codigosRestantes'));
    }
}
