-- =============================================================================
-- Iraná Natural — Limpeza de pedidos não pagos
-- Apaga pedidos que não serão confirmados e seus filhos via CASCADE.
--
-- Tabelas apagadas automaticamente via ON DELETE CASCADE:
--   pedido_itens, pedidos_historico, pagamentos
--
-- Tabelas NÃO afetadas (sem FK para pedidos):
--   email_logs, webhook_logs  — ficam como auditoria histórica (linhas órfãs são OK)
--   vendas                    — pedidos não pagos nunca geram linha em vendas
--
-- INSTRUÇÕES:
--   1. Execute o bloco PASSO 1 (SELECT) para revisar o que será apagado.
--   2. Apenas se o resultado for o esperado, execute o bloco PASSO 2 (DELETE).
--   3. O DELETE usa START TRANSACTION / ROLLBACK — você tem a chance de verificar
--      antes de confirmar com COMMIT.
-- =============================================================================

-- ── PASSO 1 — VISUALIZAR o que será apagado ──────────────────────────────────
--
-- Mostra todos os pedidos candidatos à exclusão.
-- Ajuste o filtro de data se quiser preservar pedidos recentes.
-- (Padrão: apaga pedidos com mais de 1 dia — protege o pedido de hoje.)
-- =============================================================================

SELECT
    p.id,
    p.numero,
    p.status,
    p.total,
    p.criado_em,
    c.nome   AS cliente,
    c.email  AS email_cliente,
    COUNT(DISTINCT pi.id)  AS qtd_itens,
    COUNT(DISTINCT pg.id)  AS tem_pagamento,
    COUNT(DISTINCT wl.id)  AS webhooks_recebidos
FROM pedidos p
JOIN clientes c       ON c.id = p.cliente_id
LEFT JOIN pedido_itens pi ON pi.pedido_id = p.id
LEFT JOIN pagamentos   pg ON pg.pedido_id = p.id
LEFT JOIN webhook_logs wl ON wl.pedido_id = p.id AND wl.processado = 1
WHERE p.status IN ('aguardando_pagamento', 'pagamento_expirado', 'pagamento_recusado', 'cancelado')
  AND p.criado_em < NOW() - INTERVAL 1 DAY   -- <- ajuste aqui se necessário
GROUP BY p.id
ORDER BY p.criado_em DESC;


-- ── PASSO 2 — APAGAR (execute só após revisar o PASSO 1) ─────────────────────

START TRANSACTION;

DELETE FROM pedidos
WHERE status IN ('aguardando_pagamento', 'pagamento_expirado', 'pagamento_recusado', 'cancelado')
  AND criado_em < NOW() - INTERVAL 1 DAY;   -- <- mesmo filtro do PASSO 1

-- Confira quantas linhas foram afetadas no painel do phpMyAdmin antes de continuar.
-- Se o número bater com o PASSO 1: execute COMMIT abaixo.
-- Se algo parecer errado: execute ROLLBACK.

-- COMMIT;
-- ROLLBACK;


-- ── PASSO 3 — APAGAR PEDIDOS ESPECÍFICOS (opcional) ──────────────────────────
--
-- Use se quiser apagar apenas os pedidos listados no diagnóstico,
-- independentemente da idade ou status.
-- Descomente e ajuste os números conforme necessário.
-- =============================================================================

-- START TRANSACTION;
--
-- DELETE FROM pedidos
-- WHERE numero IN (
--     'IRA-20260612-2D91F',
--     'IRA-20260612-843ED',
--     'IRA-20260623-49E5F'
-- );
--
-- -- COMMIT;
-- -- ROLLBACK;
