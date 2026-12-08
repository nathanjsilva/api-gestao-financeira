# Índice de funcionalidades e arquivos

Este índice localiza os contextos funcionais e os principais arquivos atuais. As regras normativas para agentes estão em AGENTS.md. Consulte o contexto do módulo antes de alterar seu código.

## Funcionalidades

| Funcionalidade | Contexto backend | Contexto frontend |
|---|---|---|
| Autenticação | backend/contexts/auth.md | frontend/overview.md |
| Categorias financeiras | backend/contexts/categories.md | frontend/overview.md |
| Transações | backend/contexts/transactions.md | frontend/overview.md |
| Reservas e investimentos | backend/contexts/monthly-reserve.md | frontend/overview.md |
| Dashboard | backend/contexts/dashboard.md | frontend/overview.md |

O módulo de cartões está indisponível temporariamente e não possui código no projeto (ver project-context.md).

## Transversal (backend)

- app/Support/Competencia.php: competência anterior e listas de meses, sem transbordo de fim de mês.
- app/Exceptions/RecursoNaoEncontradoException.php e o handler em bootstrap/app.php: 404 para recurso inexistente, 422 para DomainException.
- app/Rules/CompetencyRule.php: validação de competência YYYY-MM.

## Autenticação

Backend: AuthController, AuthService, UserRepository, RegisterRequest, LoginRequest e User.

Frontend:
- frontend/src/pages/auth/LoginPage.vue
- frontend/src/pages/auth/RegisterPage.vue
- frontend/src/stores/authStore.ts
- frontend/src/services/auth/authService.ts
- frontend/src/middleware/authGuard.ts
- frontend/src/middleware/guestGuard.ts
- frontend/src/services/api/httpClient.ts

## Categorias financeiras

Backend: CategoryController, CategoryService, CategoryRepository, StoreCategoryRequest, UpdateCategoryRequest, CategoryResource e Category.

Frontend:
- frontend/src/pages/categories/CategoriesPage.vue
- frontend/src/components/categories/CategoryForm.vue
- frontend/src/services/categories/categoryService.ts

## Transações

Backend: TransactionController, TransactionService, TransactionRepository, ListTransactionRequest, StoreTransactionRequest, UpdateTransactionRequest, TransactionResource, CompetencyRule e Transaction.

Frontend:
- frontend/src/pages/transactions/TransactionsPage.vue
- frontend/src/components/transactions/TransactionCard.vue
- frontend/src/components/transactions/TransactionForm.vue
- frontend/src/components/transactions/TransactionStatusBadge.vue
- frontend/src/services/transactions/transactionService.ts
- frontend/src/constants/transactions.ts

## Reservas e investimentos

Backend:
- ReserveAccountController, ReserveAccountEntryController e MonthlyReserveController
- ReserveAccountService e MonthlyReserveService
- ReserveAccountRepository, ReserveAccountEntryRepository, ReserveAccountStatusRepository e MonthlyReserveRepository
- Requests em app/Http/Requests/ReserveAccount e app/Http/Requests/MonthlyReserve
- Resources ReserveAccountResource, ReserveAccountEntryResource e MonthlyReserveResource
- Models ReserveAccount, ReserveAccountEntry, ReserveAccountStatusEntry e MonthlyReserve

Frontend:
- frontend/src/pages/monthly-reserve/MonthlyReservePage.vue
- frontend/src/components/reserve/MonthlyReserveEditor.vue
- frontend/src/components/reserve/ReserveAccountRow.vue
- frontend/src/components/reserve/ReserveChart.vue
- frontend/src/services/monthly-reserves/monthlyReserveService.ts
- frontend/src/services/reserve-accounts/reserveAccountService.ts

## Dashboard

Backend: DashboardController, FinancialAnalyticsRequest, DashboardAnalyticsResource, FinancialAnalyticsService, MonthlySummaryService, CategoryAnalyticsService e MonthlyComparisonService.

Frontend:
- frontend/src/pages/dashboard/DashboardPage.vue
- frontend/src/services/dashboard/dashboardService.ts
- Componentes em frontend/src/components/dashboard

## Arquivos compartilhados do frontend

- Inicialização e configuração: frontend/src/main.ts, frontend/src/App.vue, frontend/src/env.d.ts, frontend/tsconfig.json, frontend/vite.config.ts e frontend/package.json.
- Rotas e sessão: frontend/src/router/index.ts, frontend/src/router/routes.ts, frontend/src/middleware e frontend/src/stores/authStore.ts.
- Cliente HTTP: frontend/src/services/api/httpClient.ts (inclui getData) e frontend/src/constants/api.ts.
- Componentes reutilizáveis: frontend/src/components/base, data-display, layout e shared.
- Composables: frontend/src/composables/useFormErrors.ts, useLoading.ts e usePagination.ts.
- Helpers: frontend/src/helpers/apiError.ts, competency.ts, currency.ts e percentage.ts.
- Constantes: frontend/src/constants/layouts.ts, routeNames.ts e transactions.ts.
