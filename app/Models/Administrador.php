<?php
namespace App\Models;

use App\Core\Crypto;
use App\Core\Model;

/**
 * Model para gestão de administradores.
 *
 * Gerencia autenticação, TOTP, códigos de recuperação,
 * controle de bloqueio por brute-force e CRUD administrativo.
 */
class Administrador extends Model
{
    protected string $table = 'administradores';

    /** Máximo de tentativas antes de bloquear a conta */
    private const MAX_TENTATIVAS   = 5;
    /** Duração do bloqueio automático em segundos (15 min) */
    private const DURACAO_BLOQUEIO = 900;

    // ── Lookup ────────────────────────────────────────────────────

    public function findByEmail(string $email): ?array
    {
        return $this->queryOne(
            "SELECT * FROM administradores WHERE email = ? LIMIT 1",
            [strtolower($email)]
        );
    }

    public function listar(): array
    {
        return $this->query(
            "SELECT id, nome, email, perfil, ativo, conta_ativada, ativada_em,
                    totp_ativado, tentativas_falhas, bloqueado_ate,
                    ultimo_acesso_em, ultimo_ip, criado_em
             FROM administradores
             ORDER BY perfil ASC, nome ASC"
        );
    }

    // ── Autenticação ──────────────────────────────────────────────

    /**
     * Autentica administrador por e-mail + senha.
     *
     * Retorna o array do administrador em caso de sucesso.
     * Em caso de falha, retorna null e registra a tentativa.
     *
     * @return array{admin: array, erro: string}|null  null = credenciais inválidas
     *         Retorna array com 'admin' e 'erro' em caso de conta inativa/bloqueada.
     */
    public function autenticar(string $email, string $senha): ?array
    {
        $admin = $this->findByEmail($email);

        if (!$admin) {
            return null;
        }

        // Conta inativa
        if (!$admin['ativo']) {
            return ['admin' => $admin, 'erro' => 'inativo'];
        }

        // Conta aguardando ativação via convite
        if (!($admin['conta_ativada'] ?? true)) {
            return ['admin' => $admin, 'erro' => 'nao_ativada'];
        }

        // Conta bloqueada (brute-force)
        if ($this->estaBloqueado($admin)) {
            return ['admin' => $admin, 'erro' => 'bloqueado'];
        }

        // Senha não definida (conta criada via convite ainda não ativada)
        if (empty($admin['senha'])) {
            return ['admin' => $admin, 'erro' => 'nao_ativada'];
        }

        // Senha incorreta
        if (!password_verify($senha, $admin['senha'])) {
            $this->registrarTentativaFalha((int) $admin['id']);
            return null;
        }

        // Login bem-sucedido — zerar contador de falhas
        $this->zerarTentativas((int) $admin['id']);
        return ['admin' => $admin, 'erro' => null];
    }

    // ── Controle de bloqueio ──────────────────────────────────────

    public function estaBloqueado(array $admin): bool
    {
        if (!$admin['bloqueado_ate']) {
            return false;
        }
        return strtotime($admin['bloqueado_ate']) > time();
    }

    public function registrarTentativaFalha(int $id): void
    {
        // Busca estado atual
        $admin = $this->findById($id);
        if (!$admin) return;

        $novasTentativas = ((int) $admin['tentativas_falhas']) + 1;
        $bloqueadoAte    = null;

        if ($novasTentativas >= self::MAX_TENTATIVAS) {
            $bloqueadoAte    = date('Y-m-d H:i:s', time() + self::DURACAO_BLOQUEIO);
            $novasTentativas = 0; // Zera para próximo ciclo após desbloqueio
        }

        $this->exec(
            "UPDATE administradores
             SET tentativas_falhas = ?, bloqueado_ate = ?
             WHERE id = ?",
            [$novasTentativas, $bloqueadoAte, $id]
        );
    }

    private function zerarTentativas(int $id): void
    {
        $this->exec(
            "UPDATE administradores
             SET tentativas_falhas = 0, bloqueado_ate = NULL
             WHERE id = ?",
            [$id]
        );
    }

    public function desbloquear(int $id): void
    {
        $this->exec(
            "UPDATE administradores
             SET tentativas_falhas = 0, bloqueado_ate = NULL
             WHERE id = ?",
            [$id]
        );
    }

    public function bloquear(int $id): void
    {
        // Bloqueio manual por admin superior — sem expiração (NULL bloqueado_ate seria desbloqueado)
        // Usamos uma data muito futura para indicar bloqueio permanente
        $this->exec(
            "UPDATE administradores
             SET ativo = 0, tentativas_falhas = 0, bloqueado_ate = NULL
             WHERE id = ?",
            [$id]
        );
    }

    // ── Ativar / Desativar ────────────────────────────────────────

    public function ativar(int $id): void
    {
        $this->exec(
            "UPDATE administradores SET ativo = 1, tentativas_falhas = 0, bloqueado_ate = NULL WHERE id = ?",
            [$id]
        );
    }

    public function desativar(int $id): void
    {
        $this->exec(
            "UPDATE administradores SET ativo = 0 WHERE id = ?",
            [$id]
        );
    }

