# Matriz de requisitos da Fase 3

## Finalidade e fontes

Esta matriz transforma o enunciado da Fase 3 em critérios verificáveis e relaciona cada requisito com o repositório responsável, a implementação prevista, a evidência exigida e os dias do roadmap.

Fontes:

- enunciado oficial `13SOAT - Fase 3 - Tech Challenge.pdf`, fornecido pelo usuário e lido integralmente em 2026-12-14: cinco páginas, SHA-256 `6604c5a705315f647ebf8b199df8bd2892c371265d4a4fa25082ab2122b181c4`. O binário permanece fora do repositório;
- decisões aprovadas pelo usuário em 2026-12-14 e registradas no roteiro operacional local `docs/project-progress.md`, ignorado pelo Git;
- baseline executável da Fase 2 integrada à `main` no commit `d24b44c`.

## Repositórios

| Sigla | Repositório | Responsabilidade |
| --- | --- | --- |
| APP | `saranbruno/Tech-Challenge-Oficina` | Aplicação principal executando em Kubernetes |
| LAMBDA | `saranbruno/tech-challenge-oficina-lambda-auth` | Function Serverless de autenticação |
| K8S | `saranbruno/tech-challenge-oficina-infra-k8s` | Infraestrutura Kubernetes, rede, API Gateway e observabilidade como código |
| DB | `saranbruno/tech-challenge-oficina-infra-db` | Infraestrutura do banco de dados gerenciado |

Nos quatro repositórios, `main` publica em produção e `staging` publica em homologação.

## Estados da matriz

- `Baseline presente`: o comportamento existe desde as Fases 1 ou 2 e será revisto no dia indicado.
- `Parcial`: parte do requisito existe e a complementação está planejada.
- `Pendente`: o requisito será implementado nos dias indicados.
- `Concluído`: implementação, teste, documentação e evidência foram validados.

## Baseline do Dia 1

Medida em 2026-12-14 sobre a `main` em `d24b44c`, com PostgreSQL 18.4 no Docker Compose:

- 84 testes de Domínio e 152 asserções aprovados, com 100% das 211 linhas críticas cobertas;
- 192 testes de integração e 693 asserções aprovados em PostgreSQL, com 100% das 221 linhas monitoradas; o teste opt-in do Mailpit foi executado separadamente e aprovado;
- Pint aprovado em 255 arquivos; lint OpenAPI válido; `composer validate --strict` válido;
- `composer audit` sem advisories, após a atualização mínima do `composer.lock` registrada em `docs/vulnerability-report.md`;
- 46 rotas Laravel, sendo 40 de API (36 administrativas, 3 do cliente e 1 webhook); 13 migrations; 17 tabelas no schema `public`;
- `customers` sem coluna de status; `service_orders` com um timestamp por status;
- workflows existentes: `ci.yml`, `cd-kind.yml` e `publish-image.yml`; overlays Kubernetes `local` e `ci`.

## Situação após o Dia 1

- F3-REPO-01 concluído: os três repositórios públicos foram criados em 2026-12-14 com `main` e `staging` publicadas.
- F3-REPO-03 e F3-REPO-04 parciais: a `main` dos quatro repositórios está protegida com Pull Request obrigatório, aplicação também a administradores, sem force push e sem deleção; um push direto na `main` de `tech-challenge-oficina-lambda-auth` foi rejeitado com `GH006`. Na aplicação, a `main` exige o check `Validar aplicacao e infraestrutura`; nos repositórios novos, os checks obrigatórios entram quando cada pipeline existir.
- Por decisão do usuário em 2026-12-16, `staging` é a branch única de trabalho da Fase 3 em cada repositório: recebe commits diretos, sem Pull Request, e mantém bloqueio de force push e de deleção. A promoção para `main` ocorre por Pull Request de `staging`.
- F3-ENT-07 concluído: em 2026-12-16, `soat-architecture` aparece com permissão `write` nos quatro repositórios e sem convites pendentes, conforme `collaborators/soat-architecture/permission` e `invitations` da API do GitHub. A conferência é repetida no Dia 14.
- A CI da aplicação passou a fixar o kubectl em v1.35.0: sem versão, o `azure/setup-kubectl` recaía no kubectl v1.15.0 quando a consulta da versão estável falhava, o que quebrou a validação dos manifestos no PR #4.

