# RFC-003 — Rede: nós do EKS em subnets públicas, sem NAT Gateway

- Estado: Aceita
- Data: 2026-12-17
- Autor: Bruno da Silva Saran (Grupo 55)
- Repositórios afetados: `tech-challenge-oficina-infra-k8s`, `tech-challenge-oficina-infra-db` e `tech-challenge-oficina-lambda-auth`

## Contexto

Os nós do EKS precisam de saída para a internet: baixam imagens públicas (addons, Helm charts, imagens base), falam com APIs da AWS e, a partir do Dia 12, enviam telemetria ao New Relic. O RDS e a Function não precisam de saída para a internet, mas não podem ficar expostos.

A topologia de referência da AWS coloca nós em subnets privadas, com saída por NAT Gateway. Um NAT Gateway custa cerca de US$ 0,045 por hora mais o tráfego processado: US$ 1,08 por dia só para existir, um quarto do custo diário estimado do ambiente inteiro (RFC-002), e o dobro para ter um por AZ.

## Proposta

- VPC `10.40.0.0/16` em duas AZs.
- Subnets públicas (`10.40.0.0/20` e `10.40.16.0/20`), com rota para o Internet Gateway, para os nós do managed node group. Cada nó recebe IPv4 público.
- Subnets privadas (`10.40.128.0/20` e `10.40.144.0/20`), sem rota para a internet, para as interfaces do plano de controle do EKS, o RDS e a Function.
- Nenhum NAT Gateway.
- A Function, sem saída para a internet, lê a chave de assinatura do Secrets Manager por um VPC Interface Endpoint com DNS privado. O endpoint fica numa única subnet privada, para pagar uma interface só (US$ 0,01 por hora).
- Security Groups:
  - nós: Security Group do cluster criado pelo EKS, que só aceita tráfego do próprio grupo (nós e plano de controle); nenhuma porta aberta para a internet;
  - Function: sem regras de entrada; saída somente 443 para o Security Group dos endpoints e 5432 para as subnets privadas;
  - endpoints: entrada 443 somente a partir do Security Group da Function;
  - Security Group padrão da VPC sem regras;
  - RDS: definido no `infra-db`, com entrada 5432 somente a partir do Security Group do cluster e do Security Group da Function.
- O endpoint da API do Kubernetes é público e privado. A parte pública é necessária para os runners hospedados do GitHub Actions, cujos IPs variam; toda chamada exige identidade IAM com access entry no cluster.

## Riscos e mitigações

| Risco | Mitigação |
| --- | --- |
| Nó com IP público alcançável pela internet | Security Group sem nenhuma regra de entrada externa; o tráfego de usuários chega somente pelo API Gateway, VPC Link e NLB interno (Dia 8) |
| Credenciais da instância expostas a pods | IMDSv2 obrigatório no launch template; addons com IRSA, sem depender da role do nó |
| Exploração de vulnerabilidade no sistema operacional do nó | AMI AL2023 otimizada e gerenciada pelo EKS, substituída a cada atualização do node group |
| Endpoint público da API do Kubernetes | Autenticação somente por access entries IAM, sem `aws-auth`; administradores listados explicitamente |
| Indisponibilidade da AZ do VPC Endpoint | Aceita: afeta só a leitura da chave pela Function, que a mantém em cache durante a vida do container; um endpoint por AZ é a evolução |
| RDS sem saída para a internet impede integrações futuras | Aceito: o banco não tem integrações externas |

## Alternativas consideradas

- **Nós privados com um NAT Gateway:** topologia de referência, mas adiciona cerca de US$ 33 por mês e um ponto único de falha numa AZ. Rejeitada pelo custo; registrada como evolução.
- **Nós privados com VPC Endpoints para ECR, S3, STS, EC2 e CloudWatch:** elimina o NAT para a AWS, mas exige cerca de seis endpoints de interface por AZ e ainda não resolve imagens públicas fora do ECR nem o New Relic. Rejeitada.
- **Instância NAT em EC2:** mais barata que o NAT Gateway, mas cria uma máquina a mais para manter e um ponto único de falha. Rejeitada.
- **IPv6 com egress-only Internet Gateway:** sem custo por hora, mas o suporte de alguns addons e do New Relic a clusters IPv6 exigiria validação adicional fora do prazo. Rejeitada nesta fase.

## Consequências

- O custo fixo de rede fica restrito ao VPC Endpoint e ao IPv4 público de cada nó.
- A topologia precisa ser revista antes de qualquer uso produtivo real: a evolução natural é mover os nós para subnets privadas com NAT Gateway por AZ.
- O RDS e a Function permanecem isolados da internet desde o primeiro provisionamento.
