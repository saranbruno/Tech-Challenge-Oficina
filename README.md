# Tech-Challenge-Oficina

Back-end do Sistema Integrado de Atendimento e Execucao de Servicos para uma oficina mecanica.

Autor: Bruno da Silva Saran.

## Fase 3

A Fase 3 eleva a aplicacao a operacao corporativa na AWS: API Gateway, Function Serverless de autenticacao por CPF ou CNPJ, banco PostgreSQL gerenciado no Amazon RDS, cluster Amazon EKS com escalabilidade de pods e de nos, Terraform, notificacoes por Amazon SES e Amazon SNS e observabilidade no New Relic. O trabalho segue um roadmap de 14 dias, iniciado em 2026-12-14, e a [matriz de requisitos da Fase 3](docs/requirements-phase-3.md) relaciona cada exigencia do enunciado com repositorio, implementacao, evidencia e dias responsaveis.

O projeto passa a ser organizado em quatro repositorios, cada um com CI/CD e deploy automatico: `staging` e a branch de trabalho da fase, recebe os commits diretamente e publica em homologacao; `main` publica em producao, e protegida e recebe alteracoes somente por Pull Request de `staging`. Nenhuma das duas aceita force push ou delecao.

| Repositorio | Responsabilidade |
| --- | --- |
| [`saranbruno/Tech-Challenge-Oficina`](https://github.com/saranbruno/Tech-Challenge-Oficina) (este) | Aplicacao principal executando em Kubernetes |
| [`saranbruno/tech-challenge-oficina-lambda-auth`](https://github.com/saranbruno/tech-challenge-oficina-lambda-auth) | Function Serverless de autenticacao |
| [`saranbruno/tech-challenge-oficina-infra-k8s`](https://github.com/saranbruno/tech-challenge-oficina-infra-k8s) | Infraestrutura Kubernetes (Terraform) |
| [`saranbruno/tech-challenge-oficina-infra-db`](https://github.com/saranbruno/tech-challenge-oficina-infra-db) | Infraestrutura do banco de dados gerenciado (Terraform) |

Os links dos deploys ativos e das documentacoes arquiteturais sao adicionados conforme cada etapa e publicada. Os artefatos das Fases 1 e 2 permanecem preservados.

Documentacao da Fase 3 publicada: [RFCs](docs/fase-3/rfcs/README.md), [ADRs](docs/fase-3/adrs/README.md) e [banco de dados](docs/fase-3/database.md) (justificativa, diagrama ER, relacionamentos, constraints e `EXPLAIN ANALYZE` dos indices).

A conexao `pgsql` le o schema em `DB_SCHEMA` (padrao `public`). Na AWS, cada ambiente usa o seu schema (`homolog` ou `production`) no RDS compartilhado, com role propria criada pelo repositorio `tech-challenge-oficina-infra-db`.

## Fase 2

A evolucao da Fase 2 ocorre na branch `fase-2` em um roadmap de 30 dias, preservando os comportamentos validos da Fase 1. A [matriz de requisitos](docs/requirements-phase-2.md) relaciona cada requisito consolidado com criterio verificavel, implementacao, teste, evidencia e dias responsaveis. O acompanhamento operacional permanece em `docs/project-progress.md`.

O Dia 1 registrou a baseline reproduzivel. A matriz em `docs/requirements-phase-2.md` e as evidencias em `docs/fase-2/evidence/` registram os resultados publicados; `docs/project-progress.md` e um roteiro operacional local, ignorado pelo Git. Os comandos de validacao usam PostgreSQL real, e os arquivos de cobertura nao sao versionados. O lockfile inclui as correcoes de seguranca revisadas em `docs/vulnerability-report.md`.

## Tecnologias

- PHP 8.5.8
- Laravel Framework 13.46.0
- Composer 2.10.2
- PostgreSQL 18.4
- Docker e Docker Compose
- PHPUnit 12

## Requisitos

- Docker 29 ou compativel
- Docker Compose 5 ou compativel

PHP e Composer locais nao sao necessarios para a execucao via Docker.

O `Dockerfile` unico e reutilizavel no Docker Compose, Kind e CI. A imagem instala `pdo_pgsql` e PCOV, gera o autoload otimizado, declara metadados OCI, executa como o usuario nao privilegiado `app` e verifica `/up` por healthcheck. O contexto de build ignora dependencias instaladas, artefatos de cobertura, logs, caches, arquivos `.env` e os diretorios `infra` e `k8s`, incluindo estados Terraform e Secrets locais; segredos entram somente pela configuracao do ambiente.

## Configuracao

Crie o arquivo de ambiente e substitua os valores locais de senha:

```bash
cp .env.example .env
```

As portas padrao deste projeto sao `8081` para a aplicacao e `5433` para o PostgreSQL. Elas podem ser alteradas em `.env` por meio de `APP_PORT` e `DB_FORWARD_PORT`.

Construa a imagem e gere a chave da aplicacao sem tentar escrever no arquivo montado somente para leitura:

```bash
docker compose build
docker compose run --rm --no-deps app php artisan key:generate --show
```

Copie a chave exibida para `APP_KEY` no arquivo `.env`. Gere o segredo JWT:

```bash
docker compose run --rm --no-deps app php artisan jwt:secret --show
```

Copie o segredo exibido para `JWT_SECRET`. Antes de iniciar os servicos, configure `DB_PASSWORD`, `ADMIN_PASSWORD` e `SERVICE_ORDER_WEBHOOK_SECRET` com valores privados fortes; nao use `change_me`. Gere cada valor com `openssl rand -hex 32`, se precisar. Nunca versione o arquivo `.env` nem compartilhe as saidas desses comandos. As variaveis `JWT_TTL` e `JWT_REFRESH_TTL` representam minutos.

O webhook `POST /api/webhooks/service-orders/budget-decision` exige o cabecalho `X-Webhook-Signature` no formato `sha256=<hexadecimal>`. O valor e calculado com HMAC-SHA256 sobre o corpo JSON bruto usando `SERVICE_ORDER_WEBHOOK_SECRET`. O payload possui `service_order_id`, `decision` (`approved` ou `rejected`) e `occurred_at`; a janela opcional e configurada por `SERVICE_ORDER_WEBHOOK_TIMESTAMP_TOLERANCE_SECONDS`.

## Execucao

```bash
docker compose up -d
docker compose exec app php artisan migrate
docker compose exec app php artisan db:seed
```

A aplicacao fica disponivel em `http://localhost:8081` com a configuracao padrao.

O Compose inicia a API somente depois de PostgreSQL e Mailpit estarem saudaveis. A API tambem possui healthcheck em `/up`; o arquivo `.env` e montado no container somente para leitura. O PostgreSQL usa o volume `postgres_data`, o Mailpit fica disponivel em `http://localhost:8025` e o SMS local usa o adapter de log configurado no `.env.example`.

Os manifestos Kubernetes usam `k8s/base` como base e os overlays `k8s/overlays/local` e `k8s/overlays/ci` para separar configuracoes. ConfigMap e Secret sao consumidos por `envFrom`; os valores versionados sao ficticios e devem ser substituidos por Secrets efemeros ou por um mecanismo seguro no ambiente de execucao. O arquivo `k8s/secret.env.example` serve somente como referencia de nomes, e arquivos locais de segredo sao ignorados pelo Git.

O Terraform provisiona clusters Kind por meio do modulo compartilhado em `infra/modules/kind-cluster`. Na primeira instalacao, aplique o modulo do cluster antes do plano completo para criar o kubeconfig usado pelo provider Kubernetes. Os comandos exatos para os ambientes local persistente e CI efemero estao em [Terraform e Kind](docs/infrastructure.md#terraform-e-kind). O runner hospedado cria e destroi seu proprio cluster; ele nao acessa o cluster desta maquina.

O módulo `infra/modules/postgresql` provisiona o PostgreSQL dentro do Kubernetes com Secret sensível, Service interno, StatefulSet, probes e PVC. A aplicação usa o Service `postgres` e as credenciais fornecidas pelo ambiente; nenhum banco Kubernetes é exposto diretamente no host.

O modulo `infra/modules/metrics-server` instala o Metrics Server 0.9.0 nos dois ambientes Kind. O HPA `autoscaling/v2` em `k8s/base/app-hpa.yaml` controla de 1 a 4 replicas da API, com alvos simultaneos de 70% de CPU e 80% de memoria sobre os requests. A reducao usa estabilizacao de 300 segundos. Os comandos de instalacao, observacao e os limites dessa configuracao estao em [docs/infrastructure.md](docs/infrastructure.md#metrics-server-e-hpa).

### Deploy local completo no Kind

Com Python 3, Docker, Terraform, Kind e kubectl no `PATH`:

```bash
python3 scripts/k8s-local.py up
python3 scripts/k8s-local.py status
python3 scripts/k8s-local.py access
```

Swagger em `http://127.0.0.1:8082/docs` enquanto o ultimo comando estiver ativo. Para Mailpit, execute em outro terminal `python3 scripts/k8s-local.py access --service mailpit` e acesse `http://127.0.0.1:8026`. O fluxo provisiona cluster/banco, gera Secrets privados, constroi e carrega a imagem, executa migrations, aguarda rollouts e valida HTTP. Estado e chaves permanecem em `.local/k8s/local`, fora do Git e do build. O cluster existente dos dias anteriores e preservado. Seed, logs, ambientes temporarios e destruicao estao documentados em [deploy local automatizado](docs/infrastructure.md#deploy-local-automatizado-dia-23).

Consulte o estado dos containers:

```bash
docker compose ps
```

## Testes

Os testes de integracao usam PostgreSQL; a configuracao da base de testes fica em `phpunit.integration.xml`.

```bash
docker compose exec app php artisan test
```

A imagem inclui PCOV 1.0.12 para medir a cobertura real das classes criticas do dominio. A configuracao `phpunit.domain.xml` delimita explicitamente CPF/CNPJ, placa, estoque, valor monetario, orcamento, snapshots, transicoes da OS e tempo medio.

```bash
docker compose exec app ./vendor/bin/phpunit -c phpunit.domain.xml --coverage-text --coverage-clover build/coverage-domain.xml
```

Os resultados e a cobertura medidos em cada etapa ficam registrados em `docs/project-progress.md`. O relatorio Clover e gerado localmente em `build/coverage-domain.xml` e nao e versionado.

A validacao integrada usa PostgreSQL e executa testes unitarios e todos os Feature Tests, incluindo um fluxo completo da OS pela API:

```bash
docker compose exec app ./vendor/bin/phpunit -c phpunit.integration.xml --coverage-text --coverage-clover build/coverage-integration.xml
```

As suites de dominio e integracao devem ser executadas no container com PostgreSQL; os numeros observados por etapa ficam registrados no progresso do projeto. O teste opt-in do Mailpit e pulado no modo padrao. Os relatorios Clover sao gerados localmente em `build/coverage-domain.xml` e `build/coverage-integration.xml` e nao sao versionados.

## Encerramento

```bash
docker compose down
```

Para remover tambem o volume local do banco:

```bash
docker compose down -v
```

## Analise de vulnerabilidades

Em 2026-10-10, a revisao do Dia 28 repetiu Semgrep 1.89.0 e `composer audit --locked` no estado atual. A revisao anterior corrigiu quatro avisos com atualizacoes de Laravel, CommonMark e Flysystem. A imagem com esse lockfile passou nos testes e no deploy remoto do Dia 26.

- Relatorio tecnico: `docs/vulnerability-report.md`
- Semgrep: 114 regras em 287 arquivos, zero achados; oito arquivos tiveram analise parcial e duas regras excederam o tempo no PDF historico
- Composer: nenhum aviso de vulnerabilidade ou pacote abandonado na auditoria atual

Os resultados nao substituem revisao manual e testes de comportamento.

## E-mail e Mailpit

O Compose inicia o Mailpit `v1.30.6` para desenvolvimento local, com SMTP em `localhost:1025` e interface web em `http://localhost:8025`. O adapter `LaravelEmailNotificationSender` envia a mensagem de status usando `NOTIFICATION_MAILER` e o template `resources/views/mail/service-order-status.blade.php`.

O `.env.example` usa SMTP apontando para `mailpit`. Em producao, configure `MAIL_MAILER`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_SCHEME`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS` e `MAIL_FROM_NAME` por variaveis de ambiente ou Secrets. Nenhuma credencial real deve ser versionada. O teste Mailpit real e opt-in com `MAILPIT_INTEGRATION_TEST=true`; a suite padrao usa `Mail::fake`.

## PostgreSQL

PostgreSQL foi escolhido como banco unico da aplicacao e dos testes de integracao por oferecer integridade relacional, transacoes ACID, constraints, controle de concorrencia, representacao monetaria exata e suporte consistente a consultas agregadas.

## Arquitetura

O monolito utiliza DDD pragmatico com as camadas de Dominio, Aplicacao, Infraestrutura e Interface HTTP. As regras de dependencia e as convencoes estao descritas em `docs/architecture.md`.

```mermaid
flowchart LR
    HTTP["Interface HTTP: rotas, controllers e validacao"] --> APP["Aplicacao: casos de uso, DTOs e contratos"]
    APP --> DOMAIN["Dominio: entidades, valores e regras"]
    INFRA["Infraestrutura: adapters Eloquent, JWT, e-mail e SMS"] -. "implementa contratos" .-> APP
    BOOT["Container Laravel"] -. "conecta implementacoes" .-> INFRA
    INFRA --> PG["PostgreSQL"]
    INFRA --> MAIL["Mailpit local ou SMTP configurado"]
    INFRA --> SMS["Log local ou Twilio configurado"]
```

As setas internas representam dependencias de codigo. Persistencia e notificacoes chegam aos casos de uso por contratos; o Dominio permanece independente dos adapters.

A documentacao do dominio inclui a [Linguagem Ubiqua](docs/ddd/ubiquitous-language.md), os [diagramas DDD](docs/ddd/diagrams.md) de Contexto Estrategico, Agregados, Classes de Dominio e Sequencia dos fluxos principais e o [Event Storming](docs/ddd/event-storming.md) da Ordem de Servico e da gestao de estoque.

As rotas administrativas e do cliente estao separadas sob `/api/admin` e `/api/client`. Os CRUDs implementados usam casos de uso independentes do transporte HTTP e persistencia Eloquent implementada na camada de Infraestrutura.

## Infraestrutura local e do runner

```mermaid
flowchart TB
    subgraph COMPOSE["Docker Compose: desenvolvimento"]
        CA["API Laravel"] --> CP["PostgreSQL com volume"]
        CA --> CM["Mailpit"]
    end
    subgraph LOCAL["Kind local persistente"]
        LB["Build Docker local"] --> LK["Deployment API"]
        LT["Terraform"] --> LP
        LT --> LM
        LK --> LP["PostgreSQL StatefulSet e PVC"]
        LM["Metrics Server"] --> LH["HPA por CPU e memoria"]
        LH --> LK
    end
    subgraph RUNNER["GitHub Actions: runner hospedado"]
        RT["Terraform"] --> RP
        RT --> RM
        RK["Deployment API"]
        RK --> RP["PostgreSQL StatefulSet e PVC"]
        RM["Metrics Server"] --> RH["HPA por CPU e memoria"]
        RH --> RK
        CLEAN["terraform destroy em always"] --> RK
    end
    GHCR["GHCR publico: imagem SHA"] --> RK
```

Compose e Kind sao alternativas de execucao local. No Kind, ConfigMap e Secrets fornecem configuracao, Services conectam os pods e probes verificam `/up`. O ambiente local preserva seu estado; a CD destroi o ambiente temporario mesmo depois de falhas. O HPA controla de uma a quatro replicas da API, com requests de 100m de CPU e 256Mi de memoria. A carga do Dia 27 comprovou subida de uma para quatro replicas e retorno a uma; o PostgreSQL preservou dados apos recriar seu pod.

## CI/CD e GHCR

O push para `fase-2` dispara a entrega continua; a CI tambem executa em pull requests e push para `main`. O fluxo reutiliza os workflows de validacao e publicacao, usa permissoes minimas e gera credenciais efemeras mascaradas no runner.

```mermaid
flowchart LR
    START["Push fase-2 ou execucao manual"] --> CI["CI: testes PostgreSQL, cobertura, lints, audit e build"]
    CI --> IMAGE["Publicar imagem GHCR com SHA"]
    IMAGE --> KIND["Terraform: bootstrap Kind e apply completo"]
    KIND --> CONFIG["ConfigMap, Secrets e manifestos"]
    CONFIG --> MIGRATE["Job de migrations"]
    MIGRATE --> API["Rollout API e Mailpit"]
    API --> SMOKE["Smoke API, Swagger, OpenAPI e Mailpit"]
    SMOKE --> EVIDENCE["Coletar e publicar evidencias em always"]
    EVIDENCE --> DESTROY["Destruir Kind temporario em always"]
    KIND -. "apos falha posterior" .-> EVIDENCE
    MIGRATE -. "apos falha" .-> EVIDENCE
    API -. "apos falha" .-> EVIDENCE
```

A [execucao validada do Dia 26](https://github.com/saranbruno/Tech-Challenge-Oficina/actions/runs/38092377887) completou o fluxo, incluindo quatro smoke tests HTTP 200 e destruicao dos 15 recursos Terraform. O download anonimo da imagem e o SHA implantado foram conferidos. A politica de tags, rollback e configuracao dos workflows esta em [CI/CD](docs/ci-cd.md); os resultados e limites estao nas [evidencias do Dia 26](docs/fase-2/evidence/day26-cd-kind.md). Os Dias 24 e 25 mantem fechamento separado, incluindo a verificacao de protecao de branch.

## OpenAPI e Swagger UI

A [especificacao OpenAPI 3.1](docs/openapi.yaml) documenta as 40 operacoes HTTP, incluindo autenticacao, parametros, requests, responses, erros, exemplos e os sete estados atuais da OS. O [Swagger UI 5.32.1](http://localhost:8081/docs) fica disponivel depois que o ambiente Docker inicia. O [documento bruto servido](http://localhost:8081/docs/openapi.yaml) tambem pode ser consultado nesse ambiente.

Valide o contrato localmente com:

```bash
npx --yes @redocly/cli lint docs/openapi.yaml
```

## Autenticacao JWT

A API administrativa utiliza `php-open-source-saver/jwt-auth` 2.9.2 com algoritmo HS256 e segredo obtido de `JWT_SECRET`.

O administrador inicial e criado pelo seeder com nome e e-mail configuraveis. Os valores padrao de identidade sao `Administrator` e `dev@email.com`; a senha e obrigatoriamente lida de `ADMIN_PASSWORD`.

```bash
docker compose exec app php artisan db:seed
```

Endpoints disponiveis:

- `POST /api/admin/auth/login`: recebe `email` e `password` e emite o JWT.
- `POST /api/admin/auth/refresh`: recebe o JWT anterior no header Bearer e emite um novo token dentro da janela de renovacao.
- `GET /api/admin/auth/me`: valida o JWT e retorna os dados minimos do administrador.

O refresh usa o proprio JWT anterior. Depois do prazo de acesso ele nao autentica rotas protegidas, mas pode ser enviado ao endpoint de refresh enquanto estiver dentro de `JWT_REFRESH_TTL`.

As rotas `/api/client/*` usam outro token: o JWT RS256 do cliente, emitido pela Function de autenticacao a partir do CPF ou CNPJ. A aplicacao busca a chave publica no JWKS configurado em `CUSTOMER_JWT_JWKS_URL`, mantem o JWKS em cache, exige `iss` e `aud` iguais a `CUSTOMER_JWT_ISSUER` e `CUSTOMER_JWT_AUDIENCE`, resolve o cliente pelo `sub` e exige status `active`. Token ausente ou invalido e cliente inexistente ou inativo recebem a mesma resposta `401 invalid_token`; sem JWKS disponivel ou sem configuracao, a resposta e `503 authentication_unavailable`. O modelo completo esta em [`docs/fase-3/security.md`](docs/fase-3/security.md).

## Clientes

O cadastro minimo possui `name` e `document`. Os campos `email` e `phone` sao opcionais e podem estar ambos ausentes; nao existe `notification_channel`. E-mails sao normalizados em letras minusculas, e telefones sao armazenados no formato internacional E.164, com `+55` aplicado a numeros brasileiros informados sem codigo do pais. Contatos nao identificam o cliente e podem se repetir; o documento permanece unico.

O nucleo de notificacoes aplica melhor esforco a todos os contatos disponiveis: tenta e-mail quando existe e-mail, SMS quando existe telefone e ambos quando os dois existem. Falhas sao isoladas e registradas sem destinatario ou conteudo sensivel. O e-mail usa Mailpit local ou SMTP por configuracao; o SMS usa adapter de log local/CI ou Twilio por configuracao externa, com limite de 160 caracteres. A notificacao e acionada depois das transicoes persistidas da OS. A politica detalhada esta em `docs/notifications.md`.

CPF e CNPJ podem ser enviados com ou sem pontuacao, sao normalizados para somente digitos e validados pelos digitos verificadores antes da persistencia. O PostgreSQL tambem impede documentos duplicados, aceita somente digitos com 11 posicoes para CPF e 14 para CNPJ e protege o formato persistido do telefone.

Todo cliente tem `status` `active` ou `inactive`. O cliente nasce ativo; o `PUT` aceita `status` para inativar ou reativar e mantem o status atual quando o campo e omitido. Cliente inativo continua com cadastro, veiculos e OS preservados, mas nao obtem JWT na Function de autenticacao da Fase 3. O PostgreSQL restringe os valores por check constraint.

Todos os endpoints exigem JWT administrativo:

- `GET /api/admin/customers`
- `POST /api/admin/customers`
- `GET /api/admin/customers/{customer}`
- `PUT /api/admin/customers/{customer}`
- `DELETE /api/admin/customers/{customer}`

## Veiculos

Cada veiculo pertence obrigatoriamente a um cliente e possui placa, marca, modelo e ano. A placa aceita os formatos brasileiros antigo e Mercosul, pode ser enviada com separadores e letras minusculas e e persistida com sete caracteres alfanumericos em maiusculas. A aplicacao e o PostgreSQL impedem placas duplicadas, e a chave estrangeira protege o vinculo com o cliente.

Todos os endpoints exigem JWT administrativo:

- `GET /api/admin/vehicles`
- `POST /api/admin/vehicles`
- `GET /api/admin/vehicles/{vehicle}`
- `PUT /api/admin/vehicles/{vehicle}`
- `DELETE /api/admin/vehicles/{vehicle}`

## Servicos

O catalogo de servicos possui somente `name` e `unit_price`. O valor unitario e informado e persistido como um numero inteiro de centavos, sem `float`, e nao pode ser negativo. A quantidade de um servico e definida no item da ordem de servico, sem fazer parte do catalogo.

Todos os endpoints exigem JWT administrativo:

- `GET /api/admin/services`
- `POST /api/admin/services`
- `GET /api/admin/services/{service}`
- `PUT /api/admin/services/{service}`
- `DELETE /api/admin/services/{service}`

## Pecas, insumos e estoque

Pecas e insumos compartilham o catalogo `inventory-items` e sao diferenciados por `type`, com os valores `part` e `supply`. Cada item possui nome, valor unitario inteiro em centavos e quantidade disponivel inteira nao negativa. O PostgreSQL reforca os tipos e limites estruturais.

O saldo inicial positivo gera uma movimentacao `initial_stock`. Ajustes posteriores usam uma acao explicita, executada em transacao com bloqueio da linha, e geram `manual_adjustment` com saldo anterior, variacao, saldo resultante e administrador responsavel. O CRUD comum nao aceita alterar o saldo. Itens com movimentacoes nao podem ser excluidos, preservando o historico.

Na aprovacao do orcamento, a OS e todos os itens solicitados sao bloqueados em uma unica transacao. O sistema valida todos os saldos antes de alterar qualquer item, baixa as quantidades e registra uma movimentacao `service_order_consumption` vinculada a OS. Estoque insuficiente retorna conflito e desfaz toda a operacao. A transicao de estado e a restricao unica das movimentacoes impedem baixa duplicada.

Todos os endpoints exigem JWT administrativo:

- `GET /api/admin/inventory-items`
- `POST /api/admin/inventory-items`
- `GET /api/admin/inventory-items/{inventoryItem}`
- `PUT /api/admin/inventory-items/{inventoryItem}`
- `PUT /api/admin/inventory-items/{inventoryItem}/stock`
- `GET /api/admin/inventory-items/{inventoryItem}/movements`
- `DELETE /api/admin/inventory-items/{inventoryItem}`

## Ordem de Servico

O nucleo da Ordem de Servico relaciona obrigatoriamente cliente e veiculo e inicia em `received`. O fluxo principal permitido e `received`, `in_diagnosis`, `awaiting_approval`, `in_execution`, `finalized` e `delivered`. O estado terminal `cancelled` pode ser alcancado somente antes do inicio da execucao, a partir de `received`, `in_diagnosis` ou `awaiting_approval`.

As mudancas usam operacoes explicitas do dominio e registram os instantes do ciclo de vida. Nao existe alteracao generica de status.

O inicio do diagnostico aceita somente uma OS em `received`, altera automaticamente seu estado para `in_diagnosis` e persiste `diagnosis_started_at`. Repeticoes ou chamadas em outro estado retornam conflito sem substituir o primeiro instante.

A conclusao do diagnostico exige uma OS em `in_diagnosis` com ao menos um servico associado. A acao preserva a composicao e os snapshots calculados na criacao, altera automaticamente para `awaiting_approval` e persiste `awaiting_approval_at`. O orcamento passa a estar disponivel pela resposta da API, sem notificacao externa.

A criacao identifica o cliente por CPF ou CNPJ normalizado, confirma que o veiculo pertence a esse cliente e exige ao menos um servico. Pecas e insumos sao opcionais e podem ser associados com quantidades inteiras positivas. O servidor captura os valores unitarios do catalogo como snapshots, calcula cada subtotal e o total geral em centavos e persiste toda a composicao em transacao. O campo `total_amount` enviado pelo consumidor nao e usado como fonte de verdade.

Alteracoes posteriores nos catalogos nao modificam os valores registrados na OS. A criacao nao altera o saldo dos itens; a baixa ocorre atomicamente quando a aprovacao faz a OS entrar em `in_execution`.

O webhook de decisao aplica `approved` de `awaiting_approval` para `in_execution`, com baixa atomica do estoque, ou `rejected` diretamente para `cancelled`, sem alterar estoque. A mesma decisao repetida e idempotente; uma decisao conflitante retorna conflito.

A listagem administrativa funciona como fila operacional: retorna somente OS em `in_execution`, `awaiting_approval`, `in_diagnosis` e `received`, nessa prioridade e com as mais antigas primeiro dentro de cada status. OS finalizadas, entregues e canceladas continuam disponiveis no detalhamento e nao sao excluidas fisicamente.

As operacoes administrativas exigem o JWT administrativo. As operacoes do cliente exigem o JWT do cliente e atuam somente sobre as OS do proprio cliente; o webhook usa HMAC. Rotas do ciclo da OS:

- `POST /api/admin/service-orders`
- `GET /api/admin/service-orders`
- `GET /api/admin/service-orders/{serviceOrder}`
- `GET /api/admin/service-orders/{serviceOrder}/status`
- `GET /api/admin/service-orders-metrics/execution-time`
- `POST /api/admin/service-orders/{serviceOrder}/diagnosis/start`
- `POST /api/admin/service-orders/{serviceOrder}/diagnosis/complete`
- `POST /api/admin/service-orders/{serviceOrder}/additional-repairs`
- `POST /api/admin/service-orders/{serviceOrder}/finalize`
- `POST /api/admin/service-orders/{serviceOrder}/deliver`
- `GET /api/client/service-orders/{serviceOrder}`
- `GET /api/client/service-orders/{serviceOrder}/status`
- `POST /api/client/service-orders/{serviceOrder}/approve`
- `POST /api/admin/service-orders/{serviceOrder}/cancel`
- `POST /api/webhooks/service-orders/budget-decision`

O cliente acompanha a OS em `GET /api/client/service-orders/{serviceOrder}` com o JWT do cliente. Uma OS de outro cliente e uma OS inexistente recebem a mesma resposta 404, e a resposta nao expoe identificadores do cliente ou veiculo. Na Fase 3 o token de acompanhamento das fases anteriores deixou de ser aceito nas rotas do cliente; a criacao administrativa ainda o devolve uma unica vez, e somente o hash e persistido.

A consulta dedicada de status administrativa exige o JWT administrativo e a do cliente exige o JWT do cliente. Ambas retornam somente `service_order_id`, `status`, `status_label` e `last_transition_at`; o detalhamento completo permanece em endpoint separado.

Reparos adicionais podem incluir novos servicos somente em `awaiting_approval`, preservando snapshots e recalculando o total. A aprovacao explicita inicia `in_execution` e consome o estoque associado de forma transacional. O cancelamento e permitido somente em `received`, `in_diagnosis` ou `awaiting_approval`.

A finalizacao aceita somente uma OS em `in_execution`, altera para `finalized` e registra `finalized_at`. A entrega aceita somente uma OS em `finalized`, altera para `delivered` e registra `delivered_at`. Listagem e detalhamento administrativos apresentam a composicao e os instantes persistidos, sem disponibilizar edicao generica de status.

O monitoramento administrativo considera somente OS em `delivered` com todos os instantes do fluxo principal. A duracao completa vai de `received_at` a `delivered_at`; o tempo de cada status e o intervalo ate a transicao seguinte. As medias sao retornadas em segundos, arredondadas para o inteiro mais proximo, junto da quantidade de ordens elegiveis. Os filtros opcionais `delivered_from`, `delivered_to` e `service_id` selecionam o periodo de entrega e o tipo de servico; sem filtros, o resultado e geral. Quando nao ha ordens elegiveis, as medias sao `null`.

## Progresso

O acompanhamento operacional local das etapas esta em `docs/project-progress.md`, ignorado pelo Git. A [matriz de requisitos](docs/requirements-phase-2.md) e as [evidencias publicadas](docs/fase-2/evidence/) preservam os resultados verificaveis no repositorio.

Os workflows de integracao e entrega estao descritos em [docs/ci-cd.md](docs/ci-cd.md), a infraestrutura local e Kubernetes em [docs/infrastructure.md](docs/infrastructure.md), e a politica de notificacoes em [docs/notifications.md](docs/notifications.md).

## Entrega final

Os artefatos finais da Fase 1 permanecem em [docs/final-delivery.pdf](docs/final-delivery.pdf) e `docs/final-delivery.html`. A Fase 2 possui [documento HTML](docs/fase-2/final-delivery.html), [PDF com arquitetura incorporada](docs/fase-2/final-delivery.pdf), [roteiro de demonstracao](docs/fase-2/video-script.md) e [instrucoes dos artefatos](docs/fase-2/README.md).

O [video de demonstracao da Fase 2](https://youtu.be/NPmlpuqKr4Y) esta publicado no YouTube, com duracao de 3 minutos e 53 segundos, dentro do limite de 15 minutos. O link tambem consta no relatorio HTML e no PDF. A [auditoria final](docs/fase-2/evidence/day30-final-audit.md) registra as verificacoes e as condicoes restantes para o encerramento.

A documentacao DDD indicada na entrega esta reunida em [docs/ddd](docs/ddd), com Linguagem Ubiqua, diagramas e Event Storming alinhados ao codigo implementado.
