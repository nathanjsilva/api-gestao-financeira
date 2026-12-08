# Fluxo e arquitetura da aplicação

Este documento descreve a implementação encontrada no repositório. O AGENTS.md é a fonte normativa para padrões e regras universais; as configurações, migrations e código atuais determinam o comportamento efetivo.

## Visão geral

| Camada | Implementação | Papel |
|---|---|---|
| SPA | Vue 3, TypeScript, Vite, Vue Router, Pinia, Axios, Tailwind CSS 4 e ApexCharts | Navegação, formulários, sessão local e apresentação. |
| API | Laravel 13, Sanctum; Composer exige PHP ^8.3 e a imagem Docker atual usa PHP 8.4 com Apache | Autenticação, validação, autorização, domínio, cálculos e JSON. |
| Persistência | Eloquent e banco configurado pelo ambiente | Entidades, relações, restrições e agregações. O Compose fornece MySQL 8. |
| Processamento | Síncrono, na própria requisição | Sem filas e sem cache no dashboard; cada consulta lê o banco. |
| Execução local | Aplicação web/PHP e banco no Compose; Vite separado | API em localhost:8000 e SPA em localhost:5173. |

A SPA tem entrada em frontend/index.html e frontend/src/main.ts. O Compose não tem serviço para o Vite nem publica frontend/dist. A rota web / do Laravel serve welcome, não a SPA. O cliente usa VITE_API_BASE_URL, com padrão http://localhost:8000/api. Redis está disponível no Compose, mas o uso depende do driver de cache configurado (sessões e limites de requisição).

Não há integração bancária, recorrência agendada nem processamento por fila. O módulo de cartões está indisponível temporariamente.

## Fluxo ponta a ponta

~~~mermaid
flowchart LR
    Browser["Navegador"] --> Router["Vue Router"]
    Router --> Guards["Guards: presença de sessão local"]
    Guards --> Pages["Páginas e componentes Vue"]
    Pages --> Services["Services HTTP por módulo"]
    Services --> Client["httpClient Axios compartilhado"]
    Client -->|"JSON e Bearer quando há token"| Api["Laravel API /api"]

    subgraph API["Processamento da API"]
        ForceJson["ForceJsonResponse e throttle da API"]
        PublicRoutes["Rotas públicas: register e login"]
        Auth["auth:sanctum: rotas privadas"]
        Request["Form Request: valida e autoriza entrada"]
        Controller["Controller: HTTP, identidade autenticada e resposta"]
        Service["Service: regras de negócio"]
        Repository["Repository: acesso a dados"]
        Model["Model Eloquent"]
        Api --> ForceJson
        ForceJson --> PublicRoutes
        ForceJson --> Auth
        Auth --> Request
        PublicRoutes --> Request
        Request --> Controller --> Service --> Repository --> Model
    end

    Model --> DB[("Banco relacional")]
    DB --> Model
    Controller -->|"Resource ou JSON direto"| Api
    Api --> Client
    Client --> Pages
    Client -. "401: limpa sessão e redireciona ao login" .-> Guards
~~~

O throttle específico limita cadastro e login. O middleware da API força negociação JSON. As rotas privadas ainda passam por auth:sanctum; os guards do navegador servem à navegação e não substituem essa autorização.

### Chamada autenticada

1. O guard do Vue verifica a sessão local e permite ou redireciona a navegação.
2. A página chama o service do módulo.
3. httpClient envia Accept e Content-Type JSON e acrescenta Authorization Bearer quando existe token.
4. A API força JSON e aplica o throttle. auth:sanctum resolve a identidade nas rotas privadas.
5. O Form Request valida e autoriza a entrada. O Controller usa apenas dados validados e a identidade autenticada.
6. O Service aplica regras do domínio e coordena o Repository. O Repository acessa Models Eloquent.
7. O Controller retorna Resource ou JSON direto. O service Vue interpreta response.data.data quando a resposta usa Resource.
8. Em 401, o interceptor limpa a sessão do Pinia/localStorage e redireciona para login.

