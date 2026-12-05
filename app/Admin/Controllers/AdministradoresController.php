<?php
namespace Admin\Controllers;

use App\Core\Mailer;
use App\Core\Session;
use App\Models\Administrador;
use App\Models\AdminAuditLog;
use App\Models\AdminInvitation;

/**
 * Gestão de administradores (exclusivo para SUPER_ADMIN).
 *
 * Ações disponíveis:
 * - Listar administradores com status e último acesso
 * - Cadastrar novo administrador
 * - Editar dados e perfil
 * - Ativar / Desativar conta
 * - Bloquear / Desbloquear conta
 * - Redefinir senha
 * - Visualizar histórico de autenticações
 * - Visualizar log de auditoria
 */
class AdministradoresController extends AdminController
{
    private Administrador   $model;
    private AdminAuditLog   $auditLog;
    private AdminInvitation $invitationModel;

    public function __construct()
    {
        $this->model           = new Administrador();
        $this->auditLog        = new AdminAuditLog();
        $this->invitationModel = new AdminInvitation();
    }

    // ── Listagem ──────────────────────────────────────────────────

    public function index(): void
    {
        $this->requireSuperAdmin();

        $administradores = $this->model->listar();
        $user            = $this->currentUser();
        $flash           = $this->getFlash();

        $this->render('administradores/lista', compact('administradores', 'user', 'flash'));
    }

    // ── Criar administrador via convite ───────────────────────────

    public function novo(): void
    {
        $this->requireSuperAdmin();

        $user  = $this->currentUser();
        $flash = $this->getFlash();
        $erros = [];
        $dados = [];

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!Session::verifyCsrf($_POST['_csrf'] ?? '')) {
                $this->flash('error', 'Requisição inválida. Tente novamente.');
                $this->redirect('/admin/administradores/novo');
                return;
            }

            $dados = $this->filtrarDados($_POST);
            $erros = $this->validarDados($dados, null);

