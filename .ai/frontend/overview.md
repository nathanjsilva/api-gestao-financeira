# Mapa do frontend

> Este documento registra estrutura e comportamento observáveis. As regras normativas para agentes estão em [AGENTS.md](../../AGENTS.md); os detalhes funcionais estão nos contextos de cada módulo.

## Stack e execução

A SPA usa Vue 3, TypeScript, Vue Router, Pinia, Axios, Tailwind CSS 4 e ApexCharts. O entrypoint é frontend/src/main.ts e a configuração do frontend fica em frontend/vite.config.ts. Esta SPA usa Vite 6 e roda separadamente do build das views Laravel, cuja configuração fica na raiz do repositório.

Scripts em frontend/package.json:
- dev: Vite em 0.0.0.0:5173;
- build: vite build;
- typecheck: tsc --noEmit;
- preview: Vite em 0.0.0.0:4173.

vue-tsc está instalado, mas os scripts atuais não o chamam. O tsconfig define strict=false. Assim, o typecheck configurado executa tsc e não verifica integralmente os blocos TypeScript dos componentes Vue.

## Rotas

| Caminho | Página | Acesso |
|---|---|---|
| /login | pages/auth/LoginPage.vue | Visitante; autenticados são redirecionados. |
| /cadastro | pages/auth/RegisterPage.vue | Visitante; autenticados são redirecionados. |
| /dashboard | pages/dashboard/DashboardPage.vue | Autenticado. |
| /categorias | pages/categories/CategoriesPage.vue | Autenticado. |
| /transacoes | pages/transactions/TransactionsPage.vue | Autenticado. |
| /reserva-mensal | pages/monthly-reserve/MonthlyReservePage.vue | Autenticado. |

A raiz redireciona para o dashboard quando autenticado ou para login quando visitante. AuthenticatedLayout contém a navegação privada e PublicLayout atende login e cadastro.

## Sessão e cliente HTTP

- stores/authStore.ts mantém usuário e token e persiste a sessão em localStorage.
- middleware/authGuard.ts e guestGuard.ts controlam a navegação no navegador. A autorização da API continua sendo responsabilidade do backend e do Sanctum.
- services/api/httpClient.ts usa VITE_API_BASE_URL, com padrão http://localhost:8000/api, envia Bearer token quando existe e limpa a sessão/redireciona em respostas 401. Também exporta `getData`, usado por todos os services para extrair `response.data.data`.

## Páginas e serviços por módulo

| Módulo | Página e service principal | Dependências na tela |
|---|---|---|
| Autenticação | pages/auth; services/auth/authService.ts | authStore e httpClient. |
| Categorias | pages/categories; services/categories/categoryService.ts | CategoryForm e opções de tipo. |
| Transações | pages/transactions; services/transactions/transactionService.ts | Recarrega ao trocar a competência; filtros locais por texto, categoria, tipo, status e recorrência; totais do mês (pagas e pendentes) e gráfico de gastos por categoria. |
| Reservas | pages/monthly-reserve; services/monthly-reserves/monthlyReserveService.ts e services/reserve-accounts/reserveAccountService.ts | MonthlyReserveEditor e ReserveChart. |
| Dashboard | pages/dashboard; services/dashboard/dashboardService.ts | Resumo do mês, comparação, ranking de categorias, fluxo de caixa, evolução patrimonial, heatmap, insights e KPIs. |

MonthlyReserveEditor recebe a lista de competências registradas. Ao escolher uma competência, carrega os itens (incluindo arquivados) e, se a competência já existir, suas observações. Ao salvar, envia renomeações, depois os saldos alterados em lote e por fim cria ou atualiza o registro da competência (POST /monthly-reserves é upsert).

MonthlyReservePage mostra os cards da competência vigente (a atual ou a mais recente anterior a ela), o histórico de competências registradas e a exclusão de uma competência, que também apaga os saldos declarados nela.

DashboardPage envia competency (BaseMonthPicker) e months (seleção de 2 a 12 meses) ao endpoint analytics. Uma nova consulta cancela a anterior, evitando que uma resposta atrasada sobrescreva a mais recente. Os totais do mês incluem transações pagas e pendentes; a parte pendente aparece como detalhe nos cards.

## Componentes compartilhados

| Diretório/arquivo | Responsabilidade |
|---|---|
| components/base | BaseButton, BaseCard, BaseInput, BaseSelect, BaseTextarea, BaseModal, BaseMonthPicker e BasePagination. |
| components/data-display | EmptyState e MetricCard. |
| components/layout | PageHeader. |
| components/shared | FinancialInsight. |
| composables | useFormErrors, useLoading e usePagination. |
| helpers | apiError, competency, currency e percentage. |
| constants | api, layouts, routeNames e transactions. |

## Inicialização

- frontend/src/main.ts registra Pinia e Vue Router, importa os estilos e monta App.vue.
- frontend/src/router/index.ts cria o router a partir de router/routes.ts.
- frontend/index.html aponta para frontend/src/main.ts.
