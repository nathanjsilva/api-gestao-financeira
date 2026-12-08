# Análise funcional e SOLID — API Gestão Financeira

> **Data da análise:** 2026-12-07 · **Commit analisado:** `7aa4e6f` (branch `master`, árvore limpa)
> **Natureza:** somente leitura e análise. Nenhum arquivo de código foi alterado para produzir este documento.
> **Relação com outros documentos:** este arquivo **não substitui** `AGENTS.md` (normativo) nem os contextos em `.ai/`. Ele complementa `docs/auditoria-funcional-financeira.md` e `docs/auditoria-regras-negocio-integracao.md`, que descrevem regras anteriores à revisão financeira de 2026-11 e hoje estão parcialmente desatualizados (ver item **P19**).

## Legenda usada em todo o documento

| Marca | Significado |
|---|---|
| **[Fato]** | Observado diretamente no código, na configuração ou na execução de um comando. |
| **[Inferência]** | Dedução provável a partir do código ("provavelmente", "parece"). Precisa de confirmação. |
| **[Opinião]** | Preferência de estilo ou julgamento de design; outra escolha também seria defensável. |
| **[Dúvida]** | Regra de negócio que o código não permite deduzir com segurança; listada na Etapa 7.7. |
| **[Hipotético]** | Exemplo de código que não existe no projeto, escrito seguindo os padrões dele. |

Referências de código seguem o formato `arquivo:linha` ou `arquivo:início-fim`.

---

## Sumário

