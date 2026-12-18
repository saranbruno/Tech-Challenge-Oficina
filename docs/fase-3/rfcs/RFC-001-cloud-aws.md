# RFC-001 — Escolha da nuvem: AWS

- Estado: Aceita
- Data: 2026-12-16 (revisada em 2026-12-17)
- Autor: Bruno da Silva Saran (Grupo 55)
- Repositórios afetados: todos

## Contexto

A Fase 3 exige, com livre escolha de nuvem, API Gateway para controle e roteamento, Function Serverless para autenticação, banco de dados gerenciado, cluster Kubernetes com escalabilidade e provisionamento por Terraform, com deploy automático a partir de quatro repositórios. A aplicação das Fases 1 e 2 é Laravel com PostgreSQL, empacotada num Dockerfile único, com manifestos Kubernetes e HPA por CPU e memória já validados no Kind.

Critérios de decisão:

1. oferta gerenciada para todos os componentes obrigatórios;
2. compatibilidade com o PostgreSQL e os manifestos existentes;
3. integração da CI sem credenciais de longa duração;
4. maturidade do provider Terraform;
5. custo de um ambiente ligado sob demanda;
6. disponibilidade de e-mail e SMS gerenciados para as notificações serverless pedidas no desafio.

## Alternativas

| Critério | AWS | Azure | GCP |
| --- | --- | --- | --- |
| API Gateway | API Gateway HTTP API, com JWT Authorizer nativo | API Management (consumo) | API Gateway ou Cloud Endpoints |
| Function Serverless | Lambda com Node.js 22 | Azure Functions | Cloud Run functions |
| PostgreSQL gerenciado | RDS for PostgreSQL | Azure Database for PostgreSQL Flexible Server | Cloud SQL |
| Kubernetes | EKS com Cluster Autoscaler | AKS (plano de controle gratuito no tier Free) | GKE (um cluster zonal sem taxa de gestão) |
| OIDC a partir do GitHub Actions | IAM OIDC provider e `AssumeRoleWithWebIdentity` | Workload identity federation | Workload Identity Federation |
| E-mail e SMS gerenciados | SES e SNS | Communication Services | sem serviço nativo de SMS |
| Provider Terraform | `hashicorp/aws` | `hashicorp/azurerm` | `hashicorp/google` |

## Proposta

Adotar AWS, em conta própria e na região `us-east-2` (Ohio):

- API Gateway HTTP API com JWT Authorizer nativo, que valida o token da Function sem uma Lambda authorizer adicional;
- Lambda Node.js 22 para a autenticação por CPF ou CNPJ;
- RDS for PostgreSQL, mantendo o banco das fases anteriores (detalhado em RFC própria);
- EKS com managed node group e Cluster Autoscaler, reaproveitando os manifestos e o HPA;
- SES e SNS para as notificações serverless;
- ECR para a imagem e Secrets Manager para os segredos;
- OIDC do GitHub Actions para todos os pipelines.

A proposta original era `us-east-1`. Em 2026-12-17, a conta própria criada para o projeto mostrou estar no plano Free da AWS (créditos de US$ 100, expiração em 2027-06-17), gerenciado por uma AWS Organization da própria AWS. Uma Service Control Policy dessa organização negou em `us-east-1` EC2, EKS, Lambda, RDS, ECR, Secrets Manager, SES, SNS, ELB e API Gateway; EC2, EKS e Lambda foram negados também nas outras 14 regiões testadas, exceto na região de origem da conta, `us-east-2`. Em `us-east-2`, todos esses serviços responderam e um `ec2 run-instances --dry-run` com `t3.medium` foi autorizado.

`us-east-2` tem todos os serviços necessários, com preços equivalentes aos de `us-east-1` para EKS, EC2, RDS, Lambda e API Gateway, e menores que os de `sa-east-1`. A latência adicional a partir do Brasil não afeta a demonstração. A região é uma variável em todos os stacks e nos workflows, e a migração para outra região exige somente trocá-la antes do primeiro provisionamento.

Exceção encontrada: o Amazon Data Firehose é negado também em `us-east-2`. O envio de métricas e logs da AWS para o New Relic, previsto por Firehose, é revisto no dia de observabilidade.

## Consequências

- Todos os componentes obrigatórios têm oferta gerenciada no mesmo provedor e no mesmo provider Terraform.
- O EKS cobra pelo plano de controle por hora; o custo é controlado pelo ambiente sob demanda e pelo AWS Budget (RFC-002).
- O SES e o SNS começam em sandbox: só destinatários verificados recebem mensagens, o que basta para homologação e demonstração.
- Há dependência de um único provedor, aceitável para o escopo acadêmico; o Terraform e os contratos internos da aplicação limitam o acoplamento ao código de infraestrutura e aos adapters.
- O plano Free aceita somente tipos de instância elegíveis ao Free Tier. Em 2026-12-18, o primeiro node group com `t3.medium` falhou em `RunInstances` (`The specified instance type is not eligible for Free Tier`), apesar do `--dry-run` autorizado; os nós passaram a `c7i-flex.large`, que tem a mesma capacidade e custa cerca do dobro por hora.
- O plano Free limita a conta à região de origem e aos créditos promocionais; ao fim dos créditos ou do prazo, a conta precisa migrar para o plano pago para continuar ativa.
