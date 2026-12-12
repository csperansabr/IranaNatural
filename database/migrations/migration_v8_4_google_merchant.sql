-- =============================================================================
-- Iraná Natural — Migration v8.4: Feed de produtos para o Google Merchant Center
-- Data: 2026-12-12
--
-- Mudanças:
--   1. produtos.gtin        — código de barras GTIN/EAN (opcional; vazio = identifier_exists "no")
--   2. produtos.marca       — marca do produto (vazio = marca padrão da loja)
--   3. produtos.google_feed — 1 = publicar no feed do Google, 0 = fora do feed
--   4. categorias.google_categoria_id — ID da taxonomia de produtos do Google
--   5. configuracoes: google_feed_ativo, google_feed_marca
--
-- Idempotente: MySQL 8 não tem "ADD COLUMN IF NOT EXISTS", então cada coluna
-- é criada só se ainda não existir (consulta ao information_schema).
-- Rollback: ver bloco ao final.
-- =============================================================================

SET NAMES utf8mb4;

-- 1. produtos.gtin
SET @existe = (SELECT COUNT(*) FROM information_schema.COLUMNS
               WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'produtos' AND COLUMN_NAME = 'gtin');
SET @sql = IF(@existe = 0,
    'ALTER TABLE produtos ADD COLUMN gtin VARCHAR(14) NULL DEFAULT NULL COMMENT ''GTIN/EAN (8, 12, 13 ou 14 dígitos)'' AFTER sku',
    'SELECT ''produtos.gtin ja existe'' AS info');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 2. produtos.marca
SET @existe = (SELECT COUNT(*) FROM information_schema.COLUMNS
               WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'produtos' AND COLUMN_NAME = 'marca');
SET @sql = IF(@existe = 0,
    'ALTER TABLE produtos ADD COLUMN marca VARCHAR(70) NULL DEFAULT NULL COMMENT ''Marca; vazio = configuracoes.google_feed_marca'' AFTER gtin',
    'SELECT ''produtos.marca ja existe'' AS info');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 3. produtos.google_feed
SET @existe = (SELECT COUNT(*) FROM information_schema.COLUMNS
               WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'produtos' AND COLUMN_NAME = 'google_feed');
SET @sql = IF(@existe = 0,
    'ALTER TABLE produtos ADD COLUMN google_feed TINYINT(1) NOT NULL DEFAULT 1 COMMENT ''1 = publicar no feed do Google Merchant Center'' AFTER ativo',
    'SELECT ''produtos.google_feed ja existe'' AS info');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 4. categorias.google_categoria_id
SET @existe = (SELECT COUNT(*) FROM information_schema.COLUMNS
               WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'categorias' AND COLUMN_NAME = 'google_categoria_id');
SET @sql = IF(@existe = 0,
    'ALTER TABLE categorias ADD COLUMN google_categoria_id INT UNSIGNED NULL DEFAULT NULL COMMENT ''ID da taxonomia de produtos do Google'' AFTER descricao',
    'SELECT ''categorias.google_categoria_id ja existe'' AS info');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 5. Configurações (INSERT IGNORE: não sobrescreve valores já definidos no admin)
INSERT IGNORE INTO configuracoes (chave, valor, descricao) VALUES
    ('google_feed_ativo', '1',             'Feed do Google Merchant Center (/feed/google.xml) ativo (1=sim, 0=não)'),
    ('google_feed_marca', 'Iraná Natural', 'Marca padrão enviada ao Google quando o produto não tem marca própria');

-- =============================================================================
-- ROLLBACK (executar manualmente se necessário)
-- =============================================================================
-- ALTER TABLE produtos DROP COLUMN gtin, DROP COLUMN marca, DROP COLUMN google_feed;
-- ALTER TABLE categorias DROP COLUMN google_categoria_id;
-- DELETE FROM configuracoes WHERE chave IN ('google_feed_ativo', 'google_feed_marca');