### Autenticação

~~~mermaid
sequenceDiagram
    actor Usuario
    participant SPA as Vue e authStore
    participant API as Laravel
    participant Request as RegisterRequest ou LoginRequest
    participant Service as AuthService
    participant DB as Banco e tokens Sanctum

    Usuario->>SPA: Envia cadastro ou login
    SPA->>API: POST /api/auth/register ou /api/auth/login
    API->>Request: Normaliza email; valida campos
    Request->>Service: Dados validados
    Service->>DB: Localiza ou cria usuário; confere hash no login
    Service->>DB: Cria token pessoal Sanctum
    API-->>SPA: JSON com message e data do usuário/token
    SPA->>SPA: Persiste usuário e token no authStore
    SPA->>API: Chamadas privadas com Bearer token
    API->>DB: auth:sanctum resolve usuário
    Usuario->>SPA: Solicita logout
    SPA->>API: POST /api/auth/logout
    API->>DB: Revoga somente o token atual
    API-->>SPA: Confirma logout
    SPA->>SPA: Limpa a sessão local
~~~

O registro exige nome, email único e senha confirmada com mínimo de oito caracteres. RegisterRequest e LoginRequest removem espaços do email e convertem para minúsculas. O cadastro e o login têm limitadores próprios em AppServiceProvider. O logout remove o token atual; outros tokens do usuário não são revogados.

## Mapa de navegação da SPA

| Caminho | Página | Função |
|---|---|---|
| /login | pages/auth/LoginPage.vue | Login público; visitante. |
| /cadastro | pages/auth/RegisterPage.vue | Cadastro público; visitante. |
| /dashboard | pages/dashboard/DashboardPage.vue | Dashboard financeiro. |
| /categorias | pages/categories/CategoriesPage.vue | Categorias de entrada e saída. |
| /transacoes | pages/transactions/TransactionsPage.vue | Transações de uma competência e filtros locais. |
| /reserva-mensal | pages/monthly-reserve/MonthlyReservePage.vue | Itens de reserva e investimento, saldos declarados e competências registradas. |

AuthenticatedLayout contém a navegação privada; PublicLayout atende autenticação. Os services Vue centralizam chamadas por módulo e usam o httpClient comum.

## Entidades e relações

