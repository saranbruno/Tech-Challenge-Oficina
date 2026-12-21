# Banco de dados — Fase 3

Este documento justifica o banco gerenciado, descreve o modelo relacional implementado e registra as decisões de consistência e de desempenho da Fase 3. A decisão de infraestrutura está na [RFC-004](rfcs/RFC-004-managed-database.md); o provisionamento está no repositório `tech-challenge-oficina-infra-db`.

## Justificativa do PostgreSQL gerenciado

| Critério | Necessidade do domínio | Como o PostgreSQL no Amazon RDS atende |
| --- | --- | --- |
| Integridade referencial | OS referenciam cliente, veículo, serviços e peças; nada pode apontar para registro inexistente | Chaves estrangeiras com `RESTRICT` nos cadastros e `CASCADE` somente na composição da própria OS |
| Transações | A aprovação do orçamento baixa estoque, grava movimentações e muda o status da OS de uma vez | Transações ACID com bloqueio de linha (`SELECT ... FOR UPDATE`), já usadas pelo repositório Eloquent |
| Regras no dado | Status válidos, documentos consistentes, estoque nunca negativo, valores monetários não negativos | Check constraints, unicidades e tipos verificados pelo próprio banco, independentemente da aplicação |
| Consultas | Fila operacional priorizada, métricas por período e serviço, acompanhamento da OS pelo cliente | SQL com joins, `EXISTS`, índices parciais e compostos, `EXPLAIN ANALYZE` para comprovar o plano |
| Continuidade | Fases 1 e 2 validadas em PostgreSQL 18 | Mesma engine e versão principal (18) no RDS; migrations e testes sem alteração de dialeto |
| Operação | Equipe sem DBA, ambiente ligado sob demanda | Backups, patches, criptografia, TLS e senha mestre no Secrets Manager gerenciados pela AWS |
| Custo | Créditos do plano Free | `db.t4g.micro` single-AZ a US$ 0,016 por hora |

As alternativas (Aurora, MySQL, DynamoDB e PostgreSQL no próprio cluster) estão comparadas na RFC-004.

## Isolamento por ambiente

Uma instância RDS e um database (`oficina`) atendem os dois ambientes, cada um no seu schema:

| Schema | Role da aplicação | Role da Function | Segredos |
| --- | --- | --- | --- |
| `homolog` | `tc_oficina_homolog` (dona do schema) | `tc_oficina_auth_homolog` (somente leitura) | `tc-oficina/homolog/database/app` e `.../auth` |
| `production` | `tc_oficina_production` (dona do schema) | `tc_oficina_auth_production` (somente leitura) | `tc-oficina/production/database/app` e `.../auth` |

A aplicação escolhe o schema pela variável `DB_SCHEMA` (`search_path` da conexão `pgsql`, padrão `public`). Cada role recebe o `search_path` do seu schema, não alcança o outro schema nem o `public`, e a role da Function opera com `default_transaction_read_only = on`.

Validação local em 2026-12-18: o SQL do Job de provisionamento do `infra-db` criou o schema `homolog` e as roles num database do Docker Compose; com `DB_SCHEMA=homolog` e a role `tc_oficina_homolog`, `migrate:fresh` criou as 17 tabelas somente em `homolog`, `migrate:rollback` reverteu todas, a migration de status foi revertida e reaplicada isoladamente, e a suíte de integração completa passou (208 testes, 734 asserções, 1 ignorado por depender do Mailpit).

Validação na AWS em 2026-12-19, num pod temporário do namespace `homolog` com as credenciais do ambiente: sessão TLSv1.3 com `sslmode=verify-full`; a role da aplicação escreve no schema `homolog` e recebe `permission denied` nos schemas `production` e `public`; a role da Function lê, não escreve (`cannot execute INSERT in a read-only transaction`) e não acessa `production`; conexão sem TLS recusada. A configuração da instância e a saída completa estão em [`evidence/database-aws/`](evidence/database-aws/).

## Diagrama entidade-relacionamento

As tabelas de infraestrutura do Laravel (`cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`, `sessions`, `password_reset_tokens` e `migrations`) não participam do domínio e ficam fora do diagrama.