## Situação após os Dias 2 e 3

- Região alterada de `us-east-1` para `us-east-2` em 2026-12-17: a conta do projeto está no plano Free da AWS, e uma Service Control Policy da AWS nega EC2, EKS, Lambda e os demais serviços do projeto fora da região de origem da conta (RFC-001 revisada). O Amazon Data Firehose é negado também em `us-east-2`.
- F3-INF-05 parcial: bootstrap aplicado em 2026-12-18 (state S3 com lock nativo, OIDC do GitHub com subject imutável, roles por repositório e environment, AWS Budget); pipelines dos dois repositórios de infraestrutura verdes: plan em PR pela role somente leitura, apply de `homolog` na `staging` e de `shared`/`production` na `main`. Faltam os stacks dos dias seguintes (RDS, Lambda, API Gateway, notificações e observabilidade).
- F3-INF-04 parcial: rede, EKS 1.37, managed node group `c7i-flex.large` (o plano Free recusa `t3.medium`), Cluster Autoscaler, Metrics Server, AWS Load Balancer Controller, External Secrets Operator, namespaces e ECR aplicados pela `main` do `infra-k8s` em 2026-12-18. Escala de nós comprovada (1 -> 3 nós em cerca de 45 segundos e volta a 1 nó cerca de 5 minutos após a remoção da carga). Falta a escala de pods da aplicação pelo HPA no EKS (Dias 9 e 10).
- F3-REPO-02 parcial: `infra-k8s` e `infra-db` com pipelines verdes na AWS por OIDC; aplicação e Function nos Dias 7, 9 e 10.
- F3-DOC-03 parcial: RFC-001, RFC-002, RFC-003 e RFC-004 publicadas. F3-DOC-04 parcial: ADR-001 publicado.

## Situação após os Dias 4 e 5

- F3-INF-03 parcial: RDS PostgreSQL 18.7 `db.t4g.micro` ativo desde 2026-12-19 em `us-east-2`, single-AZ, em subnets privadas, sem acesso público, criptografado, com TLS obrigatório e senha mestre no Secrets Manager; schemas `homolog` e `production` e roles por ambiente criados pelo Job idempotente dos pipelines do `infra-db`. Validado por `describe-db-instances` e por um pod temporário no EKS (TLSv1.3, isolamento entre schemas, role da Function somente leitura, conexão sem TLS recusada), com evidências em `docs/fase-3/evidence/database-aws/`. Falta a conexão da aplicação (Dias 9 e 10) e da Function (Dia 7).
- F3-AUTH-04 parcial: `customers.status` implementado com check constraint, padrão `active`, alteração pelo `PUT` e exibição na resposta; role `tc_oficina_auth_<ambiente>` somente leitura definida. A consulta da Function entra no Dia 7.
- F3-DB-01, F3-DB-02 e F3-DB-03 concluídos: RFC-004, `docs/fase-3/database.md` com justificativa, ER em Mermaid, relacionamentos, constraints da auditoria e `EXPLAIN ANALYZE` antes e depois sobre volume reproduzível; aplicação validada com `DB_SCHEMA=homolog` e a role de privilégio mínimo.

## Situação após o Dia 6

- F3-AUTH-02 parcial: as rotas `/api/client/*` exigem o JWT RS256 do cliente na aplicação (middleware `AuthenticateCustomerToken`), resolvem o cliente pelo `sub`, exigem `status = active` e atuam somente sobre as OS do próprio cliente, com 404 idêntico para OS de terceiros e inexistentes. Os contratos passaram a `GET /api/client/service-orders/{serviceOrder}`, `GET .../{serviceOrder}/status` e `POST .../{serviceOrder}/approve`. Falta o JWT Authorizer do API Gateway (Dia 8) e a validação na AWS (Dia 10).
- F3-AUTH-05 parcial: a aplicação valida assinatura RS256 pelo JWKS (`kid`), `iss`, `aud`, `exp`, `nbf` e `iat`, recusa `alg: none`, HS256 e chave desconhecida, mantém o JWKS em cache com renovação limitada para rotação e falha fechada com 503. A emissão pela Function é o Dia 7.
- `docs/fase-3/security.md` publicado com o modelo de autenticação; OpenAPI com o esquema `customerJwt`.
- Token de acompanhamento removido em 2026-12-22 por decisão do usuário (geração, campo `tracking_token` da criação administrativa e coluna `tracking_token_hash`, por migration).