    // ── Rastreabilidade ───────────────────────────────────────────

    public function registrarAcesso(int $id, string $ip): void
    {
        $this->exec(
            "UPDATE administradores SET ultimo_acesso_em = NOW(), ultimo_ip = ? WHERE id = ?",
            [$ip, $id]
        );
    }

    // ── Senha ─────────────────────────────────────────────────────

    public function alterarSenha(int $id, string $novaSenha): bool
    {
        return $this->exec(
            "UPDATE administradores SET senha = ?, senha_alterada_em = NOW() WHERE id = ?",
            [password_hash($novaSenha, PASSWORD_BCRYPT, ['cost' => 12]), $id]
        );
    }

    // ── Tokens de recuperação de senha ───────────────────────────

    public function criarTokenRecuperacao(int $adminId): string
    {
        // Invalidar tokens anteriores não utilizados
        $this->exec(
            "UPDATE admin_tokens_recuperacao SET usado = 1 WHERE admin_id = ? AND usado = 0",
            [$adminId]
        );

        $token    = bin2hex(random_bytes(32)); // 256 bits
        $expiraEm = date('Y-m-d H:i:s', time() + 3600);

        $this->exec(
            "INSERT INTO admin_tokens_recuperacao (admin_id, token, expira_em) VALUES (?, ?, ?)",
            [$adminId, $token, $expiraEm]
        );

        return $token;
    }

    public function findTokenValido(string $token): ?array
    {
        return $this->queryOne(
            "SELECT t.id AS token_id, t.admin_id, t.expira_em,
                    a.nome, a.email
             FROM admin_tokens_recuperacao t
             INNER JOIN administradores a ON a.id = t.admin_id
             WHERE t.token = ?
               AND t.usado = 0
               AND t.expira_em > NOW()
               AND a.ativo = 1",
            [$token]
        );
    }

    public function consumirToken(string $token): void
    {
        $this->exec(
            "UPDATE admin_tokens_recuperacao SET usado = 1 WHERE token = ?",
            [$token]
        );
    }

    // ── TOTP — Ativação / Desativação ─────────────────────────────

    /**
     * Ativa o 2FA para o administrador.
     * O segredo DEVE ser criptografado com Crypto::encrypt() antes de chamar.
     */
    public function ativarTotp(int $id, string $segredoCriptografado): void
    {
        $this->exec(
            "UPDATE administradores SET totp_ativado = 1, totp_segredo = ? WHERE id = ?",
            [$segredoCriptografado, $id]
        );
    }