```mermaid
erDiagram
    customers ||--o{ vehicles : "possui"
    customers ||--o{ service_orders : "é titular de"
    vehicles ||--o{ service_orders : "é atendido em"
    service_orders ||--|{ service_order_services : "compõe"
    services ||--o{ service_order_services : "é cobrado em"
    service_orders ||--o{ service_order_inventory_items : "consome"
    inventory_items ||--o{ service_order_inventory_items : "é cobrado em"
    inventory_items ||--o{ stock_movements : "registra"
    service_orders |o--o{ stock_movements : "origina consumo"
    users |o--o{ stock_movements : "ajusta manualmente"

    customers {
        bigint id PK
        varchar name
        varchar document UK "CPF 11 ou CNPJ 14 dígitos"
        varchar document_type "cpf ou cnpj"
        varchar email "opcional"
        varchar phone "opcional, E.164"
        varchar status "active ou inactive"
        timestamp created_at
        timestamp updated_at
    }
    vehicles {
        bigint id PK
        bigint customer_id FK
        varchar license_plate UK "Mercosul ou antiga"
        varchar brand
        varchar model
        smallint year
        timestamp created_at
        timestamp updated_at
    }
    services {
        bigint id PK
        varchar name
        bigint unit_price "centavos"
        timestamp created_at
        timestamp updated_at
    }
    inventory_items {
        bigint id PK
        varchar name
        varchar type "part ou supply"
        bigint unit_price "centavos"
        integer quantity_available
        timestamp created_at
        timestamp updated_at
    }
    service_orders {
        bigint id PK
        bigint customer_id FK
        bigint vehicle_id FK
        varchar status
        timestamp received_at
        timestamp diagnosis_started_at
        timestamp awaiting_approval_at
        timestamp execution_started_at
        timestamp finalized_at
        timestamp delivered_at
        timestamp cancelled_at
        bigint total_amount "centavos"
        char tracking_token_hash UK "SHA-256"
        timestamp created_at
        timestamp updated_at
    }
    service_order_services {
        bigint id PK
        bigint service_order_id FK
        bigint service_id FK
        integer quantity
        bigint unit_price_snapshot "centavos"
    }
    service_order_inventory_items {
        bigint id PK
        bigint service_order_id FK
        bigint inventory_item_id FK
        varchar type_snapshot
        integer quantity
        bigint unit_price_snapshot "centavos"
    }
    stock_movements {
        bigint id PK
        bigint inventory_item_id FK
        bigint admin_user_id FK "ajuste manual"
        bigint service_order_id FK "consumo da OS"
        varchar type
        integer quantity_change
        integer quantity_before
        integer quantity_after
        timestamp created_at
    }
    users {
        bigint id PK
        varchar name
        varchar email UK
        varchar password "hash"
        timestamp created_at
        timestamp updated_at
    }
```

## Relacionamentos

| Relacionamento | Cardinalidade | Regra na exclusão | Justificativa |
| --- | --- | --- | --- |
| `customers` → `vehicles` | 1:N | `RESTRICT` | Um cliente pode ter vários veículos; um cliente com veículos não pode ser apagado, para não deixar veículos sem proprietário. |
| `customers` → `service_orders` | 1:N | `RESTRICT` | A OS registra o titular do atendimento. O histórico financeiro e operacional não pode perder o cliente. |
| `vehicles` → `service_orders` | 1:N | `RESTRICT` | Um veículo passa por várias OS ao longo do tempo; o veículo atendido é preservado no histórico. |
| `service_orders` → `service_order_services` | 1:N (ao menos 1, garantido pelo agregado `ServiceOrder`) | `CASCADE` | Os serviços são parte da composição da OS (entidade interna do agregado); só existem com ela. Unicidade `(service_order_id, service_id)`: o mesmo serviço aparece uma vez, com quantidade. |
| `services` → `service_order_services` | 1:N | `RESTRICT` | O catálogo não pode perder um serviço já cobrado; o preço cobrado fica congelado em `unit_price_snapshot`. |
| `service_orders` → `service_order_inventory_items` | 1:N | `CASCADE` | Peças e insumos da OS seguem a mesma regra de composição dos serviços, com unicidade `(service_order_id, inventory_item_id)`. |
| `inventory_items` → `service_order_inventory_items` | 1:N | `RESTRICT` | O item usado numa OS continua no catálogo; tipo e preço da época ficam nos snapshots. |
| `inventory_items` → `stock_movements` | 1:N | `RESTRICT` | Todo saldo é explicado por movimentações; um item com histórico não é apagado. |
| `service_orders` → `stock_movements` | 1:N opcional | `RESTRICT` | Movimentação de consumo aponta a OS que a originou; unicidade `(service_order_id, inventory_item_id)` impede consumir duas vezes o mesmo item na aprovação. |
| `users` → `stock_movements` | 1:N opcional | `RESTRICT` | Ajustes manuais e estoque inicial registram o administrador responsável. Uma movimentação tem exatamente uma origem: administrador ou OS (`stock_movements_source_check`). |