            if (empty($erros)) {
                $novoId = $this->model->criarViaConvite($dados, $this->currentUserId());

                // Gerar convite seguro (token raw retornado; hash armazenado no DB)
                $token  = $this->invitationModel->gerar($novoId, $this->currentUserId());
                $link   = APP_URL . '/admin/ativar-conta?token=' . $token;
                $inv    = $this->invitationModel->pendentePorAdmin($novoId);
                $expira = $inv['expires_at'] ?? date('Y-m-d H:i:s', time() + AdminInvitation::TTL_PADRAO);

                // Enviar e-mail de convite
                Mailer::conviteAdmin(
                    $dados['email'],
                    $dados['nome'],
                    $dados['perfil'],
                    $link,
                    $expira,
                    $user['nome']
                );

                $this->auditLog->registrar(
                    AdminAuditLog::ACAO_ADMIN_CRIADO,
                    AdminAuditLog::getIp(),
                    $this->currentUserId(),
                    $user['nome'],
                    $user['perfil'],
                    "administradores:{$novoId}",
                    ['email' => $dados['email'], 'perfil' => $dados['perfil'], 'via' => 'convite']
                );
                $this->auditLog->registrar(
                    AdminAuditLog::ACAO_CONVITE_ENVIADO,
                    AdminAuditLog::getIp(),
                    $this->currentUserId(),
                    $user['nome'],
                    $user['perfil'],
                    "administradores:{$novoId}",
                    ['email' => $dados['email'], 'expira_em' => $expira]
                );

                $this->flash(
                    'success',
                    "Administrador criado. Convite de ativação enviado para {$dados['email']}. " .
                    "O link expira em 24 horas."
                );
                $this->redirect('/admin/administradores');
                return;
            }
        }

        $this->render('administradores/form', compact('user', 'flash', 'erros', 'dados'));
    }

    // ── Editar administrador ──────────────────────────────────────

    public function editar(int $id): void
    {
        $this->requireSuperAdmin();

        $admin = $this->model->findById($id);
        if (!$admin) {
            $this->flash('error', 'Administrador não encontrado.');
            $this->redirect('/admin/administradores');
            return;
        }

        // Impede que qualquer admin edite um SUPER_ADMIN que não seja ele mesmo
        if ($admin['perfil'] === 'SUPER_ADMIN' && $id !== $this->currentUserId()) {
            $this->flash('error', 'Você não pode editar outro Super Administrador.');
            $this->redirect('/admin/administradores');
            return;
        }

        $user  = $this->currentUser();
        $flash = $this->getFlash();
        $erros = [];
        $dados = $admin;

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!Session::verifyCsrf($_POST['_csrf'] ?? '')) {
                $this->flash('error', 'Requisição inválida. Tente novamente.');
                $this->redirect("/admin/administradores/{$id}/editar");
                return;
            }

            $dados = $this->filtrarDados($_POST);
            $erros = $this->validarDados($dados, $id);

            if (empty($erros)) {
                $this->model->atualizar($id, $dados);

                // Registrar alteração de perfil separadamente
                if ($dados['perfil'] !== $admin['perfil']) {
                    $this->auditLog->registrar(
                        AdminAuditLog::ACAO_ADMIN_PERFIL_ALTERADO,
                        AdminAuditLog::getIp(),
                        $this->currentUserId(),
                        $user['nome'],
                        $user['perfil'],
                        "administradores:{$id}",
                        ['perfil_anterior' => $admin['perfil'], 'perfil_novo' => $dados['perfil']]
                    );
                }

                $this->auditLog->registrar(
                    AdminAuditLog::ACAO_ADMIN_EDITADO,
                    AdminAuditLog::getIp(),
                    $this->currentUserId(),
                    $user['nome'],
                    $user['perfil'],
                    "administradores:{$id}",
                    ['email' => $dados['email'] ?? $admin['email']]
                );

                $this->flash('success', 'Administrador atualizado com sucesso.');
                $this->redirect('/admin/administradores');
                return;
            }
        }

        $this->render('administradores/form', compact('admin', 'user', 'flash', 'erros', 'dados'));
    }

    // ── Ativar / Desativar ────────────────────────────────────────

    public function ativar(int $id): void
    {
        $this->requireSuperAdmin();
        $this->processarAcao($id, 'ativar');
    }

    public function desativar(int $id): void
    {
        $this->requireSuperAdmin();
        $this->processarAcao($id, 'desativar');
    }

    public function desbloquear(int $id): void
    {
        $this->requireSuperAdmin();
        $this->processarAcao($id, 'desbloquear');
    }

    // ── Redefinir senha ───────────────────────────────────────────

    public function redefinirSenha(int $id): void
    {
        $this->requireSuperAdmin();

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect('/admin/administradores');
            return;
        }

        if (!Session::verifyCsrf($_POST['_csrf'] ?? '')) {
            $this->flash('error', 'Requisição inválida.');
            $this->redirect('/admin/administradores');
            return;
        }

        $admin = $this->model->findById($id);
        if (!$admin) {
            $this->flash('error', 'Administrador não encontrado.');
            $this->redirect('/admin/administradores');
            return;
        }

        // Impede redefinição de senha de outro SUPER_ADMIN
        if ($admin['perfil'] === 'SUPER_ADMIN' && $id !== $this->currentUserId()) {
            $this->flash('error', 'Não é possível redefinir a senha de outro Super Administrador.');
            $this->redirect('/admin/administradores');
            return;
        }

        $nova = $_POST['senha_nova']        ?? '';
        $conf = $_POST['senha_confirmacao'] ?? '';

        if (strlen($nova) < 8 || $nova !== $conf) {
            $this->flash('error', 'Senha inválida. Mínimo 8 caracteres e as senhas devem coincidir.');
            $this->redirect("/admin/administradores/{$id}/editar");
            return;
        }

        $this->model->alterarSenha($id, $nova);

        $user = $this->currentUser();
        $this->auditLog->registrar(
            AdminAuditLog::ACAO_SENHA_REDEFINIDA,
            AdminAuditLog::getIp(),
            $this->currentUserId(),
            $user['nome'],
            $user['perfil'],
            "administradores:{$id}",
            ['via' => 'super_admin', 'target_email' => $admin['email']]
        );

        $this->flash('success', 'Senha redefinida com sucesso. O administrador deverá fazer login novamente.');
        $this->redirect('/admin/administradores');
    }

    // ── Histórico de autenticação ─────────────────────────────────

    public function historico(int $id = 0): void
    {
        $this->requireSuperAdmin();

        $admin    = $this->model->findById($id);
        if (!$admin) {
            $this->flash('error', 'Administrador não encontrado.');
            $this->redirect('/admin/administradores');
            return;
        }

        $auditLog = new AdminAuditLog();
        $historico = $auditLog->historicoAuth($id, 50);
        $eventos   = $auditLog->ultimosEventos($id, 30);
        $user      = $this->currentUser();

        $this->render('administradores/auditoria', compact('admin', 'historico', 'eventos', 'user'));
    }

    // ── Log de auditoria geral ────────────────────────────────────

    public function auditoria(): void
    {
        $this->requireSuperAdmin();

        $auditLog = new AdminAuditLog();
        $eventos  = $auditLog->listar(200);
        $user     = $this->currentUser();
        $flash    = $this->getFlash();

        $this->render('administradores/log-auditoria', compact('eventos', 'user', 'flash'));
    }

    // ── Helpers privados ──────────────────────────────────────────

    private function processarAcao(int $id, string $acao): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect('/admin/administradores');
            return;
        }

        if (!Session::verifyCsrf($_POST['_csrf'] ?? '')) {
            $this->flash('error', 'Requisição inválida.');
            $this->redirect('/admin/administradores');
            return;
        }

        $admin = $this->model->findById($id);
        if (!$admin) {
            $this->flash('error', 'Administrador não encontrado.');
            $this->redirect('/admin/administradores');
            return;
        }

        // Proteção: não pode desativar/bloquear a si mesmo
        if ($id === $this->currentUserId() && in_array($acao, ['desativar'], true)) {
            $this->flash('error', 'Você não pode desativar sua própria conta.');
            $this->redirect('/admin/administradores');
            return;
        }

        // Proteção: ADMIN não pode afetar SUPER_ADMIN
        if ($admin['perfil'] === 'SUPER_ADMIN' && $id !== $this->currentUserId()) {
            $this->flash('error', 'Não é possível realizar esta ação em um Super Administrador.');
            $this->redirect('/admin/administradores');
            return;
        }

        $user = $this->currentUser();

        switch ($acao) {
            case 'ativar':
                $this->model->ativar($id);
                $auditAcao = AdminAuditLog::ACAO_CONTA_ATIVADA;
                $msg = 'Conta ativada com sucesso.';
                break;
            case 'desativar':
                $this->model->desativar($id);
                $auditAcao = AdminAuditLog::ACAO_CONTA_DESATIVADA;
                $msg = 'Conta desativada com sucesso.';
                break;
            case 'desbloquear':
                $this->model->desbloquear($id);
                $auditAcao = AdminAuditLog::ACAO_CONTA_DESBLOQUEADA;
                $msg = 'Conta desbloqueada com sucesso.';
                break;
            default:
                $this->redirect('/admin/administradores');
                return;
        }

        $this->auditLog->registrar(
            $auditAcao,
            AdminAuditLog::getIp(),
            $this->currentUserId(),
            $user['nome'],
            $user['perfil'],
            "administradores:{$id}",
            ['target_email' => $admin['email']]
        );

        $this->flash('success', $msg);
        $this->redirect('/admin/administradores');
    }

    private function filtrarDados(array $post): array
    {
        return [
            'nome'   => trim($post['nome']  ?? ''),
            'email'  => strtolower(trim($post['email'] ?? '')),
            'perfil' => in_array($post['perfil'] ?? '', ['SUPER_ADMIN', 'ADMIN'], true)
                        ? $post['perfil'] : 'ADMIN',
        ];
    }

    private function validarDados(array $dados, ?int $idAtual): array
    {
        $erros = [];

        if (empty($dados['nome'])) {
            $erros[] = 'Nome é obrigatório.';
        } elseif (strlen($dados['nome']) < 3) {
            $erros[] = 'Nome deve ter ao menos 3 caracteres.';
        }

        if (empty($dados['email']) || !filter_var($dados['email'], FILTER_VALIDATE_EMAIL)) {
            $erros[] = 'E-mail inválido.';
        } else {
            $existente = $this->model->findByEmail($dados['email']);
            if ($existente && (int) $existente['id'] !== $idAtual) {
                $erros[] = 'Este e-mail já está em uso.';
            }
        }

        return $erros;
    }
}
