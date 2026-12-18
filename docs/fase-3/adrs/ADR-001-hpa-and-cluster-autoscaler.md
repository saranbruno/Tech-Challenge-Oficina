# ADR-001 — Escalabilidade com HPA por CPU e memória e Cluster Autoscaler

- Estado: Aceito
- Data: 2026-12-17
- Autor: Bruno da Silva Saran (Grupo 55)
- Repositórios afetados: `Tech-Challenge-Oficina` (manifestos `k8s/`) e `tech-challenge-oficina-infra-k8s`

## Contexto

O enunciado da Fase 3 exige um cluster Kubernetes com escalabilidade. A aplicação já tem, desde a Fase 2, um `HorizontalPodAutoscaler` `autoscaling/v2` em `k8s/base/app-hpa.yaml`, de 1 a 4 réplicas, com alvo de 70% de CPU e 80% de memória sobre os requests do container (100m de CPU e 256 MiB de memória). No Kind, o HPA era limitado pela capacidade fixa dos nós locais.

No EKS, o HPA sozinho não basta: quando as réplicas novas não cabem nos nós existentes, ficam `Pending` até alguém aumentar o node group. Ao mesmo tempo, o ambiente fica ligado sob demanda com orçamento curto (RFC-002), e manter nós ociosos para absorver picos aumenta o custo fixo.

## Decisão

A escalabilidade usa duas camadas complementares:

1. **Pods:** o HPA `autoscaling/v2` existente continua sendo a única forma de escalar a aplicação, por CPU e memória, com os requests declarados no Deployment. O Metrics Server é instalado como addon gerenciado do EKS para fornecer as métricas de recursos.
2. **Nós:** o Cluster Autoscaler, instalado por Helm no `infra-k8s` com IRSA, observa pods `Pending` por falta de recursos e ajusta a capacidade desejada do Auto Scaling Group do managed node group, entre 1 e 3 nós `c7i-flex.large` (2 vCPU e 4 GiB, o tipo elegível ao plano Free da conta com a capacidade planejada para o `t3.medium`). Remove nós ociosos depois de 5 minutos sem uso, reagendando os pods restantes.

Regras associadas:

- todo workload do cluster declara requests de CPU e memória, porque o HPA calcula a utilização sobre eles e o Cluster Autoscaler simula o agendamento com eles;
- o Cluster Autoscaler descobre o node group pelas tags que o EKS aplica ao Auto Scaling Group, e a policy IAM só permite alterar grupos com a tag `k8s.io/cluster-autoscaler/tc-oficina=owned`;
- os limites do node group (mínimo 1 e máximo 3) são o teto de custo da escala automática;
- o VPC CNI usa prefix delegation, com `maxPods` 110 por nó, para que o limite de IPs por instância não force nós adicionais antes do esgotamento de CPU ou memória.

## Alternativas consideradas

- **Karpenter:** provisiona nós mais rápido e escolhe o tipo de instância, mas exige mais componentes (fila de interrupção, NodePools, permissões amplas de EC2) e não usa o managed node group. Para um único tipo de instância e no máximo três nós, o ganho não compensa a complexidade.
- **EKS Auto Mode:** delega nós e addons à AWS, mas acrescenta cobrança por instância gerenciada e esconde a escalabilidade que o trabalho precisa demonstrar e explicar.
- **Node group fixo superdimensionado:** sem componente adicional, mas paga nós ociosos o tempo todo e não comprova escalabilidade do cluster.
- **HPA por métricas customizadas (requisições por segundo):** reagiria melhor ao tráfego, mas exigiria um adapter de métricas externo. CPU e memória cobrem o perfil da aplicação e já foram validadas na Fase 2.

## Consequências

- Picos de carga escalam primeiro os pods, em segundos, e depois os nós, em alguns minutos, o tempo de subir uma instância EC2 e registrá-la no cluster.
- O custo acompanha a carga: em repouso, o cluster roda com um nó.
- A remoção de nós pode reagendar pods; a aplicação já tolera isso por ter readiness e liveness probes e réplicas sem estado.
- A comprovação usa o Deployment temporário `validation/node-scale-test.yaml` do `infra-k8s` para os nós e teste de carga na aplicação para os pods, com as evidências registradas no progresso do projeto.
