\set ON_ERROR_STOP on

BEGIN;

TRUNCATE users, customers, vehicles, services, inventory_items, stock_movements,
    service_orders, service_order_services, service_order_inventory_items
    RESTART IDENTITY CASCADE;

INSERT INTO users (name, email, password, created_at, updated_at)
VALUES ('Benchmark', 'benchmark@example.com', 'benchmark', '2026-01-01', '2026-01-01');

INSERT INTO customers (name, document, document_type, status, created_at, updated_at)
SELECT 'Cliente ' || i,
       lpad(i::text, 11, '0'),
       'cpf',
       CASE WHEN i % 20 = 0 THEN 'inactive' ELSE 'active' END,
       '2026-01-01', '2026-01-01'
FROM generate_series(1, 20000) AS i;

INSERT INTO vehicles (customer_id, license_plate, brand, model, year, created_at, updated_at)
SELECT ((i - 1) % 20000) + 1,
       'AA' || chr(65 + i / 10000) || lpad((i % 10000)::text, 4, '0'),
       'Marca ' || (i % 12),
       'Modelo ' || (i % 50),
       2000 + (i % 26),
       '2026-01-01', '2026-01-01'
FROM generate_series(1, 25000) AS i;

INSERT INTO services (name, unit_price, created_at, updated_at)
SELECT 'Servico ' || i, 5000 + i * 1000, '2026-01-01', '2026-01-01'
FROM generate_series(1, 40) AS i;

INSERT INTO inventory_items (name, type, unit_price, quantity_available, created_at, updated_at)
SELECT 'Item ' || i, CASE WHEN i % 2 = 0 THEN 'part' ELSE 'supply' END, 1000 + i * 10, 1000, '2026-01-01', '2026-01-01'
FROM generate_series(1, 200) AS i;

INSERT INTO stock_movements (inventory_item_id, admin_user_id, type, quantity_change, quantity_before, quantity_after, created_at)
SELECT (i % 200) + 1, 1, 'manual_adjustment', 1, i / 200, i / 200 + 1, '2026-01-01'
FROM generate_series(1, 100000) AS i;

WITH orders AS (
    SELECT i,
           ((i - 1) % 25000) + 1 AS vehicle_id,
           timestamp '2026-12-18 12:00:00' - ((i * 37) % 525600) * interval '1 minute' AS received_at,
           CASE
               WHEN (i * 7919) % 1000 < 900 THEN 'delivered'
               WHEN (i * 7919) % 1000 < 960 THEN 'cancelled'
               WHEN (i * 7919) % 1000 < 980 THEN 'finalized'
               WHEN (i * 7919) % 1000 < 985 THEN 'received'
               WHEN (i * 7919) % 1000 < 990 THEN 'in_diagnosis'
               WHEN (i * 7919) % 1000 < 995 THEN 'awaiting_approval'
               ELSE 'in_execution'
           END AS status
    FROM generate_series(1, 200000) AS i
)
INSERT INTO service_orders (
    customer_id, vehicle_id, status, received_at, diagnosis_started_at, awaiting_approval_at,
    execution_started_at, finalized_at, delivered_at, cancelled_at, total_amount, tracking_token_hash,
    created_at, updated_at
)
SELECT ((vehicle_id - 1) % 20000) + 1,
       vehicle_id,
       status,
       received_at,
       CASE WHEN status IN ('in_diagnosis', 'awaiting_approval', 'in_execution', 'finalized', 'delivered') THEN received_at + interval '1 hour' END,
       CASE WHEN status IN ('awaiting_approval', 'in_execution', 'finalized', 'delivered') THEN received_at + interval '3 hours' END,
       CASE WHEN status IN ('in_execution', 'finalized', 'delivered') THEN received_at + interval '1 day' END,
       CASE WHEN status IN ('finalized', 'delivered') THEN received_at + interval '2 days' END,
       CASE WHEN status = 'delivered' THEN received_at + interval '3 days' END,
       CASE WHEN status = 'cancelled' THEN received_at + interval '2 hours' END,
       10000 + (i % 90) * 1000,
       encode(sha256(convert_to('benchmark-' || i, 'UTF8')), 'hex'),
       received_at,
       received_at
FROM orders;

INSERT INTO service_order_services (service_order_id, service_id, quantity, unit_price_snapshot)
SELECT i, (i % 40) + 1, 1, 5000 + ((i % 40) + 1) * 1000
FROM generate_series(1, 200000) AS i;

INSERT INTO service_order_services (service_order_id, service_id, quantity, unit_price_snapshot)
SELECT i, ((i + 7) % 40) + 1, 1, 5000 + (((i + 7) % 40) + 1) * 1000
FROM generate_series(3, 200000, 3) AS i;

COMMIT;

ANALYZE;

SELECT 'customers' AS tabela, count(*) AS linhas FROM customers
UNION ALL SELECT 'vehicles', count(*) FROM vehicles
UNION ALL SELECT 'service_orders', count(*) FROM service_orders
UNION ALL SELECT 'service_orders operacionais', count(*) FROM service_orders WHERE status IN ('received', 'in_diagnosis', 'awaiting_approval', 'in_execution')
UNION ALL SELECT 'service_order_services', count(*) FROM service_order_services
UNION ALL SELECT 'stock_movements', count(*) FROM stock_movements;