## Situação após o Dia 7

- F3-AUTH-03 concluído: a Function valida CPF e CNPJ com dígitos verificadores, pontuação aceita e dígitos repetidos recusados (testes unitários de válidos, inválidos e formatos).
- F3-AUTH-04 parcial: consulta parametrizada de `id` e `status` com role somente leitura, `search_path` do segredo e conexão reaproveitada, testada em PostgreSQL 18.4 (inclusive recusa de escrita e senha errada); inválido, inexistente e inativo recebem resposta idêntica. Falta a execução na AWS (Dia 10).
- F3-AUTH-05 parcial: JWT RS256 com `iss`, `aud`, `sub`, `iat`, `exp`, `jti` e `kid`, JWKS e descoberta OpenID; token da Function aceito pelo verificador da aplicação no teste cruzado, e recusado quando adulterado ou com audiência diferente. Falta o Gateway (Dias 8 e 10).
- F3-INF-02 parcial: código, testes, Dockerfile e CI da Function; publicação pelo pipeline no Dia 10.
- F3-DOC-03 parcial: RFC-005 publicada (estratégia de autenticação).
- F3-ENT-02 parcial: Dockerfile da Function com estágios de teste e de execução no runtime Lambda.

## Situação após o Dia 8

- F3-AUTH-01 e F3-INF-01 parciais: HTTP API `tc-oficina-homolog` aplicado pelo pipeline da `staging`, com VPC Link, NLB interno, target group `ip` da aplicação, rotas da aplicação, throttling no stage e limite reservado ao login administrativo (429 comprovado), e access logs JSON no CloudWatch. A AWS só cria o JWT Authorizer quando `<issuer>/.well-known/openid-configuration` responde; esse documento é publicado pela Function atrás do próprio HTTP API, no Dia 10. O authorizer e a rota `/api/client/{proxy+}` ficam desligados por variável até lá, e o Gateway responde 404 nessas rotas. Faltam o authorizer, as rotas da Function e o registro dos pods (Dias 9 e 10) e o ambiente de produção (aplicado pela `main`).
- F3-DOC-04 concluído: ADR-001 (HPA e Cluster Autoscaler) e ADR-002 (padrão de comunicação).

## Autenticação e API Gateway

| ID | Requisito e critério verificável | Repositório | Baseline | Implementação prevista | Evidência exigida | Dias | Estado |
| --- | --- | --- | --- | --- | --- | --- | --- |
| F3-AUTH-01 | API Gateway controla e roteia o tráfego da aplicação e da Function. | K8S | Inexistente; acesso direto ao Service no Kind. | HTTP API por ambiente, VPC Link, NLB interno, throttling e access logs JSON. | Rotas e authorizer conferidos na AWS; chamadas pela URL pública do Gateway. | 8, 10 | Parcial |
| F3-AUTH-02 | Rotas sensíveis protegidas com autenticação via CPF. | APP, K8S | Rotas do cliente usam documento e token de acompanhamento. | JWT Authorizer em `/api/client/*` e revalidação na aplicação; cliente só acessa as próprias OS. | 401 sem token no Gateway e na aplicação; 404 para OS de terceiros; sucesso com token válido. | 6, 8, 10 | Parcial |
| F3-AUTH-03 | A Function valida o CPF do cliente. | LAMBDA | Inexistente. | Validação de dígitos verificadores de CPF e também de CNPJ, por decisão do usuário. | Testes unitários de válidos, inválidos e formatos. | 7 | Concluído |
| F3-AUTH-04 | A Function consulta a existência e o status do cliente na base de dados. | LAMBDA, APP, DB | `customers` sem status. | Coluna `customers.status` (`active`/`inactive`); consulta somente leitura com role dedicada. | Teste de integração em PostgreSQL; cliente inativo e inexistente recebem a mesma resposta genérica. | 4, 5, 7, 10 | Parcial |
| F3-AUTH-05 | A Function gera e devolve um JWT válido para as APIs protegidas. | LAMBDA, APP | JWT existe apenas para administradores. | JWT RS256 com `iss`, `aud`, `sub`, `exp`, `jti` e `kid`; JWKS público. | Token aceito pelo Gateway e pela aplicação; token adulterado, expirado ou de outro ambiente rejeitado. | 6, 7, 10 | Parcial |

