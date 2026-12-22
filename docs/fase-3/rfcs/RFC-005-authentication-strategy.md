# RFC-005 — Estratégia de autenticação do cliente: CPF/CNPJ, JWT RS256 com JWKS e validação no Gateway e na aplicação

- Estado: Aceita
- Data: 2026-12-22
- Autor: Bruno da Silva Saran (Grupo 55)
- Repositórios afetados: `tech-challenge-oficina-lambda-auth`, `Tech-Challenge-Oficina` e `tech-challenge-oficina-infra-k8s`

## Contexto

O enunciado da Fase 3 exige que o cliente se identifique pelo CPF numa Function Serverless, que a Function consulte o cliente no banco e emita um token aceito pelas APIs protegidas, e que o API Gateway controle o acesso às rotas sensíveis.

Nas Fases 1 e 2, o cliente acompanhava e aprovava a OS informando o documento e um token de acompanhamento por OS. O administrador já usa um JWT próprio, e o webhook de decisão do orçamento usa assinatura HMAC. A aplicação já tem clientes com CPF ou CNPJ, e o Dia 4 acrescentou `customers.status` (`active`/`inactive`).

## Proposta

- **Identificação por documento:** a Function aceita CPF e CNPJ (decisão do usuário), normaliza a pontuação e valida os dígitos verificadores com as mesmas regras do objeto de valor `Document` da aplicação, recusando dígitos repetidos.
- **Resposta genérica:** documento inválido, cliente inexistente e cliente inativo recebem `401 invalid_credentials` com corpo e cabeçalhos idênticos, para não permitir enumeração de clientes. O motivo real fica só no log, com o documento mascarado.
- **Consulta com privilégio mínimo:** a Function lê `id` e `status` em `customers` com a role `tc_oficina_auth_<ambiente>` (somente `SELECT` e `default_transaction_read_only`), por consulta parametrizada, TLS `verify-full` e uma conexão reaproveitada entre invocações.
- **Token:** JWT assinado com RS256, cabeçalho com `kid`, claims `iss` (URL do HTTP API do ambiente), `aud` (`tech-challenge-oficina-api`), `sub` (id do cliente), `iat`, `exp` e `jti`; validade padrão de 15 minutos, configurável entre 1 e 60 minutos.
- **Chaves:** a chave privada RSA de 2048 bits fica no Secrets Manager e só a Function a lê. A Function publica as chaves públicas em `/.well-known/jwks.json` e o documento de descoberta em `/.well-known/openid-configuration`. A rotação troca a chave ativa e mantém a pública anterior no JWKS até os tokens antigos expirarem.
- **Validação em duas camadas:**
  - o JWT Authorizer do HTTP API (Dia 8) recusa nas rotas `/api/client/*` tokens ausentes, com assinatura inválida, de outro emissor ou audiência, ou expirados, antes de chegar ao cluster;
  - a aplicação (Dia 6) valida de novo a assinatura pelo JWKS, fixa RS256, exige `kid` e `exp`, confere `iss` e `aud`, revalida a cada requisição que o cliente existe e está ativo e restringe cada operação às OS do próprio cliente.
- **Substituição do token de acompanhamento:** o JWT passa a ser a única credencial das rotas do cliente; o token de acompanhamento por OS foi removido em 2026-12-22. O admin mantém o JWT atual, e o webhook mantém HMAC.
- **Falha fechada:** sem acesso ao Secrets Manager, à chave ou ao banco, a Function responde `503`; sem JWKS ou configuração, a aplicação responde `503`. Nenhum caminho de falha emite ou aceita token.

## Riscos e mitigações

| Risco | Mitigação |
| --- | --- |
| Documento é um dado conhecido por terceiros, não um segredo | Token de vida curta, escopo restrito às OS do próprio cliente, throttling específico na rota de autenticação (Dia 8) e logs com documento mascarado para auditoria. Autenticação forte (senha, OTP) fica como evolução fora do escopo do enunciado |
| Enumeração de clientes pela resposta | Corpo, status e cabeçalhos idênticos para inválido, inexistente e inativo |
| Token válido após inativação do cliente | A aplicação revalida `status` a cada requisição; o Gateway não conhece o status, por isso a revalidação é obrigatória |
| Vazamento da chave privada | Chave só no Secrets Manager, lida pela role da Function; rotação por `kid` sem indisponibilidade |
| Indisponibilidade do JWKS | Cache do JWKS no Gateway e na aplicação (1 hora, com renovação limitada a 1 por minuto para `kid` novo) |
| Confusão de algoritmo (`none`, HS256 com chave pública) | Algoritmo fixo RS256 na Function, no Authorizer e na aplicação; testes cobrindo os dois ataques |
| Repetição de token capturado | TLS em toda a borda, validade de 15 minutos e `jti` único para rastreio nos logs |

## Alternativas consideradas

- **Amazon Cognito com fluxo customizado:** gerencia usuários, chaves e emissão, mas exigiria espelhar os clientes num user pool e manter a sincronização com a tabela `customers`, além de Lambda triggers para validar documento e status. O enunciado pede a Function consultando o banco. Rejeitada.
- **Lambda Authorizer no API Gateway:** permite regras arbitrárias por requisição, como consultar o status do cliente no próprio Gateway, mas adiciona uma invocação e uma consulta ao banco por chamada, latência e custo. O JWT Authorizer nativo valida assinatura e claims sem invocação, e a aplicação já revalida o status. Rejeitada.
- **HS256 com segredo compartilhado:** mais simples, mas o mesmo segredo precisaria estar na Function, no Gateway e na aplicação, e qualquer um deles poderia emitir tokens. O JWT Authorizer do HTTP API aceita somente chaves públicas por JWKS. Rejeitada.
- **Token opaco com introspecção:** permite revogação imediata, mas exige armazenamento de sessão e uma consulta à Function por requisição. Rejeitada pelo custo e pela latência; a revalidação do status na aplicação cobre a inativação.
- **Manter o token de acompanhamento por OS:** já existia, mas autentica a OS e não o cliente, não passa pelo controle de acesso do Gateway e não atende ao requisito de autenticação por CPF. Rejeitada; o token foi removido.

## Consequências

- A Function (`tech-challenge-oficina-lambda-auth`) concentra a emissão; a aplicação e o Gateway só verificam, com a chave pública.
- O HTTP API de cada ambiente precisa expor `POST /auth` e as rotas `/.well-known/*` da Function sem authorizer, e usar a própria URL como emissor do JWT Authorizer (Dias 8 e 10).
- A configuração `CUSTOMER_JWT_*` da aplicação e `JWT_ISSUER`/`JWT_AUDIENCE` da Function precisam ter os mesmos valores por ambiente (Dias 9 e 10).
- Não há revogação individual de token antes de `exp`; a inativação do cliente é o mecanismo de bloqueio imediato.
