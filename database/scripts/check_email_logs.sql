-- Verificação: schema e últimos registros de email_logs
-- Execute no phpMyAdmin ou via CLI mysql

-- 1. Confirmar colunas da tabela
SHOW COLUMNS FROM email_logs;

-- 2. Últimas 10 tentativas de envio
SELECT id, tipo, pedido_id, destinatario, assunto, status, erro, criado_em
  FROM email_logs
 ORDER BY id DESC
 LIMIT 10;

-- 3. Resumo por status
SELECT status, COUNT(*) AS total FROM email_logs GROUP BY status;
