-- =============================================================================
-- Iraná Natural — Migration v7.0: Multi-Admin + 2FA + RBAC + Audit Logs
-- Data: 2026-06-09
-- Autor: Refatoração de segurança — Sprint v7.0
--
-- Objetivo: Substituir tabela monolítica `usuarios` por `administradores`
-- com suporte a múltiplos perfis (RBAC), 2FA (TOTP), códigos de recuperação,
-- histórico de autenticações e auditoria completa.
--
-- Ordem de execução:
--   1. Criar novas tabelas (sem DROP das tabelas legadas)
--   2. Migrar dados de `usuarios` → `administradores`
--   3. Migrar tokens de recuperação de senha
--   4. Dados legados mantidos em `usuarios` para rollback
--
-- Pré-requisito: Configurar TOTP_ENCRYPTION_KEY no .env (64 hex chars)
--   php -r "echo bin2hex(random_bytes(32));"
-- =============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- =============================================================================
-- BLOCO 1 — TABELA PRINCIPAL DE ADMINISTRADORES
-- =============================================================================

CREATE TABLE IF NOT EXISTS `administradores` (
    `id`                    INT UNSIGNED    NOT NULL AUTO_INCREMENT,
    `nome`                  VARCHAR(150)    NOT NULL,
    `email`                 VARCHAR(150)    NOT NULL,
    `senha`                 VARCHAR(255)    NOT NULL                 COMMENT 'Hash bcrypt',
    `perfil`                ENUM('SUPER_ADMIN','ADMIN') NOT NULL DEFAULT 'ADMIN',
    `ativo`                 TINYINT(1)      NOT NULL DEFAULT 1,

    -- Controle de 2FA (TOTP)
    `totp_ativado`          TINYINT(1)      NOT NULL DEFAULT 0,
    `totp_segredo`          TEXT            NULL                     COMMENT 'Segredo TOTP cifrado com AES-256-GCM',

    -- Controle de senha
    `senha_alterada_em`     TIMESTAMP       NULL,

    -- Controle de bloqueio por brute-force
    `tentativas_falhas`     SMALLINT        NOT NULL DEFAULT 0,
    `bloqueado_ate`         TIMESTAMP       NULL                     COMMENT 'NULL = não bloqueado',

    -- Rastreabilidade
    `ultimo_acesso_em`      TIMESTAMP       NULL,
    `ultimo_ip`             VARCHAR(45)     NULL                     COMMENT 'IPv4 ou IPv6',

    -- Auditoria de criação
    `criado_por`            INT UNSIGNED    NULL                     COMMENT 'ID do administrador que criou este registro',
    `criado_em`             TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `atualizado_em`         TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_administradores_email` (`email`),
    KEY `idx_administradores_perfil` (`perfil`),
    KEY `idx_administradores_ativo` (`ativo`),
    CONSTRAINT `fk_admin_criado_por`
        FOREIGN KEY (`criado_por`) REFERENCES `administradores` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Usuários com acesso ao painel administrativo — multi-perfil com 2FA';

-- =============================================================================
-- BLOCO 2 — TOKENS DE RECUPERAÇÃO DE SENHA (para administradores)
-- =============================================================================

CREATE TABLE IF NOT EXISTS `admin_tokens_recuperacao` (
    `id`            INT UNSIGNED    NOT NULL AUTO_INCREMENT,
    `admin_id`      INT UNSIGNED    NOT NULL,
    `token`         VARCHAR(64)     NOT NULL                         COMMENT '256 bits, hex',
    `expira_em`     TIMESTAMP       NOT NULL                         COMMENT 'Válido por 1 hora',
    `usado`         TINYINT(1)      NOT NULL DEFAULT 0,
    `criado_em`     TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_admin_tokens_token` (`token`),
    KEY `idx_admin_tokens_admin` (`admin_id`),
    CONSTRAINT `fk_admin_tokens_admin`
        FOREIGN KEY (`admin_id`) REFERENCES `administradores` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Tokens de recuperação de senha para administradores';

-- =============================================================================
-- BLOCO 3 — CÓDIGOS DE RECUPERAÇÃO 2FA
-- =============================================================================

CREATE TABLE IF NOT EXISTS `admin_codigos_recuperacao` (
    `id`            INT UNSIGNED    NOT NULL AUTO_INCREMENT,
    `admin_id`      INT UNSIGNED    NOT NULL,
    `codigo_hash`   VARCHAR(255)    NOT NULL                         COMMENT 'Hash bcrypt do código',
    `usado`         TINYINT(1)      NOT NULL DEFAULT 0,
    `usado_em`      TIMESTAMP       NULL,
    `criado_em`     TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (`id`),
    KEY `idx_codigos_admin` (`admin_id`),
    KEY `idx_codigos_usado` (`usado`),
    CONSTRAINT `fk_codigos_admin`
        FOREIGN KEY (`admin_id`) REFERENCES `administradores` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Códigos de recuperação de acesso (substitutos do TOTP em emergências)';

-- =============================================================================
-- BLOCO 4 — HISTÓRICO DE AUTENTICAÇÕES
-- =============================================================================

CREATE TABLE IF NOT EXISTS `admin_historico_autenticacoes` (
    `id`            INT UNSIGNED    NOT NULL AUTO_INCREMENT,
    `admin_id`      INT UNSIGNED    NULL                             COMMENT 'NULL para tentativas com e-mail inválido',
    `email_tentado` VARCHAR(150)    NULL                             COMMENT 'E-mail informado na tentativa',
    `ip`            VARCHAR(45)     NOT NULL,
    `user_agent`    VARCHAR(500)    NULL,
    `tipo`          ENUM(
                        'login_ok',
                        'login_fail_senha',
                        'login_fail_inativo',
                        'login_fail_bloqueado',
                        'totp_ok',
                        'totp_fail',
                        'recuperacao_ok',
                        'recuperacao_fail',
                        'logout',
                        'bloqueio_automatico',
                        'sessao_expirada'
                    ) NOT NULL,
    `criado_em`     TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (`id`),
    KEY `idx_historico_admin` (`admin_id`),
    KEY `idx_historico_tipo` (`tipo`),
    KEY `idx_historico_criado` (`criado_em`),
    CONSTRAINT `fk_historico_admin`
        FOREIGN KEY (`admin_id`) REFERENCES `administradores` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Histórico completo de tentativas de autenticação no painel admin';

-- =============================================================================
-- BLOCO 5 — AUDITORIA DE AÇÕES ADMINISTRATIVAS
-- =============================================================================

CREATE TABLE IF NOT EXISTS `admin_audit_logs` (
    `id`            INT UNSIGNED    NOT NULL AUTO_INCREMENT,
    `admin_id`      INT UNSIGNED    NULL                             COMMENT 'NULL se não autenticado',
    `admin_nome`    VARCHAR(150)    NULL                             COMMENT 'Snapshot do nome no momento da ação',
    `admin_perfil`  ENUM('SUPER_ADMIN','ADMIN') NULL,
    `ip`            VARCHAR(45)     NOT NULL,
    `acao`          VARCHAR(100)    NOT NULL                         COMMENT 'Ex: admin.criar, totp.ativar, senha.redefinir',
    `recurso`       VARCHAR(255)    NULL                             COMMENT 'Recurso afetado (ex: administradores:3)',
    `detalhes`      JSON            NULL                             COMMENT 'Contexto adicional da ação',
    `criado_em`     TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (`id`),
    KEY `idx_audit_admin` (`admin_id`),
    KEY `idx_audit_acao` (`acao`),
    KEY `idx_audit_criado` (`criado_em`),
    CONSTRAINT `fk_audit_admin`
        FOREIGN KEY (`admin_id`) REFERENCES `administradores` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Auditoria de todas as ações administrativas relevantes para segurança';

-- =============================================================================
-- BLOCO 6 — MIGRAÇÃO DE DADOS (usuarios → administradores)
-- =============================================================================

-- Migrar usuários existentes como SUPER_ADMIN
INSERT IGNORE INTO `administradores`
    (`id`, `nome`, `email`, `senha`, `perfil`, `ativo`, `criado_em`)
SELECT
    `id`,
    `nome`,
    `email`,
    `senha`,
    'SUPER_ADMIN',
    `ativo`,
    `criado_em`
FROM `usuarios`;

-- Migrar tokens de recuperação de senha existentes
INSERT IGNORE INTO `admin_tokens_recuperacao`
    (`admin_id`, `token`, `expira_em`, `usado`, `criado_em`)
SELECT
    t.`usuario_id`,
    t.`token`,
    t.`expira_em`,
    t.`usado`,
    t.`criado_em`
FROM `tokens_senha_admin` t
INNER JOIN `administradores` a ON a.`id` = t.`usuario_id`;

-- =============================================================================
-- BLOCO 7 — ÍNDICES ADICIONAIS PARA PERFORMANCE
-- =============================================================================

-- Índice para lookup de bloqueio (verificado em todo login)
ALTER TABLE `administradores`
    ADD INDEX IF NOT EXISTS `idx_admin_email_ativo` (`email`, `ativo`);

-- =============================================================================
-- ROLLBACK (manter para emergências)
-- =============================================================================
-- Para reverter: apenas pare de usar a tabela `administradores` e volte a
-- usar `usuarios`. Os dados originais permanecem intactos.
-- DROP TABLE IF EXISTS `admin_audit_logs`;
-- DROP TABLE IF EXISTS `admin_historico_autenticacoes`;
-- DROP TABLE IF EXISTS `admin_codigos_recuperacao`;
-- DROP TABLE IF EXISTS `admin_tokens_recuperacao`;
-- DROP TABLE IF EXISTS `administradores`;

SET FOREIGN_KEY_CHECKS = 1;