## Repositórios e CI/CD

| ID | Requisito e critério verificável | Repositório | Baseline | Implementação prevista | Evidência exigida | Dias | Estado |
| --- | --- | --- | --- | --- | --- | --- | --- |
| F3-REPO-01 | Quatro repositórios separados: Lambda, Infraestrutura Kubernetes, Infraestrutura do banco gerenciado e aplicação. | Todos | Somente o repositório da aplicação existe. | Criação dos três repositórios públicos novos com `main` e `staging`. | URLs públicas dos quatro repositórios. | 1 | Concluído |
| F3-REPO-02 | Cada repositório tem CI/CD funcional com deploy automático para a nuvem. | Todos | CI e CD em Kind temporário somente na aplicação. | Workflows com OIDC para AWS: PR valida; `staging` e `main` publicam. | Execuções verdes no GitHub Actions dos quatro repositórios. | 2, 3, 4, 9, 10 | Parcial |
| F3-REPO-03 | `main` protegida, sem commits diretos. | Todos | Proteção da `main` da aplicação configurada na Fase 2. | Proteção da `main` sem push direto, force push ou deleção; `staging` sem force push ou deleção. | Configuração consultada pela API do GitHub e push direto rejeitado. | 1, 9, 14 | Parcial |
| F3-REPO-04 | Pull Request obrigatório para merge. | Todos | PR obrigatório na `main` da aplicação. | PR obrigatório de `staging` para `main`, com status checks quando os pipelines existirem. | Configuração consultada pela API do GitHub e PRs mesclados. | 1, 9, 14 | Parcial |
| F3-REPO-05 | Deploy automático das branches de homologação e produção. | Todos | Inexistente. | `staging` para homologação e `main` para produção. | Execuções de deploy disparadas por merge nas duas branches. | 3, 4, 9, 10, 14 | Pendente |

## Infraestrutura obrigatória

| ID | Requisito e critério verificável | Repositório | Baseline | Implementação prevista | Evidência exigida | Dias | Estado |
| --- | --- | --- | --- | --- | --- | --- | --- |
| F3-INF-01 | API Gateway para controle e roteamento. | K8S | Inexistente. | AWS API Gateway HTTP API. | Ver F3-AUTH-01. | 8 | Parcial |
| F3-INF-02 | Function Serverless para autenticação. | LAMBDA | Inexistente. | AWS Lambda Node.js 22 por ambiente, em subnets privadas. | Função publicada pelo pipeline e invocada pelo Gateway. | 7, 10 | Parcial |
| F3-INF-03 | Banco de dados gerenciado. | DB | PostgreSQL em StatefulSet no Kind. | Amazon RDS for PostgreSQL privado e criptografado, com schemas por ambiente. | Instância ativa, sem acesso público, conectada pela aplicação e pela Function. | 4 | Parcial |
| F3-INF-04 | Cluster Kubernetes com escalabilidade. | K8S, APP | HPA por CPU e memória no Kind. | Amazon EKS com node group, Cluster Autoscaler e HPA por CPU e memória. | Escala de pods e de nós observada sob carga. | 3, 9, 13 | Parcial |
| F3-INF-05 | Terraform para provisionamento. | K8S, DB, LAMBDA | Terraform do Kind e do PostgreSQL no Kubernetes. | Terraform com state remoto em S3 e execução pelos pipelines. | `plan` e `apply` nos pipelines; state remoto com lock. | 2, 3, 4, 8, 10, 12, 13 | Parcial |
| F3-INF-06 | Solução serverless para notificações, conforme o desafio. | APP, K8S | Mailpit local, SMTP e Twilio configuráveis. | Adapters Amazon SES e Amazon SNS com IRSA; Mailpit e fake local preservados. | E-mail e SMS reais em homologação para destinatários verificados; regras de canal testadas. | 11 | Pendente |

## Monitoramento e observabilidade

