# Segurança — Fase 3

Este documento descreve o modelo de autenticação e autorização da aplicação na Fase 3. Ele é atualizado a cada etapa. A Function de autenticação está implementada e testada no repositório `tech-challenge-oficina-lambda-auth` (Dia 7), ainda sem deploy na AWS (Dia 10); o HTTP API de homologação foi criado no Dia 8, e o JWT Authorizer é ativado quando a Function publicar a descoberta OpenID no próprio HTTP API (Dia 10). A estratégia completa está na RFC-005 e a borda no ADR-002.

## Mecanismos por superfície

| Superfície | Quem chama | Mecanismo | Onde é validado |
| --- | --- | --- | --- |
| `/api/admin/*` | Administrador da oficina | JWT HS256 emitido por `POST /api/admin/auth/login` (`php-open-source-saver/jwt-auth`) | Aplicação, guard `api` |
| `/api/client/*` | Cliente da oficina | JWT RS256 emitido pela Function de autenticação a partir do CPF ou CNPJ | API Gateway (JWT Authorizer, Dia 8) e aplicação (middleware `AuthenticateCustomerToken`) |
| `/api/webhooks/*` | Sistema externo de decisão de orçamento | HMAC-SHA256 do corpo bruto em `X-Webhook-Signature` | Aplicação, middleware `VerifyServiceOrderWebhookSignature` |

Os mecanismos não se misturam: o JWT do cliente é recusado nas rotas administrativas (o guard administrativo exige HS256 com o segredo da aplicação) e o JWT administrativo é recusado nas rotas do cliente (o algoritmo exigido é RS256).

## Fluxo do cliente

```mermaid
sequenceDiagram
    autonumber
    actor Cliente
    participant Function as Function de autenticação
    participant App as Aplicação
    participant JWKS as JWKS do emissor
    participant DB as PostgreSQL

    Cliente->>Function: POST /auth com CPF ou CNPJ
    Function-->>Cliente: JWT RS256 (sub = id do cliente, kid)
    Cliente->>App: GET /api/client/service-orders/{id} com Bearer
    App->>JWKS: GET jwks.json (somente sem cache ou kid novo)
    JWKS-->>App: chaves públicas RSA
    App->>App: assinatura, alg, kid, iss, aud, exp, nbf e iat
    App->>DB: cliente do sub existe e está active?
    App->>DB: OS {id} pertence ao cliente?
    App-->>Cliente: 200 com a OS, 401 genérico ou 404
```

A Function publica o JWKS em `/.well-known/jwks.json` e a descoberta OpenID em `/.well-known/openid-configuration`; na AWS elas ficam atrás do API Gateway do ambiente (Dias 8 e 10). Nos testes, um par de chaves RSA gerado no processo assina os tokens e o JWKS é servido por `Http::fake`.

## Validação do JWT do cliente na aplicação

Implementada em `app/Infrastructure/Auth/JwksCustomerTokenVerifier.php`, atrás do contrato `CustomerTokenVerifier` da Aplicação, com `lcobucci/jwt` 5.7:

- algoritmo fixo RS256, lido do cabeçalho antes de qualquer verificação; `alg: none`, HS256 (inclusive assinado com a chave pública como segredo) e outros algoritmos são recusados;
- `kid` obrigatório e presente no JWKS; chave desconhecida é recusada;
- assinatura verificada com a chave pública do `kid`;
- `iss` igual a `CUSTOMER_JWT_ISSUER` e `aud` contendo `CUSTOMER_JWT_AUDIENCE`;
- `exp` obrigatório; `exp`, `nbf` e `iat` avaliados com tolerância de `CUSTOMER_JWT_LEEWAY_SECONDS` (padrão 30 s);
- `sub` numérico, sem zero à esquerda, interpretado como id do cliente;
- o caso de uso `AuthenticateCustomer` carrega o cliente pelo `sub` e exige `status = active` a cada requisição, o que torna a inativação efetiva imediatamente, mesmo com token ainda dentro do prazo.

Token ausente, malformado, expirado, ainda não válido, de outro emissor ou audiência, com assinatura inválida, de cliente inexistente ou de cliente inativo recebem a mesma resposta: `401`, `WWW-Authenticate: Bearer` e `{"error":{"code":"invalid_token","message":"Token do cliente ausente ou invalido."}}`. Assim a resposta não revela se o cliente existe ou está inativo.

## JWKS e cache

