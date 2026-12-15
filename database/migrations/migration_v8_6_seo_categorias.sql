-- =============================================================================
-- Iraná Natural — Migration v8.6: campos de SEO nas categorias
-- Data: 2026-12-14
--
-- Mudanças:
--   1. categorias.seo_titulo    — <title> da página da categoria (até 70 caracteres)
--   2. categorias.seo_descricao — meta description da categoria (até 160 caracteres)
--   3. Preenche banhos, incensos e chás com os textos do consolidado de SEO de
--      14/12/2026, só onde o campo ainda está vazio (não sobrescreve o painel).
--
-- Campo vazio: o site usa o texto padrão do código (App\Services\SeoConteudo) e,
-- sem ele, o nome/descrição da categoria. Título sem a marca recebe " — Iraná Natural".
-- Idempotente (colunas criadas só se não existirem). Rollback: bloco ao final.
-- =============================================================================

SET NAMES utf8mb4;

-- 1. categorias.seo_titulo
SET @existe = (SELECT COUNT(*) FROM information_schema.COLUMNS
               WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'categorias' AND COLUMN_NAME = 'seo_titulo');
SET @sql = IF(@existe = 0,
    'ALTER TABLE categorias ADD COLUMN seo_titulo VARCHAR(70) NULL DEFAULT NULL COMMENT ''Título SEO da página da categoria'' AFTER descricao',
    'SELECT ''categorias.seo_titulo ja existe'' AS info');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 2. categorias.seo_descricao
SET @existe = (SELECT COUNT(*) FROM information_schema.COLUMNS
               WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'categorias' AND COLUMN_NAME = 'seo_descricao');
SET @sql = IF(@existe = 0,
    'ALTER TABLE categorias ADD COLUMN seo_descricao VARCHAR(160) NULL DEFAULT NULL COMMENT ''Meta description da categoria'' AFTER seo_titulo',
    'SELECT ''categorias.seo_descricao ja existe'' AS info');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 3. Textos iniciais (consolidado de SEO, 14/12/2026, seção 5.1)
UPDATE categorias SET seo_titulo = 'Banhos de Ervas Artesanais | Iraná Natural'
 WHERE slug = 'banhos' AND (seo_titulo IS NULL OR seo_titulo = '');
UPDATE categorias SET seo_descricao = 'Banhos de ervas para rituais de limpeza, proteção e harmonização. Sete composições, com envio para todo o Brasil.'
 WHERE slug = 'banhos' AND (seo_descricao IS NULL OR seo_descricao = '');

UPDATE categorias SET seo_titulo = 'Incensos Naturais Artesanais | Iraná Natural'
 WHERE slug = 'incensos' AND (seo_titulo IS NULL OR seo_titulo = '');
UPDATE categorias SET seo_descricao = 'Incensos artesanais com ervas e resinas para defumação, oração e meditação. Envio para todo o Brasil.'
 WHERE slug = 'incensos' AND (seo_descricao IS NULL OR seo_descricao = '');

UPDATE categorias SET seo_titulo = 'Chás Artesanais de Ervas | Iraná Natural'
 WHERE slug = 'chas' AND (seo_titulo IS NULL OR seo_titulo = '');
UPDATE categorias SET seo_descricao = 'Blends artesanais de ervas, flores e frutas para o seu ritual diário. Envio para todo o Brasil.'
 WHERE slug = 'chas' AND (seo_descricao IS NULL OR seo_descricao = '');

SELECT id, nome, slug, seo_titulo, seo_descricao FROM categorias ORDER BY ordem, nome;

-- =============================================================================
-- ROLLBACK (executar manualmente se necessário)
-- =============================================================================
-- ALTER TABLE categorias DROP COLUMN seo_titulo, DROP COLUMN seo_descricao;
