# RFC-004 — Banco de dados gerenciado: Amazon RDS for PostgreSQL

- Estado: Aceita
- Data: 2026-12-18
- Autor: Bruno da Silva Saran (Grupo 55)
- Repositórios afetados: `tech-challenge-oficina-infra-db`, `Tech-Challenge-Oficina` e `tech-challenge-oficina-lambda-auth`

## Contexto

Nas Fases 1 e 2, a aplicação usou PostgreSQL 18 em Docker Compose e num StatefulSet do Kind. A Fase 3 exige banco de dados gerenciado, provisionado por Terraform num repositório próprio, consultado pela aplicação e pela Function de autenticação.

O modelo é relacional e transacional: ordens de serviço com itens, peças com estoque, orçamentos e aprovações, com chaves estrangeiras, unicidades e transações que alteram OS e estoque juntos. As suítes de integração das fases anteriores rodam somente em PostgreSQL, e as migrations usam recursos dele.

A conta está no plano Free da AWS (RFC-001), com créditos limitados e desligamento sob demanda (RFC-002).

## Proposta

- **Amazon RDS for PostgreSQL 18** (18.7), mesma versão principal do ambiente local (18.4), sem mudança de engine nem de dialeto.
- **`db.t4g.micro` single-AZ** com `gp3` de 20 GiB criptografado: US$ 0,016 por hora, preço de tabela em `us-east-2` pela Pricing API, cerca de US$ 0,40 por dia com o armazenamento.
- **Uma instância e um database (`oficina`) compartilhados**, com um schema por ambiente (`homolog` e `production`), coerente com o cluster único da RFC-002.
- **Rede privada:** subnets privadas sem rota para a internet (RFC-003), sem IP público, com entrada 5432 somente do Security Group do cluster EKS e do Security Group da Function.
- **TLS obrigatório** (`rds.force_ssl = 1`, TLS 1.2 ou superior); aplicação, Function e Job conectam com `sslmode=verify-full` e a cadeia de certificados do RDS.
- **Credenciais:** a senha mestre é gerada e guardada pelo RDS no Secrets Manager. Cada ambiente tem dois segredos, `tc-oficina/<ambiente>/database/app` e `.../auth`, com senhas geradas por recurso efêmero e gravadas por atributo write-only, fora do state do Terraform.
- **Privilégio mínimo por ambiente:**
  - `tc_oficina_<ambiente>` é dona do próprio schema e não alcança outros schemas, o schema `public` nem cria databases ou roles;
  - `tc_oficina_auth_<ambiente>`, usada pela Function, tem `USAGE` no schema, `SELECT` nas tabelas atuais e futuras e `default_transaction_read_only = on`;
  - `PUBLIC` perde `CONNECT` no database e os privilégios nos schemas.
- **Provisionamento dentro da VPC:** o runner do GitHub não alcança o banco privado. O pipeline do `infra-db` aplica no namespace do ambiente um Job idempotente que lê as credenciais por IRSA e cria roles, schema, `search_path` e privilégios. As roles do pipeline têm `AmazonEKSEditPolicy` somente no namespace do próprio ambiente.
- **Operação:** backups automáticos com retenção de 1 dia, consultas acima de 500 ms no log exportado ao CloudWatch Logs (7 dias), atualização de versão menor controlada pelo Terraform, sem proteção contra deleção e sem snapshot final, para permitir o desligamento sob demanda.

## Riscos e mitigações

| Risco | Mitigação |
| --- | --- |
| Falha da AZ da instância deixa o sistema indisponível | Aceito no escopo acadêmico; Multi-AZ é a evolução registrada (ver Consequências) |
| Ambientes compartilham CPU, memória e conexões | Limite de conexões por role (40 da aplicação, 20 da Function) e escala vertical da classe como evolução |
| Senha mestre alcança todos os schemas | Lida somente pelo Job, com role IRSA por ambiente; o pipeline de cada ambiente só edita o próprio namespace |
| Retenção de backup de 1 dia | Suficiente para homologação e demonstração; a retenção é variável e deve subir para 7 dias ou mais fora do plano Free |
| Perda de dados no desligamento sob demanda | Aceita para o ambiente acadêmico; migrations e seeders recriam o estado inicial |
| Senha trafegando no `ALTER ROLE` do Job | Conexão com TLS `verify-full`; `log_statement` desligado e limiar de log lento de 500 ms |

## Alternativas consideradas

- **Amazon Aurora PostgreSQL (provisionado ou Serverless v2):** compatível com o código, com failover mais rápido e armazenamento replicado em três AZs, mas cobrado por ACU-hora (US$ 0,16 por ACU-hora na consulta à Pricing API) ou por instância maior que a `db.t4g.micro`, além de I/O e armazenamento. O ganho de disponibilidade não compensa o custo diante dos créditos do plano Free. Rejeitada; registrada como evolução para produção real.
- **Amazon RDS for MySQL ou MariaDB:** custo equivalente, mas exigiria migrar migrations, testes e consultas validadas em PostgreSQL nas Fases 1 e 2, sem benefício funcional. Rejeitada.
- **Amazon DynamoDB:** sem custo fixo e com escala automática, mas o modelo da oficina depende de joins, chaves estrangeiras, unicidades compostas, agregações dos dashboards e transações entre OS e estoque. Exigiria reescrever a camada de persistência e a modelagem. Rejeitada.
- **PostgreSQL no próprio EKS (StatefulSet ou operador):** reaproveita a Fase 2, mas não é banco gerenciado, como exige o enunciado. Rejeitada.
- **Uma instância por ambiente:** isolamento físico completo, ao dobro do custo fixo. Rejeitada pela RFC-002; os schemas e roles separados isolam os dados com uma instância.
- **Database por ambiente na mesma instância:** isolamento semelhante ao dos schemas, mas a Function e o Job precisariam de conexões a databases diferentes e o provisionamento ficaria mais complexo. Rejeitada em favor dos schemas, já previstos pela decisão de `search_path` configurável na aplicação.

## Consequências

- A aplicação passa a aceitar um schema configurável (`search_path`), validado no Compose com o schema `homolog` (Dia 5).
- A Function lê somente o segredo `auth` do seu ambiente e consulta a tabela de clientes com uma role somente leitura (Dia 7).
- A evolução para alta disponibilidade é trocar `multi_az` para `true` (US$ 0,032 por hora na `db.t4g.micro`, o dobro) ou migrar para Aurora, sem mudar a aplicação; a troca de classe da instância é uma variável do stack.
- O desligamento do ambiente apaga os dados; uma operação real manteria `deletion_protection`, snapshot final e retenção maior.