`HttpJwksKeySet` busca o JWKS em `CUSTOMER_JWT_JWKS_URL` e guarda as chaves no cache padrão da aplicação:

- somente chaves `kty = RSA` com `kid`, `use` ausente ou `sig`, `alg` ausente ou `RS256` e módulo de pelo menos 2048 bits são aceitas; as demais entradas são ignoradas;
- a conversão de `n` e `e` para PEM é feita por `RsaJwkConverter`, que monta o `SubjectPublicKeyInfo` em DER e confirma a chave com OpenSSL;
- o conjunto fica em cache por `CUSTOMER_JWT_JWKS_CACHE_TTL_SECONDS` (padrão 3600 s);
- um `kid` desconhecido provoca nova busca no máximo uma vez a cada `CUSTOMER_JWT_JWKS_REFRESH_INTERVAL_SECONDS` (padrão 60 s), o que permite a rotação de chaves sem abrir caminho para forçar buscas a cada requisição;
- se a nova busca falhar, as chaves conhecidas continuam válidas até o fim do TTL;
- sem cache e sem resposta válida do JWKS (timeout de `CUSTOMER_JWT_JWKS_TIMEOUT_SECONDS`, padrão 3 s), ou sem `CUSTOMER_JWT_ISSUER` e `CUSTOMER_JWT_AUDIENCE` configurados, a aplicação responde `503 authentication_unavailable`: falha fechada, sem aceitar tokens.

## Autorização sobre as Ordens de Serviço

As rotas do cliente recebem o id da OS no caminho e a consultam com `id` e `customer_id` do token na mesma condição:

- `GET /api/client/service-orders/{serviceOrder}`
- `GET /api/client/service-orders/{serviceOrder}/status`
- `POST /api/client/service-orders/{serviceOrder}/approve`

Uma OS de outro cliente e uma OS inexistente recebem a mesma resposta `404 not_found`. A aprovação aplica a mesma condição dentro da transação com bloqueio de linha, então uma tentativa sobre OS de terceiros não altera estado nem estoque. O titular considerado é o `customer_id` gravado na OS; se o veículo for transferido depois, as OS antigas continuam com o titular da época.

O token de acompanhamento das Fases 1 e 2 foi removido por decisão do usuário em 2026-12-22: a criação administrativa da OS não o gera nem o devolve, e a coluna `tracking_token_hash` foi apagada por migration. O JWT do cliente é a única credencial das rotas do cliente.

## Configuração

| Variável | Obrigatória | Padrão | Uso |
| --- | --- | --- | --- |
| `CUSTOMER_JWT_JWKS_URL` | sim | — | URL HTTPS do JWKS do emissor do ambiente |
| `CUSTOMER_JWT_ISSUER` | sim | — | Valor exigido em `iss` |
| `CUSTOMER_JWT_AUDIENCE` | sim | — | Valor exigido em `aud` |
| `CUSTOMER_JWT_LEEWAY_SECONDS` | não | 30 | Tolerância de relógio para `exp`, `nbf` e `iat` |
| `CUSTOMER_JWT_JWKS_CACHE_TTL_SECONDS` | não | 3600 | Validade do JWKS em cache |
| `CUSTOMER_JWT_JWKS_REFRESH_INTERVAL_SECONDS` | não | 60 | Intervalo mínimo entre buscas provocadas por `kid` desconhecido |
| `CUSTOMER_JWT_JWKS_TIMEOUT_SECONDS` | não | 3 | Timeout da busca do JWKS |

Os valores de cada ambiente na AWS são definidos no deploy da aplicação (Dias 9 e 10), a partir das saídas do API Gateway e da Function.

## Registros

Nenhum token, documento ou chave é registrado:

- `InvalidCustomerToken` e `CustomerTokenVerificationUnavailable` estão fora do relatório de exceções do Laravel (`dontReport`). Sem isso, cada 401 geraria um registro `error` com stack trace, e o PHP da imagem captura argumentos de função (`zend.exception_ignore_args = 0`), o que incluiria o início do token;
- as únicas mensagens novas são de nível `warning`: `JWKS do cliente indisponivel.`, com o motivo (`connection` ou `response`) e o status HTTP, e `Validacao do JWT do cliente sem emissor ou audiencia configurados.`;
- testes verificam que tokens recusados não geram registro e que o aviso de JWKS indisponível não contém o token nem o documento; removendo o `dontReport`, os testes falham.

## Ameaças consideradas

