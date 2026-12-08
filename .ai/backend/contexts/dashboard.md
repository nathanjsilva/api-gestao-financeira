# Contexto: dashboard financeiro

## Responsabilidade e dependências

O dashboard agrega as transações (pagas e pendentes) e os saldos patrimoniais declarados em Reservas. O controller obtém o user_id do token autenticado; services e repositories filtram os dados desse usuário.

Arquivos centrais: DashboardController, FinancialAnalyticsRequest, DashboardAnalyticsResource, FinancialAnalyticsService, MonthlySummaryService, CategoryAnalyticsService, MonthlyComparisonService, TransactionRepository, ReserveAccountService e app/Support/Competencia.php.

## Endpoint

| Endpoint | Parâmetros | Comportamento |
|---|---|---|
| GET /api/dashboard/analytics | competency obrigatório (YYYY-MM); months opcional, inteiro de 2 a 12, padrão 6 | Painel completo, calculado a cada requisição. |

## Atualização imediata

O painel **não usa cache nem processamento assíncrono**. Cada requisição lê o banco, então qualquer cadastro, edição ou exclusão de transação, categoria ou reserva aparece na próxima consulta. Não reintroduza cache no analytics sem uma decisão aprovada.

## Resumo mensal (MonthlySummaryService)

Para cada competência, `obterResumosPorCompetencia` devolve:

| Campo | Regra |
|---|---|
| total_income / total_expense | Soma de **todas** as transações da competência, pagas e pendentes. |
| remaining_amount | total_income − total_expense. |
| pending_income / pending_expense | Parcela pendente já incluída nos totais, exibida como detalhe. |
| reserve_total / investment_total | Soma dos saldos vigentes dos itens ativos do tipo reserve / investment (regra em ReserveAccountService). |
| total_saved | reserve_total + investment_total. |
| previous_total_saved, asset_variation, reserve_variation, investment_variation | Comparação com a competência imediatamente anterior. |
| has_unresolved_archived_items | Há itens legados arquivados sem competência confirmada; seus saldos ficam fora do patrimônio até a revisão. |

O resultado das transações não altera o patrimônio: os saldos de Reservas são declarados pelo usuário.

## Painel analítico

| Bloco | Conteúdo |
|---|---|
| filters | competency, previous_competency e months. |
| overview | Resumo mensal da competência selecionada. |
| comparison | Diferenças e percentuais de entradas e gastos, diferença de reserva, investimento, patrimônio e saldo, e tendência de gastos (worse, better ou stable). |
| kpis | average_monthly_expense, average_monthly_income, average_remaining, best_month, worst_month, income_commitment_rate e savings_rate. |
| categories | ranking de gastos por categoria (pagos e pendentes), maior e menor gasto e top_growth. |
| reserve_evolution | reserve_total, investment_total, total_saved e asset_variation por mês. |
| cash_flow | income, expense e remaining por mês (pagas e pendentes). |
| heatmap | Participação de cada categoria nos gastos, com tone critical, warning, attention ou safe. |
| insights | Mensagens sobre gastos (alta, redução ou estáveis), reserva, categoria dominante e taxa de economia. |

A janela inclui a competência selecionada e os meses anteriores, sempre com valores zero quando não há dados. income_commitment_rate = gastos / entradas × 100; savings_rate = saldo / entradas × 100; ambas retornam zero quando não há entradas.

## Competências

Use `App\Support\Competencia` para competência anterior e listas de meses. Ela cria a data com o formato `'!Y-m'`; sem o `!`, o Carbon usaria o dia atual e, nos dias 29 a 31, transbordaria para o mês seguinte. Não use `Carbon::createFromFormat('Y-m', ...)` diretamente.

## Integrações

- Transações dependem de categorias do mesmo usuário e alimentam fluxo, ranking e KPIs.
- Itens patrimoniais e seus saldos (módulo Reservas) alimentam reserve_total, investment_total e total_saved.
- A listagem de /api/monthly-reserves reutiliza MonthlySummaryService para cada competência registrada.