O vínculo entre o veículo da OS e o cliente da OS é validado pela Aplicação (`VehicleDoesNotBelongToCustomer`) e não por chave estrangeira composta: o cadastro permite transferir um veículo para outro cliente, e as OS antigas precisam continuar com o titular da época.

## Decisões de consistência

Regras existentes desde as Fases 1 e 2 e preservadas: status da OS e tipos de item e movimentação por check constraint; valores monetários e quantidades não negativos; saldo de estoque `quantity_after = quantity_before + quantity_change`; telefone em E.164; placa no formato antigo ou Mercosul; ano do veículo entre 1886 e 9999; unicidade de documento, placa, e-mail do administrador e hash do token de acompanhamento.

Ajustes da auditoria da Fase 3 (migrations de 2026-12-18):

| Constraint | Regra | Motivo |
| --- | --- | --- |
| `customers_status_check` | `status in ('active', 'inactive')`, padrão `active` | Novo atributo consultado pela Function de autenticação; clientes existentes ficam ativos. |
| `customers_document_digits_check` | documento somente com dígitos | O objeto de valor `Document` persiste apenas dígitos; o banco passa a recusar pontuação ou letras inseridas por fora da aplicação. |
| `customers_document_type_length_check` | CPF com 11 dígitos e CNPJ com 14 | Substitui a checagem de tamanho isolada, que aceitava `cpf` com 14 dígitos. |
| `service_orders_status_timestamps_check` | cada status exige o instante em que foi alcançado; `delivered_at` e `cancelled_at` existem somente nos respectivos status | Reproduz no banco as transições do agregado `ServiceOrder`, que grava um instante por transição. Impede, por exemplo, OS entregue sem data de entrega ou cancelada com data de entrega. |
| `stock_movements_quantity_before_check` | `quantity_before >= 0` | O saldo anterior de uma movimentação também é um saldo de estoque. |

Dois testes das Fases 1 e 2 inseriam OS direto no banco em estados que o domínio não produz (status sem o instante correspondente e uma OS cancelada depois de entregue). Os fixtures passaram a gravar os instantes coerentes com cada status; as asserções não mudaram.

Limitação conhecida: o CNPJ alfanumérico não é aceito pelo objeto de valor `Document` nem pelas constraints; a adoção exigiria mudar a validação, o tamanho da coluna e as constraints juntos.

## Índices e evidência de desempenho

### Método

- Volume reproduzível gerado por `database/benchmarks/seed-volume.sql`, sem números aleatórios: 20.000 clientes (5% inativos), 25.000 veículos, 40 serviços, 200 itens, 200.000 OS distribuídas em um ano (90% entregues, 6% canceladas, 2% finalizadas e 2% operacionais, 4.000 na fila), 266.666 serviços em OS e 100.000 movimentações de estoque.
- Consultas em `database/benchmarks/queries.sql`, reproduzindo o SQL gerado pelos repositórios Eloquent; cada consulta é executada uma vez para aquecer o cache e depois medida com `EXPLAIN (ANALYZE, BUFFERS)`. As exclusões rodam dentro de transações desfeitas com `ROLLBACK`.
- Execução por `scripts/database-benchmark.sh before` (todas as migrations, exceto a de índices) e `scripts/database-benchmark.sh after` (aplica a migration de índices e roda `ANALYZE`), em PostgreSQL 18.4 do Docker Compose, em 2026-12-18. A saída completa está em `docs/fase-3/evidence/database-benchmark/`.
- Os tempos são de uma execução num notebook com Docker no WSL2 e servem para comparar planos, não para prever a latência no RDS.

### Resultados