~~~mermaid
erDiagram
    USERS ||--o{ CATEGORIES : owns
    USERS ||--o{ TRANSACTIONS : owns
    CATEGORIES ||--o{ TRANSACTIONS : classifies
    USERS ||--o{ MONTHLY_RESERVES : owns
    USERS ||--o{ RESERVE_ACCOUNTS : owns
    RESERVE_ACCOUNTS ||--o{ RESERVE_ACCOUNT_ENTRIES : snapshots
    RESERVE_ACCOUNTS ||--o{ RESERVE_ACCOUNT_STATUS_ENTRIES : status

    USERS {
        bigint id PK
        string name
        string email UK
        string password
    }
    CATEGORIES {
        bigint id PK
        bigint user_id FK
        string name
        enum type
    }
    TRANSACTIONS {
        bigint id PK
        bigint user_id FK
        bigint category_id FK
        string description
        decimal amount
        enum type
        enum status
        string competency
        boolean is_recurring
    }
    MONTHLY_RESERVES {
        bigint id PK
        bigint user_id FK
        string competency
        text observations
    }
    RESERVE_ACCOUNTS {
        bigint id PK
        bigint user_id FK
        string name
        enum type
        boolean active
        boolean archive_status_needs_review
    }
    RESERVE_ACCOUNT_ENTRIES {
        bigint id PK
        bigint reserve_account_id FK
        string competency
        decimal balance
        text note
    }
    RESERVE_ACCOUNT_STATUS_ENTRIES {
        bigint id PK
        bigint reserve_account_id FK
        string competency
        boolean active
    }
~~~

As tabelas do módulo de cartões (cards, card_categories, card_purchases e card_installments), a coluna legada monthly_reserves.investimento e a tabela monthly_reserve_entries continuam no banco apenas para preservar dados; nenhum código da aplicação as lê ou grava. Restrições e valores exatos devem ser confirmados nas migrations atuais.

## Regras comuns de entrada, autorização e resposta

- Competências usam YYYY-MM e CompetencyRule valida formato e mês. No backend, cálculos de competência anterior e janelas de meses usam app/Support/Competencia.php.
- Rotas de cadastro/login são públicas; as demais rotas listadas em routes/api.php estão sob auth:sanctum.
- O user_id de gravações vem da identidade autenticada, não do body.
- Repositories e Services limitam consultas e mutações ao usuário. IDs de relações são verificados para o mesmo usuário e regras do módulo.
- Responses da API são JSON. Criação normalmente retorna 201, consulta/atualização 200, exclusão 204 e validação inválida 422.
- Erros de domínio são tratados no handler central em bootstrap/app.php: RecursoNaoEncontradoException responde 404 (recurso inexistente ou de outro usuário) e DomainException responde 422. Controllers não têm try/catch.
- Form Requests fazem validação de borda; Services verificam regras de domínio não expressas apenas pela validação declarativa.

## Módulos e interdependências

### Categorias e transações

Categorias aceitam income e expense e são únicas por usuário, nome e tipo. Transações exigem uma categoria do mesmo usuário cujo tipo coincida com o tipo da transação. Categorias com transações não podem ser excluídas nem mudar de tipo (422).

~~~mermaid
flowchart TD
    CategoryPage["Categorias"] --> CategoryService["CategoryService"]
    CategoryService --> CategoryTable[("categories")]
    TransactionPage["Transações"] --> TransactionServiceVue["transactionService"]
    TransactionServiceVue --> TransactionAPI["/api/transactions?competency=YYYY-MM"]
    CategoryServiceVue["categoryService"] --> TransactionPage
    TransactionAPI --> Request["Form Request"]
    Request --> Controller["TransactionController"]
    Controller --> Domain["TransactionService"]
    Domain --> CheckCategory{"Categoria do usuário e tipo compatível?"}
    CheckCategory -->|"não"| Invalid["DomainException; resposta 422"]
    CheckCategory -->|"sim"| TransactionRepo["TransactionRepository"]
    TransactionRepo --> TransactionTable[("transactions")]
    TransactionRepo --> CategoryTable
    TransactionTable --> Dashboard["Dashboard (lido a cada consulta)"]
    ReserveTables["Saldos declarados de reservas e investimentos"] --> Dashboard
~~~

A listagem de transações exige competência. Status paid e pending entram nos totais. is_recurring não gera transações futuras.

### Dashboard financeiro

O DashboardController expõe somente GET /dashboard/analytics, com janela de 2 a 12 meses (padrão 6). O dashboard agrega transações e os saldos vigentes dos itens patrimoniais e é calculado a cada requisição, sem cache.

Para usuário u e competência c:

~~~text
Entradas(c) = soma das transações income em c (pagas e pendentes)
Gastos(c)   = soma das transações expense em c (pagas e pendentes)
SaldoDoMês(c) = Entradas(c) - Gastos(c)

SaldoVigente(item, c) = último balance declarado com competência <= c (0 se não houver)
Reserva(c)      = soma dos saldos vigentes dos itens reserve ativos em c
Investimento(c) = soma dos saldos vigentes dos itens investment ativos em c
TotalGuardado(c) = Reserva(c) + Investimento(c)
VariaçãoPatrimonial(c) = TotalGuardado(c) - TotalGuardado(c - 1 mês)
~~~

O status de cada item em c é o último registro de status com competência <= c; arquivar um item retira seu saldo apenas a partir da competência informada. O saldo do mês não altera o patrimônio: os saldos de Reservas são declarados pelo usuário.

Analytics inclui overview, comparação com o mês anterior, KPIs, ranking e participação por categoria, evolução patrimonial, fluxo de caixa, heatmap e insights. As médias usam todos os meses da janela, inclusive vazios. best_month e worst_month são o maior e o menor remaining_amount. income_commitment_rate é gastos/entradas × 100; savings_rate é saldo/entradas × 100; ambos são zero quando não há entradas.

A comparação mensal usa a diferença do valor atual menos o anterior. Para variações percentuais em que o anterior é menor ou igual a zero, o resultado é 100 quando o atual é positivo e 0 nos demais casos. A participação por categoria divide o total da categoria pelo total de gastos. O heatmap classifica participações a partir de 40% como critical, 25% como warning, 12% como attention e o restante como safe.

### Reservas e investimentos

- ReserveAccount é um item patrimonial com nome, tipo (reserve ou investment) e estado. É arquivado, não excluído.
- ReserveAccountEntry registra o saldo total declarado do item na competência, não um movimento. Sem declaração na competência, vale a mais recente anterior (is_inherited).
- ReserveAccountStatusEntry registra a competência efetiva de arquivamento ou reativação.
- MonthlyReserve é única por usuário e competência e guarda apenas as observações. POST /monthly-reserves faz upsert por competência; DELETE remove também os saldos declarados naquela competência, em uma transação.
- PUT /reserve-account-balances grava vários saldos da mesma competência em uma transação. A tela envia renomeações, depois os saldos alterados e, por fim, o registro da competência.
- As regras de saldo e status vigentes ficam somente em ReserveAccountService e servem tanto à tela quanto ao dashboard.

Detalhes em .ai/backend/contexts/monthly-reserve.md.

### Cartões

O módulo de cartões está indisponível temporariamente. Não há rotas, telas nem código de cartões; as tabelas foram mantidas no banco apenas para preservar os dados.

## Endpoints da API

Todas as rotas usam o prefixo /api. Register e login são públicos; as demais exigem auth:sanctum. Métodos exatos estão em routes/api.php.

| Área | Endpoints | Parâmetros/observações |
|---|---|---|
| Autenticação | POST /auth/register, POST /auth/login, POST /auth/logout | Logout protegido; cadastro/login têm throttles próprios. |
| Categorias | GET/POST /categories; GET/PUT/PATCH/DELETE /categories/{id} | Categoria por usuário. |
| Transações | GET/POST /transactions; GET/PUT/PATCH/DELETE /transactions/{id} | GET exige competency válida. |
| Competências de reserva | GET/POST /monthly-reserves; DELETE /monthly-reserves/{id} | POST é upsert por competência (201 ao criar, 200 ao atualizar). |
| Itens de reserva | GET/POST /reserve-accounts; PUT/PATCH /reserve-accounts/{id}; PUT /reserve-account-balances | GET aceita competency e include_archived. Não há show nem delete para o item. |
| Dashboard | GET /dashboard/analytics | competency obrigatório; months de 2 a 12, padrão 6. |

## Processamento síncrono

Não há filas, eventos de domínio nem cache no dashboard. config/queue.php usa apenas o driver sync, e toda gravação é concluída na própria requisição. Por isso, qualquer cadastro, edição ou exclusão de transação, categoria ou reserva aparece na consulta seguinte ao dashboard.

## Arquivos de referência

| Área | Arquivos principais |
|---|---|
| Rotas e bootstrap | routes/api.php, routes/web.php, bootstrap/app.php |
| Sessão | AuthController, AuthService, RegisterRequest, LoginRequest, authStore.ts, httpClient.ts |
| Categorias e transações | CategoryService, TransactionService, seus Repositories, Requests e Resources |
| Reservas | ReserveAccountService, MonthlyReserveService, repositories, models e migrations |
| Dashboard | MonthlySummaryService, FinancialAnalyticsService, CategoryAnalyticsService, MonthlyComparisonService |
| Competências | app/Support/Competencia.php, app/Rules/CompetencyRule.php |
| Persistência | database/migrations |
| Frontend | frontend/src/pages, services, stores e router |