| Ameaça | Mitigação |
| --- | --- |
| Token forjado com `alg: none` ou troca de algoritmo para HS256 com a chave pública | Algoritmo fixo RS256 conferido no cabeçalho e pela restrição de assinatura |
| Token assinado por outra chave, ou payload alterado | Verificação da assinatura com a chave do `kid` publicada no JWKS |
| Token de outro emissor ou de outra API | `iss` e `aud` obrigatórios e conferidos |
| Reuso de token expirado | `exp` obrigatório, tolerância de 30 s |
| Enumeração de clientes | Mesma resposta 401 para cliente inexistente, inativo e token inválido; a Function aplica a mesma regra |
| Acesso a OS de terceiros (IDOR) | Consulta e aprovação filtradas por `customer_id` do token; 404 idêntico ao de OS inexistente |
| Cliente inativado com token válido | Status verificado a cada requisição |
| Indisponibilidade ou troca do JWKS | Cache, nova busca limitada para `kid` novo e falha fechada com 503 |
| Vazamento por logs | Tokens e documentos não são registrados |

## Function de autenticação

Implementada no Dia 7 (`tech-challenge-oficina-lambda-auth`, Node.js 22, `pg` e `jose`):

- `POST /auth` com `{"document": "..."}`: valida CPF ou CNPJ com dígitos verificadores, consulta `id` e `status` em `customers` com a role somente leitura do ambiente e TLS `verify-full`, e devolve `{"access_token", "token_type": "Bearer", "expires_in"}`;
- documento inválido, cliente inexistente e inativo recebem `401 invalid_credentials` idêntico; corpo malformado recebe `400 invalid_request`; falha de segredo, chave ou banco recebe `503 authentication_unavailable`;
- token RS256 com `kid`, `iss`, `aud`, `sub`, `iat`, `exp` (15 minutos por padrão) e `jti`; chave RSA de pelo menos 2048 bits lida do Secrets Manager, com chaves públicas aposentadas publicadas no JWKS durante a rotação;
- segredos em cache por 5 minutos, invalidados quando o banco recusa a credencial; uma conexão reaproveitada entre invocações;
- logs JSON com `correlation_id` (o `requestId` do Gateway) e documento mascarado (`*********25`); token, senha e chave nunca são registrados.

Teste cruzado em 2026-12-22: um token emitido pela Function local (emulador do runtime Lambda) foi aceito pelo `JwksCustomerTokenVerifier` da aplicação com o JWKS publicado pela Function, devolvendo o `sub` do cliente; o mesmo token com o payload adulterado e com audiência diferente foi recusado com `InvalidCustomerToken`.

## Limitações conhecidas

- Não há revogação individual de token: um token continua válido até `exp` enquanto o cliente estiver ativo. O prazo padrão da Function é de 15 minutos (`JWT_TTL_SECONDS`).
- O HTTP API limita o stage a rajada de 100 e 50 requisições por segundo e as rotas de autenticação a rajada de 10 e 5 por segundo (login administrativo desde o Dia 8; `POST /auth` da Function no Dia 10).
- A AWS valida `<issuer>/.well-known/openid-configuration` ao criar o JWT Authorizer. Até a Function ser publicada atrás do HTTP API (Dia 10), o authorizer e a rota `/api/client/{proxy+}` ficam desligados no Gateway, que responde 404 nessas rotas; nenhuma rota do cliente fica exposta sem o authorizer.

## Evidências

- `tests/Feature/Api/CustomerTokenAuthenticationTest.php`: token ausente, malformado, expirado, ainda não válido, emissor e audiência errados, assinatura de outra chave, `kid` desconhecido ou ausente, `sub` inválido, `alg: none`, HS256 com a chave pública, sem `exp`, payload adulterado, JWT administrativo, cliente inativo e inexistente com a mesma resposta, reativação, OS de outro cliente com 404 idêntico em consulta, status e aprovação, JWT do cliente recusado nas rotas administrativas, cache, rotação, falha de refresh, JWKS indisponível ou inacessível, entradas inválidas ignoradas e configuração ausente;
- `tests/Unit/Application/Auth/AuthenticateCustomerTest.php` e `tests/Unit/Infrastructure/Auth/RsaJwkConverterTest.php`;
- fluxos das Fases 1 e 2 adaptados ao JWT do cliente: `ClientTrackingAndApprovalFlowTest`, `ServiceOrderStockConsumptionTest` e `CompleteServiceOrderFlowTest`.
