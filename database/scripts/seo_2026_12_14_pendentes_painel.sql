-- =============================================================================
-- SEO 14/12/2026 — edições de PRODUTO ainda NÃO aprovadas (seções 4 e 6 do consolidado)
-- =============================================================================
-- NÃO EXECUTAR sem a aprovação do Cleiton. Cada bloco é independente: rode só o
-- que for aprovado. É alternativa ao painel (/admin/produtos); o resultado é o mesmo.
--
-- Antes de rodar:
--   1. Faça backup da tabela: CREATE TABLE produtos_bkp_20261214 AS SELECT * FROM produtos;
--   2. Rode o bloco 0 (conferência) e confira ids e nomes.
--   3. Conexão em utf8mb4 (SET NAMES utf8mb4) para não corromper acentos.
--
-- Nenhum bloco altera `slug` (URLs preservadas). Todos os WHERE conferem id E nome,
-- então um id errado não altera nada (0 linhas afetadas).
-- Os títulos vão sem " | Iraná Natural": o site acrescenta " — Iraná Natural".
-- =============================================================================

SET NAMES utf8mb4;

-- -----------------------------------------------------------------------------
-- 0. Conferência (somente leitura)
-- -----------------------------------------------------------------------------
SELECT id, nome, slug, ativo, seo_titulo, tags
  FROM produtos
 WHERE id IN (2, 3, 6, 7, 11, 15, 21)
 ORDER BY id;

-- -----------------------------------------------------------------------------
-- 1. Chá Mateando (id 11) — seção 4.1. Não contém erva-mate.
-- -----------------------------------------------------------------------------
UPDATE produtos SET
    seo_titulo         = 'Chá Mateando: Blend de Ervas para o Chimarrão',
    seo_descricao      = 'Blend de anis, camomila, canela, maçã e laranja para acrescentar ao chimarrão. Não contém erva-mate.',
    descricao_curta    = 'Blend de ervas e frutas para acrescentar ao chimarrão, pra roda e pra prosa. Não contém erva-mate.',
    descricao_completa = 'Mate cheiroso, ajeitado e de primeira: o Mateando é o blend para acrescentar ao chimarrão, pra roda e pra prosa. Leva anis, camomila, canela, maçã, laranja e essência de abacaxi. Não contém erva-mate.'
WHERE id = 11 AND nome LIKE '%Mateando%';
-- Modo de uso: confirmar o texto antes de descomentar.
-- UPDATE produtos SET modo_uso = 'Acrescente o blend à erva-mate no preparo do chimarrão, a gosto.'
--  WHERE id = 11 AND nome LIKE '%Mateando%';

-- -----------------------------------------------------------------------------
-- 2. Incensos — seção 4.2 (títulos de Candeia, Púrpura e Rubro ficam como estão)
-- -----------------------------------------------------------------------------
-- 2.1 Descrição SEO e curta
UPDATE produtos SET
    seo_descricao   = 'Incenso artesanal de aroma floral suave e levemente adocicado, para momentos de renovação e leveza no ambiente.',
    descricao_curta = 'Incenso artesanal de aroma floral suave, para acender a luz interior e perfumar o ambiente.'
WHERE id = 6 AND nome = 'Candeia';

UPDATE produtos SET
    seo_descricao   = 'Incenso artesanal de aroma floral profundo e levemente terroso, para meditação, introspecção e autoconhecimento.',
    descricao_curta = 'Incenso para introspecção, meditação e momentos de reconexão.'
WHERE id = 7 AND nome = 'Púrpura';

UPDATE produtos SET
    seo_descricao   = 'Incenso artesanal de aroma floral intenso, quente e adocicado, para rituais de presença, autoestima e força pessoal.',
    descricao_curta = 'Aroma floral intenso para despertar presença, confiança e força interior.'
WHERE id = 3 AND nome = 'Rubro';

UPDATE produtos SET
    seo_titulo      = 'Incenso Sereno para Momentos de Pausa e Tranquilidade',
    seo_descricao   = 'Incenso artesanal de lavanda, camomila, olíbano e rosa vermelha, para desacelerar e criar um ambiente acolhedor.',
    descricao_curta = 'Aroma floral suave para desacelerar e criar um ambiente acolhedor.'
WHERE id = 2 AND nome = 'Sereno';

-- 2.2 Descrição completa: frase trocada (REPLACE não faz nada se a frase não existir)
UPDATE produtos SET descricao_completa = REPLACE(descricao_completa,
       'promove bem-estar, clareza e leveza', 'acompanha momentos de renovação e leveza')
WHERE id = 6 AND nome = 'Candeia';

UPDATE produtos SET descricao_completa = REPLACE(descricao_completa,
       'ativa confiança e autoestima', 'acompanha intenções de confiança e autoestima')
WHERE id = 3 AND nome = 'Rubro';