| ID | Requisito e critério verificável | Repositório | Baseline | Implementação prevista | Evidência exigida | Dias | Estado |
| --- | --- | --- | --- | --- | --- | --- | --- |
| F3-OBS-01 | Integração com Datadog ou New Relic. | APP, K8S, LAMBDA | Inexistente. | New Relic: agente PHP, `nri-bundle` e Metric Streams e logs via Firehose (Firehose negado pela SCP da conta; alternativa a decidir no Dia 12). | Entidades da aplicação, cluster, Lambda e Gateway visíveis no New Relic. | 12 | Pendente |
| F3-OBS-02 | Monitorar a latência das APIs. | APP, K8S | Inexistente. | APM e access logs do Gateway. | Latência p50, p95 e p99 no dashboard. | 12, 13 | Pendente |
| F3-OBS-03 | Monitorar o consumo de CPU e memória do Kubernetes. | K8S | Métricas apenas pelo Metrics Server. | `nri-bundle` com infraestrutura e kube-state-metrics. | CPU e memória de nós e pods no dashboard. | 12, 13 | Pendente |
| F3-OBS-04 | Monitorar healthchecks e uptime. | APP, K8S | `/up` e `/readyz` existentes. | Monitores Synthetics por ambiente. | Histórico de uptime e alerta de healthcheck. | 13 | Parcial |
| F3-OBS-05 | Alertas para falhas no processamento de ordens de serviço. | APP, K8S | Inexistente. | Evento `ServiceOrderProcessingFailed` e condição NRQL com destino de e-mail. | Alerta aberto por falha controlada e encerrado depois. | 12, 13 | Pendente |
| F3-OBS-06 | Logs estruturados em JSON com correlação entre requisições. | APP, LAMBDA, K8S | Logs de texto do Laravel. | Logs JSON com `correlation_id`, `trace.id` e `span.id`; propagação do `requestId` do Gateway. | Busca por `correlation_id` retornando Gateway, aplicação e trace da mesma requisição. | 12 | Pendente |
| F3-OBS-07 | Dashboard com o volume diário de ordens de serviço. | APP, K8S | Inexistente. | Evento `ServiceOrderOpened` e painel NRQL. | Painel com dados reais. | 12, 13 | Pendente |
| F3-OBS-08 | Dashboard com o tempo médio de execução por status (Diagnóstico, Execução e Finalização). | APP, K8S | Endpoint administrativo de tempo médio existente. | Evento `ServiceOrderStatusChanged` com a duração no status anterior e painel NRQL. | Painel com dados reais. | 12, 13 | Parcial |
| F3-OBS-09 | Dashboard com erros e falhas nas integrações. | APP, K8S, LAMBDA | Falhas de notificação registradas em log de texto. | Evento `IntegrationFailure`, métricas de SES, SNS, Lambda e Gateway. | Painel com falha controlada registrada. | 11, 12, 13 | Parcial |
| F3-OBS-10 | Logs e traces em execução demonstráveis. | APP, LAMBDA | Inexistente. | APM com distributed tracing e logs vinculados ao trace. | Trace distribuído aberto no New Relic com os logs correlacionados. | 12 | Pendente |

## Banco de dados

| ID | Requisito e critério verificável | Repositório | Baseline | Implementação prevista | Evidência exigida | Dias | Estado |
| --- | --- | --- | --- | --- | --- | --- | --- |
| F3-DB-01 | Justificativa formal da escolha do banco. | APP | Justificativa informal nas fases anteriores. | RFC do banco gerenciado e `docs/fase-3/database.md`. | Documento revisado. | 4, 5 | Concluído |
| F3-DB-02 | Ajustes no modelo relacional que garantam consistência e performance. | APP | 13 migrations com FKs e check constraints. | `customers.status`, índices compostos e revisão de constraints. | Migrations testadas; `EXPLAIN ANALYZE` antes e depois. | 5 | Concluído |
| F3-DB-03 | Diagramas ER com explicação dos relacionamentos. | APP | Diagramas DDD sem ER completo. | Diagrama ER em Mermaid e descrição de cada relacionamento. | Documento revisado e coerente com as migrations. | 5 | Concluído |

## Documentação da arquitetura