- [Etapa 1 — Reconhecimento](#etapa-1--reconhecimento)
- [Etapa 2 — Como o sistema funciona hoje](#etapa-2--como-o-sistema-funciona-hoje)
- [Etapa 3 — Redundâncias, inconsistências e lacunas](#etapa-3--redundâncias-inconsistências-e-lacunas)
- [Etapa 4 — Como o sistema deveria se comportar](#etapa-4--como-o-sistema-deveria-se-comportar)
- [Etapa 5 — Melhorias de funcionalidade](#etapa-5--melhorias-de-funcionalidade)
- [Etapa 6 — Análise SOLID](#etapa-6--análise-solid)
- [Etapa 7 — Resumo final e plano](#etapa-7--resumo-final-e-plano)

---

## Etapa 1 — Reconhecimento

### 1.1 Objetivo do sistema e público-alvo

**[Fato]** É uma aplicação de **finanças pessoais**. Cada usuário registra, por competência mensal (`YYYY-MM`):

- **receitas e despesas** (transações classificadas por categorias próprias, com status `paid`/`pending`);
- **saldos patrimoniais** de itens de *Reserva* e *Investimento*, declarados como "fotografia" do saldo total do mês;
- **compras de cartão** (à vista ou parceladas), com parcelas geradas automaticamente — módulo hoje **oculto no frontend** (commit `4ef26fa`);
- um **dashboard analítico** com comparações, KPIs, rankings, fluxo de caixa, evolução patrimonial e insights.

**[Inferência]** O público é uma pessoa física (ou uma família, dado o campo `responsible_person` dos cartões) que quer acompanhar orçamento mensal e patrimônio. Não há perfis/papéis: todo usuário autenticado tem as mesmas permissões sobre os próprios dados. O arquivo `database/demo_user_seed.sql` sugere uso em demonstração/portfólio.

### 1.2 Stack e versões

| Camada | Tecnologia | Fonte |
|---|---|---|
| Linguagem backend | PHP `^8.3` (imagem Docker `php:8.4-apache`) | `composer.json:9`, `Dockerfile:1` |
| Framework | Laravel `^13.0` | `composer.json:10` |
| Autenticação | Laravel Sanctum `^4.3` (tokens pessoais Bearer) | `composer.json:11`, `routes/api.php:22` |
| Testes backend | PHPUnit `^12.5.12`, Mockery, Faker | `composer.json` (require-dev) |
| Estilo PHP | Laravel Pint `^1.27` (sem `pint.json`, usa preset padrão) | `composer.json:18` |
| Banco | MySQL 8 (Docker) / SQLite em memória nos testes | `docker-compose.yml`, `phpunit.xml:26-27` |
| Cache | Driver padrão `database`; Redis disponível no Compose; `array` nos testes | `config/cache.php:18`, `.env.example:40`, `phpunit.xml:25` |
| Frontend | Vue `^3.5`, Vue Router `^4.6`, Pinia `^3`, Axios `^1.16`, ApexCharts | `frontend/package.json` |
| Build frontend | Vite `^6`, Tailwind CSS `^4.3`, TypeScript `^5.7` (`strict: false`) | `frontend/package.json`, `frontend/tsconfig.json` |
| Typecheck | `tsc --noEmit` (o `vue-tsc` está instalado, mas não é usado) | `frontend/package.json` scripts |
| Deploy | Webhook HMAC em push para `master` (pasta `deploy/`, `docs/deploy-oracle-cloud.md`) | `deploy/`, `docs/` |

### 1.3 Arquitetura

**[Fato]** Monólito Laravel servindo **apenas API JSON** (`/api`) + SPA Vue separada (`frontend/`). A rota web `/` ainda devolve a view `welcome` (`routes/web.php:5-7`).

Backend em **camadas** (convenção do `AGENTS.md`):

```
Rota (+ middleware auth:sanctum / throttle)
  → FormRequest (validação e normalização)
  → Controller (extrai usuário + dados validados; converte DomainException em HTTP)
  → Service (regras de negócio, transações de banco, eventos)
  → Repository (queries Eloquent / Query Builder)
  → Model (Eloquent)
  ← Resource (formato JSON de saída)
```

Padrões identificados:

| Padrão | Onde | Observação |
|---|---|---|
| Repository | `app/Repositories/*` | Classes concretas; a pasta `app/Repositories/Contracts/` existe só com `.gitkeep`. |
| Service Layer | `app/Services/*` | Um service por agregado + services de analytics. |
| Observer / Pub-Sub | `app/Events/*`, `app/Listeners/*` | Usado só para invalidar cache. |
| Cache-aside com versionamento de chave | `FinancialAnalyticsService:21-35`, `CardDashboardService:16-46` | A versão por usuário compõe a chave. |
| Snapshot + herança temporal | `ReserveAccountEntry` | Mês sem declaração herda o último saldo. |
| Fact table desnormalizada | `card_installments` | Parcelas copiam usuário, cartão, categoria e tipo de pagamento. |
| Value formatting no front | `frontend/src/helpers/*` | Moeda, percentual, competência. |
| Composables | `useLoading`, `useFormErrors`, `usePagination` | Estado de UI reutilizável. |

Organização de pastas: `app/Http/{Controllers/Api,Requests/<Módulo>,Resources,Middleware}`, `app/{Services,Repositories,Models,Events,Listeners,Rules}`; frontend em `frontend/src/{pages,components/<módulo>,services/<módulo>,stores,composables,helpers,constants,middleware,router,layouts}`.

### 1.4 Diagrama de arquitetura

```mermaid
flowchart LR
    subgraph SPA["SPA Vue 3 (frontend/)"]
        Pages["Pages<br/>Dashboard, Transações, Categorias, Reserva"]
        Comp["Components<br/>base, dashboard, reserve, transactions"]
        Svc["services/*Service.ts"]
        Http["httpClient.ts (Axios + Bearer + 401)"]
        Store["authStore (Pinia + localStorage)"]
        Pages --> Comp
        Pages --> Svc --> Http
        Http --> Store
    end

    subgraph API["Laravel 13 (app/)"]
        MW["ForceJsonResponse + throttle + auth:sanctum"]
        Ctrl["Controllers/Api"]
        Req["FormRequests + CompetencyRule"]
        Serv["Services"]
        Repo["Repositories"]
        Res["Resources"]
        Ev["Events: DadosFinanceirosAlterados, CartaoDadosAlterados"]
        Lis["Listeners: InvalidarCache*"]
        MW --> Req --> Ctrl --> Serv --> Repo
        Ctrl --> Res
        Serv --> Ev --> Lis
    end

    DB[("MySQL / SQLite")]
    Cache[("Cache: database | redis | array")]

    Http -- "JSON /api" --> MW
    Repo --> DB
    Serv -- "Cache::remember" --> Cache
    Lis -- "Cache::increment" --> Cache
```

### 1.5 Integrações externas

| Integração | Situação |
|---|---|
| Autenticação | Sanctum, token pessoal; sem OAuth/SSO. Logout revoga só o token atual (`AuthService:47-50`). |
| APIs de terceiros | **Nenhuma** encontrada. `config/services.php` é o padrão do Laravel. |
| Storage de arquivos | Não usado pelo domínio. |
| Filas | `QUEUE_CONNECTION=sync` nos testes; não há jobs no código de domínio. |
| E-mail | Não usado (há listener padrão `SendEmailVerificationNotification`, mas não há fluxo de verificação). |
| Deploy | Webhook HMAC (fora do código da aplicação). |

### 1.6 Estado de qualidade

| Aspecto | Situação | Evidência |
|---|---|---|
| Testes backend | **[Fato]** 45 testes, 222 asserções, **todos passando** (executado em 2026-12-07 com PHP 8.4 portátil: `php artisan test`). | Saída do comando |
| Cobertura por módulo | **[Fato]** Cartões (5 arquivos), contas de reserva (9 testes), reserva mensal (3), migration de legado (1). **Sem testes** para autenticação, categorias, transações e endpoints do dashboard geral (exceto 2 testes de integração com cartões). | `tests/Feature/*` |
| Cobertura aproximada | **[Inferência]** ~40–50% dos fluxos de negócio; não há relatório de cobertura configurado. | — |
| Testes frontend | **Nenhum.** Não há Vitest/Jest/Playwright. | `frontend/package.json` |
| Lint/format | Pint instalado (sem config própria). Sem ESLint/Prettier no frontend. Typecheck roda `tsc`, que **não** verifica os blocos `<script>` dos `.vue`. | `composer.json`, `frontend/package.json` |
| Tratamento de erros | `DomainException` capturada **em cada Controller** e convertida em 404/422 por comparação de texto da mensagem; `bootstrap/app.php:22-24` (`withExceptions`) está vazio. Erros de banco (FK, unique) viram **500**. | ver P10, P11, P12 |
| Logs | Configuração padrão; nenhum log de domínio. | `config/logging.php` |
| Configuração | `.env.example` versionado; segredos fora do repositório. | — |

### 1.7 O que foi e o que não foi analisado (Etapa 1)

- **Analisado:** todos os arquivos PHP de `app/`, `routes/`, `bootstrap/app.php`, migrations, testes, `.ai/*`, `AGENTS.md`, `README.md`, configurações de cache, `docker-compose.yml`, `Dockerfile`, todo o `frontend/src` das telas ativas (Dashboard, Transações, Categorias, Reserva, layout, services, helpers, store, guards, router).
- **Lido superficialmente:** páginas e componentes do módulo de cartões no frontend (~2.000 linhas, hoje sem rota), componentes de gráfico.
- **Não analisado:** pasta `deploy/`, `docs/postman/*.json`, `vendor/` (exceto `Illuminate/Cache/DatabaseStore.php` e `ArrayStore.php` para confirmar P1), dados reais de produção, configuração real do servidor (`.env` de produção).

---

## Etapa 2 — Como o sistema funciona hoje

### 2.1 Mapa de funcionalidades

| # | Funcionalidade | Ator | Onde começa | Arquivos principais | Lê / grava | Regras de negócio | Status |
|---|---|---|---|---|---|---|---|
| F1 | Cadastro de usuário | Visitante | `/cadastro` → `POST /api/auth/register` | `RegisterPage.vue`, `AuthController:19-38`, `AuthService:16-25`, `RegisterRequest` | grava `users`, `personal_access_tokens` | e-mail único e minúsculo; senha ≥ 8 confirmada; throttle 3/min por e-mail+IP | Completa |
| F2 | Login | Visitante | `/login` → `POST /api/auth/login` | `LoginPage.vue`, `AuthController:40-62`, `AuthService:27-40` | lê `users`; grava token | 401 genérico para credenciais inválidas; throttle 5/min | Completa |
| F3 | Logout | Usuário | botão no layout → `POST /api/auth/logout` | `AuthenticatedLayout.vue:43-55`, `AuthService:47-50` | apaga token atual | limpa sessão local mesmo se a API falhar | Completa |
| F4 | CRUD de categorias financeiras | Usuário | `/categorias` | `CategoriesPage.vue`, `CategoryController`, `CategoryService`, `CategoryRepository` | `categories` | única por (usuário, nome, tipo); tipo `income`/`expense` | **Parcial** — excluir com transações gera 500 (P11); trocar só o tipo pode gerar 500 (P12) |
| F5 | CRUD de transações por competência | Usuário | `/transacoes` | `TransactionsPage.vue`, `TransactionController`, `TransactionService`, `TransactionRepository` | `transactions` | categoria do mesmo usuário **e mesmo tipo**; valor ≥ 0,01; `is_recurring` apenas informativo | Completa (totais da tela divergem do dashboard — P2) |
| F6 | Itens patrimoniais (Reserva/Investimento) | Usuário | `/reserva-mensal` → editor | `MonthlyReserveEditor.vue`, `ReserveAccountController`, `ReserveAccountService` | `reserve_accounts`, `reserve_account_status_entries` | tipo imutável após criação; arquivar/reativar exige competência efetiva | Completa |
| F7 | Declaração de saldos por competência | Usuário | editor → `PUT /api/reserve-account-balances` | `MonthlyReserveEditor.vue:97-113`, `ReserveAccountService:145-176` | `reserve_account_entries` | saldo é **total** (não aporte); sem declaração herda o anterior; lote atômico | Completa |
| F8 | Registro de competência ("reserva mensal") | Usuário | editor → `POST/PUT /api/monthly-reserves` | `MonthlyReservePage.vue`, `MonthlyReserveService:46-99` | `monthly_reserves` | uma por usuário+competência; `investimento` só aceita 0 | **Parcial/vestigial** — ver P3 |
| F9 | Lançamentos legados de investimento | — | `/api/monthly-reserves/{id}/entries` | `MonthlyReserveEntryController`, `MonthlyReserveService:101-121` | lê `monthly_reserve_entries` | escrita sempre retorna 422 | **Código morto** (escrita) — P4 |
| F10 | Dashboard analítico geral | Usuário | `/dashboard` → `GET /api/dashboard/analytics` | `DashboardPage.vue`, `FinancialAnalyticsService`, `DashboardService`, `CategoryAnalyticsService`, `MonthlyComparisonService` | lê transações, saldos, parcelas | realizados = só `paid`; patrimônio = soma dos saldos vigentes; cache 5 min | Completa, com cache defeituoso (P1) |
| F11 | Endpoints auxiliares do dashboard | (nenhum consumidor no front) | `GET /api/dashboard/{monthly-summary,category-comparison,monthly-evolution,month-comparison}` | `DashboardController:39-83`, `DashboardService:18-114` | leitura | mesmas fórmulas do resumo mensal | **Sem uso pela SPA** — P6 |
| F12 | Cartões (CRUD, arquivar) | Usuário | API `/api/cards` (sem tela) | `CardController`, `CardService`, `CardsPage.vue` (sem rota) | `cards` | excluir bloqueado se há compras | Backend completo; **frontend oculto** — P5 |
| F13 | Categorias de cartão | Usuário | API `/api/card-categories` (sem tela) | `CardCategoryController`, `CardCategoryService` | `card_categories` | única por usuário+nome; exclusão bloqueada se há compras | Backend completo; frontend oculto |
| F14 | Compras de cartão com parcelas | Usuário | API `/api/card-purchases` (sem tela) | `CardPurchaseService:47-133`, `CardInstallmentRepository` | `card_purchases`, `card_installments` | parcelas calculadas em centavos, resto nas últimas; edição apaga e regera parcelas | Backend completo; frontend oculto |
| F15 | Dashboard de cartões | Usuário | API `/api/card-dashboard/*` (sem tela) | `CardDashboardService`, `CardAnalyticsService` | lê `card_installments` | média histórica conta meses sem compra como zero | Backend completo; frontend oculto |
| F16 | Gastos de cartão no dashboard geral | Usuário | bloco `card_expenses` no `/dashboard` | `FinancialAnalyticsService:59-61,80-83`, `CardExpensesByCategory.vue` | lê `card_installments` | separado dos totais de transações | Completa, mas **sem forma de cadastrar compras pela UI** (P5) |
| F17 | Histórico de saldos/status por item | (nenhum consumidor no front) | `GET /api/reserve-accounts/{id}/entries`, `/status-history`; `PUT/DELETE .../entries/{YYYY-MM}` | `ReserveAccountEntryController` | `reserve_account_entries`, `reserve_account_status_entries` | — | **Sem uso pela SPA** — P6 |
| F18 | Migração/arquivo de investimentos legados | Operação (migration) | `php artisan migrate` | `2026_11_04_00000{2,3}_*.php` | arquiva e zera `monthly_reserves.investimento` e `monthly_reserve_entries.amount` | idempotente, com rollback | Completa (exige autorização para rodar em produção) |

### 2.2 Fluxo das funcionalidades principais

#### F5 — Criar transação

1. **Entrada:** `TransactionForm` → `transactionService.create(payload)` (`TransactionsPage.vue:199-216`).
2. **Validação:** `StoreTransactionRequest` — `category_id` existe **e pertence ao usuário**; `amount ≥ 0.01`; `type`, `status` em listas fechadas; `competency` via `CompetencyRule`; `is_recurring` booleano obrigatório.
3. **Regra:** `TransactionService::validarCategoriaDaTransacao` (`:95-104`) exige categoria do mesmo **tipo** da transação → `DomainException` → 422.
4. **Persistência:** `TransactionRepository::criar` com `user_id` do token.
5. **Efeitos:** `event(new DadosFinanceirosAlterados)` → `InvalidarCacheDashboard` incrementa a versão do cache.
6. **Saída:** `201` + `TransactionResource`. A tela recarrega a lista da competência.

Tratado: categoria de outro usuário (422 pela validação), tipo incompatível (422).
**Não tratado:** concorrência (irrelevante aqui); a tela não reage automaticamente à mudança de competência no filtro (exige clicar em "Filtrar", `TransactionsPage.vue:283-284`).

#### F7/F8 — Salvar saldos patrimoniais da competência (fluxo mais complexo da SPA)

1. Usuário escolhe competência no `MonthlyReserveEditor` → `watch` carrega `GET /reserve-accounts?competency=X&include_archived=1` (`MonthlyReserveEditor.vue:79-95`).
2. `ReserveAccountService::listarComSaldo` (`:34-69`) calcula, **conta a conta**, status vigente e saldo vigente atual/anterior (3 queries por conta).
3. Ao enviar (`handleSubmit`, `:143-166`):
   - para cada item com nome alterado → `PUT /reserve-accounts/{id}` (um request por item, fora de transação);
   - itens com saldo/nota alterados → **um** `PUT /reserve-account-balances` (atômico, `DB::transaction` em `ReserveAccountService:147-171`);
   - depois, `POST /monthly-reserves` (se não há `currentId`) ou `PUT /monthly-reserves/{id}`.
4. Cada escrita emite `DadosFinanceirosAlterados`.

**Casos não tratados [Fato]:**
- O editor principal da página (`MonthlyReservePage.vue:195-199`) sempre começa sem `reserveId`. Se a competência escolhida **já tem** `monthly_reserves`, os saldos são gravados e em seguida o `POST` falha com 422 (`StoreMonthlyReserveRequest:19-29`, regra `unique`). O usuário vê erro, mas os saldos **já foram salvos** — sucesso parcial sem feedback correto.
- Falha no meio das renomeações deixa parte dos nomes alterados.

#### F10 — Dashboard analítico

1. `DashboardPage.vue:37-57` chama `GET /dashboard/analytics?competency&months` **a cada mudança** dos inputs (sem debounce nem cancelamento).
2. `FinancialAnalyticsRequest`: `months` entre 2 e 12.
3. `FinancialAnalyticsService::obterPainelAnalitico` (`:21-28`) → `Cache::remember` com chave versionada.
4. Em cache miss, `montarPainel` (`:37-90`):
   - `DashboardService::obterEvolucaoMensal` → `obterResumosBaseIndexados` (`DashboardService:134-207`): agrega transações por competência/tipo/status e saldos patrimoniais vigentes (`ReserveAccountEntryRepository:71-155`);
   - ranking de categorias (`CategoryAnalyticsService`), ranking de cartão (`CardAnalyticsService`), comparação (`MonthlyComparisonService`), KPIs, fluxo, heatmap e insights.
5. Saída: `DashboardAnalyticsResource` (11 blocos).

**Não tratado:** respostas fora de ordem (uma resposta antiga pode sobrescrever a nova); `months` > 12 digitado gera 422 com mensagem técnica; invalidação de cache não funciona como esperado (P1).

#### F14 — Compra parcelada de cartão (backend)

1. `StoreCardPurchaseRequest` valida cartão/categoria do usuário, `installments_total ≤ 60`, `starting_installment_number ≤ installments_total`.
2. `CardPurchaseService::criar` (`:75-103`): valida cartão e categoria **ativos**, normaliza à vista para 1/1, grava compra e parcelas numa `DB::transaction`.
3. `calcularParcelas` (`:47-73`): divide em centavos; o resto vai para as **últimas** parcelas; começa a gerar na parcela K mantendo o valor da divisão original por N.
4. `CartaoDadosAlterados` → invalida cache de cartões **e** do dashboard geral.

#### F6 — Arquivar item patrimonial

1. Editor → `confirm()` → `PUT /reserve-accounts/{id}` com `{active:false, competency}`.
2. `UpdateReserveAccountRequest`: `competency` obrigatório quando há `active`; `type` proibido.
3. `ReserveAccountService::atualizar` (`:88-115`): itens legados com `archive_status_needs_review` exigem confirmação; grava status por competência e atualiza a conta (**duas escritas sem transação**).

### 2.2.1 Diagramas de sequência

**(a) Login e sessão**

```mermaid
sequenceDiagram
    actor U as Usuário
    participant LP as LoginPage.vue
    participant AS as authStore
    participant HC as httpClient
    participant AC as AuthController
    participant SV as AuthService
    participant UR as UserRepository
    U->>LP: e-mail + senha
    LP->>HC: POST /auth/login
    HC->>AC: LoginRequest (trim + lowercase)
    AC->>SV: validarCredenciais(email, senha)
    SV->>UR: buscarPorEmail
    UR-->>SV: User | null
    SV-->>AC: User | null (Hash::check)
    alt credenciais inválidas
        AC-->>HC: 401 "Credenciais invalidas."
        HC->>AS: clearSession() (interceptor 401)
    else válidas
        AC->>SV: gerarToken(user)
        AC-->>LP: 200 {id, name, email, token}
        LP->>AS: setSession() → localStorage
    end
```

**(b) Criar transação**

```mermaid
sequenceDiagram
    actor U as Usuário
    participant TP as TransactionsPage.vue
    participant TC as TransactionController
    participant TS as TransactionService
    participant CR as CategoryRepository
    participant TR as TransactionRepository
    participant EV as Evento DadosFinanceirosAlterados
    U->>TP: preenche formulário
    TP->>TC: POST /transactions
    Note over TC: StoreTransactionRequest valida<br/>categoria do usuário
    TC->>TS: criar(userId, dados)
    TS->>CR: buscarPorIdTipoEUsuarioId
    alt tipo incompatível
        TS-->>TC: DomainException
        TC-->>TP: 422
    else ok
        TS->>TR: criar(...)
        TS->>EV: dispatch
        EV-->>EV: InvalidarCacheDashboard (registrado 2x)
        TC-->>TP: 201 TransactionResource
        TP->>TC: GET /transactions?competency
    end
```

**(c) Salvar saldos da competência (editor de reservas)**

```mermaid
sequenceDiagram
    actor U as Usuário
    participant ED as MonthlyReserveEditor.vue
    participant RA as ReserveAccount API
    participant RS as ReserveAccountService
    participant MR as MonthlyReserve API
    U->>ED: altera nomes/saldos e envia
    loop cada item renomeado
        ED->>RA: PUT /reserve-accounts/{id} {name}
    end
    ED->>RA: PUT /reserve-account-balances {competency, entries}
    RA->>RS: definirSaldosDoMesEmLote (DB::transaction)
    RS-->>ED: 200
    alt editor sem currentId
        ED->>MR: POST /monthly-reserves {competency}
        MR-->>ED: 201 ou 422 se a competência já existe
        Note over ED,MR: no 422 os saldos já foram gravados
    else editando
        ED->>MR: PUT /monthly-reserves/{id}
    end
    ED->>RA: GET /reserve-accounts?competency&include_archived=1
```

**(d) Dashboard analítico com cache**

```mermaid
sequenceDiagram
    participant DP as DashboardPage.vue
    participant DC as DashboardController
    participant FA as FinancialAnalyticsService
    participant C as Cache
    participant DS as DashboardService
    participant TR as TransactionRepository
    participant RE as ReserveAccountEntryRepository
    participant CI as CardInstallmentRepository
    DP->>DC: GET /dashboard/analytics?competency&months
    DC->>FA: obterPainelAnalitico
    FA->>C: get dashboard:user:{id}:version (padrão 1)
    FA->>C: remember(chave versionada, 5 min)
    alt cache miss
        FA->>DS: obterEvolucaoMensal
        DS->>TR: soma por competência, tipo e status
        DS->>RE: saldos vigentes por tipo e competência
        FA->>TR: gastos por categoria atual/anterior
        FA->>CI: parcelas por categoria atual/anterior
        FA-->>C: painel montado
    end
    FA-->>DC: array do painel
    DC-->>DP: DashboardAnalyticsResource
```

**(e) Compra parcelada (backend, sem tela hoje)**

```mermaid
sequenceDiagram
    participant API as CardPurchaseController
    participant S as CardPurchaseService
    participant CR as CardRepository / CardCategoryRepository
    participant PR as CardPurchaseRepository
    participant IR as CardInstallmentRepository
    API->>S: criar(userId, dados)
    S->>CR: cartão e categoria ativos do usuário?
    S->>S: normalizarPagamento (à vista → 1/1)
    S->>PR: criar compra (DB::transaction)
    S->>S: calcularParcelas (centavos, resto nas últimas)
    S->>IR: criarEmLote
    S-->>API: compra + parcelas
    Note over S: event CartaoDadosAlterados →<br/>cache cartões + cache dashboard geral
```

### 2.3 Como as funcionalidades se relacionam

#### Mapa de dependências atual

```mermaid
flowchart TD
    Cat[Categorias] -->|tipo deve coincidir| Tx[Transações]
    Tx -->|somas paid/pending| DashS[DashboardService<br/>resumo mensal]
    Itens[Itens Reserva/Investimento] --> Saldos[Saldos por competência]
    Status[Status por competência] --> Saldos
    Saldos -->|saldo vigente| DashS
    DashS --> FA[FinancialAnalyticsService<br/>painel]
    DashS -->|saldo_calculado| MR[Monthly Reserve<br/>lista de competências]
    Cartoes[Cartões] --> Compras[Compras]
    CatCartao[Categorias de cartão] --> Compras
    Compras -->|gera| Parcelas[Parcelas]
    Parcelas --> CardDash[CardDashboardService]
    Parcelas -->|card_expenses| FA
    CatAn[CategoryAnalyticsService] --> FA
    CardAn[CardAnalyticsService] --> FA
    CardAn --> CardDash
    MC[MonthlyComparisonService] --> FA
    Legado[(Lançamentos legados<br/>monthly_reserve_entries)] -.->|somente leitura| MR
    Tx -. evento .-> CacheG[(cache dashboard)]
    Saldos -. evento .-> CacheG
    Cat -. evento .-> CacheG
    Compras -. evento .-> CacheG
    Compras -. evento .-> CacheC[(cache cartões)]
```

#### Modelo de dados

```mermaid
erDiagram
    USERS ||--o{ CATEGORIES : possui
    USERS ||--o{ TRANSACTIONS : possui
    CATEGORIES ||--o{ TRANSACTIONS : "classifica (restrict on delete)"
    USERS ||--o{ MONTHLY_RESERVES : possui
    MONTHLY_RESERVES ||--o{ MONTHLY_RESERVE_ENTRIES : "legado (cascade)"
    USERS ||--o{ RESERVE_ACCOUNTS : possui
    RESERVE_ACCOUNTS ||--o{ RESERVE_ACCOUNT_ENTRIES : "saldo por competência"
    RESERVE_ACCOUNTS ||--o{ RESERVE_ACCOUNT_STATUS_ENTRIES : "status por competência"
    USERS ||--o{ CARDS : possui
    USERS ||--o{ CARD_CATEGORIES : possui
    CARDS ||--o{ CARD_PURCHASES : "restrict on delete"
    CARD_CATEGORIES ||--o{ CARD_PURCHASES : "restrict on delete"
    CARD_PURCHASES ||--|{ CARD_INSTALLMENTS : "gera (cascade)"

    CATEGORIES {
        bigint id
        string name
        enum type
    }
    TRANSACTIONS {
        bigint id
        decimal amount
        enum type
        enum status
        char competency
        bool is_recurring
    }
    MONTHLY_RESERVES {
        bigint id
        char competency
        decimal investimento
        text observations
    }
    RESERVE_ACCOUNTS {
        bigint id
        string name
        string type
        bool active
        bool archive_status_needs_review
    }
    RESERVE_ACCOUNT_ENTRIES {
        bigint id
        char competency
        decimal balance
        text note
    }
    RESERVE_ACCOUNT_STATUS_ENTRIES {
        bigint id
        char competency
        bool active
    }
    CARDS {
        bigint id
        string name
        string responsible_person
        bool active
    }
    CARD_CATEGORIES {
        bigint id
        string name
        bool active
    }
    CARD_PURCHASES {
        bigint id
        decimal total_amount
        date purchase_date
        char reference_competency
        enum payment_type
        smallint installments_total
        smallint starting_installment_number
    }
    CARD_INSTALLMENTS {
        bigint id
        smallint installment_number
        char competency
        decimal amount
        enum payment_type
    }
```

Também existem as tabelas de arquivo `legacy_monthly_reserve_archives`, `legacy_monthly_reserve_entry_archives` e `legacy_investment_migration_state` (sem Model).

#### Jornadas principais

| Jornada | Passos | Funcionalidades atravessadas |
|---|---|---|
| **J1 — Primeiro acesso** | Cadastro → (token salvo) → Dashboard vazio → Categorias → cria "Salário" (receita) e "Mercado" (despesa) | F1, F10, F4 |
| **J2 — Fechamento mensal** | Transações → escolhe competência → "Filtrar" → lança receitas/despesas → marca pendentes como pagas (editando) → Dashboard confere resultado realizado/projetado | F5, F10 |
| **J3 — Atualizar patrimônio** | Reserva → escolhe competência → ajusta saldo de cada item → "Registrar competência" → vê evolução no gráfico e no Dashboard | F6, F7, F8, F10 |
| **J4 — Ver gastos de cartão** | Dashboard → bloco "Gastos de cartão por categoria" → **não há caminho na UI para cadastrar compras** | F16 (ponta solta, P5) |

---

## Etapa 3 — Redundâncias, inconsistências e lacunas

Gravidade: **Alta** (dado errado/perda de confiança ou falha de servidor), **Média** (comportamento confuso ou manutenção cara), **Baixa** (cosmético ou risco pequeno).

| # | Problema | Tipo | Evidência | Impacto usuário | Impacto manutenção | Grav. | Recomendação |
|---|---|---|---|---|---|---|---|
| **P1** | Invalidação de cache depende de um acidente. Os listeners estão registrados **duas vezes** (manual + auto-discovery). No driver `database` (padrão), `Cache::increment` em chave inexistente **retorna `false` e não cria a chave**, então a versão nunca muda e o dashboard só atualiza ao expirar o TTL. Se o registro duplicado for removido, o primeiro `increment` em `array`/`redis` produz `1`, igual ao padrão `1` lido em `chaveDeCache`, e a primeira alteração também deixa de invalidar. | Inconsistência / bug | `AppServiceProvider.php:31-33`; `php artisan event:list` mostra cada listener 2×; `FinancialAnalyticsService.php:30-35` (padrão `1`); `CardDashboardService.php:41-46`; `vendor/.../Cache/DatabaseStore.php:284-286`; `config/cache.php:18`. O teste `CardDashboardTest::test_cache_e_invalidado_apos_criar_uma_compra` só passa por causa do registro duplicado. | Dashboard mostra números antigos por até 5 min depois de lançar algo (**[Inferência]**: depende do `CACHE_STORE` real de produção). | Teste "verde" que esconde o defeito; strings de chave duplicadas em 4 arquivos. | **Alta** | **Completar/unificar**: uma única classe de versão de cache (ver SOLID-DIP) e um único registro de listeners. |
| **P2** | Mesmo rótulo com regras diferentes: a tela de Transações soma **pagas + pendentes**, enquanto o Dashboard e a lista de Reservas usam **apenas pagas** como "Entradas/Gastos". | Inconsistência | `TransactionsPage.vue:69-71,138-142` (sem filtro de status) × `DashboardService.php:166-169` (`status = paid`) | O usuário vê "Entradas" com valores diferentes em duas telas para a mesma competência. | Duas fontes de verdade para o mesmo indicador. | **Alta** | **Unificar** na regra do dashboard (realizado × pendente separados); a tela de Transações mostra as duas linhas. |
| **P3** | `monthly_reserves` virou um registro vestigial: os saldos ficam em `reserve_account_entries`, mas a **lista de competências** da tela vem de `monthly_reserves`. "Excluir" uma competência apaga só o registro, e os saldos continuam valendo no dashboard. O editor principal sempre tenta **criar** e falha (422) se a competência já existe, **depois** de ter gravado os saldos. | Redundância + lacuna | `MonthlyReservePage.vue:106-119,195-199,253`; `MonthlyReserveService.php:46-66,92-99`; `MonthlyReserveEditor.vue:143-166`; `StoreMonthlyReserveRequest.php:19-29` | "Excluí o mês, mas o patrimônio continua lá"; erro após salvar com sucesso; competências com saldo e sem registro não aparecem no histórico. | Duas tabelas para o conceito "competência registrada". | **Alta** | **Simplificar**: competência = existência de saldos; `monthly_reserves` vira apenas "observações da competência" com upsert. **[Dúvida D2]** |
| **P4** | Endpoints, requests e métodos de escrita de lançamentos legados que **sempre** lançam exceção. O campo `investimento` só aceita `0` e o service o descarta. | Código morto | `routes/api.php:27-28`; `MonthlyReserveEntryController.php:34-85`; `MonthlyReserveService.php:108-121,80`; `Store/UpdateMonthlyReserveEntryRequest.php`; `StoreMonthlyReserveRequest.php:29` | Nenhum (a UI não chama). | ~150 linhas que parecem funcionais e não são. | Média | **Remover** as rotas de escrita (`->only(['index'])`) e o código associado; manter a leitura. Muda o status HTTP de 422 para 405 nessas rotas. |
| **P5** | Módulo de cartões **oculto pela metade**: as rotas da SPA foram removidas, mas páginas, componentes e services (~2.000 linhas) continuam no código, as constantes `CARD_*` continuam em `routeNames.ts`, e o Dashboard **exibe** o bloco de gastos de cartão, sem que o usuário consiga cadastrar compras pela UI. | Código morto + lacuna | `frontend/src/router/routes.ts` (sem rotas de cartão); `constants/routeNames.ts:8-10`; `pages/cards/*`, `pages/card-*/*`; `DashboardPage.vue:151-153`; `.ai/frontend/overview.md` ainda lista as rotas | Bloco do dashboard sempre zerado (ou com dados antigos, impossíveis de editar). | Código sem uso e sem typecheck real; docs contradizem o código. | Média | **Decidir** (**[Dúvida D1]**): reativar o módulo ou esconder também o bloco `card_expenses` e mover o código para uma branch. |
| **P6** | Endpoints sem consumidor na SPA: `dashboard/monthly-summary`, `category-comparison`, `monthly-evolution`, `month-comparison`; `reserve-accounts/{id}/entries` (GET/PUT/DELETE) e `status-history`. Os services do frontend existem, mas ninguém os chama. | Código morto (parcial) | `dashboardService.ts:12-28`; `reserveAccountService.ts:20-34`; `monthlyReserveService.ts:24-26`; busca por usos retornou vazio | Nenhum. | Superfície de API a manter, testar e documentar; `.ai/backend/contexts/monthly-reserve.md` diz que o editor usa `monthly-summary` (desatualizado). | Baixa | **Manter** na API se há consumidor externo (coleção Postman); **remover** os métodos sem uso dos services do front. **[Dúvida D6]** |
| **P7** | Lógica de analytics duplicada: ranking de categorias, top crescimento, crescimento %, tendência e geração de competências aparecem 2 ou 3 vezes com o mesmo código. | Redundância | `CategoryAnalyticsService.php:9-65` × `CardAnalyticsService.php:9-43,85-105`; `MonthlyComparisonService.php:47-54` (mesma fórmula de `calcularCrescimento`); `gerarCompetencias` em `FinancialAnalyticsService.php:95-107`, `CardDashboardService.php:166-178`, `DashboardService.php:212-230`; "competência anterior via Carbon" em 6 lugares | Nenhum hoje. | Uma correção (ex.: arredondamento) precisa ser feita em 3 lugares. | Média | **Unificar** num helper de ranking e num objeto de valor `Competencia`. |
| **P8** | A regra "saldo vigente + status vigente" está implementada **duas vezes**: uma em lote (repositório, usada pelo dashboard) e outra conta a conta com N+1 (service, usada pela tela). | Redundância | `ReserveAccountEntryRepository.php:71-155` × `ReserveAccountService.php:34-69` (3 queries por conta); docblock desatualizado em `ReserveAccountEntryRepository.php:63-70` | Risco de a tela e o dashboard divergirem no futuro; tela lenta com muitos itens. | Dois lugares para mudar a mesma regra. | Média | **Unificar** no cálculo em lote do repositório. |
| **P9** | Campos sinônimos na API e no painel: `total_income = realized_income`, `total_expense = realized_expense`, `remaining_amount = realized_result`, `current_reserve = reserve_total`, `investment = investment_total`, `projected_closing = projected_result`. O dashboard mostra "Resultado projetado" e "Previsão de fechamento" com o **mesmo valor**, mas o texto do segundo diz "Saldo restante calculado". `resumoVazio` replica o formato à mão. | Redundância + inconsistência | `DashboardService.php:181-203`; `FinancialAnalyticsService.php:129-130,229-254`; `DashboardPage.vue:111-117,198-202` | Duas métricas iguais com explicações diferentes. | Cada campo novo precisa entrar em 3 lugares. | Média | **Simplificar**: manter os sinônimos por compatibilidade, marcar como *deprecated* e corrigir o texto da UI. |
| **P10** | O status HTTP de `DomainException` é decidido **comparando o texto da mensagem**, e cada controller faz isso de um jeito. | Inconsistência | `TransactionController.php:62` (igualdade exata); `CategoryController.php:61`, `MonthlyReserveController.php:61`, `ReserveAccountController.php:48`, `CardPurchaseController.php:58` (`str_contains 'nao encontrada'`); `MonthlyReserveEntryController.php:43-44` (masculino e feminino); `CardController.php:60-62` e `CardCategoryController.php:60-62` (sempre 404); `ReserveAccountEntryController.php:28-90` (sempre 404); `bootstrap/app.php:22-24` vazio | Códigos de erro imprevisíveis para quem consome a API. | Mudar uma mensagem quebra o status sem nenhum teste falhar. | Média | **Unificar** com exceções de domínio tipadas e um único handler. |
| **P11** | Excluir categoria com transações viola a FK `restrictOnDelete` e gera **500**. Cartões e categorias de cartão verificam isso antes e retornam 422. | Inconsistência + lacuna | `create_transactions_table.php:17`; `CategoryService.php:50-56` (sem verificação) × `CardService.php:47-58` | Mensagem genérica "Server Error". | Regra igual tratada de dois jeitos. | **Alta** | **Completar**: verificar vínculos e lançar `DomainException` com orientação. |
| **P12** | Alterar **apenas o tipo** de uma categoria pula a validação de unicidade (`sometimes` em `name`) e pode violar o índice único (user, name, type), gerando 500. A troca de tipo também deixa transações antigas incompatíveis (já documentado). | Lacuna | `UpdateCategoryRequest.php:28-48`; `create_categories_table.php:21` | Erro 500 ao editar. | — | Média | **Completar** a validação; **[Dúvida D4]** sobre bloquear a troca de tipo com transações. |
| **P13** | Insight "Gastos controlados" imprime o percentual negativo ("reduziu seus gastos em -15%") e diz "reduziu em 0%" quando não houve mudança. | Inconsistência (texto) | `FinancialAnalyticsService.php:187-193` | Mensagem estranha. | — | Baixa | **Corrigir**: valor absoluto e caso "estável". |
| **P14** | O input "Período" do dashboard não tem `min`/`max` (a API aceita de 2 a 12; o dashboard de cartões, de 2 a 24). Cada mudança dispara uma requisição sem cancelar a anterior, e respostas fora de ordem podem sobrescrever o resultado. | Lacuna | `DashboardPage.vue:56,71`; `FinancialAnalyticsRequest` (`max:12`) × `CardAnalyticsRequest` (`max:24`) | Erro 422 ao digitar "1" antes de "12"; dados de outro período na tela. | — | Média | **Completar**: limites no input e debounce ou descarte de resposta antiga. |
| **P15** | Navegação inconsistente: o Dashboard recarrega ao trocar a competência, mas Transações exige clicar em "Filtrar". | Inconsistência (UX) | `DashboardPage.vue:56` × `TransactionsPage.vue:283-284` | Usuário acha que a lista mudou e não mudou. | — | Baixa | **Unificar**: recarregar com `watch` (e manter o botão como "Atualizar"). |
| **P16** | O frontend é "TypeScript sem tipos": `strict:false`, funções e services sem tipos (`apiError.ts`, `currency.ts`, `authStore.setSession(payload)`), `typecheck` com `tsc` em vez de `vue-tsc`, e `getData` copiado em 9 services. | Redundância + lacuna técnica | `frontend/tsconfig.json`; `frontend/src/services/*/*.ts` (9 definições de `getData`) | Nenhum direto. | Erros de contrato só aparecem em produção. | Média | **Completar** gradualmente (tipos de contrato + `vue-tsc`). |
| **P17** | `formatPercentage` redefinido localmente com outra precisão. | Redundância | `MonthlyReservePage.vue:80-84` × `helpers/percentage.ts` | Percentuais com casas diferentes entre telas. | — | Baixa | **Remover** a cópia local. |
| **P18** | `card_installments.amount` é `decimal(10,2)`, enquanto `card_purchases.total_amount` é `decimal(12,2)`, e não há `max` na validação. | Inconsistência | `create_card_installments_table.php:23` × `create_card_purchases_table.php:20`; `StoreCardPurchaseRequest` | Compra à vista acima de R$ 99.999.999,99 quebra com 500. | — | Baixa | **Completar**: `max` na validação (sem mudar o schema). |
| **P19** | Documentação contraditória: os contextos em `.ai/` mantêm seções antigas **e** seções "2026-11" que as substituem; `docs/auditoria-*` descreve "paid e pending entram nos totais"; o contexto diz que o CRUD de categorias não emite evento (emite: `CategoryService.php:35,45,55`); diz que a rota individual de saldo não aplica `CompetencyRule` (aplica: `UpsertReserveAccountEntryRequest`); o overview lista rotas de cartão removidas. | Inconsistência | `.ai/backend/contexts/dashboard.md`, `monthly-reserve.md`, `transactions.md`, `.ai/frontend/overview.md`, `docs/auditoria-*.md` | — | Agentes de IA e pessoas tomam decisões com base em regras velhas. | Média | **Unificar**: reescrever cada contexto só com a regra vigente; mover auditorias antigas para `docs/historico/`. |
| **P20** | Escritas relacionadas sem transação: arquivar grava o status e depois a conta (`ReserveAccountService.php:95-110`); renomeações do editor ficam fora do lote atômico. `StoreReserveAccountRequest` não faz `trim` do nome, diferente dos outros requests. | Lacuna | citados | Raro: estado parcial em falha. | — | Baixa | **Completar** com `DB::transaction` e `prepareForValidation`. |
| **P21** | Métodos sem chamador: `TransactionRepository::obterResumoMensalPorTipo` (`:51-60`) e `obterResumoMensalPorTipoEntreCompetencias` (`:62-76`), `ReserveAccountEntryRepository::obterSaldoVigenteTotalIndexadoPorCompetencia` (`:157-164`), `MonthlyReserveRepository::obterPorUsuarioIdECompetencias` (`:32-39`), `CardInstallmentRepository::obterTopCategorias` (`:160-163`), `CardPurchaseService::verificarQuitacao` (`:144-155`), `DashboardService::obterSaldoDaCompetencia` (`:116-119`), `CardAnalyticsService::calcularImpactoParcelasFuturas` (`:56-63`). | Código morto | busca por usos em `app/`, `tests/` e `frontend/src` | — | Ruído na leitura. | Baixa | **Remover**. |
| **P22** | O card "Reserva atual" da página de Reservas usa o registro de `monthly_reserves` **mais recente**, não a competência atual nem a escolhida no editor. Pode divergir do Dashboard. | Inconsistência | `MonthlyReservePage.vue:26-30,144` | Valores diferentes entre telas. | — | Média | **Unificar** com a competência selecionada (depende de P3). |
| **P23** | `ReserveAccountResource.active` tem significado variável: é "ativo na competência" quando a listagem recebe `competency` e "ativo hoje" quando não recebe; `current_active` só existe para desfazer a ambiguidade. | Inconsistência (contrato) | `ReserveAccountResource.php` (`'active' => $this->active_at_competency ?? $this->active`) | — | Consumidor precisa saber como a lista foi pedida. | Baixa | **Manter** por compatibilidade e documentar; num v2, usar `active_at_competency` explícito. |
| **P24** | **Cálculo de competência depende do dia de hoje.** `Carbon::createFromFormat('Y-m', $c)` sem `!` herda o dia atual e transborda: nos dias 29–31, a "competência anterior" pode sair **igual à atual** e a janela de meses pode deslocar um mês. Efeitos: comparação do mês com ele mesmo (insights "0%", `asset_variation = 0`), `previous_balance`/`delta` errados na tela de Reservas, gráficos de evolução com o mês seguinte no lugar do primeiro. | Inconsistência / bug | `DashboardService.php:140,160,220-221`; `FinancialAnalyticsService.php:40,97-98`; `CardDashboardService.php:51,168-169`; `ReserveAccountService.php:37`; reproduzido com `Carbon::setTestNow('2026-03-31')` (ver 6.7) | Em alguns dias de fim de mês (29–31, conforme o tamanho dos meses envolvidos), o dashboard mostra comparações e variações erradas; os números "se corrigem" sozinhos no dia seguinte. | Bug intermitente, praticamente impossível de reproduzir sem saber a causa; nenhum teste fixa a data. | **Alta** | **Unificar** em `Competencia::de()` com `'!Y-m'` (6.7); teste com `travelTo`. |

**Qual versão deve prevalecer nas duplicidades:**

- **P2:** a do dashboard (`DashboardService`), porque é a regra aprovada em 2026-11 (`.ai/backend/contexts/dashboard.md`, seção "Regras de cálculo atualizadas").
- **P7:** a de `CategoryAnalyticsService`, que é a mais antiga e usada pelo painel principal. O helper novo recebe a chave do ID (`category_id` ou `card_category_id`) para preservar os dois contratos.
- **P8:** a do repositório em lote, que já trata `archive_status_needs_review` e é a que alimenta os totais.
- **P9:** os nomes `realized_*`, `reserve_total`, `investment_total` e `projected_result`, que descrevem a regra nova; os antigos ficam como aliases.
- **P10:** um handler central (`bootstrap/app.php`) com exceções tipadas.
- **P19:** o código atual, conforme a própria regra de prioridade do `AGENTS.md:19`.

---

## Etapa 4 — Como o sistema deveria se comportar

### 4.1 Regras de negócio consolidadas

| ID | Regra | Onde está hoje | Fonte única proposta | Diverge? |
|---|---|---|---|---|
| RN-01 | Todo dado pertence a um usuário; toda leitura e escrita é filtrada pelo usuário do token. | Repositories (`where user_id`) + FormRequests (`exists ... where user_id`) | Igual (já consistente) | Não |
| RN-02 | Competência tem o formato `YYYY-MM` e mês válido. | `CompetencyRule` (backend), `helpers/competency.ts` (front) | `CompetencyRule` + objeto de valor `Competencia` para cálculos | **Sim**: os cálculos espalhados (P7) erram nos dias 29–31 (P24) |
| RN-03 | A transação exige categoria do mesmo usuário e do mesmo tipo. | `StoreTransactionRequest` + `TransactionService:95-104` | `TransactionService` | Não |
| RN-04 | A categoria é única por (usuário, nome, tipo). | `Store/UpdateCategoryRequest` + índice único | Request **sempre** valida a combinação final | **Sim** (P12) |
| RN-05 | Categoria com transações não pode ser excluída. | Só a FK do banco | `CategoryService::excluir` (422 com orientação) | **Sim** (P11 → 500) |
| RN-06 | "Realizado" considera só `paid`; "pendente" fica separado; projetado = realizado + pendente. | `DashboardService:166-175` | `DashboardService` (ou `ResumoFinanceiroMensal`) e **toda** tela que mostra entradas/gastos | **Sim** (P2) |
| RN-07 | `is_recurring` é só um marcador e não gera lançamentos. | `.ai/.../transactions.md` | Igual | Não **[Dúvida D7]** |
| RN-08 | O saldo de um item é **total** na competência; sem declaração, herda a última anterior; competências diferentes não se somam. | `ReserveAccountEntryRepository:71-155` e `ReserveAccountService:34-69` | Repositório em lote | Não (implementado 2×, P8) |
| RN-09 | O status ativo/arquivado de um item vale a partir de uma competência efetiva; itens legados sem data ficam fora dos totais até a revisão. | `ReserveAccountService:88-115` + repositório | Igual | Não |
| RN-10 | O tipo do item (`reserve`/`investment`) é imutável. | `UpdateReserveAccountRequest` (`type: prohibited`) | Igual | Não |
| RN-11 | Patrimônio: `total_saved = reserve_total + investment_total`; o resultado das transações **não** entra no patrimônio. | `DashboardService:176-179` | Igual | Não |
| RN-12 | Uma "competência registrada" para o usuário é aquela que tem saldos declarados ou observações. | Hoje: existência de `monthly_reserves` | Saldos declarados (+ observação opcional) | **Sim** (P3) **[Dúvida D2]** |
| RN-13 | Lançamentos legados de investimento são somente leitura. | `MonthlyReserveService:108-121` | Rotas de escrita removidas | Comportamento igual, implementação morta (P4) |
| RN-14 | Compra de cartão: cartão e categoria do usuário e **ativos**, tanto na criação quanto na edição. | `CardPurchaseService:186-199` | Igual | Não **[Dúvida D5]** |
| RN-15 | Parcelas calculadas em centavos, com o resto nas últimas; a soma fecha com o total; começar na parcela K mantém o valor da divisão por N. | `CardPurchaseService:47-73` | Igual (back) + `helpers/cardInstallments.ts` como prévia | Não |
| RN-16 | Cartão ou categoria de cartão com compras não pode ser excluído; arquive. | `CardService:51-53`, `CardCategoryService:51-53` | Igual | Não |
| RN-17 | Gastos de cartão aparecem no dashboard geral em bloco separado, sem entrar no resultado. | `FinancialAnalyticsService:59-61,80-83` | Igual | Não (mas sem UI de cadastro, P5) |
| RN-18 | Toda alteração que afeta um painel invalida o cache **imediatamente** para aquele usuário. | Eventos + listeners | Classe única de versão de cache | **Sim** (P1) |
| RN-19 | Erros: recurso inexistente ou de outro usuário → 404; regra violada → 422; nunca 500 por regra de negócio. | Cada controller | Handler central | **Sim** (P10, P11, P12) |
| RN-20 | Janela do analytics geral entre 2 e 12 meses (padrão 6); de cartões, entre 2 e 24. | FormRequests | Igual + limites no input | Parcial (P14) **[Dúvida D8]** |

### 4.2 Comportamento esperado por funcionalidade (Dado / Quando / Então)

**F4 — Categorias**

- *Dado* uma categoria "Mercado" (despesa) sem transações, *quando* o usuário a exclui, *então* recebe 204 e ela some da lista.
- *Dado* uma categoria com transações, *quando* o usuário tenta excluí-la, *então* recebe **422** com a mensagem "Esta categoria possui transações. Reclassifique-as antes de excluir." e nada é apagado. *(hoje: 500)*
- *Dado* "Lazer" (despesa) e "Lazer" (receita) já existentes, *quando* o usuário muda só o tipo de uma delas, *então* recebe **422** de unicidade. *(hoje: 500)*
- *Dado* uma categoria de outro usuário, *quando* alguém tenta lê-la, alterá-la ou excluí-la, *então* recebe 404.

**F5 — Transações**

- *Dado* uma categoria de despesa, *quando* o usuário cria uma transação de receita com ela, *então* recebe 422 e nada é gravado.
- *Dado* duas transações (R$ 100 paga, R$ 50 pendente) na competência, *quando* abre Transações e Dashboard, *então* as duas telas mostram **Realizado R$ 100** e **Pendente R$ 50** com os mesmos rótulos. *(hoje: Transações mostra R$ 150)*
- *Dado* a tela de Transações aberta, *quando* o usuário troca a competência, *então* a lista recarrega sozinha.
- *Dado* uma transação criada, *quando* o usuário abre o dashboard logo em seguida, *então* o valor já aparece, sem esperar 5 minutos. *(hoje: depende do driver de cache)*

**F6/F7/F8 — Patrimônio**

- *Dado* o item "Emergência" com saldo R$ 1.000 em 2026-01 e sem declaração em 2026-02, *quando* consulta 2026-02, *então* vê R$ 1.000 marcado como herdado.
- *Dado* que a competência 2026-03 já tem saldos, *quando* o usuário a seleciona no editor e salva, *então* os saldos são atualizados e a operação termina com **sucesso** (upsert), sem erro de "competência já existe". *(hoje: 422 depois de salvar)*
- *Dado* uma competência registrada, *quando* o usuário clica em "Excluir competência", *então* o sistema explica o que será removido (saldos declarados nessa competência e observação) e, se confirmado, remove ambos, voltando à herança. **[Dúvida D2]** *(hoje: remove só o registro, e os saldos continuam valendo)*
- *Dado* um item arquivado em 2026-05, *quando* consulta 2026-04, *então* ele ainda soma; *quando* consulta 2026-05, *então* não soma.
- *Dado* um item legado com `archive_status_needs_review`, *quando* o usuário tenta reativá-lo, *então* recebe 422 pedindo primeiro a confirmação da competência de arquivamento.
- *Dado* um lote de saldos com uma conta de outro usuário, *quando* envia, *então* recebe 422 e **nenhum** saldo é gravado.

**F10 — Dashboard**

- *Dado* que hoje é dia 31, *quando* o usuário abre o painel de 2026-03, *então* a comparação é feita com **2026-02** e a janela de 6 meses vai de 2025-10 a 2026-03, exatamente como em qualquer outro dia. *(hoje: compara 2026-03 com ele mesmo)*
- *Dado* que gastos caíram de R$ 1.000 para R$ 850, *quando* abre o painel, *então* o insight diz "Você reduziu seus gastos em 15%" (sem sinal negativo); *dado* que ficaram iguais, *então* diz "Gastos estáveis". *(hoje: "-15%" e "reduziu em 0%")*
- *Dado* o campo Período, *quando* o usuário digita um valor fora de 2–12, *então* o campo impede ou explica o limite antes de chamar a API.
- *Dado* trocas rápidas de competência, *quando* as respostas chegam fora de ordem, *então* a tela mostra os dados da **última** seleção.
- *Dado* o módulo de cartões desativado na UI, *quando* abre o dashboard, *então* o bloco de gastos de cartão **não** aparece (ou aparece com um caminho para cadastrar compras). **[Dúvida D1]**

**F14 — Compras de cartão (API)**

- *Dado* R$ 1.000 em 3 parcelas, *quando* a compra é criada, *então* as parcelas são 333,33 / 333,33 / 333,34.
- *Dado* uma compra de 10× iniciada na parcela 4, *quando* criada, *então* existem 7 parcelas com o valor da divisão por 10.
- *Dado* um cartão arquivado, *quando* o usuário edita **apenas a descrição** de uma compra antiga dele, *então* **[Dúvida D5]** (hoje: 422 "Cartão inválido ou inativo").

### 4.3 Mapa funcional proposto

```mermaid
flowchart TD
    subgraph Lancamentos
        Cat[Categorias] --> Tx[Transações]
    end
    subgraph Patrimonio["Patrimônio (fonte única: saldos por item)"]
        Itens[Itens Reserva/Investimento] --> Saldos[Saldos por competência]
        Status[Status por competência] --> Saldos
        Obs["Observações da competência<br/>(antigo monthly_reserves)"] -.opcional.-> Saldos
    end
    subgraph Calculo["Cálculo compartilhado"]
        Comp[Competencia<br/>objeto de valor]
        Resumo[ResumoFinanceiroMensal]
        Rank[RankingDeCategorias]
        Var[Variacao % e tendência]
    end
    Tx --> Resumo
    Saldos --> Resumo
    Resumo --> Painel[Dashboard geral]
    Resumo --> TelaTx[Tela Transações<br/>mesmos rótulos]
    Resumo --> TelaPat[Tela Patrimônio]
    Rank --> Painel
    Var --> Painel
    subgraph Cartoes["Cartões (decisão D1)"]
        Compras --> Parcelas --> CardDash[Dashboard cartões]
    end
    Rank --> CardDash
    Parcelas -.bloco separado.-> Painel
    Versao[VersaoDeCache<br/>única] -. invalida .-> Painel
    Versao -. invalida .-> CardDash
```

**Comparação com o mapa atual (2.3):** saem os lançamentos legados de escrita e os endpoints sem consumidor (ou eles ficam marcados como API pública); `monthly_reserves` deixa de ser a fonte das competências; ranking, variação e competência passam a ter **uma** implementação; a invalidação de cache passa por um único componente; Transações e Patrimônio consomem o mesmo resumo do Dashboard.

### 4.4 Diferenças entre o atual e o esperado

| Comportamento atual | Comportamento esperado | Usuário percebe? | Risco de mudar |
|---|---|---|---|
| Cache invalida por acidente (registro duplo) ou não invalida (driver `database`) | Invalida sempre, uma vez por evento | Sim (dados frescos) | Baixo: no máximo um cache miss extra |
| Transações soma pagas + pendentes como "Entradas" | Realizado e pendente separados, como no dashboard | Sim | Médio: muda números que o usuário conhece; comunicar |
| Excluir categoria vinculada → 500 | 422 com orientação | Sim | Baixo |
| Trocar só o tipo da categoria → pode dar 500 | 422 | Sim | Baixo |
| Editor cria competência e falha se ela já existe | Upsert por competência | Sim | Médio: mexe em contrato (`POST` vira idempotente ou surge `PUT /monthly-reserves/by-competency/{c}`) |
| Excluir competência mantém os saldos | Excluir remove saldos + observação (com confirmação clara) | Sim | **Alto**: apaga dados; exige decisão D2 e teste de caracterização |
| Status HTTP por texto da mensagem | Exceções tipadas + handler | Pouco (corrige 404/422 trocados) | Médio: mudar status pode afetar clientes externos |
| Escrita de lançamentos legados → 422 | Rota inexistente → 405 | Não | Baixo |
| Bloco de cartões visível sem cadastro | Coerente com D1 | Sim | Baixo |
| Insight "-15%" | "15%" / "estável" | Sim | Baixo |
| Período sem limite no input | Limite 2–12 e respostas na ordem | Sim | Baixo |

---

## Etapa 5 — Melhorias de funcionalidade

> Regra seguida: **nenhuma proposta cria uma segunda forma de fazer algo que já existe.** Onde a melhor saída é remover ou fundir, isso está dito.

### 5.1 Ajustes rápidos (até meio dia cada)

| ID | Melhoria | Problema | Reaproveita / substitui | Arquivos | Esforço | Valor |
|---|---|---|---|---|---|---|
| Q1 | Corrigir a invalidação de cache (inicializar a chave antes do `increment` e remover o registro duplicado de listeners) | P1 | Substitui as 4 cópias da string da chave | `AppServiceProvider`, listeners, `FinancialAnalyticsService`, `CardDashboardService` | P | **Alto** |
| Q2 | Bloquear a exclusão de categoria com transações com uma mensagem clara | P11 | Reaproveita o padrão `possuiComprasVinculadas` dos cartões | `CategoryService`, `CategoryRepository` | P | Alto |
| Q3 | Validar unicidade (nome, tipo) também quando só o tipo muda | P12 | — | `UpdateCategoryRequest` | P | Médio |
| Q4 | Corrigir o texto do insight de gastos (valor absoluto, caso estável) | P13 | — | `FinancialAnalyticsService:187-193` | P | Baixo |
| Q5 | Limites `min=2 max=12` no input e descarte de respostas antigas | P14 | `useLoading` existente | `DashboardPage.vue` | P | Médio |
| Q6 | Corrigir a descrição do KPI "Previsão de fechamento" ou removê-lo (duplica o card "Resultado projetado") | P9 | **Remover** um dos dois | `DashboardPage.vue:111-117,198-202` | P | Baixo |
| Q7 | Recarregar Transações ao trocar a competência | P15 | Mesmo padrão do Dashboard | `TransactionsPage.vue` | P | Médio |
| Q8 | Remover `formatPercentage` local | P17 | `helpers/percentage.ts` | `MonthlyReservePage.vue` | P | Baixo |
| Q10 | Trocar `'Y-m'` por `'!Y-m'` em todos os `createFromFormat` (correção mínima de P24, antes mesmo do objeto `Competencia`) | P24 | — | `DashboardService`, `FinancialAnalyticsService`, `CardDashboardService`, `ReserveAccountService`, `CardPurchaseService` | P | **Alto** |
| Q9 | `trim` no nome do item patrimonial e `max` no valor da compra | P18, P20 | Padrão `prepareForValidation` | `StoreReserveAccountRequest`, `Store/UpdateCardPurchaseRequest` | P | Baixo |

### 5.2 Melhorias estruturais

| ID | Melhoria | Problema | Como se encaixa | Arquivos | Esforço | Valor |
|---|---|---|---|---|---|---|
| S1 | **Totais de Transações com a mesma semântica do Dashboard** (Realizado / Pendente / Projetado) | P2 | A tela continua filtrando localmente, mas passa a usar a mesma regra; os rótulos vêm de uma constante compartilhada | `TransactionsPage.vue`, `constants/transactions.ts` | M | **Alto** |
| S2 | **Competência como unidade do Patrimônio**: o editor faz upsert e "Excluir competência" passa a ter um significado explícito | P3, P22 | **Funde** `monthly_reserves` com os saldos: a tabela fica só com as observações; a lista de competências passa a vir dos saldos declarados | `MonthlyReserveService`, `MonthlyReserveEditor.vue`, `MonthlyReservePage.vue`, `ReserveAccountEntryRepository` | G | **Alto** |
| S3 | **Handler central de exceções** com `RecursoNaoEncontradoException` e `RegraDeNegocioException` | P10 | **Remove** os `try/catch` repetidos dos 12 controllers | `bootstrap/app.php`, `app/Exceptions/*` (novo), controllers, services | M | Médio |
| S4 | **Remover a escrita legada e o código morto** | P4, P21 | **Remoção pura** | `routes/api.php`, `MonthlyReserveEntryController`, requests, métodos listados | P | Médio (manutenção) |
| S5 | **Saldo vigente com uma única implementação** | P8 | `listarComSaldo` passa a usar o cálculo em lote do repositório | `ReserveAccountService`, `ReserveAccountEntryRepository` | M | Médio (desempenho) |
| S6 | **Analytics compartilhado** (`Competencia`, `RankingDeCategorias`, `Variacao`) | P7 | **Funde** 3 implementações | `app/Services/Analytics/*` (novo), 5 services | M | Médio |
| S7 | **Documentação consolidada**: um contexto por módulo só com a regra vigente; auditorias antigas em `docs/historico/` | P19 | **Remove** seções contraditórias | `.ai/**`, `docs/auditoria-*` | M | Médio |
| S8 | **Contratos tipados no front + `vue-tsc`** | P16 | `getData` compartilhado; interfaces por resposta | `frontend/src/services/**`, `tsconfig.json`, `package.json` | M | Médio |
| S9 | **Decisão sobre o módulo de cartões** | P5 | Reativar as rotas (o código existe) **ou** esconder o bloco `card_expenses` e retirar o código morto | `routes.ts`, `AuthenticatedLayout.vue`, `DashboardPage.vue` | P (qualquer das duas) | Alto (coerência) |

### 5.3 Funcionalidades novas (só depois das estruturais)

| ID | Funcionalidade | Problema que resolve | Reaproveita | Esforço | Valor |
|---|---|---|---|---|---|
| N1 | **Ação rápida "Marcar como paga"** na lista de transações | J2 exige abrir o modal de edição para cada pendente | `PATCH /transactions/{id}` (já aceita atualização parcial) | P | Alto |
| N2 | **Histórico de saldos por item** (linha do tempo com as declarações e as mudanças de status) | O usuário não vê quando declarou cada saldo | Endpoints **já existentes e sem uso**: `GET /reserve-accounts/{id}/entries` e `/status-history` (P6) | M | Médio |
| N3 | **Copiar recorrentes para a próxima competência** | `is_recurring` existe mas não faz nada | `POST /transactions` em lote **[Dúvida D7]** | M | Alto |
| N4 | **Estado vazio guiado no primeiro acesso** (Dashboard sem dados → "Crie suas categorias") | J1 cai num painel zerado | `EmptyState.vue` | P | Médio |

**Usabilidade (transversal):**
- Trocar `confirm()` nativo por `BaseModal` nas exclusões (7 ocorrências), com texto do impacto ("os saldos continuarão herdados…").
- Mensagens de erro do backend sem acento ("Transacao nao encontrada", "Ja existe…") convivem com textos acentuados no front. **[Opinião]** Padronizar em português acentuado.
- Esqueleto de carregamento só existe no Dashboard; Transações e Reservas mostram a tela vazia durante a carga.

---

## Etapa 6 — Análise SOLID

> **Observação sobre a stack.** Em Laravel, muita coisa que parece "violação" é convenção do framework: Facades (`Cache::`, `DB::`), `event()` e `now()` são aceitos pela comunidade, e o container injeta classes concretas sem interface. Por isso, cada ponto abaixo separa o que é **problema real** (causa bug, duplicação ou acoplamento que já dói) do que é **preferência**.

### 6.1 SRP — Princípio da Responsabilidade Única

**Conceito.** Uma classe deve ter **um único motivo para mudar**, ou seja, responder a um único "dono" de requisito. Isso evita que uma mudança de regra de cálculo quebre, por exemplo, o formato de uma resposta HTTP.

**Onde o projeto acerta [Fato]:**
- `CardPurchaseService::calcularParcelas` (`:47-73`) é uma função pura: recebe números e devolve parcelas, sem banco nem HTTP. Por isso tem testes unitários (`tests/Unit/CardPurchaseServiceTest.php`).
- `CompetencyRule` só valida a competência; os listeners só invalidam cache; os Resources só formatam a saída.
- No geral, as camadas Controller → Service → Repository estão bem separadas.

**Violações e oportunidades:**

| # | Onde | Por que viola | Impacto | Gravidade | Real ou estilo? | Liga com |
|---|---|---|---|---|---|---|
| SRP-1 | Todos os controllers (ex.: `TransactionController.php:57-70`) | Além de orquestrar o HTTP, cada controller **decide a política de erro**, e com uma regra diferente em cada um. | Status errados e frágeis | Média | **Real** | P10 |
| SRP-2 | `FinancialAnalyticsService` (`:21-254`) | Cuida do cache, gera competências, monta KPIs, fluxo, heatmap, insights e o resumo vazio. São 5 motivos de mudança (regra de cache, regra de KPI, texto de insight, limiar de heatmap, formato). | Arquivo cresce a cada métrica nova | Média | Real, mas tolerável hoje | P1, P7, P9, P13 |
| SRP-3 | `MonthlyReserveEditor.vue` (243 linhas) | Carrega itens, mantém rascunhos, renomeia, salva lote, cria ou atualiza a competência, arquiva e reativa: é UI e orquestração de 4 endpoints ao mesmo tempo. | Bug de sucesso parcial (P3) difícil de ver | Média | Real | P3, P20 |
| SRP-4 | Listeners + services que montam a string `"dashboard:user:{id}:version"` | A "regra de versão de cache" não tem dono: aparece em 4 arquivos. | Origem do bug P1 | **Alta** | Real | P1 |

**Refatoração proposta (SRP-1): tirar a política de erro dos controllers.**

*Antes* (`app/Http/Controllers/Api/TransactionController.php:57-70`):

```php
public function update(UpdateTransactionRequest $request, int $id): TransactionResource|JsonResponse
{
    try {
        $transacao = $this->transactionService->atualizar($id, $this->usuarioIdAutenticado(), $request->validated());
    } catch (DomainException $exception) {
        $status = $exception->getMessage() === 'Transacao nao encontrada para este usuario.' ? 404 : 422;

        return response()->json([
            'message' => $exception->getMessage(),
        ], $status);
    }

    return new TransactionResource($transacao);
}
```

*Depois* **[Hipotético]**:

```php
// app/Exceptions/RecursoNaoEncontradoException.php
namespace App\Exceptions;

use DomainException;

class RecursoNaoEncontradoException extends DomainException {}

// TransactionService::buscarTransacaoOuFalhar
throw new RecursoNaoEncontradoException('Transacao nao encontrada para este usuario.');

// bootstrap/app.php
->withExceptions(function (Exceptions $exceptions): void {
    // Registre a exceção mais específica primeiro: o Laravel usa o primeiro render que aceita o tipo.
    $exceptions->render(fn (RecursoNaoEncontradoException $e) =>
        response()->json(['message' => $e->getMessage()], 404));

    $exceptions->render(fn (\DomainException $e, \Illuminate\Http\Request $request) =>
        $request->is('api/*') ? response()->json(['message' => $e->getMessage()], 422) : null);
})

// TransactionController::update
public function update(UpdateTransactionRequest $request, int $id): TransactionResource
{
    return new TransactionResource(
        $this->transactionService->atualizar($id, $this->usuarioIdAutenticado(), $request->validated())
    );
}
```

**Comportamento:** as mensagens e os status corretos são preservados. **Muda** em `CardController::update` e `CardCategoryController::update`, que hoje devolvem 404 para qualquer `DomainException`, e em `ReserveAccountEntryController`, que devolve 404 para tudo: depois da mudança, só "não encontrado" é 404. Comunicar a mudança a consumidores externos.

**Quando vale a pena:** já vale, porque há 12 controllers com o mesmo `try/catch` e um bug latente. **Excesso de engenharia seria** criar uma exceção por caso de erro (ex.: `CategoriaIncompativelException`); duas classes bastam.

**Pré-requisito de:** S3, e facilita Q2/Q3 (que passam a lançar exceção sem tocar no controller).

### 6.2 OCP — Princípio Aberto/Fechado

**Conceito.** Deve ser possível **acrescentar comportamento sem editar** o código que já funciona, normalmente com um ponto de extensão (interface, lista registrada, evento).

**Onde o projeto acerta [Fato]:** o par **Evento/Listener**. Quando os gastos de cartão passaram a aparecer no dashboard geral, foi criado um listener novo (`InvalidarCacheDashboardPorCartoes`) **sem mexer** em `CardPurchaseService`. É OCP de manual.

**Violações e oportunidades:**

| # | Onde | Por que | Gravidade | Real ou estilo? |
|---|---|---|---|---|
| OCP-1 | `FinancialAnalyticsService::montarInsights` (`:183-227`) e `CardDashboardService::montarInsights` (`:112-161`) | Cada insight novo exige editar um método com `if`s; os limiares (40%, 20%, 35%, 30%) estão no meio do código. | Baixa | Em grande parte **estilo**: com 4 regras, ainda é legível |
| OCP-2 | `montarHeatmapCategorias` (`:166-181`) | Faixas de tom fixas num `match`. | Baixa | Estilo |
| OCP-3 | Política de erro por `str_contains` (P10) | Toda mensagem nova exige revisar os controllers. | Média | **Real** (resolvida por SRP-1) |

**Refatoração (OCP-1), para quando houver mais insights.**

*Antes* (`FinancialAnalyticsService.php:183-210`, trecho):

```php
protected function montarInsights(array $mesAtual, array $comparacao, array $ranking, array $kpis): array
{
    $insights = [];

    $insights[] = [
        'type' => $comparacao['expense_difference'] > 0 ? 'warning' : 'success',
        'title' => $comparacao['expense_difference'] > 0 ? 'Gastos em alta' : 'Gastos controlados',
        'description' => $comparacao['expense_difference'] > 0
            ? "Você gastou {$comparacao['expense_percentage']}% a mais que no mês anterior."
            : "Você reduziu seus gastos em {$comparacao['expense_percentage']}% versus o mês anterior.",
    ];
    // ... mais 3 blocos if
```

*Depois* **[Hipotético]**:

```php
// app/Services/Insights/RegraDeInsight.php
interface RegraDeInsight
{
    /** @return array{type: string, title: string, description: string}|null */
    public function avaliar(ContextoDoPainel $contexto): ?array;
}

// app/Services/Insights/VariacaoDeGastos.php — também corrige P13
final class VariacaoDeGastos implements RegraDeInsight
{
    public function avaliar(ContextoDoPainel $contexto): ?array
    {
        $diferenca = $contexto->comparacao['expense_difference'];
        $percentual = abs($contexto->comparacao['expense_percentage']);

        return match (true) {
            $diferenca > 0 => ['type' => 'warning', 'title' => 'Gastos em alta',
                'description' => "Você gastou {$percentual}% a mais que no mês anterior."],
            $diferenca < 0 => ['type' => 'success', 'title' => 'Gastos controlados',
                'description' => "Você reduziu seus gastos em {$percentual}% versus o mês anterior."],
            default => ['type' => 'info', 'title' => 'Gastos estáveis',
                'description' => 'Seus gastos ficaram iguais aos do mês anterior.'],
        };
    }
}

// FinancialAnalyticsService
/** @param iterable<RegraDeInsight> $regras  (registradas com $this->app->tag no AppServiceProvider) */
public function __construct(/* ... */, private readonly iterable $regras) {}

protected function montarInsights(ContextoDoPainel $contexto): array
{
    return collect($this->regras)
        ->map(fn (RegraDeInsight $regra) => $regra->avaliar($contexto))
        ->filter()
        ->values()
        ->all();
}
```

**Comportamento:** igual, exceto pelos textos corrigidos de P13 (mudança intencional e visível).

**Quando vale a pena:** quando os insights passarem de ~6, tiverem testes próprios ou forem ligados e desligados por usuário. **Hoje é excesso de engenharia**: o passo proporcional é extrair um método privado por insight e corrigir o texto (Q4). Este é um bom exercício para treinar o OCP sem pressa.

### 6.3 LSP — Princípio da Substituição de Liskov

**Conceito.** Quem usa um tipo deve poder receber **qualquer subtipo ou implementação** sem quebrar: o subtipo não pode exigir mais nem entregar menos do que o contrato promete.

**Contexto real:** o projeto quase não usa herança própria (só `Controller` abstrato com `usuarioIdAutenticado()`; o resto herda do framework). Por isso há **pouca superfície para violar o LSP**. É honesto dizer que a maturidade aqui é "não se aplica muito". Ainda assim, dois casos são úteis para estudo, já que o LSP vale para **contratos**, não só para `extends`:

| # | Onde | Violação | Gravidade | Real ou estilo? |
|---|---|---|---|---|
| LSP-1 | `Route::apiResource('monthly-reserves.entries')->only(['index','store','update','destroy'])` + `MonthlyReserveService.php:108-121` | A rota declara o contrato REST de recurso (criar, editar, excluir), mas a implementação **sempre** recusa ("refused bequest", o equivalente a um subtipo que lança `NotSupportedException`). Um cliente que confia no contrato quebra. | Baixa | Real (contrato enganoso), impacto baixo porque ninguém chama |
| LSP-2 | `ReserveAccountResource` (`'active' => $this->active_at_competency ?? $this->active`) | O mesmo campo tem pós-condições diferentes conforme a rota que montou o modelo: com `competency`, "ativo naquele mês"; sem ela, "ativo hoje". Quem trata as duas respostas como intercambiáveis erra. | Baixa | Real, mas documentado (`current_active`) |

**Refatoração (LSP-1): fazer o contrato dizer a verdade.**

*Antes* (`routes/api.php:27-28`):

```php
Route::apiResource('monthly-reserves.entries', MonthlyReserveEntryController::class)
    ->only(['index', 'store', 'update', 'destroy']);
```

*Depois* **[Hipotético]**:

```php
// Lançamentos legados são somente leitura: o contrato expõe só o que é cumprido.
Route::apiResource('monthly-reserves.entries', MonthlyReserveEntryController::class)
    ->only(['index']);
```

E remover `store/update/destroy` do controller, os dois FormRequests e os três métodos que lançam exceção.

**Comportamento:** `POST/PUT/DELETE` passam de **422** para **405 Method Not Allowed**. Ninguém na SPA usa essas rotas, mas confirme consumidores externos (D6).

**Quando vale a pena:** já, porque é remoção pura. **Excesso** seria criar uma interface `SomenteLeitura` para isso.

### 6.4 ISP — Princípio da Segregação de Interfaces

**Conceito.** Nenhum cliente deve depender de métodos que não usa. Em PHP sem interfaces explícitas, o "contrato" é a **classe pública inteira** que se injeta.

**Onde o projeto acerta [Fato]:** `MonthlyComparisonService` e `CategoryAnalyticsService` são pequenos e focados; os Resources expõem só o necessário.

**Violações e oportunidades:**

| # | Onde | Por que | Gravidade | Real ou estilo? | Liga com |
|---|---|---|---|---|---|
| ISP-1 | `MonthlyReserveService` injeta `DashboardService` inteiro (`:18`) só para chamar `obterSaldosIndexadosPorCompetencia` (`:134`) | O service de reservas fica acoplado a todos os endpoints do dashboard; uma mudança no dashboard o recompila ou afeta. | Média | **Real** (é por isso que existe o "wrapper" `obterSaldosIndexadosPorCompetencia`, `DashboardService.php:125-128`) | P3, P9 |
| ISP-2 | `CardInstallmentRepository` (12 métodos) atende dois clientes muito diferentes: o dashboard de cartões e o painel financeiro, que só usa `obterTotalAgrupadoPorCategoria` | O painel financeiro depende do repositório completo de cartões, o que é exatamente o acoplamento que o `AGENTS.md:130` pede para evitar. | Média | Real | P5 |
| ISP-3 | `TransactionRepository` mistura CRUD e consultas analíticas (inclusive 2 mortas, P21) | Quem só faz CRUD vê 10 métodos. | Baixa | Em parte estilo | P21 |

**Refatoração (ISP-1): extrair o "resumo financeiro mensal" como serviço próprio.**

*Antes:*

```php
// app/Services/MonthlyReserveService.php:15-19, 134
public function __construct(
    protected MonthlyReserveRepository $monthlyReserveRepository,
    protected MonthlyReserveEntryRepository $monthlyReserveEntryRepository,
    protected DashboardService $dashboardService,
) {}
// ...
$saldos = $this->dashboardService->obterSaldosIndexadosPorCompetencia($usuarioId, $competencias);

// app/Services/DashboardService.php:125-128 — método que só existe para esse cliente
public function obterSaldosIndexadosPorCompetencia(int $usuarioId, array $competencias): array
{
    return $this->obterResumosBaseIndexados($usuarioId, $competencias);
}
```

*Depois* **[Hipotético]**:

```php
// app/Services/ResumoFinanceiroMensal.php — o antigo obterResumosBaseIndexados (DashboardService:134-207), sem alterações de regra
final class ResumoFinanceiroMensal
{
    public function __construct(
        private readonly TransactionRepository $transacoes,
        private readonly ReserveAccountEntryRepository $saldos,
    ) {}

    /** @param list<string> $competencias  @return array<string, array<string, float|string|bool>> */
    public function indexadoPorCompetencia(int $usuarioId, array $competencias): array { /* corpo atual */ }
}

// MonthlyReserveService depende só do que usa
public function __construct(
    protected MonthlyReserveRepository $monthlyReserveRepository,
    protected ResumoFinanceiroMensal $resumoFinanceiro,
) {}

// DashboardService também passa a usar ResumoFinanceiroMensal (e o wrapper some)
```

**Comportamento:** idêntico; é uma extração de método para classe. Os testes `MonthlyReserveTest` e `ReserveAccountTest` cobrem os números.

**Quando vale a pena:** é pré-requisito de **S1** (a tela de Transações e a de Patrimônio consumirem o mesmo cálculo) e de **S2**. **Excesso** seria criar uma `interface ResumoFinanceiroMensalContract` com uma única implementação: em Laravel, a classe concreta injetável já é a "interface estreita".

### 6.5 DIP — Princípio da Inversão de Dependência

**Conceito.** Módulos de alto nível (regras) não devem depender de detalhes de baixo nível (driver de cache, banco, relógio): ambos dependem de **abstrações**. O objetivo prático é poder trocar o detalhe, ou testar sem ele, sem mexer na regra.

**Onde o projeto acerta [Fato]:**
- Injeção por construtor em todos os services e controllers.
- No frontend, as páginas dependem de `services/*` e não de Axios; `httpClient` concentra token e tratamento de 401.

**Violações e oportunidades:**

| # | Onde | Por que | Gravidade | Real ou estilo? | Liga com |
|---|---|---|---|---|---|
| DIP-1 | `FinancialAnalyticsService:30-35`, `CardDashboardService:41-46` e 3 listeners usam `Cache::` diretamente e **conhecem a semântica do driver** (`increment` em chave inexistente) | A regra "versionar o cache do usuário" depende de um detalhe que muda de driver para driver. É **a causa raiz de P1**. | **Alta** | **Real** | P1 |
| DIP-2 | Services dependem de repositórios concretos (`app/Repositories/Contracts/` está vazio) | Não há como trocar a persistência sem editar o service. | Baixa | **Estilo/contexto**: com uma única implementação e testes em SQLite, interfaces seriam cerimônia | — |
| DIP-3 | `now()` em `CardPurchaseResource` e `verificarQuitacao` | "Previsão encerrada" depende do relógio real; para testar, é preciso `Carbon::setTestNow`. | Baixa | Estilo (Laravel resolve com `travelTo`) | — |
| DIP-4 | `httpClient.ts:4` importa o `router` | A infraestrutura HTTP conhece a navegação, o que cria um ciclo `router → guards → store` e `httpClient → router`. | Baixa | Estilo | — |
| DIP-5 | Frontend sem tipos de contrato (P16) | Telas dependem do formato concreto da resposta sem uma abstração tipada; uma mudança no Resource quebra em silêncio. | Média | Real | P16 |

**Refatoração (DIP-1): uma abstração para a "versão do cache".** Esta é a refatoração mais importante do documento, porque corrige um bug real e une SRP e DIP.

*Antes* (código atual espalhado):

```php
// app/Listeners/InvalidarCacheDashboard.php:10-13
public function handle(DadosFinanceirosAlterados $event): void
{
    Cache::increment("dashboard:user:{$event->usuarioId}:version");
}

// app/Listeners/InvalidarCacheDashboardPorCartoes.php:10-13 (mesma string)
// app/Listeners/InvalidarCacheCartoes.php:10-13 ("cards:user:...")

// app/Services/FinancialAnalyticsService.php:30-35
private function chaveDeCache(int $usuarioId, string $competencia, int $meses): string
{
    $versao = Cache::get("dashboard:user:{$usuarioId}:version", 1);

    return "dashboard:analytics:user:{$usuarioId}:{$competencia}:{$meses}:v{$versao}";
}

// app/Providers/AppServiceProvider.php:31-33 — registro manual (o Laravel também descobre sozinho)
Event::listen(DadosFinanceirosAlterados::class, InvalidarCacheDashboard::class);
Event::listen(CartaoDadosAlterados::class, InvalidarCacheCartoes::class);
Event::listen(CartaoDadosAlterados::class, InvalidarCacheDashboardPorCartoes::class);
```

*Depois* **[Hipotético]**:

```php
// app/Support/Cache/VersaoDeCache.php
namespace App\Support\Cache;

use Illuminate\Contracts\Cache\Repository as CacheRepository;

final class VersaoDeCache
{
    public const DASHBOARD = 'dashboard';
    public const CARTOES = 'cards';

    public function __construct(private readonly CacheRepository $cache) {}

    public function atual(string $escopo, int $usuarioId): int
    {
        return (int) $this->cache->get($this->chave($escopo, $usuarioId), 0);
    }

    public function avancar(string $escopo, int $usuarioId): void
    {
        $chave = $this->chave($escopo, $usuarioId);

        // add() só grava se a chave não existir; assim increment() funciona em
        // todos os drivers, inclusive "database", que não cria a chave sozinho.
        $this->cache->add($chave, 0);
        $this->cache->increment($chave);
    }

    private function chave(string $escopo, int $usuarioId): string
    {
        return "{$escopo}:user:{$usuarioId}:version";
    }
}

// app/Listeners/InvalidarCacheDashboard.php
public function __construct(private readonly VersaoDeCache $versao) {}

public function handle(DadosFinanceirosAlterados $event): void
{
    $this->versao->avancar(VersaoDeCache::DASHBOARD, $event->usuarioId);
}

// FinancialAnalyticsService
private function chaveDeCache(int $usuarioId, string $competencia, int $meses): string
{
    $versao = $this->versao->atual(VersaoDeCache::DASHBOARD, $usuarioId);

    return "dashboard:analytics:user:{$usuarioId}:{$competencia}:{$meses}:v{$versao}";
}

// AppServiceProvider::boot — remover as 3 linhas Event::listen
// (a descoberta automática do Laravel já registra os listeners pelo type-hint de handle()).
```

**Comportamento:** igual para o usuário, mas agora **correto em qualquer driver**. Efeito colateral aceitável: a versão inicial passa de `1` para `0`, então as chaves mudam uma vez e há um único cache miss após o deploy. O teste `test_cache_e_invalidado_apos_criar_uma_compra` continua válido (ele só exige que a versão aumente) e passa a exigir também que a versão aumente **exatamente 1** se for ajustado.

**Quando vale a pena:** agora; é a prioridade 1 do plano. **Excesso** seria criar uma interface `VersaoDeCacheContract` ou mover todo o cache para um "CacheService" genérico: a dependência de `Illuminate\Contracts\Cache\Repository` (que já é uma abstração do framework) basta.

**Exemplo de DIP-5 no frontend (contrato tipado):**

*Antes* (`frontend/src/services/dashboard/dashboardService.ts:3-10`):

```ts
function getData(response) {
  return response.data.data
}

export const dashboardService = {
  async analytics(params) {
    return getData(await httpClient.get('/dashboard/analytics', { params }))
  },
```

*Depois* **[Hipotético]**:

```ts
// services/api/unwrap.ts — substitui as 9 cópias de getData
import type { AxiosResponse } from 'axios'
export function unwrap<T>(response: AxiosResponse<{ data: T }>): T {
  return response.data.data
}

// types/dashboard.ts — espelha DashboardAnalyticsResource
export interface MonthlySummary {
  competency: string
  realized_income: number
  realized_expense: number
  pending_income: number
  pending_expense: number
  projected_result: number
  reserve_total: number
  investment_total: number
  total_saved: number
  asset_variation: number
  has_unresolved_archived_items: boolean
}
export interface DashboardAnalytics { overview: MonthlySummary; /* ... demais blocos */ }

// services/dashboard/dashboardService.ts
export const dashboardService = {
  async analytics(params: { competency: string; months: number }): Promise<DashboardAnalytics> {
    return unwrap(await httpClient.get('/dashboard/analytics', { params }))
  },
}
```

Para funcionar de verdade, trocar `"typecheck": "tsc --noEmit"` por `"vue-tsc --noEmit"`. Espere erros na primeira execução; ative `strict` por pasta, aos poucos.

### 6.6 Relação entre SOLID e as Etapas 3 a 5

| Refatoração SOLID | Problemas que resolve | É pré-requisito de |
|---|---|---|
| DIP-1 / SRP-4 (`VersaoDeCache`) | P1 | Q1 (é a própria correção); dá confiança para todas as outras mudanças que mexem em dados |
| SRP-1 / OCP-3 (handler de exceções) | P10, parte de P11/P12 | S3, Q2, Q3 |
| ISP-1 (`ResumoFinanceiroMensal`) | P9 (parcial), P22 | **S1, S2** |
| SRP (helpers `Competencia`, `RankingDeCategorias`) | P7, **P24** | S6, Q10 |
| LSP-1 (rotas somente leitura) | P4 | S4 |
| SRP-3 (quebrar `MonthlyReserveEditor`) | P3, P20 | **S2** |
| DIP-5 (tipos no front) | P16 | S8 e, na prática, S1/S2 com segurança |

### 6.7 Exemplo de SRP/DRY: objeto de valor `Competencia`

Este exemplo é o mais didático para começar, porque toca 6 arquivos com uma mudança pequena.

*Antes* (três cópias, por exemplo `CardDashboardService.php:166-178`):

```php
protected function gerarCompetencias(string $competenciaFinal, int $meses): array
{
    $inicio = Carbon::createFromFormat('Y-m', $competenciaFinal)->subMonths($meses - 1)->startOfMonth();
    $fim = Carbon::createFromFormat('Y-m', $competenciaFinal)->startOfMonth();
    $competencias = [];

    while ($inicio->lessThanOrEqualTo($fim)) {
        $competencias[] = $inicio->format('Y-m');
        $inicio->addMonth();
    }

    return $competencias;
}
// e em 6 lugares: Carbon::createFromFormat('Y-m', $competencia)->subMonth()->format('Y-m')
```

*Depois* **[Hipotético]**:

```php
// app/Support/Competencia.php
final class Competencia
{
    private function __construct(private readonly CarbonImmutable $mes) {}

    public static function de(string $valor): self
    {
        return new self(CarbonImmutable::createFromFormat('!Y-m', $valor)->startOfMonth());
    }

    public function anterior(): self { return new self($this->mes->subMonth()); }

    /** @return list<string> */
    public function ultimos(int $meses): array
    {
        return self::intervalo($this->mes->subMonths($meses - 1)->format('Y-m'), (string) $this);
    }

    /** @return list<string> */
    public static function intervalo(string $inicio, string $fim): array
    {
        if ($inicio > $fim) {
            throw new DomainException('A competencia inicial nao pode ser maior que a competencia final.');
        }
        $lista = [];
        for ($c = self::de($inicio); (string) $c <= $fim; $c = new self($c->mes->addMonth())) {
            $lista[] = (string) $c;
        }
        return $lista;
    }

    public function __toString(): string { return $this->mes->format('Y-m'); }
}

// uso
$competencias = Competencia::de($competencia)->ultimos($meses);
$competenciaAnterior = (string) Competencia::de($competencia)->anterior();
```

**Detalhe técnico (é o bug P24):** o `!` em `'!Y-m'` zera os campos não informados. Sem ele, `createFromFormat('Y-m', ...)` usa o **dia de hoje**, e o Carbon transborda meses por padrão. **[Fato, executado com `Carbon::setTestNow`]**:

| "Hoje" | `createFromFormat('Y-m','2026-03')->subMonth()` | `createFromFormat('Y-m','2026-02')` |
|---|---|---|
| 2026-12-07 | `2026-02` ✔ | `2026-02-07` ✔ |
| 2026-03-31 | **`2026-03`** ✘ (31/03 → 31/02 → 03/03) | **`2026-03-03`** ✘ |
| 2026-05-31 | **`2026-03`** ✘ | **`2026-03-03`** ✘ |

O `startOfMonth()` encadeado em `gerarCompetencias` **não** resolve, porque é aplicado **depois** do transbordo (no dia 31, `'2026-06'` vira 01/07). Com o objeto de valor, todos os cálculos passam a ter uma única implementação correta.

**Quando vale a pena:** já, porque corrige um bug real (P24), tem baixo risco, é fácil de testar e remove 9 trechos repetidos. **Excesso** seria transformar todas as colunas `competency` em cast Eloquent personalizado neste momento.

---

## Etapa 7 — Resumo final e plano

### 7.1 Visão geral

O sistema é uma API Laravel 13 bem organizada em camadas (Request → Controller → Service → Repository → Resource), com uma SPA Vue 3 que cobre orçamento mensal por transações, patrimônio por saldos declarados e um dashboard analítico rico. Os **pontos fortes** são o isolamento por usuário aplicado de forma consistente, a modelagem cuidadosa das parcelas de cartão (com testes), a migração de legado reversível e o uso de eventos para invalidar cache. Os **pontos fracos** vêm de evoluções sucessivas que não removeram o que ficou para trás: `monthly_reserves` sobrevive como fonte paralela de "competência"; há rotas que só recusam; o módulo de cartões está escondido pela metade; a documentação mantém regras antigas ao lado das novas; e, principalmente, a invalidação de cache só funciona por acidente. O frontend usa TypeScript sem tipos, o que tira dele a principal vantagem da linguagem.

### 7.2 Principais aderências ao SOLID

1. **SRP:** função pura de parcelamento, regras de validação isoladas, Resources e listeners pequenos.
2. **OCP:** Evento/Listener permitiu acrescentar a invalidação do dashboard geral sem tocar nos services de cartão.
3. **DIP (parcial):** injeção por construtor em todas as camadas; páginas do front dependem de services, não de Axios.
4. **ISP (parcial):** services de cálculo pequenos (`MonthlyComparisonService`, `CategoryAnalyticsService`).

### 7.3 Principais problemas, por gravidade

1. **[Alta] P1** — invalidação de cache incorreta (listeners duplicados + `increment` dependente do driver).
2. **[Alta] P24** — competência anterior e janela de meses erradas nos dias 29–31 (reproduzido).
3. **[Alta] P2** — "Entradas/Gastos" com regras diferentes entre telas.
4. **[Alta] P3** — duas fontes de verdade para "competência"; sucesso parcial no editor; exclusão que não exclui.
5. **[Alta] P11** — erro 500 ao excluir categoria com transações.
6. **[Média] P10** — status HTTP decidido por texto de mensagem.
7. **[Média] P7/P8** — cálculos duplicados (ranking, competências, saldo vigente com N+1).
8. **[Média] P5** — módulo de cartões oculto pela metade.
9. **[Média] P19** — documentação contraditória.
10. **[Média] P12, P14, P16, P22** — validação, UX do período, tipagem do front, card de reserva atual.
11. **[Baixa] P4, P6, P13, P15, P17, P18, P20, P21, P23** — código morto, textos, detalhes.

### 7.4 Nível de maturidade

| Dimensão | Nível | Justificativa |
|---|---|---|
| SRP | **Médio** | Camadas bem divididas; controllers com política de erro e um service de analytics "faz-tudo". |
| OCP | **Médio** | Bom uso de eventos; insights e erros exigem edição, o que ainda é tolerável. |
| LSP | **Médio** (pouca superfície) | Quase sem herança própria; dois contratos enganosos (rotas legadas, campo `active`). |
| ISP | **Médio** | Services pequenos, mas dependências "largas" (`DashboardService` em reservas, repositório de cartões no painel geral). |
| DIP | **Baixo-médio** | Injeção ok, mas a regra de cache depende do driver (bug real) e o front não tem contratos tipados. |
| **SOLID em geral** | **Médio** | Base sólida; as violações relevantes estão concentradas em poucos pontos e são corrigíveis em fases curtas. |
| Coesão funcional | **Média-baixa** | Redundâncias (competência, cartões, endpoints sem uso) e inconsistências visíveis ao usuário (P2, P22). |
| Qualidade técnica | **Média** | 45 testes verdes, mas sem testes para auth, categorias, transações e dashboard geral; nenhum teste no front; erros 500 por regra de negócio; typecheck do front ineficaz. |

### 7.5 Tabela única de melhorias

| # | Melhoria | Tipo | Princípio / problema | Arquivos afetados | Impacto | Esforço | Prioridade | Depende de |
|---|---|---|---|---|---|---|---|---|
| M1 | `VersaoDeCache` + registro único de listeners | SOLID / funcional | DIP-1, SRP-4 / P1 | `AppServiceProvider`, 3 listeners, `FinancialAnalyticsService`, `CardDashboardService`, `app/Support/Cache` | Alto | P | **1** | T1 |
| M2 | Bloquear exclusão de categoria com transações | Funcional | P11 | `CategoryService`, `CategoryRepository` | Alto | P | **1** | T2 |
| M21 | `'!Y-m'` em todos os `createFromFormat` (Q10) | Funcional | P24 | 5 services | Alto | P | **1** | T5 (com `travelTo('2026-03-31')`) |
| M3 | Unicidade ao trocar só o tipo | Consistência | P12 | `UpdateCategoryRequest` | Médio | P | 2 | T2 |
| M4 | Exceções tipadas + handler central | SOLID | SRP-1, OCP-3 / P10 | `bootstrap/app.php`, `app/Exceptions`, 12 controllers, services | Médio | M | 2 | T3 |
| M5 | Totais de Transações com regra realizada/pendente | Consistência / UX | P2 | `TransactionsPage.vue` | Alto | P–M | **1** | — |
| M6 | Texto de insight e KPI duplicado | UX | P9, P13 | `FinancialAnalyticsService`, `DashboardPage.vue` | Baixo | P | 3 | — |
| M7 | Limites e ordem das respostas no Período; recarregar Transações | UX | P14, P15 | `DashboardPage.vue`, `TransactionsPage.vue` | Médio | P | 2 | — |
| M8 | Remover escrita legada e métodos mortos | SOLID / manutenção | LSP-1 / P4, P21 | rotas, `MonthlyReserveEntryController`, requests, repositórios | Médio | P | 2 | T4, D6 |
| M9 | `Competencia` + `RankingDeCategorias` + `Variacao` | SOLID | SRP / P7 | `app/Support`, 5 services | Médio | M | 3 | T5 |
| M10 | `ResumoFinanceiroMensal` | SOLID | ISP-1 / P9 | `DashboardService`, `MonthlyReserveService`, `FinancialAnalyticsService` | Médio | M | 3 | T5 |
| M11 | Saldo vigente único (sem N+1) | SOLID / desempenho | P8 | `ReserveAccountService`, `ReserveAccountEntryRepository` | Médio | M | 3 | T6 |
| M12 | Competência como unidade do patrimônio (upsert, exclusão explícita) | Funcional | P3, P22, SRP-3 | `MonthlyReserveService`, editor, página, repositórios | Alto | G | 4 | M10, M11, **D2**, T6 |
| M13 | Decisão sobre o módulo de cartões | Funcional | P5 | router, layout, `DashboardPage.vue` | Alto | P | 2 | **D1** |
| M14 | Consolidar a documentação | Consistência | P19 | `.ai/**`, `docs/**` | Médio | M | 2 | — |
| M15 | Contratos tipados + `vue-tsc` | SOLID / qualidade | DIP-5 / P16 | `frontend/src/services`, `types/`, `package.json` | Médio | M | 4 | — |
| M16 | Transações atômicas em arquivar/renomear; `trim`; `max` de valor | Consistência | P18, P20 | `ReserveAccountService`, requests | Baixo | P | 4 | — |
| M17 | "Marcar como paga" | Funcional / UX | N1 | `TransactionsPage.vue`, `TransactionCard.vue` | Alto | P | 3 | M5 |
| M18 | Histórico de saldos por item | Funcional | N2 / P6 | componente novo em `components/reserve` | Médio | M | 5 | M12 |
| M19 | `BaseModal` no lugar de `confirm()`; esqueletos de carregamento | UX | — | 7 páginas | Médio | M | 5 | — |
| M20 | Copiar recorrentes para o mês seguinte | Funcional | N3 | `TransactionService`, rota nova | Alto | M | 5 | **D7** |

### 7.6 Ordem recomendada de implementação

#### Fase 0 — Rede de segurança (testes de caracterização)

Antes de qualquer refatoração, crie testes que **descrevem o comportamento atual**, mesmo quando ele está errado. Assim, toda mudança de comportamento fica explícita no diff dos testes.

| ID | Teste de caracterização | Garante |
|---|---|---|
| T1 | Com `CACHE_STORE=database` (SQLite em memória + tabela `cache`), criar transação e verificar que `GET /dashboard/analytics` reflete o valor **na hora**. Hoje deve **falhar**: é o teste que prova P1. Também: o evento dispara cada listener **uma vez** (`Event::fake` + `assertListening`). | M1 |
| T2 | Categorias: CRUD, isolamento entre usuários, exclusão com transação vinculada (hoje 500), troca só de tipo com conflito (hoje 500). | M2, M3 |
| T3 | Para cada controller: status de "não encontrado" (404) e de regra violada (422), inclusive `CardController::update` e `ReserveAccountEntryController`. | M4 |
| T4 | `POST/PUT/DELETE /monthly-reserves/{id}/entries` → 422 hoje. | M8 |
| T5 | Snapshot do JSON completo de `/dashboard/analytics` e `/card-dashboard/analytics` para um conjunto fixo de dados (incluindo competência em janeiro e uma execução com `travelTo('2026-03-31')`). | M9, M10 |
| T6 | `GET /reserve-accounts?competency=X&include_archived=1`: saldos herdados, status por competência, item legado em revisão; `DELETE /monthly-reserves/{id}` não altera o patrimônio (comportamento atual de P3). | M11, M12 |
| T7 | Transações: criação com tipo incompatível, atualização parcial combinando tipo e categoria, listagem exige competência. | M5, M17 |

**Critério de pronto:** T1–T7 versionados; T1 e T2 documentam explicitamente os defeitos atuais (`markTestIncomplete` ou asserção do comportamento atual com comentário).

#### Fase 1 — Correções de alto valor e baixo risco (M1, M21, M2, M5)

- **Por que primeiro:** corrigem dados errados ou erros 500 que o usuário vê, e não dependem de decisões de produto.
- **Riscos:** M5 muda os números exibidos na tela de Transações (comunicar no changelog); M1 provoca um cache miss único após o deploy.
- **Pronto quando:** T1, T2 e a parte de T5 com `travelTo('2026-03-31')` passam com o comportamento **novo**, `composer test` está verde, o painel atualiza imediatamente após uma transação no ambiente com driver `database`, e as duas telas mostram os mesmos realizados e pendentes.

#### Fase 2 — Consistência e limpeza (M3, M4, M7, M8, M13, M14)

- **Por que agora:** reduzem a superfície do código antes das refatorações maiores; M14 evita que pessoas ou agentes reintroduzam regras antigas.
- **Dependências:** M8 depende de D6 (consumidores externos); M13 depende de D1.
- **Riscos:** M4 muda status HTTP em 3 controllers; M8 transforma 422 em 405.
- **Pronto quando:** nenhum controller tem `try/catch` de `DomainException`; não sobram métodos sem chamador; os docs não têm mais seções "substitui a anterior"; o `.ai/frontend/overview.md` reflete as rotas reais.

#### Fase 3 — Refatorações estruturais (M9, M10, M11, M6)

- **Por que agora:** com a limpeza feita, as extrações ficam menores; a Fase 4 precisa de `ResumoFinanceiroMensal` e do saldo vigente único.
- **Riscos:** regressão numérica nos painéis, coberta pelos snapshots de T5 e T6.
- **Pronto quando:** T5 e T6 passam **sem alteração** (refatoração pura); `gerarCompetencias` e o ranking existem em um só lugar; `listarComSaldo` faz um número constante de queries.

#### Fase 4 — Mudança funcional do patrimônio e qualidade do front (M12, M15, M16)

- **Por que por último:** M12 mexe em dados e precisa da decisão D2, e M15 é longa.
- **Riscos:** **alto** em M12 (exclusão de saldos). Fazer em uma branch, com migration somente se D2 exigir, e nunca rodar em produção sem autorização explícita (`AGENTS.md:127`).
- **Pronto quando:** o editor faz upsert sem erro; "Excluir competência" tem semântica confirmada e testada; `npm run typecheck` usa `vue-tsc` e passa em `services/` e `pages/dashboard`.

#### Fase 5 — Funcionalidades novas (M17–M20)

Só depois das fases 1 a 4, para não construir em cima das inconsistências.

### 7.7 Dúvidas a confirmar comigo

| ID | Pergunta | Por que importa |
|---|---|---|
| **D1** | O módulo de cartões vai voltar para a interface? Se não, o bloco "Gastos de cartão" deve sair do dashboard? | Define se ~2.000 linhas são produto pausado ou código a remover (P5, M13). |
| **D2** | O que "Excluir competência" deve fazer: apagar só a observação, apagar também os saldos declarados naquela competência, ou deixar de existir? A tabela `monthly_reserves` tem algum papel além de `observations`? | Define M12 e o risco de perda de dados (P3). |
| **D3** | Na tela de Transações, o usuário quer ver o total "com pendentes" (orçamento previsto) além do realizado? | Define o layout de M5 (P2). |
| **D4** | Trocar o tipo de uma categoria que já tem transações deve ser bloqueado ou deve reclassificar as transações? | Hoje deixa dados incompatíveis (P12, RN-04). |
| **D5** | Deve ser possível editar uma compra antiga (ex.: corrigir a descrição) de um cartão ou categoria **arquivados**? | Hoje é bloqueado (RN-14). |
| **D6** | Os endpoints sem uso pela SPA (`/dashboard/monthly-summary`, `category-comparison`, `monthly-evolution`, `month-comparison`, `/reserve-accounts/{id}/entries` etc.) têm consumidores externos (Postman, scripts, outro app)? | Define se podem ser removidos (P6, M8). |
| **D7** | `is_recurring` deve continuar só como marcador, ou o produto quer gerar automaticamente o lançamento do mês seguinte? | Define M20. |
| **D8** | Por que a janela do analytics geral é 12 meses e a de cartões é 24? Unificar? | P14, RN-20. |
| **D9** | Qual `CACHE_STORE` está configurado em produção (`database` ou `redis`)? | Define a gravidade efetiva de P1 hoje. |

### 7.8 Próximos 3 passos concretos

1. **Escrever o teste T1** em `tests/Feature/DashboardCacheTest.php`: configure `CACHE_STORE=database` só nesse teste (`config(['cache.default' => 'database'])`, com a migration de `cache` já presente), chame `/dashboard/analytics`, crie uma transação e chame de novo. Veja o teste **falhar**: é a prova do P1 e o melhor exercício de DIP do projeto.
2. **Implementar M1** (`VersaoDeCache`, remover os `Event::listen` duplicados) até T1 passar, e rodar `php artisan event:list` para conferir que cada listener aparece uma vez.
3. **Escrever um teste com `$this->travelTo('2026-03-31')`** chamando `/dashboard/analytics?competency=2026-03` e verificando `filters.previous_competency === '2026-02'`. Ele falha hoje (P24); a correção é trocar `'Y-m'` por `'!Y-m'` (M21), e depois, com calma, extrair o objeto `Competencia` (6.7).
4. **Responder D1, D2 e D9** para destravar o restante do plano. Enquanto isso, faça M2 (categoria vinculada → 422), um ajuste pequeno que exercita o padrão Service + `DomainException` que você vai centralizar em M4.

---

### Escopo e confiança desta análise

| Item | Confiança | Observação |
|---|---|---|
| Fluxos e regras do backend | **Alta** | Todo o código PHP de domínio foi lido; a suíte foi executada (45/45). |
| P1 (cache) | **Alta** quanto ao mecanismo; **média** quanto ao efeito em produção | Confirmado por `event:list` e pelo código do `DatabaseStore`; o driver real de produção não foi verificado (D9). |
| Telas ativas do frontend | **Média-alta** | Scripts lidos integralmente; templates lidos em parte. |
| Módulo de cartões no frontend | **Média** | Lido superficialmente por estar fora das rotas. |
| Cobertura de testes | **Média** | Estimativa por leitura dos nomes dos testes; não há relatório de cobertura. |
| Não analisado | — | `deploy/`, coleção Postman, `.env` e banco de produção, comportamento visual (não executei a SPA). |
