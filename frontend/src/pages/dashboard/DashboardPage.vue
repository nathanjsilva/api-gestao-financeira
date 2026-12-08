<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import BaseMonthPicker from '../../components/base/BaseMonthPicker.vue'
import BaseSelect from '../../components/base/BaseSelect.vue'
import CashFlowChart from '../../components/dashboard/CashFlowChart.vue'
import CategoryRanking from '../../components/dashboard/CategoryRanking.vue'
import ExpenseChart from '../../components/dashboard/ExpenseChart.vue'
import FinancialCard from '../../components/dashboard/FinancialCard.vue'
import FinancialHeatmap from '../../components/dashboard/FinancialHeatmap.vue'
import FinancialInsights from '../../components/dashboard/FinancialInsights.vue'
import MonthlyComparison from '../../components/dashboard/MonthlyComparison.vue'
import ReserveEvolution from '../../components/dashboard/ReserveEvolution.vue'
import PageHeader from '../../components/layout/PageHeader.vue'
import { useFormErrors } from '../../composables/useFormErrors'
import { useLoading } from '../../composables/useLoading'
import { getCurrentCompetency } from '../../helpers/competency'
import { formatCurrency } from '../../helpers/currency'
import { formatPercentage } from '../../helpers/percentage'
import { isRequestCanceled } from '../../services/api/httpClient'
import { dashboardService } from '../../services/dashboard/dashboardService'

const PERIOD_OPTIONS = Array.from({ length: 11 }, (_, index) => ({
  label: `${index + 2} meses`,
  value: String(index + 2),
}))

const competency = ref(getCurrentCompetency())
const months = ref('6')
const analytics = ref(null)
const { isLoading, withLoading } = useLoading()
const { generalError, clearErrors, setErrorsFromApi } = useFormErrors()
let pendingRequest: AbortController | null = null

const overview = computed(() => analytics.value?.overview || {})
const comparison = computed(() => analytics.value?.comparison || {})
const kpis = computed(() => analytics.value?.kpis || {})
const categories = computed(() => analytics.value?.categories?.ranking || [])
const insights = computed(() => analytics.value?.insights || [])
const reserveEvolution = computed(() => analytics.value?.reserve_evolution || [])
const cashFlow = computed(() => analytics.value?.cash_flow || [])
const heatmap = computed(() => analytics.value?.heatmap || [])

async function loadAnalytics() {
  if (!competency.value) {
    return
  }

  pendingRequest?.abort()
  const request = new AbortController()
  pendingRequest = request
  clearErrors()

  await withLoading(async () => {
    try {
      analytics.value = await dashboardService.analytics({
        competency: competency.value,
        months: months.value || undefined,
      }, request.signal)
    } catch (error) {
      if (!isRequestCanceled(error)) {
        setErrorsFromApi(error)
      }
    }
  })
}

watch([competency, months], loadAnalytics)
onMounted(loadAnalytics)
onBeforeUnmount(() => pendingRequest?.abort())
</script>

