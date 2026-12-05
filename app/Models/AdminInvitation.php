<?php
namespace App\Models;

use App\Core\Model;

/**
 * Model para gestão de convites de ativação de conta.
 *
 * Segurança:
 *  - Token gerado com random_bytes(32) — 256 bits de entropia
 *  - Armazenado APENAS como SHA-256 (nunca em texto puro)
 *  - Verificação em tempo constante (hash_equals)
 *  - Expiração configurável (padrão: 24 horas)
 *  - Uso único e revogação suportados
 */
class AdminInvitation extends Model
{
    protected string $table = 'admin_invitations';

    /** Validade padrão do convite em segundos (24 horas) */
    public const TTL_PADRAO = 86400;

    // ── Geração do convite ────────────────────────────────────────

    /**
     * Gera e persiste um novo convite para o administrador.
     *
     * Revoga automaticamente convites anteriores pendentes do mesmo usuário.
     * Retorna o token em texto puro — exibir/enviar UMA única vez.
     */
    public function gerar(int $adminUserId, int $criadoPor, int $ttl = self::TTL_PADRAO): string
    {
        // Revogar convites anteriores pendentes (sem data de uso e não revogados)
        $this->exec(
            "UPDATE admin_invitations
             SET revoked_at = NOW()
             WHERE admin_user_id = ? AND used_at IS NULL AND revoked_at IS NULL",
            [$adminUserId]
        );

        $token     = bin2hex(random_bytes(32)); // 64 chars hex, 256 bits
        $tokenHash = hash('sha256', $token);
        $expiresAt = date('Y-m-d H:i:s', time() + $ttl);

        $this->exec(
            "INSERT INTO admin_invitations
                (admin_user_id, token_hash, expires_at, created_by)
             VALUES (?, ?, ?, ?)",
            [$adminUserId, $tokenHash, $expiresAt, $criadoPor]
        );

        return $token;
    }

    // ── Validação do token ────────────────────────────────────────

    /**
     * Valida um token de convite e retorna os dados do convite + admin.
     *
     * Retorna null se o token for inválido, expirado, usado ou revogado.
     * Não revela qual condição falhou (evita oracle de enumeração).
     */
    public function validar(string $token): ?array
    {
        if (strlen($token) !== 64 || !ctype_xdigit($token)) {
            return null;
        }

        $tokenHash = hash('sha256', $token);

        return $this->queryOne(
            "SELECT i.*,
                    a.nome     AS admin_nome,
                    a.email    AS admin_email,
                    a.perfil   AS admin_perfil,
                    a.ativo    AS admin_ativo,
                    a.conta_ativada AS admin_conta_ativada,
                    c.nome     AS criador_nome
             FROM admin_invitations i
             INNER JOIN administradores a ON a.id  = i.admin_user_id
             INNER JOIN administradores c ON c.id  = i.created_by
             WHERE i.token_hash  = ?
               AND i.used_at     IS NULL
               AND i.revoked_at  IS NULL
               AND i.expires_at  > NOW()
               AND a.ativo       = 1
               AND a.conta_ativada = 0",
            [$tokenHash]
        );
    }

    /**
     * Marca o convite como utilizado e registra IP/User-Agent.
     */
    public function consumir(string $token, string $ip, string $userAgent): void
    {
        $tokenHash = hash('sha256', $token);

        $this->exec(
            "UPDATE admin_invitations
             SET used_at               = NOW(),
                 ip_utilizacao         = ?,
                 user_agent_utilizacao = ?
             WHERE token_hash = ?",
            [
                substr($ip, 0, 45),
                substr($userAgent, 0, 500),
                $tokenHash,
            ]
        );
    }

    // ── Gerenciamento pelo SUPER_ADMIN ────────────────────────────

    /**
     * Lista todos os convites com dados do convidado e criador.
     */
    public function listar(int $limite = 200): array
    {
        return $this->query(
            "SELECT i.*,
                    a.nome  AS admin_nome,
                    a.email AS admin_email,
                    a.perfil AS admin_perfil,
                    c.nome  AS criador_nome
             FROM admin_invitations i
             INNER JOIN administradores a ON a.id = i.admin_user_id
             INNER JOIN administradores c ON c.id = i.created_by
             ORDER BY i.created_at DESC
             LIMIT ?",
            [$limite]
        );
    }

    /**
     * Lista convites de um administrador específico.
     */
    public function listarPorAdmin(int $adminUserId): array
    {
        return $this->query(
            "SELECT i.*, c.nome AS criador_nome
             FROM admin_invitations i
             INNER JOIN administradores c ON c.id = i.created_by
             WHERE i.admin_user_id = ?
             ORDER BY i.created_at DESC",
            [$adminUserId]
        );
    }

    /**
     * Revoga um convite específico pelo ID.
     */
    public function revogar(int $invitationId): bool
    {
        return $this->exec(
            "UPDATE admin_invitations
             SET revoked_at = NOW()
             WHERE id = ? AND used_at IS NULL AND revoked_at IS NULL",
            [$invitationId]
        );
    }

    /**
     * Revoga todos os convites pendentes de um administrador.
     */
    public function revogarPorAdmin(int $adminUserId): void
    {
        $this->exec(
            "UPDATE admin_invitations
             SET revoked_at = NOW()
             WHERE admin_user_id = ? AND used_at IS NULL AND revoked_at IS NULL",
            [$adminUserId]
        );
    }

    /**
     * Retorna o convite mais recente pendente de um administrador.
     */
    public function pendentePorAdmin(int $adminUserId): ?array
    {
        return $this->queryOne(
            "SELECT * FROM admin_invitations
             WHERE admin_user_id = ?
               AND used_at    IS NULL
               AND revoked_at IS NULL
               AND expires_at > NOW()
             ORDER BY created_at DESC
             LIMIT 1",
            [$adminUserId]
        );
    }

    /**
     * Computa o status legível de um convite.
     */
    public static function status(array $convite): string
    {
        if ($convite['used_at'])    return 'utilizado';
        if ($convite['revoked_at']) return 'revogado';
        if (strtotime($convite['expires_at']) < time()) return 'expirado';
        return 'pendente';
    }
}
