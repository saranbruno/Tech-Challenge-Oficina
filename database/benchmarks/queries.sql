\set ON_ERROR_STOP on
\pset pager off

\echo '== Q1 fila operacional: contagem da paginacao'
\o /dev/null
SELECT count(*) AS aggregate FROM service_orders WHERE status IN ('in_execution', 'awaiting_approval', 'in_diagnosis', 'received');
\o
EXPLAIN (ANALYZE, BUFFERS)
SELECT count(*) AS aggregate FROM service_orders WHERE status IN ('in_execution', 'awaiting_approval', 'in_diagnosis', 'received');

\echo '== Q2 fila operacional: primeira pagina'
\o /dev/null
SELECT * FROM service_orders WHERE status IN ('in_execution', 'awaiting_approval', 'in_diagnosis', 'received')
ORDER BY CASE status WHEN 'in_execution' THEN 1 WHEN 'awaiting_approval' THEN 2 WHEN 'in_diagnosis' THEN 3 WHEN 'received' THEN 4 END, received_at, id
LIMIT 15 OFFSET 0;
\o
EXPLAIN (ANALYZE, BUFFERS)
SELECT * FROM service_orders WHERE status IN ('in_execution', 'awaiting_approval', 'in_diagnosis', 'received')
ORDER BY CASE status WHEN 'in_execution' THEN 1 WHEN 'awaiting_approval' THEN 2 WHEN 'in_diagnosis' THEN 3 WHEN 'received' THEN 4 END, received_at, id
LIMIT 15 OFFSET 0;

\echo '== Q3 tempo medio de execucao: OS entregues em novembro'
\o /dev/null
SELECT * FROM service_orders WHERE status = 'delivered' AND delivered_at >= '2026-11-01' AND delivered_at < '2026-12-01' ORDER BY id;
\o
EXPLAIN (ANALYZE, BUFFERS)
SELECT * FROM service_orders WHERE status = 'delivered' AND delivered_at >= '2026-11-01' AND delivered_at < '2026-12-01' ORDER BY id;

\echo '== Q4 tempo medio de execucao: OS entregues em novembro com o servico 5'
\o /dev/null
SELECT * FROM service_orders WHERE status = 'delivered' AND delivered_at >= '2026-11-01' AND delivered_at < '2026-12-01'
AND EXISTS (SELECT 1 FROM service_order_services WHERE service_order_services.service_order_id = service_orders.id AND service_order_services.service_id = 5)
ORDER BY id;
\o
EXPLAIN (ANALYZE, BUFFERS)
SELECT * FROM service_orders WHERE status = 'delivered' AND delivered_at >= '2026-11-01' AND delivered_at < '2026-12-01'
AND EXISTS (SELECT 1 FROM service_order_services WHERE service_order_services.service_order_id = service_orders.id AND service_order_services.service_id = 5)
ORDER BY id;

\echo '== Q5 historico de estoque de um item: primeira pagina'
\o /dev/null
SELECT * FROM stock_movements WHERE inventory_item_id = 42 ORDER BY id DESC LIMIT 15 OFFSET 0;
\o
EXPLAIN (ANALYZE, BUFFERS)
SELECT * FROM stock_movements WHERE inventory_item_id = 42 ORDER BY id DESC LIMIT 15 OFFSET 0;

\echo '== Q6 exclusao de cliente sem veiculos: verificacao das chaves estrangeiras'
BEGIN;
INSERT INTO customers (name, document, document_type, created_at, updated_at)
VALUES ('Cliente sem veiculos', '99999999999', 'cpf', now(), now())
RETURNING id AS customer_without_vehicles \gset
EXPLAIN (ANALYZE, BUFFERS) DELETE FROM customers WHERE id = :customer_without_vehicles;
ROLLBACK;

\echo '== Q7 exclusao de veiculo sem OS: verificacao das chaves estrangeiras'
BEGIN;
INSERT INTO vehicles (customer_id, license_plate, brand, model, year, created_at, updated_at)
VALUES (1, 'ZZZ9999', 'Marca', 'Modelo', 2020, now(), now())
RETURNING id AS vehicle_without_orders \gset
EXPLAIN (ANALYZE, BUFFERS) DELETE FROM vehicles WHERE id = :vehicle_without_orders;
ROLLBACK;

\echo '== Q8 exclusao de servico sem uso: verificacao das chaves estrangeiras'
BEGIN;
INSERT INTO services (name, unit_price, created_at, updated_at)
VALUES ('Servico sem uso', 1000, now(), now())
RETURNING id AS unused_service \gset
EXPLAIN (ANALYZE, BUFFERS) DELETE FROM services WHERE id = :unused_service;
ROLLBACK;

\echo '== Q9 Function de autenticacao: status do cliente pelo documento'
EXPLAIN (ANALYZE, BUFFERS)
SELECT status FROM customers WHERE document = '00000012345';

\echo '== Q10 acompanhamento do cliente: documento e token'
SELECT encode(sha256(convert_to('benchmark-42', 'UTF8')), 'hex') AS tracking_token_hash \gset
EXPLAIN (ANALYZE, BUFFERS)
SELECT service_orders.* FROM service_orders
INNER JOIN customers ON customers.id = service_orders.customer_id
WHERE customers.document = '00000000042' AND service_orders.tracking_token_hash = :'tracking_token_hash'
LIMIT 1;
