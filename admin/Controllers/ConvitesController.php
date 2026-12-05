<?php
namespace Admin\Controllers;

use App\Core\Mailer;
use App\Core\Session;
use App\Models\Administrador;
use App\Models\AdminAuditLog;
use App\Models\AdminInvitation;

/**
 * Gerenciamento de convites de ativação de conta (exclusivo SUPER_ADMIN).
 *
 * Ações:
 *  - Listar todos os convites com status
 *  - Revogar convite pendente
 *  - Reenviar convite (gera novo token, revoga anterior)
 */
class ConvitesController extends AdminController
{
    private AdminInvitation $invitationModel;
    private Administrador   $adminModel;
    private AdminAuditLog   $auditLog;

    public function __construct()
    {
        $this->invitationModel = new AdminInvitation();
        $this->adminModel      = new Administrador();
        $this->auditLog        = new AdminAuditLog();
    }

    // ── Listagem ──────────────────────────────────────────────────

    public function index(): void
    {
        $this->requireSuperAdmin();

        $convites  = $this->invitationModel->listar();
        $user      = $this->currentUser();
        $flash     = $this->getFlash();
        $pageTitle = 'Convites de Ativação';

        $this->render('convites/index', compact('convites', 'user', 'flash'));
    }

    // ── Revogar convite ───────────────────────────────────────────

    public function revogar(int $id): void
    {
        $this->requireSuperAdmin();

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect('/admin/convites');
            return;
        }

        if (!Session::verifyCsrf($_POST['_csrf'] ?? '')) {
            $this->flash('error', 'Requisição inválida.');
            $this->redirect('/admin/convites');
            return;
        }

        $convite = $this->queryConvite($id);
        if (!$convite) {
            $this->flash('error', 'Convite não encontrado.');
            $this->redirect('/admin/convites');
            return;
        }

        if ($convite['used_at'] || $convite['revoked_at']) {
            $this->flash('error', 'Este convite não pode ser revogado (já utilizado ou revogado).');
            $this->redirect('/admin/convites');
            return;
        }

        $this->invitationModel->revogar($id);

        $user = $this->currentUser();
        $this->auditLog->registrar(
            AdminAuditLog::ACAO_CONVITE_REVOGADO,
            AdminAuditLog::getIp(),
            $this->currentUserId(),
            $user['nome'],
            $user['perfil'],
            "administradores:{$convite['admin_user_id']}",
            ['invitation_id' => $id, 'target_email' => $convite['admin_email']]
        );

        $this->flash('success', 'Convite revogado com sucesso.');
        $this->redirect('/admin/convites');
    }

    // ── Reenviar convite ──────────────────────────────────────────

    public function reenviar(int $adminUserId): void
    {
        $this->requireSuperAdmin();

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect('/admin/convites');
            return;
        }

        if (!Session::verifyCsrf($_POST['_csrf'] ?? '')) {
            $this->flash('error', 'Requisição inválida.');
            $this->redirect('/admin/convites');
            return;
        }

        $admin = $this->adminModel->findById($adminUserId);
        if (!$admin) {
            $this->flash('error', 'Administrador não encontrado.');
            $this->redirect('/admin/convites');
            return;
        }

        if ($admin['conta_ativada']) {
            $this->flash('error', 'Esta conta já está ativada e não pode receber novo convite.');
            $this->redirect('/admin/convites');
            return;
        }

        $user = $this->currentUser();

        // Gerar novo token (revoga automaticamente o anterior)
        $token  = $this->invitationModel->gerar($adminUserId, $this->currentUserId());
        $link   = APP_URL . '/admin/ativar-conta?token=' . $token;
        $inv    = $this->invitationModel->pendentePorAdmin($adminUserId);
        $expira = $inv['expires_at'] ?? date('Y-m-d H:i:s', time() + AdminInvitation::TTL_PADRAO);

        Mailer::conviteAdmin(
            $admin['email'],
            $admin['nome'],
            $admin['perfil'],
            $link,
            $expira,
            $user['nome']
        );

        $this->auditLog->registrar(
            AdminAuditLog::ACAO_CONVITE_REENVIADO,
            AdminAuditLog::getIp(),
            $this->currentUserId(),
            $user['nome'],
            $user['perfil'],
            "administradores:{$adminUserId}",
            ['email' => $admin['email'], 'expira_em' => $expira]
        );

        $this->flash('success', "Novo convite enviado para {$admin['email']}. Válido por 24 horas.");
        $this->redirect('/admin/convites');
    }

    // ── Helper ────────────────────────────────────────────────────

    private function queryConvite(int $id): ?array
    {
        $lista = $this->invitationModel->listar(1000);
        foreach ($lista as $c) {
            if ((int) $c['id'] === $id) return $c;
        }
        return null;
    }
}