UPDATE produtos SET descricao_completa = REPLACE(descricao_completa,
       'promove calma e acolhimento', 'acompanha momentos de pausa e acolhimento')
WHERE id = 2 AND nome = 'Sereno';

-- 2.3 "Benefícios:" + lista  →  "Intenções:" + lista nova
--     Troca o cabeçalho e todas as linhas "• ..." logo abaixo dele (MySQL 8, REGEXP_REPLACE).
UPDATE produtos SET descricao_completa = REGEXP_REPLACE(descricao_completa,
       'Benefícios:(\\r?\\n• [^\\r\\n]*)+',
       'Intenções:\r\n• Luz interior\r\n• Renovação\r\n• Alegria e leveza\r\n• Harmonia do ambiente')
WHERE id = 6 AND nome = 'Candeia';

UPDATE produtos SET descricao_completa = REGEXP_REPLACE(descricao_completa,
       'Benefícios:(\\r?\\n• [^\\r\\n]*)+',
       'Intenções:\r\n• Introspecção\r\n• Reflexão\r\n• Reconexão\r\n• Autoconhecimento')
WHERE id = 7 AND nome = 'Púrpura';

UPDATE produtos SET descricao_completa = REGEXP_REPLACE(descricao_completa,
       'Benefícios:(\\r?\\n• [^\\r\\n]*)+',
       'Intenções:\r\n• Autoestima e autoconfiança\r\n• Presença pessoal\r\n• Força interior\r\n• Vitalidade')
WHERE id = 3 AND nome = 'Rubro';

UPDATE produtos SET descricao_completa = REGEXP_REPLACE(descricao_completa,
       'Benefícios:(\\r?\\n• [^\\r\\n]*)+',
       'Intenções:\r\n• Tranquilidade\r\n• Pausa\r\n• Acolhimento\r\n• Presença')
WHERE id = 2 AND nome = 'Sereno';

-- 2.4 Tags removidas (remove o item exato da lista separada por vírgula)
UPDATE produtos SET tags = TRIM(BOTH ',' FROM REPLACE(CONCAT(',', tags, ','), ',clareza mental,', ','))
WHERE id = 6 AND nome = 'Candeia';

UPDATE produtos SET tags = TRIM(BOTH ',' FROM REPLACE(CONCAT(',', tags, ','), ',clareza emocional,', ','))
WHERE id = 7 AND nome = 'Púrpura';

UPDATE produtos SET tags = TRIM(BOTH ',' FROM
       REPLACE(REPLACE(REPLACE(CONCAT(',', tags, ','),
               ',relaxamento,', ','), ',calma mental,', ','), ',descanso mental,', ','))
WHERE id = 2 AND nome = 'Sereno';

-- Conferir o resultado do bloco 2
SELECT id, nome, seo_titulo, descricao_curta, tags, descricao_completa
  FROM produtos WHERE id IN (2, 3, 6, 7);

-- -----------------------------------------------------------------------------
-- 3. Grafia "Ascensão" (id 15) — seção 4.3. Aguarda decisão.
-- -----------------------------------------------------------------------------
-- O slug `ascencao` NÃO muda (este UPDATE não toca em slug).
-- ATENÇÃO: até a v8.6 ir ao ar, renomear pelo PAINEL regenera o slug a partir do nome
-- (viraria `ascensao` e quebraria a URL indexada). Pelo painel, só depois do deploy v8.6.
-- Depois de aplicar, trocar também "Ascenção" no texto da categoria Banhos
-- (app/Services/SeoConteudo.php), além de rótulo e anúncios.
--
-- UPDATE produtos SET
--     nome               = REPLACE(nome,               'Ascenção', 'Ascensão'),
--     seo_titulo         = REPLACE(seo_titulo,         'Ascenção', 'Ascensão'),
--     seo_descricao      = REPLACE(seo_descricao,      'Ascenção', 'Ascensão'),
--     descricao_curta    = REPLACE(descricao_curta,    'Ascenção', 'Ascensão'),
--     descricao_completa = REPLACE(descricao_completa, 'Ascenção', 'Ascensão')
-- WHERE id = 15 AND slug = 'ascencao';

-- -----------------------------------------------------------------------------
-- 4. Categoria Escalda Pés — seção 5.4. DECIDIDO em 14/12: NÃO ocultar.
-- -----------------------------------------------------------------------------
-- Os produtos serão cadastrados em breve. Quando entrarem, preencher no painel o
-- Título SEO e a Descrição SEO da categoria (campos da migration v8.6).

-- -----------------------------------------------------------------------------
-- 5. Produto "Tranquilidade" (id 21, Tabacos) — seção 6. Sem SQL.
-- -----------------------------------------------------------------------------
-- Continua inativo. Revisar a descrição ("Indicações") antes de qualquer publicação,
-- e não publicar Tabacos até o parecer jurídico sobre a RDC 15/2003.
