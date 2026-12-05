<?php
namespace App\Models;

use App\Core\Model;

/**
 * Model para registro de auditoria e histórico de autenticações.
 *
 * Registra eventos de segurança relevantes:
 * - Tentativas de login (sucesso e falha)
 * - Operações TOTP
 * - Ações administrativas (criar/editar/excluir admins)
 * - Redefinições de senha
 * - Bloqueios e desbloqueios
 */
class AdminAuditLog extends Model
{
    protected string $table = 'admin_audit_logs';

    // ── Ações de auditoria disponíveis ───────────────────────────

    // Autenticação
    const ACAO_LOGIN_OK             = 'login.ok';
    const ACAO_LOGIN_FAIL_SENHA     = 'login.fail.senha';
    const ACAO_LOGIN_FAIL_INATIVO   = 'login.fail.inativo';
    const ACAO_LOGIN_FAIL_BLOQUEADO = 'login.fail.bloqueado';
    const ACAO_LOGOUT               = 'login.logout';
    const ACAO_SESSAO_EXPIRADA      = 'sessao.expirada';

    // 2FA
    const ACAO_TOTP_OK              = 'totp.ok';
    const ACAO_TOTP_FAIL            = 'totp.fail';
    const ACAO_TOTP_ATIVADO         = 'totp.ativado';
    const ACAO_TOTP_DESATIVADO      = 'totp.desativado';
    const ACAO_RECUPERACAO_OK       = 'totp.recuperacao.ok';
    const ACAO_RECUPERACAO_FAIL     = 'totp.recuperacao.fail';
    const ACAO_CODIGOS_GERADOS      = 'totp.codigos.gerados';

    // Conta
    const ACAO_SENHA_REDEFINIDA     = 'conta.senha.redefinida';
    const ACAO_SENHA_TOKEN_SOLICIT  = 'conta.senha.token_solicitado';
    const ACAO_CONTA_BLOQUEADA      = 'conta.bloqueada';
    const ACAO_CONTA_DESBLOQUEADA   = 'conta.desbloqueada';
    const ACAO_CONTA_ATIVADA        = 'conta.ativada';
    const ACAO_CONTA_DESATIVADA     = 'conta.desativada';

    // Gestão de administradores (SUPER_ADMIN)
    const ACAO_ADMIN_CRIADO         = 'admin.criado';
    const ACAO_ADMIN_EDITADO        = 'admin.editado';
    const ACAO_ADMIN_EXCLUIDO       = 'admin.excluido';
    const ACAO_ADMIN_PERFIL_ALTERADO = 'admin.perfil.alterado';

    // Convites de ativação de conta
    const ACAO_CONVITE_ENVIADO      = 'convite.enviado';
    const ACAO_CONVITE_REENVIADO    = 'convite.reenviado';
    const ACAO_CONVITE_REVOGADO     = 'convite.revogado';
    const ACAO_CONVITE_UTILIZADO    = 'convite.utilizado';
    const ACAO_CONTA_SENHA_CRIADA   = 'conta.senha.criada';
    const ACAO_CONTA_2FA_SETUP      = 'conta.2fa.setup';
    const ACAO_CONTA_ATIVADA_CONVITE = 'conta.ativada.convite';

    // ── Registro de eventos ───────────────────────────────────────

    /**
     * Registra um evento de auditoria.
     *
     * @param  string     $acao      Constante ACAO_*
     * @param  string     $ip        IP do cliente
     * @param  int|null   $adminId   ID do administrador (null se não autenticado)
     * @param  string|null $adminNome Nome snapshot
     * @param  string|null $adminPerfil Perfil snapshot
     * @param  string|null $recurso  Recurso afetado (ex: "administradores:3")
     * @param  array      $detalhes  Informações extras (serializadas como JSON)
     */
    public function registrar(
        string  $acao,
        string  $ip,
        ?int    $adminId    = null,
        ?string $adminNome  = null,
        ?string $adminPerfil = null,
        ?string $recurso    = null,
        array   $detalhes   = []
    ): void {
        try {
            $this->exec(
                "INSERT INTO admin_audit_logs
                    (admin_id, admin_nome, admin_perfil, ip, acao, recurso, detalhes)
                 VALUES (?, ?, ?, ?, ?, ?, ?)",
                [
                    $adminId,
                    $adminNome,
                    $adminPerfil,
                    $ip,
                    $acao,
                    $recurso,
                    empty($detalhes) ? null : json_encode($detalhes, JSON_UNESCAPED_UNICODE),
                ]
            );
        } catch (\Throwable $e) {
            // Auditoria nunca deve derrubar o fluxo principal
            error_log("[AuditLog] Erro ao registrar ação '{$acao}': " . $e->getMessage());
        }
    }

    // ── Registro de histórico de autenticação ─────────────────────

    /**
     * Registra uma tentativa de autenticação no histórico.
     */
    public function registrarHistoricoAuth(
        string  $tipo,
        string  $ip,
        ?int    $adminId      = null,
        ?string $emailTentado = null,
        ?string $userAgent    = null
    ): void {
        try {
            $this->exec(
                "INSERT INTO admin_historico_autenticacoes
                    (admin_id, email_tentado, ip, user_agent, tipo)
                 VALUES (?, ?, ?, ?, ?)",
                [
                    $adminId,
                    $emailTentado ? substr($emailTentado, 0, 150) : null,
                    $ip,
                    $userAgent ? substr($userAgent, 0, 500) : null,
                    $tipo,
                ]
            );
        } catch (\Throwable $e) {
            error_log("[AuditLog] Erro ao registrar histórico auth '{$tipo}': " . $e->getMessage());
        }
    }

    // ── Consultas ─────────────────────────────────────────────────

    /**
     * Retorna os últimos N eventos de auditoria para um administrador.
     */
    public function ultimosEventos(int $adminId, int $limit = 20): array
    {
        return $this->query(
            "SELECT * FROM admin_audit_logs
             WHERE admin_id = ?
             ORDER BY criado_em DESC
             LIMIT ?",
            [$adminId, $limit]
        );
    }

    /**
     * Retorna todos os eventos de auditoria com filtro opcional por ação.
     */
    public function listar(int $limit = 100, ?string $acao = null): array
    {
        if ($acao !== null) {
            return $this->query(
                "SELECT a.*, adm.email AS admin_email
                 FROM admin_audit_logs a
                 LEFT JOIN administradores adm ON adm.id = a.admin_id
                 WHERE a.acao = ?
                 ORDER BY a.criado_em DESC
                 LIMIT ?",
                [$acao, $limit]
            );
        }

        return $this->query(
            "SELECT a.*, adm.email AS admin_email
             FROM admin_audit_logs a
             LEFT JOIN administradores adm ON adm.id = a.admin_id
             ORDER BY a.criado_em DESC
             LIMIT ?",
            [$limit]
        );
    }

    /**
     * Retorna o histórico de autenticações para um administrador.
     */
    public function historicoAuth(int $adminId, int $limit = 30): array
    {
        return $this->query(
            "SELECT * FROM admin_historico_autenticacoes
             WHERE admin_id = ?
             ORDER BY criado_em DESC
             LIMIT ?",
            [$adminId, $limit]
        );
    }

    // ── Helper estático ───────────────────────────────────────────

    /**
     * Retorna o IP real do cliente, considerando proxies reversos confiáveis.
     */
    public static function getIp(): string
    {
        // Aceitar X-Forwarded-For apenas em produção com proxy reverso
        $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';

        // Sanitizar IPv4/IPv6
        if (filter_var($ip, FILTER_VALIDATE_IP)) {
            return $ip;
        }

        return '0.0.0.0';
    }
}