| Consulta | Uso na aplicação | Antes | Depois | Plano depois |
| --- | --- | --- | --- | --- |
| Q1 | Contagem da fila operacional (paginação) | 21,8 ms, seq scan paralelo | 4,7 ms | Bitmap scan em `service_orders_operational_queue_index` |
| Q2 | Primeira página da fila operacional | 22,8 ms, seq scan paralelo e top-N | 7,0 ms | Bitmap scan no índice parcial e top-N sobre 4.000 linhas |
| Q3 | Tempo médio de execução no período | 27,5 ms, seq scan paralelo | 11,4 ms | Bitmap scan em `service_orders_delivered_at_index` |
| Q4 | Tempo médio no período filtrado por serviço | 33,6 ms, dois seq scans | 10,6 ms | Índice parcial de entrega e `service_order_services_service_id_index` |
| Q5 | Histórico de estoque de um item | 0,44 ms, varredura reversa da chave primária | 0,05 ms | Varredura reversa em `stock_movements_inventory_item_id_id_index` |
| Q6 | Exclusão de cliente (checagem das FKs) | 18,8 ms, gatilhos de FK com seq scan | 1,2 ms | `vehicles_customer_id_index` e `service_orders_customer_id_index` |
| Q7 | Exclusão de veículo (checagem da FK) | 17,2 ms | 0,24 ms | `service_orders_vehicle_id_index` |
| Q8 | Exclusão de serviço (checagem da FK) | 13,4 ms | 0,21 ms | `service_order_services_service_id_index` |
| Q9 | Function: status do cliente pelo documento | 0,05 ms | 0,07 ms | Já atendida por `customers_document_unique`; nenhum índice novo |
| Q10 | Acompanhamento por documento e token (contrato das Fases 1 e 2, medido no Dia 5) | 0,08 ms | 0,09 ms | Já atendida pelas unicidades de documento e de `tracking_token_hash`; desde o Dia 6 o acompanhamento busca a OS pela chave primária e confere o `customer_id` do JWT |

### Índices criados

| Índice | Definição | Justificativa |
| --- | --- | --- |
| `service_orders_operational_queue_index` | `(received_at, id) WHERE status IN (received, in_diagnosis, awaiting_approval, in_execution)` | Parcial: cobre só as OS abertas, pequenas em relação ao histórico; atende a contagem e a página da fila. A ordenação por prioridade de status continua num top-N sobre as OS abertas. |
| `service_orders_delivered_at_index` | `(delivered_at) WHERE status = 'delivered'` | Métricas de tempo médio filtram entregues por período. |
| `service_order_services_service_id_index` | `(service_id)` | Filtro das métricas por serviço e checagem da FK na exclusão de serviço. |
| `vehicles_customer_id_index`, `service_orders_customer_id_index`, `service_orders_vehicle_id_index` | colunas de FK | O PostgreSQL não indexa FKs automaticamente; sem os índices, cada exclusão de cliente ou veículo varre as tabelas filhas. |
| `stock_movements_inventory_item_id_id_index` | `(inventory_item_id, id)` | Histórico paginado por item em ordem decrescente e checagem `exists` antes de excluir o item. |
| `service_order_inventory_items_inventory_item_id_index` | `(inventory_item_id)` | Checagem da FK na exclusão de item de estoque. |

Os índices custam escrita adicional em cada inserção de OS e de movimentação, aceitável no volume de uma oficina.

Observação do diagnóstico: o hash do token é `char(64)`. Uma comparação com uma expressão do tipo `text` (por exemplo `encode(...)` no próprio SQL) força o cast da coluna e descarta o índice único (188 ms na primeira medição). A aplicação envia o hash como parâmetro, que o PostgreSQL resolve para o tipo da coluna, e usa o índice; a consulta de medição passou a usar um literal, como a aplicação.

## Reprodução

```bash
docker compose up -d postgres
docker compose build app
BENCHMARK_OUTPUT_DIR=docs/fase-3/evidence/database-benchmark ./scripts/database-benchmark.sh before
BENCHMARK_OUTPUT_DIR=docs/fase-3/evidence/database-benchmark ./scripts/database-benchmark.sh after
```

O script usa o database `oficina_benchmark` (variável `BENCHMARK_DATABASE`), recriado a cada etapa `before`.
