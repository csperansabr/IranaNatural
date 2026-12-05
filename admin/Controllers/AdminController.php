<?php
namespace Admin\Controllers;

use App\Core\Session;
use App\Models\AdminAuditLog;

/**
 * Classe base para todos os controllers do painel administrativo.
 *
 * Fornece:
 * - Renderização de views com layout
 * - Redirecionamento e JSON
 * - Flash messages
 * - Verificação de RBAC (Role-Based Access Control)
 * - Acesso ao usuário atual
 */
abstract class AdminController
{
    // ── Rendering ─────────────────────────────────────────────────

    protected function render(string $view, array $data = []): void
    {
        // Injetar usuário atual em todas as views
        if (!isset($data['user'])) {
            $data['user'] = $this->currentUser();
        }

        extract($data);
        $viewFile   = ROOT . "/admin/Views/{$view}.php";
        $layoutFile = ROOT . "/admin/Views/layouts/default.php";

        if (!file_exists($viewFile)) {
            die("Admin view não encontrada: {$view}");
        }

        ob_start();
        require $viewFile;
        $content = ob_get_clean();

        require $layoutFile;
    }

    protected function redirect(string $url): void
    {
        header("Location: {$url}");
        exit;
    }

    protected function json(mixed $data, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data, JSON_UNESCAPED_UNICODE);
        exit;
    }

    // ── Flash messages ────────────────────────────────────────────

    protected function flash(string $type, string $message): void
    {
        Session::flash('flash_type', $type);
        Session::flash('flash_msg', $message);
    }

    protected function getFlash(): array
    {
        return [
            'type' => Session::flash('flash_type'),
            'msg'  => Session::flash('flash_msg'),
        ];
    }

    // ── Usuário atual ─────────────────────────────────────────────

    protected function currentUser(): array
    {
        return Session::get(ADMIN_SESSION, []);
    }

    protected function currentUserId(): int
    {
        return (int) ($this->currentUser()['id'] ?? 0);
    }

    // ── RBAC ──────────────────────────────────────────────────────

    /**
     * Verifica se o usuário atual é SUPER_ADMIN.
     */
    protected function isSuperAdmin(): bool
    {
        return ($this->currentUser()['perfil'] ?? '') === 'SUPER_ADMIN';
    }

    /**
     * Requer que o usuário seja SUPER_ADMIN.
     * Encerra a execução com 403 se não for.
     */
    protected function requireSuperAdmin(): void
    {
        if (!$this->isSuperAdmin()) {
            $this->forbidden('Esta ação requer permissão de Super Administrador.');
        }
    }

    /**
     * Requer que o usuário tenha pelo menos o perfil ADMIN.
     * Encerra a execução com 403 se não for.
     */
    protected function requireAdmin(): void
    {
        $perfil = $this->currentUser()['perfil'] ?? '';
        if (!in_array($perfil, ['SUPER_ADMIN', 'ADMIN'], true)) {
            $this->forbidden('Acesso não autorizado.');
        }
    }

    /**
     * Emite uma resposta 403 e encerra a execução.
     */
    protected function forbidden(string $mensagem = 'Acesso negado.'): never
    {
        http_response_code(403);

        // Log da tentativa de acesso não autorizado
        $user = $this->currentUser();
        if (!empty($user['id'])) {
            $auditLog = new AdminAuditLog();
            $auditLog->registrar(
                'acesso.negado',
                AdminAuditLog::getIp(),
                (int) $user['id'],
                $user['nome'] ?? null,
                $user['perfil'] ?? null,
                null,
                ['url' => $_SERVER['REQUEST_URI'] ?? '']
            );
        }

        $user    = $this->currentUser();
        $content = '<div class="adm-container"><div class="adm-alert adm-alert-error">'
                 . '<strong>Acesso negado.</strong> ' . htmlspecialchars($mensagem, ENT_QUOTES, 'UTF-8')
                 . '</div></div>';

        $layoutFile = ROOT . '/admin/Views/layouts/default.php';
        require $layoutFile;
        exit;
    }

    // ── Default stubs (controllers sobrescrevem os que precisam) ──

    public function index(): void  { $this->render('dashboard/index'); }
    public function novo(): void   { $this->render('dashboard/index'); }
    public function ver(int $id): void    { $this->redirect('/admin/dashboard'); }
    public function editar(int $id): void { $this->redirect('/admin/dashboard'); }
    public function excluir(int $id): void { $this->redirect('/admin/dashboard'); }
    public function ajuste(?string $tipo): void { $this->redirect('/admin/estoque'); }
    public function salvarAjuste(): void   { $this->redirect('/admin/estoque'); }
    public function verificarInsumos(int $produtoId, int $qtd): void { $this->json([]); }
    public function ficha(int $id): void   { $this->redirect('/admin/dashboard'); }
    public function salvarFicha(int $id): void   { $this->redirect('/admin/dashboard'); }
    public function excluirFichaItem(int $prodId, int $itemId): void { $this->redirect('/admin/produtos'); }
    public function setPrincipalImagem(int $prodId, int $imgId): void { $this->redirect('/admin/produtos/' . $prodId . '/editar'); }
    public function excluirImagemProduto(int $prodId, int $imgId): void { $this->redirect('/admin/produtos/' . $prodId . '/editar'); }
    public function moverImagem(int $prodId, int $imgId): void { $this->redirect('/admin/produtos/' . $prodId . '/editar'); }

    // Import stubs
    public function form(string $entidade): void       { $this->redirect('/admin/importacao'); }
    public function preview(string $entidade): void    { $this->json(['error' => 'Não implementado'], 501); }
    public function processar(string $entidade): void  { $this->json(['error' => 'Não implementado'], 501); }
    public function modelo(string $entidade): void     { $this->redirect('/admin/importacao'); }
    public function historico(): void                  { $this->redirect('/admin/importacao'); }
}