<template>
  <section class="dashboard-shell mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8">
    <div class="dashboard-hero">
      <PageHeader
        eyebrow="Inteligência financeira"
        title="Dashboard analítico"
        description="Entenda para onde seu dinheiro está indo, compare meses e acompanhe a evolução da sua reserva."
      >
        <template #actions>
          <div class="grid gap-3 @min-[40rem]:grid-cols-[minmax(0,1fr)_150px]">
            <BaseMonthPicker id="dashboard-competency" v-model="competency" label="Competência" />
            <BaseSelect id="dashboard-months" v-model="months" label="Período" placeholder="6 meses" :options="PERIOD_OPTIONS" />
          </div>
        </template>
      </PageHeader>
    </div>

    <p v-if="generalError" class="mb-5 rounded-2xl bg-rose-500/10 p-4 text-sm text-rose-200">
      {{ generalError }}
    </p>
    <p v-if="overview.has_unresolved_archived_items" class="mb-5 rounded-2xl bg-amber-400/10 p-4 text-sm text-amber-200">
      Há itens antigos arquivados sem competência de arquivamento confirmada. Eles foram omitidos do patrimônio histórico até a revisão.
    </p>

    <div v-if="isLoading && !analytics" class="grid gap-4 @min-[48rem]:grid-cols-2 @min-[80rem]:grid-cols-3">
      <div v-for="item in 3" :key="item" class="skeleton-card" />
    </div>

    <template v-else>
      <div class="grid gap-4 @min-[48rem]:grid-cols-2 @min-[80rem]:grid-cols-3">
        <FinancialCard
          label="Entradas do mês"
          :value="formatCurrency(overview.total_income)"
          :hint="`Inclui ${formatCurrency(overview.pending_income)} pendentes`"
          accent="emerald"
          trend="up"
        />
        <FinancialCard
          label="Gastos do mês"
          :value="formatCurrency(overview.total_expense)"
          :hint="`Inclui ${formatCurrency(overview.pending_expense)} pendentes · ${formatPercentage(kpis.income_commitment_rate)} das entradas`"
          accent="rose"
          :trend="comparison.expense_difference > 0 ? 'down' : 'up'"
        />
        <FinancialCard
          label="Saldo do mês"
          :value="formatCurrency(overview.remaining_amount)"
          :hint="`Taxa de economia: ${formatPercentage(kpis.savings_rate)}`"
          accent="sky"
          :trend="overview.remaining_amount >= 0 ? 'up' : 'down'"
        />
        <FinancialCard
          label="Reserva atual"
          :value="formatCurrency(overview.reserve_total)"
          hint="Saldo patrimonial vigente"
          accent="sky"
          trend="neutral"
        />
        <FinancialCard
          label="Investimento atual"
          :value="formatCurrency(overview.investment_total)"
          hint="Saldo patrimonial vigente"
          accent="violet"
          trend="neutral"
        />
        <FinancialCard
          label="Total guardado"
          :value="formatCurrency(overview.total_saved)"
          :hint="`Variação patrimonial: ${formatCurrency(overview.asset_variation)}`"
          accent="emerald"
          :trend="overview.asset_variation >= 0 ? 'up' : 'down'"
        />
      </div>

      <div class="mt-5 grid gap-4 @min-[64rem]:grid-cols-3">
        <MonthlyComparison :comparison="comparison" />
        <FinancialInsights class="@min-[64rem]:col-span-2" :insights="insights" />
      </div>

      <div class="mt-5 grid gap-4 @min-[80rem]:grid-cols-[1.1fr_0.9fr]">
        <ExpenseChart :categories="categories" />
        <CategoryRanking :categories="categories" />
      </div>

      <div class="mt-5 grid gap-4 @min-[80rem]:grid-cols-[1fr_1fr]">
        <CashFlowChart :items="cashFlow" />
        <ReserveEvolution :items="reserveEvolution" />
      </div>

      <div class="mt-5 grid gap-4 @min-[80rem]:grid-cols-[0.8fr_1.2fr]">
        <FinancialHeatmap :items="heatmap" />

        <section class="analytics-panel">
          <div class="mb-5">
            <p class="text-sm font-bold uppercase text-sky-300">KPIs avançados</p>
            <h2 class="mt-2 text-2xl font-black text-slate-50">Comportamento financeiro</h2>
            <p class="mt-3 text-sm leading-6 text-slate-400">
              Resumo simples dos principais indicadores do período selecionado.
            </p>
          </div>

          <div class="grid gap-3 @min-[40rem]:grid-cols-2">
            <div class="kpi-tile">
              <span>Média mensal de gastos</span>
              <strong>{{ formatCurrency(kpis.average_monthly_expense) }}</strong>
              <small>Soma dos gastos do período dividida pela quantidade de meses.</small>
            </div>
            <div class="kpi-tile">
              <span>Média mensal de entradas</span>
              <strong>{{ formatCurrency(kpis.average_monthly_income) }}</strong>
              <small>Soma das entradas do período dividida pela quantidade de meses.</small>
            </div>
            <div class="kpi-tile">
              <span>Melhor mês</span>
              <strong>{{ kpis.best_month?.competency || '-' }}</strong>
              <small>Mês com maior saldo entre entradas e gastos.</small>
            </div>
            <div class="kpi-tile">
              <span>Pior mês</span>
              <strong>{{ kpis.worst_month?.competency || '-' }}</strong>
              <small>Mês com menor saldo no período analisado.</small>
            </div>
            <div class="kpi-tile @min-[40rem]:col-span-2">
              <span>Saldo médio</span>
              <strong>{{ formatCurrency(kpis.average_remaining) }}</strong>
              <small>Média do dinheiro que sobrou em cada mês.</small>
            </div>
          </div>

          <p class="mt-5 rounded-2xl bg-white/[0.04] p-4 text-sm leading-6 text-slate-400">
            Cálculo geral: usamos os meses do período escolhido, somando todas as transações (pagas e pendentes),
            depois geramos médias e identificamos melhor e pior mês pelo saldo final.
          </p>
        </section>
      </div>
    </template>
  </section>
</template>
