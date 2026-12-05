-- =============================================================================
-- Iraná Natural — Migration v8.0: Sistema de Convites Seguros para Admins
-- Data: 2026-06-10
-- Autor: Refatoração de segurança — Sprint v8.0
--
-- Objetivo: Substituir criação de admin com senha definida pelo superior por
-- um fluxo de convite seguro onde o próprio usuário define senha + 2FA.
--
-- Mudanças:
--   1. ALTER administradores — senha nullable + campos conta_ativada/ativada_em
--   2. CREATE admin_invitations — tokens de convite (hash SHA-256)
--
-- Pré-requisitos:
--   - Migration v7.0 já aplicada
--   - TOTP_ENCRYPTION_KEY configurado no .env
--
-- Rollback:
--   Ver seção ROLLBACK ao final deste arquivo.
-- =============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- =============================================================================
-- BLOCO 1 — ALTER na tabela administradores
-- =============================================================================

-- Senha agora é nullable: NULL até o usuário ativar a conta via convite.
-- Contas migradas da v7.0 já têm senha definida — não serão afetadas.
ALTER TABLE `administradores`
    MODIFY COLUMN `senha` VARCHAR(255) NULL COMMENT 'Hash bcrypt — NULL até ativação via convite',
    ADD COLUMN `conta_ativada` TINYINT(1) NOT NULL DEFAULT 1
        COMMENT '0 = aguardando ativação via convite; 1 = ativa'
        AFTER `ativo`,
    ADD COLUMN `ativada_em` TIMESTAMP NULL DEFAULT NULL
        COMMENT 'Timestamp da conclusão do onboarding'
        AFTER `conta_ativada`;

-- Contas existentes (migradas da v7.0) já estão ativas — marcar como ativadas
UPDATE `administradores`
    SET `conta_ativada` = 1,
        `ativada_em`    = COALESCE(`senha_alterada_em`, `criado_em`, NOW())
    WHERE `senha` IS NOT NULL;

-- =============================================================================
-- BLOCO 2 — TABELA DE CONVITES
-- =============================================================================

CREATE TABLE IF NOT EXISTS `admin_invitations` (
    `id`                    INT UNSIGNED    NOT NULL AUTO_INCREMENT,

    -- Vínculo com o administrador convidado
    `admin_user_id`         INT UNSIGNED    NOT NULL
        COMMENT 'FK → administradores.id',

    -- Token armazenado apenas como SHA-256 (nunca em texto puro)
    `token_hash`            CHAR(64)        NOT NULL
        COMMENT 'SHA-256 hex do token raw de 32 bytes',

    -- Ciclo de vida
    `expires_at`            DATETIME        NOT NULL
        COMMENT 'Expiração do convite (padrão: +24h)',
    `used_at`               DATETIME        NULL DEFAULT NULL
        COMMENT 'Preenchido quando o onboarding é concluído',
    `revoked_at`            DATETIME        NULL DEFAULT NULL
        COMMENT 'Preenchido quando o convite é revogado pelo SUPER_ADMIN',

    -- Rastreabilidade da criação
    `created_by`            INT UNSIGNED    NOT NULL
        COMMENT 'FK → administradores.id (quem enviou)',
    `created_at`            DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,

    -- Rastreabilidade da utilização
    `ip_utilizacao`         VARCHAR(45)     NULL DEFAULT NULL
        COMMENT 'IP de quem concluiu o onboarding',
    `user_agent_utilizacao` VARCHAR(500)    NULL DEFAULT NULL
        COMMENT 'User-Agent de quem concluiu o onboarding',

    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_token_hash` (`token_hash`),

    -- FK: admins podem ser excluídos → cascade para invalidar convites pendentes
    CONSTRAINT `fk_inv_admin_user`
        FOREIGN KEY (`admin_user_id`)
        REFERENCES `administradores` (`id`)
        ON DELETE CASCADE,

    -- FK: criador pode não existir mais (admin excluído) → SET NULL não é possível
    -- pois created_by é NOT NULL. Usamos RESTRICT para manter integridade.
    CONSTRAINT `fk_inv_created_by`
        FOREIGN KEY (`created_by`)
        REFERENCES `administradores` (`id`)
        ON DELETE RESTRICT,

    INDEX `idx_inv_admin_user_id` (`admin_user_id`),
    INDEX `idx_inv_expires_at`    (`expires_at`),
    INDEX `idx_inv_used_at`       (`used_at`)

) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Convites de ativação de conta para novos administradores';

-- =============================================================================
-- BLOCO 3 — NOVAS CONSTANTES DE AUDITORIA (referência para código PHP)
--
-- Adicionar ao AdminAuditLog.php:
--   const ACAO_CONVITE_ENVIADO    = 'convite.enviado';
--   const ACAO_CONVITE_REENVIADO  = 'convite.reenviado';
--   const ACAO_CONVITE_REVOGADO   = 'convite.revogado';
--   const ACAO_CONVITE_EXPIRADO   = 'convite.expirado';
--   const ACAO_CONVITE_UTILIZADO  = 'convite.utilizado';
--   const ACAO_CONTA_SENHA_CRIADA = 'conta.senha.criada';
--   const ACAO_CONTA_2FA_SETUP    = 'conta.2fa.setup';
--   const ACAO_CONTA_ATIVADA_VIA_CONVITE = 'conta.ativada.convite';
-- =============================================================================

SET FOREIGN_KEY_CHECKS = 1;

-- =============================================================================
-- ROLLBACK (executar na ordem inversa em caso de falha)
-- =============================================================================
--
-- DROP TABLE IF EXISTS `admin_invitations`;
--
-- ALTER TABLE `administradores`
--     DROP COLUMN `ativada_em`,
--     DROP COLUMN `conta_ativada`,
--     MODIFY COLUMN `senha` VARCHAR(255) NOT NULL COMMENT 'Hash bcrypt';
--
-- =============================================================================
