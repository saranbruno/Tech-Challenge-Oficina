# RFC-002 — Infraestrutura compartilhada, custo e acesso da CI

- Estado: Aceita
- Data: 2026-12-16 (revisada em 2026-12-17)
- Autor: Bruno da Silva Saran (Grupo 55)
- Repositórios afetados: todos

## Contexto

O enunciado exige deploy automático das branches de homologação e de produção nos quatro repositórios. Duplicar cluster, banco e rede por ambiente quase dobra o custo fixo da AWS, que é pago por hora mesmo sem tráfego. Os pipelines também precisam de credenciais na AWS, e o repositório é público: nenhuma chave de longa duração pode ficar no GitHub.

## Decisões

### Ambientes sobre infraestrutura compartilhada

| Camada | Compartilhado | Separado por ambiente |
| --- | --- | --- |
| Rede | VPC, subnets e Security Groups base | — |
| Kubernetes | Cluster EKS, node group e addons | Namespaces `homolog` e `production` |
| Banco | Instância RDS | Schemas `homolog` e `production`, cada um com role própria |
| Borda | NLB interno | HTTP API, listener e target group |
| Autenticação | — | Lambda, chave de assinatura e JWKS |
| Imagem | Repositório ECR | Tag promovida por ambiente |

### Branches e aplicação dos stacks

- `staging` é a branch de trabalho e publica homologação a cada push; `main` é protegida e recebe Pull Request de `staging`.
- Cada repositório de infraestrutura tem os stacks `shared`, `homolog` e `production`, com states separados no mesmo bucket.
- Como a `staging` está sempre à frente da `main`, o stack `shared` é aplicado somente pela `main`. Se as duas branches aplicassem o compartilhado, um merge antigo na `main` desfaria mudanças já aplicadas pela `staging`. Um push na `staging` faz apenas o `plan` do compartilhado e aplica `homolog`.
- Consequência aceita: uma mudança na infraestrutura compartilhada exige promoção para a `main` antes de ser usada em homologação.

### Acesso da CI

- O bootstrap, aplicado uma única vez com o perfil administrativo do usuário, cria o provedor OIDC do GitHub e três roles por repositório de infraestrutura.
- Role de plan: `ReadOnlyAccess`, leitura do state e escrita somente dos arquivos de lock do próprio prefixo. O trust aceita apenas `repo:<dono>@<id do dono>/<repositório>@<id do repositório>:pull_request`, o subject imutável que o GitHub emite nos repositórios novos; os identificadores numéricos impedem que um repositório recriado com o mesmo nome herde o acesso.
- Roles de apply `homolog` e `production`: `AdministratorAccess`. O trust aceita apenas `repo:<dono>@<id do dono>/<repositório>@<id do repositório>:environment:<ambiente>`, e cada GitHub Environment só aceita deploy da sua branch (`homolog` da `staging`, `production` da `main`).
- ARNs e nome do bucket ficam em GitHub Secrets, fora do código versionado. O ID da conta não é credencial e aparece nos ARNs dos logs de `plan` e `apply` dos repositórios públicos; o acesso é protegido pelo trust OIDC restrito por repositório e environment.
- As roles da aplicação e da Function serão criadas nos dias de deploy desses repositórios, com permissões restritas ao que cada pipeline publica.

### State do Terraform

- Bucket S3 versionado, criptografado, sem acesso público, com transporte TLS obrigatório e expiração de versões antigas após 90 dias.
- Lock nativo do S3 (`use_lockfile`), sem tabela DynamoDB.
- O bucket é criado pelo AWS CLI antes do primeiro `init` e importado pelo bootstrap, que passa a gerenciá-lo com `prevent_destroy`.

### Custo

- Ambiente ligado sob demanda: ativo durante desenvolvimento, gravação e avaliação, e destruído depois pelo workflow manual, na ordem `homolog`, `production` e `shared`.
- AWS Budget mensal de US$ 50, com alertas em 50%, 80% e 100% do gasto real e em 100% da previsão. O e-mail de alerta é informado em arquivo local não versionado; sem e-mail informado, o budget é criado sem alertas, que passam a existir no próximo `apply` do bootstrap com o e-mail preenchido.
- A conta está no plano Free, com créditos promocionais (US$ 119,98 disponíveis em 2026-12-18, acima dos US$ 100 iniciais). Com nós `c7i-flex.large`, exigidos pelo plano Free, a estimativa com tudo ligado sobe para cerca de US$ 6 por dia, e os créditos cobrem cerca de 20 dias de ambiente ativo, o que reforça o desligamento sob demanda.
- Recursos de alto custo fixo (NAT Gateway, RDS Multi-AZ e clusters por ambiente) ficam fora do escopo e são registrados como evolução.

## Alternativas consideradas

- **Infraestrutura totalmente separada por ambiente:** isolamento máximo, mas cerca de duas vezes o custo fixo. Rejeitada pelo custo.
- **Stack compartilhado aplicado pela `staging`:** ritmo mais rápido, mas mudanças de rede ou cluster atingiriam produção sem Pull Request. Rejeitada.
- **Access keys de um usuário IAM nos GitHub Secrets:** mais simples, mas são credenciais de longa duração num repositório público. Rejeitada em favor do OIDC.
- **Policies de privilégio mínimo para as roles de apply:** mais restritas, mas os stacks criam VPC, EKS, IAM e RDS, e cada ação esquecida quebraria um apply. Rejeitada nesta fase; a mitigação está no trust restrito por repositório e environment.

## Riscos e mitigações

| Risco | Mitigação |
| --- | --- |
| Falha em recurso compartilhado afeta os dois ambientes | Plan obrigatório no Pull Request para a `main` e aplicação do compartilhado somente após o merge |
| Role de apply com `AdministratorAccess` | Trust OIDC restrito a repositório e environment, branches protegidas e environments limitados por branch |
| Custo esquecido com o ambiente ligado | AWS Budget com alertas e workflow de destroy documentado |
| Perda do state | Versionamento do bucket e `prevent_destroy` |
| Créditos do plano Free esgotados antes da entrega | Ambiente destruído fora das sessões de trabalho, budget e medição diária do custo |
