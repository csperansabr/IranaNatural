-- =============================================================================
-- Iraná Natural — Migration v8.9: imagens otimizadas dos produtos
-- Data: 2026-12-16
--
-- Mudanças em imagens_produtos:
--   1. caminho_original — arquivo enviado antes da otimização (rastreio e rollback
--      da conversão em lote; NULL nas imagens enviadas já pelo pipeline novo)
--   2. largura / altura — dimensões do JPEG mestre (diagnóstico do mínimo 500x500
--      exigido pelo Google Merchant a partir de 31/01/2027)
--
-- Rodar ANTES do código da v8.9 (o código também funciona sem ela: só não grava
-- as dimensões). Idempotente. Rollback: bloco ao final.
-- =============================================================================

SET NAMES utf8mb4;

-- 1. imagens_produtos.caminho_original
SET @existe = (SELECT COUNT(*) FROM information_schema.COLUMNS
               WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'imagens_produtos' AND COLUMN_NAME = 'caminho_original');
SET @sql = IF(@existe = 0,
    'ALTER TABLE imagens_produtos ADD COLUMN caminho_original VARCHAR(255) NULL DEFAULT NULL COMMENT ''Arquivo anterior à otimização v8.9'' AFTER caminho',
    'SELECT ''imagens_produtos.caminho_original ja existe'' AS info');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 2. imagens_produtos.largura
SET @existe = (SELECT COUNT(*) FROM information_schema.COLUMNS
               WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'imagens_produtos' AND COLUMN_NAME = 'largura');
SET @sql = IF(@existe = 0,
    'ALTER TABLE imagens_produtos ADD COLUMN largura SMALLINT UNSIGNED NULL DEFAULT NULL COMMENT ''Largura do JPEG mestre (px)'' AFTER caminho_original',
    'SELECT ''imagens_produtos.largura ja existe'' AS info');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 3. imagens_produtos.altura
SET @existe = (SELECT COUNT(*) FROM information_schema.COLUMNS
               WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'imagens_produtos' AND COLUMN_NAME = 'altura');
SET @sql = IF(@existe = 0,
    'ALTER TABLE imagens_produtos ADD COLUMN altura SMALLINT UNSIGNED NULL DEFAULT NULL COMMENT ''Altura do JPEG mestre (px)'' AFTER largura',
    'SELECT ''imagens_produtos.altura ja existe'' AS info');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SELECT COLUMN_NAME, COLUMN_TYPE FROM information_schema.COLUMNS
 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'imagens_produtos' ORDER BY ORDINAL_POSITION;

-- =============================================================================
-- ROLLBACK (executar manualmente se necessário)
-- Antes, desfaça a conversão em lote com o arquivo rollback-imagens.sql gerado
-- pelo script scripts/dev/otimizar-imagens-existentes.php.
-- =============================================================================
-- ALTER TABLE imagens_produtos DROP COLUMN altura, DROP COLUMN largura, DROP COLUMN caminho_original;
