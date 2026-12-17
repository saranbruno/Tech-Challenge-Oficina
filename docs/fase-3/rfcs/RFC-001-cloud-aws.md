# RFC-001 — Escolha da nuvem: AWS

- Estado: Aceita
- Data: 2026-12-16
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

Adotar AWS, em conta própria e na região `us-east-1`:

- API Gateway HTTP API com JWT Authorizer nativo, que valida o token da Function sem uma Lambda authorizer adicional;
- Lambda Node.js 22 para a autenticação por CPF ou CNPJ;
- RDS for PostgreSQL, mantendo o banco das fases anteriores (detalhado em RFC própria);
- EKS com managed node group e Cluster Autoscaler, reaproveitando os manifestos e o HPA;
- SES e SNS para as notificações serverless;
- ECR para a imagem e Secrets Manager para os segredos;
- OIDC do GitHub Actions para todos os pipelines.

`us-east-1` foi escolhida por ter todos os serviços necessários e preços menores que `sa-east-1`. A latência adicional a partir do Brasil, de cerca de 120 ms, não afeta a demonstração.

## Consequências

- Todos os componentes obrigatórios têm oferta gerenciada no mesmo provedor e no mesmo provider Terraform.
- O EKS cobra pelo plano de controle por hora; o custo é controlado pelo ambiente sob demanda e pelo AWS Budget (RFC-002).
- O SES e o SNS começam em sandbox: só destinatários verificados recebem mensagens, o que basta para homologação e demonstração.
- Há dependência de um único provedor, aceitável para o escopo acadêmico; o Terraform e os contratos internos da aplicação limitam o acoplamento ao código de infraestrutura e aos adapters.
