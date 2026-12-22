# ADR-002 — Padrão de comunicação: REST síncrono pelo API Gateway, webhook HMAC para decisões externas e integrações por contratos internos

- Estado: Aceito
- Data: 2026-12-22
- Autor: Bruno da Silva Saran (Grupo 55)
- Repositórios afetados: `tech-challenge-oficina-infra-k8s`, `Tech-Challenge-Oficina` e `tech-challenge-oficina-lambda-auth`

## Contexto

Na Fase 3 o sistema passa a ter quatro tipos de interação:

- chamadas do cliente e do administrador às APIs da aplicação, que roda no EKS;
- autenticação do cliente na Function Serverless;
- a decisão do orçamento enviada por um sistema externo (webhook das Fases 1 e 2);
- notificações de mudança de status da OS por e-mail e SMS.

O enunciado exige que o API Gateway controle e roteie o tráfego da aplicação e da Function e proteja as rotas sensíveis. O escopo proíbe brokers, filas e microserviços além da Function (`AGENTS.md`, seção 13), e a conta está no plano Free com orçamento curto (RFC-001 e RFC-002).

## Decisão

1. **REST síncrono pelo API Gateway para clientes e administradores.**
   - Cada ambiente tem um HTTP API próprio (`tc-oficina-homolog` e `tc-oficina-production`), com stage `$default`, que é a única entrada pública.
   - A integração com a aplicação é privada: VPC Link nas subnets privadas, NLB interno do ambiente (listener TCP 80) e target group do tipo `ip`, registrado pelo `TargetGroupBinding` do namespace (Dia 9) e com verificação de saúde em `/up`.
   - Rotas publicadas: `ANY /api/client/{proxy+}` com o JWT Authorizer do cliente; `ANY /api/admin/{proxy+}`, `POST /api/admin/auth/login`, `ANY /api/webhooks/{proxy+}`, `GET /docs`, `GET /docs/openapi.yaml` e `GET /up` sem authorizer, porque a aplicação valida o JWT administrativo e o HMAC. Caminhos fora dessa lista recebem 404 do próprio Gateway.
   - A Function de autenticação entra no mesmo HTTP API do ambiente (`POST /auth` e `/.well-known/*`, Dia 10), por integração Lambda, de modo que a URL do Gateway seja o emissor do JWT.
   - Throttling no stage (rajada 100, 50 requisições por segundo) e limite reservado às rotas de autenticação (rajada 10, 5 por segundo), aplicado hoje ao login administrativo e no Dia 10 a `POST /auth`.
   - Access logs JSON no CloudWatch Logs, com `requestId`, rota, status, latências e erros de integração e do authorizer.
2. **Webhook com HMAC para decisões externas.** O sistema externo de aprovação continua chamando `POST /api/webhooks/service-orders/budget-decision` de forma síncrona, com assinatura HMAC-SHA256 do corpo e janela de tempo opcional. A operação é idempotente para a mesma decisão e devolve conflito para uma decisão divergente, então o remetente pode repetir a chamada com segurança.
3. **Integrações por contratos internos.** E-mail e SMS são portas da camada de Aplicação (`EmailNotificationSender`, `SmsNotificationSender` e `NotificationFailureReporter`), implementadas na Infraestrutura: Mailpit e SMS fake no local e na CI, SMTP e Twilio preservados, Amazon SES e Amazon SNS em produção (Dia 11). As notificações são disparadas de forma síncrona depois da mudança de status; uma falha de envio é registrada e não desfaz a transição da OS.

## Alternativas consideradas

- **REST API do API Gateway (v1):** oferece WAF, planos de uso e cache, mas custa mais por milhão de requisições e não tem JWT Authorizer nativo; exigiria Lambda Authorizer ou Cognito. Rejeitada.
- **Application Load Balancer público como entrada:** dispensaria o Gateway, mas não atende ao requisito de API Gateway, não valida JWT de emissor próprio com JWKS sem Cognito ou OIDC completo e exporia o cluster diretamente. Rejeitada.
- **Integração com ALB interno em vez de NLB:** o HTTP API aceita ALB por VPC Link, mas o roteamento por caminho já está no Gateway e na aplicação; o NLB TCP é mais simples e não termina HTTP de novo. Mantido o NLB.
- **NLB único compartilhado pelos dois ambientes:** reduziria o custo fixo a um NLB, mas misturaria homologação e produção no mesmo recurso e exigiria alterar o stack compartilhado (e portanto a `main`) para evoluir a borda de homologação. Rejeitada; cada ambiente tem o próprio NLB, destruído com o stack do ambiente.
- **Mensageria (SQS, SNS como barramento, EventBridge) para notificações e decisões:** daria retentativa e desacoplamento temporal, mas é escopo proibido sem autorização e acrescenta componentes para um volume de oficina. Registrada como evolução.
- **Chamada direta da aplicação à Function:** não há necessidade; a aplicação só valida o token com a chave pública do JWKS e não depende da Function em tempo de requisição.

## Consequências

- A aplicação só é alcançável pelo Gateway: o NLB é interno, aceita tráfego apenas do Security Group do VPC Link, e os pods aceitam a porta 8000 apenas do Security Group do NLB.
- As rotas do cliente têm duas barreiras (Gateway e aplicação), e um token inválido não chega ao cluster.
- O tempo de resposta de cada chamada é limitado pelo tempo máximo de integração do HTTP API (29 s).
- Um NLB por ambiente custa cerca de US$ 0,0225 por hora mais o uso (LCU) enquanto o ambiente estiver ligado.
- Sem fila, uma notificação que falha não é reenviada automaticamente; a falha fica registrada para o painel de integrações (Dias 12 e 13).