    /**
     * Desativa o 2FA e remove o segredo e todos os códigos de recuperação.
     */
    public function desativarTotp(int $id): void
    {
        $this->db->beginTransaction();
        try {
            $this->exec(
                "UPDATE administradores SET totp_ativado = 0, totp_segredo = NULL WHERE id = ?",
                [$id]
            );
            $this->exec(
                "DELETE FROM admin_codigos_recuperacao WHERE admin_id = ?",
                [$id]
            );
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    /**
     * Retorna o segredo TOTP descriptografado para verificação.
     *
     * @throws \RuntimeException Se o segredo não puder ser descriptografado
     */
    public function getSegredoTotp(int $id): ?string
    {
        $admin = $this->findById($id);
        if (!$admin || !$admin['totp_segredo']) {
            return null;
        }
        return Crypto::decrypt($admin['totp_segredo']);
    }

    // ── Códigos de recuperação 2FA ────────────────────────────────

    /**
     * Gera 8 códigos de recuperação únicos e armazena seus hashes.
     * Revoga todos os códigos anteriores do administrador.
     *
     * @return string[] Array dos 8 códigos em texto claro (exibir UMA vez ao usuário)
     */
    public function gerarCodigosRecuperacao(int $id): array
    {
        $codigos = [];
        $hashes  = [];

        for ($i = 0; $i < 8; $i++) {
            $codigo    = self::gerarCodigoRecuperacao();
            $codigos[] = $codigo;
            $hashes[]  = password_hash($codigo, PASSWORD_BCRYPT, ['cost' => 10]);
        }

        $this->db->beginTransaction();
        try {
            // Revogar códigos antigos
            $this->exec(
                "DELETE FROM admin_codigos_recuperacao WHERE admin_id = ?",
                [$id]
            );

            // Inserir novos hashes
            $placeholders = implode(', ', array_fill(0, count($hashes), '(?, ?)'));
            $params       = [];
            foreach ($hashes as $hash) {
                $params[] = $id;
                $params[] = $hash;
            }
            $this->exec(
                "INSERT INTO admin_codigos_recuperacao (admin_id, codigo_hash) VALUES {$placeholders}",
                $params
            );

            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }

        return $codigos;
    }

    /**
     * Valida e consome um código de recuperação.
     * Retorna true se o código é válido (e o marca como usado).
     */
    public function validarCodigoRecuperacao(int $id, string $codigo): bool
    {
        $registros = $this->query(
            "SELECT id, codigo_hash FROM admin_codigos_recuperacao
             WHERE admin_id = ? AND usado = 0
             ORDER BY id ASC",
            [$id]
        );

        foreach ($registros as $registro) {
            if (password_verify($codigo, $registro['codigo_hash'])) {
                $this->exec(
                    "UPDATE admin_codigos_recuperacao SET usado = 1, usado_em = NOW() WHERE id = ?",
                    [$registro['id']]
                );
                return true;
            }
        }

        return false;
    }

    public function contarCodigosRestantes(int $id): int
    {
        $result = $this->queryOne(
            "SELECT COUNT(*) AS total FROM admin_codigos_recuperacao WHERE admin_id = ? AND usado = 0",
            [$id]
        );
        return (int) ($result['total'] ?? 0);
    }

    // ── CRUD de administradores ───────────────────────────────────

    /**
     * Cria um novo administrador via fluxo de convite (sem senha).
     *
     * A conta fica com conta_ativada=0 até o usuário concluir o onboarding.
     *
     * @param  array $dados { nome, email, perfil }
     * @param  int   $criadoPor ID do administrador que está criando
     * @return int   ID do novo administrador
     */
    public function criarViaConvite(array $dados, int $criadoPor): int
    {
        return $this->insert([
            'nome'          => $dados['nome'],
            'email'         => strtolower(trim($dados['email'])),
            'senha'         => null,
            'perfil'        => $dados['perfil'] ?? 'ADMIN',
            'ativo'         => 1,
            'conta_ativada' => 0,
            'criado_por'    => $criadoPor,
        ]);
    }

    /**
     * Ativa a conta do administrador ao concluir o onboarding.
     *
     * Operação atômica: define senha, segredo 2FA, codes de recuperação
     * e marca a conta como ativada em uma única transação.
     *
     * @param int    $id               ID do administrador
     * @param string $senhaHash        Hash bcrypt da senha escolhida pelo usuário
     * @param string $totpSegredoCript Segredo TOTP cifrado com Crypto::encrypt()
     * @param array  $codigosHashes    Array de hashes bcrypt dos códigos de recuperação
     */
    public function ativarConta(
        int    $id,
        string $senhaHash,
        string $totpSegredoCript,
        array  $codigosHashes
    ): void {
        $this->db->beginTransaction();
        try {
            // Atualizar dados principais
            $this->exec(
                "UPDATE administradores
                 SET senha            = ?,
                     totp_ativado     = 1,
                     totp_segredo     = ?,
                     conta_ativada    = 1,
                     ativada_em       = NOW(),
                     senha_alterada_em = NOW()
                 WHERE id = ? AND conta_ativada = 0",
                [$senhaHash, $totpSegredoCript, $id]
            );

            // Limpar eventuais códigos antigos e inserir os novos
            $this->exec(
                "DELETE FROM admin_codigos_recuperacao WHERE admin_id = ?",
                [$id]
            );

            if (!empty($codigosHashes)) {
                $placeholders = implode(', ', array_fill(0, count($codigosHashes), '(?, ?)'));
                $params = [];
                foreach ($codigosHashes as $hash) {
                    $params[] = $id;
                    $params[] = $hash;
                }
                $this->exec(
                    "INSERT INTO admin_codigos_recuperacao (admin_id, codigo_hash) VALUES {$placeholders}",
                    $params
                );
            }

            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    /**
     * Cria um novo administrador (método legado — mantido para compatibilidade).
     *
     * @deprecated Usar criarViaConvite() para novos administradores.
     * @param  array $dados { nome, email, senha, perfil }
     * @param  int   $criadoPor ID do administrador que está criando
     * @return int   ID do novo administrador
     */
    public function criar(array $dados, int $criadoPor): int
    {
        return $this->insert([
            'nome'             => $dados['nome'],
            'email'            => strtolower(trim($dados['email'])),
            'senha'            => password_hash($dados['senha'], PASSWORD_BCRYPT, ['cost' => 12]),
            'perfil'           => $dados['perfil'] ?? 'ADMIN',
            'ativo'            => 1,
            'conta_ativada'    => 1,
            'ativada_em'       => date('Y-m-d H:i:s'),
            'criado_por'       => $criadoPor,
            'senha_alterada_em' => date('Y-m-d H:i:s'),
        ]);
    }

    /**
     * Atualiza dados do administrador (sem alterar senha ou totp).
     */
    public function atualizar(int $id, array $dados): bool
    {
        $permitidos = ['nome', 'email', 'perfil', 'ativo'];
        $update     = array_intersect_key($dados, array_flip($permitidos));

        if (isset($update['email'])) {
            $update['email'] = strtolower(trim($update['email']));
        }

        if (empty($update)) {
            return false;
        }

        return $this->update($id, $update);
    }

    // ── Helpers ───────────────────────────────────────────────────

    /**
     * Gera um código de recuperação no formato XXXX-XXXX (alfanumérico maiúsculo).
     */
    private static function gerarCodigoRecuperacao(): string
    {
        $chars  = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'; // Remove caracteres ambíguos (0,O,1,I)
        $codigo = '';
        for ($i = 0; $i < 8; $i++) {
            $codigo .= $chars[random_int(0, strlen($chars) - 1)];
        }
        return substr($codigo, 0, 4) . '-' . substr($codigo, 4);
    }
}