| ID | Requisito e critério verificável | Repositório | Baseline | Implementação prevista | Evidência exigida | Dias | Estado |
| --- | --- | --- | --- | --- | --- | --- | --- |
| F3-DOC-01 | Diagrama de Componentes com visão de nuvem, APIs, banco e monitoramento. | APP | Diagrama da Fase 2 com Kind. | `docs/fase-3/architecture.md` só com componentes implementados. | Diagrama revisado contra a infraestrutura ativa. | 14 | Pendente |
| F3-DOC-02 | Diagrama de Sequência dos fluxos de autenticação e de abertura de OS. | APP | Inexistente. | `docs/fase-3/sequence-diagrams.md`. | Diagramas coerentes com o fluxo validado ponta a ponta. | 10, 14 | Pendente |
| F3-DOC-03 | RFCs para decisões técnicas relevantes, incluindo nuvem, banco e estratégia de autenticação. | APP | Inexistente. | `docs/fase-3/rfcs/` com nuvem, infraestrutura compartilhada e custo, rede, banco e autenticação. | RFCs publicadas. | 2, 3, 4, 7 | Parcial |
| F3-DOC-04 | ADRs para decisões arquiteturais permanentes, incluindo padrão de comunicação e uso de HPA. | APP | Inexistente. | `docs/fase-3/adrs/` com HPA e Cluster Autoscaler e padrão de comunicação. | ADRs publicadas. | 3, 8 | Concluído |

## Entregáveis

| ID | Requisito e critério verificável | Repositório | Baseline | Implementação prevista | Evidência exigida | Dias | Estado |
| --- | --- | --- | --- | --- | --- | --- | --- |
| F3-ENT-01 | Cada repositório tem código, CI/CD e `README.md` claro. | Todos | README completo apenas na aplicação. | READMEs incrementais e revisão final. | Os quatro READMEs revisados. | 1 a 14 | Parcial |
| F3-ENT-02 | Dockerfiles quando aplicável. | APP, LAMBDA | Dockerfile da aplicação existente. | Dockerfile da aplicação com agente New Relic; Dockerfile de testes da Function. | Builds aprovados nos pipelines. | 7, 9, 12 | Parcial |
| F3-ENT-03 | Links para os deploys ativos. | Todos | Inexistente. | URLs dos Gateways de homologação e produção nos READMEs. | Links respondendo durante a avaliação. | 9, 10, 14 | Pendente |
| F3-ENT-04 | Cada README tem propósito, tecnologias, passos de execução e deploy, diagrama da arquitetura daquele repositório e link do Swagger/Postman. | Todos | README da aplicação com Swagger. | Seções padronizadas, diagrama por repositório e coleção Postman. | Os quatro READMEs revisados. | 10, 14 | Parcial |
| F3-ENT-05 | Vídeo no YouTube ou Vimeo, público ou não listado, com até 15 minutos, demonstrando autenticação com CPF, pipeline, deploy automatizado, APIs protegidas, dashboard ao vivo e logs e traces. | APP | Vídeo da Fase 2 publicado. | `docs/fase-3/video-script.md`, com gravação e publicação pelo usuário. | Link acessível e duração conferida. | 14 | Pendente |
| F3-ENT-06 | PDF único com links dos quatro repositórios, do vídeo e das documentações. | APP | PDF da Fase 2 publicado. | `docs/fase-3/final-delivery.html` e `.pdf`. | PDF gerado com links acessíveis anonimamente. | 14 | Pendente |
| F3-ENT-07 | Confirmação de `soat-architecture` adicionado a todos os repositórios. | Todos | Adicionado ao repositório da aplicação na Fase 2. | Convite nos três repositórios novos e conferência final. | Colaborador confirmado pela API do GitHub nos quatro repositórios. | 1, 14 | Concluído |

## Preservação das Fases 1 e 2

| ID | Critério | Evidência exigida | Dias | Estado |
| --- | --- | --- | --- | --- |
| F3-REG-01 | Comportamentos válidos das Fases 1 e 2 preservados, exceto a substituição autorizada do token de acompanhamento pelo JWT nas rotas do cliente. | Suítes de Domínio e de integração aprovadas em PostgreSQL ao fim de cada dia. | 1 a 14 | Baseline presente |
| F3-REG-02 | Cobertura real mínima de 80% nos domínios críticos. | Relatórios PHPUnit/PCOV da aplicação e cobertura da Function. | 1 a 14 | Baseline presente |
| F3-REG-03 | Nenhum segredo versionado e dependências sem advisories conhecidas na entrega. | Verificação de arquivos rastreados, `composer audit`, `npm audit` e scan do ECR. | 1 a 14 | Baseline presente |
