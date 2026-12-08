<?php

namespace App\Services;

use App\Repositories\TransactionRepository;
use App\Support\Competencia;

/**
 * Monta o painel analitico do dashboard. Os dados sao lidos a cada requisicao,
 * sem cache, para refletir imediatamente qualquer cadastro ou alteracao.
 */
class FinancialAnalyticsService
{
    public function __construct(
        protected MonthlySummaryService $monthlySummaryService,
        protected TransactionRepository $transactionRepository,
        protected MonthlyComparisonService $monthlyComparisonService,
        protected CategoryAnalyticsService $categoryAnalyticsService,
    ) {}

    public function obterPainelAnalitico(int $usuarioId, string $competencia, int $meses = 6): array
    {
        $competencias = Competencia::de($competencia)->ultimos($meses);
        $competenciaAnterior = (string) Competencia::de($competencia)->anterior();

        $resumos = $this->monthlySummaryService->obterResumosPorCompetencia(
            $usuarioId,
            [...$competencias, $competenciaAnterior],
        );
        $mesAtual = $resumos[$competencia];
        $mesesDoPeriodo = array_map(fn (string $item): array => $resumos[$item], $competencias);

        $ranking = $this->categoryAnalyticsService->montarRanking(
            $this->transactionRepository->obterGastosPorCategoria($usuarioId, $competencia),
            $this->transactionRepository->obterGastosPorCategoria($usuarioId, $competenciaAnterior),
        );
        $comparacao = $this->monthlyComparisonService->comparar($mesAtual, $resumos[$competenciaAnterior]);
        $kpis = $this->montarKpis($mesAtual, $mesesDoPeriodo);

        return [
            'filters' => [
                'competency' => $competencia,
                'previous_competency' => $competenciaAnterior,
                'months' => $meses,
            ],
            'overview' => $mesAtual,
            'comparison' => $comparacao,
            'kpis' => $kpis,
            'categories' => [
                'ranking' => $ranking,
                'highest_expense' => $ranking[0] ?? null,
                'lowest_expense' => ! empty($ranking) ? $ranking[array_key_last($ranking)] : null,
                'top_growth' => $this->categoryAnalyticsService->categoriasQueMaisCresceram($ranking),
            ],
            'reserve_evolution' => $this->montarEvolucaoReserva($mesesDoPeriodo),
            'cash_flow' => $this->montarFluxoCaixa($mesesDoPeriodo),
            'heatmap' => $this->montarHeatmapCategorias($ranking),
            'insights' => $this->montarInsights($comparacao, $ranking, $kpis),
        ];
    }

    protected function montarKpis(array $mesAtual, array $meses): array
    {
        $totalMeses = max(count($meses), 1);

        return [
            'average_monthly_expense' => round(collect($meses)->sum('total_expense') / $totalMeses, 2),
            'average_monthly_income' => round(collect($meses)->sum('total_income') / $totalMeses, 2),
            'average_remaining' => round(collect($meses)->sum('remaining_amount') / $totalMeses, 2),
            'best_month' => collect($meses)->sortByDesc('remaining_amount')->first(),
            'worst_month' => collect($meses)->sortBy('remaining_amount')->first(),
            'income_commitment_rate' => $this->monthlyComparisonService->calcularRendaComprometida(
                (float) $mesAtual['total_expense'],
                (float) $mesAtual['total_income'],
            ),
            'savings_rate' => $this->monthlyComparisonService->calcularTaxaEconomia(
                (float) $mesAtual['remaining_amount'],
                (float) $mesAtual['total_income'],
            ),
        ];
    }

    protected function montarEvolucaoReserva(array $meses): array
    {
        return array_map(fn (array $mes): array => [
            'competency' => $mes['competency'],
            'reserve_total' => $mes['reserve_total'],
            'investment_total' => $mes['investment_total'],
            'total_saved' => $mes['total_saved'],
            'asset_variation' => $mes['asset_variation'],
        ], $meses);
    }

    protected function montarFluxoCaixa(array $meses): array
    {
        return array_map(fn (array $mes): array => [
            'competency' => $mes['competency'],
            'income' => $mes['total_income'],
            'expense' => $mes['total_expense'],
            'remaining' => $mes['remaining_amount'],
        ], $meses);
    }

    protected function montarHeatmapCategorias(array $ranking): array
    {
        return array_map(fn (array $item): array => [
            'label' => $item['category_name'],
            'value' => $item['percentage_of_expenses'],
            'tone' => match (true) {
                $item['percentage_of_expenses'] >= 40 => 'critical',
                $item['percentage_of_expenses'] >= 25 => 'warning',
                $item['percentage_of_expenses'] >= 12 => 'attention',
                default => 'safe',
            },
        ], $ranking);
    }

    protected function montarInsights(array $comparacao, array $ranking, array $kpis): array
    {
        $insights = [$this->insightDeGastos($comparacao)];

        $insights[] = [
            'type' => $comparacao['reserve_difference'] >= 0 ? 'success' : 'danger',
            'title' => $comparacao['reserve_difference'] >= 0 ? 'Reserva crescendo' : 'Reserva caiu',
            'description' => $comparacao['reserve_difference'] >= 0
                ? 'Sua reserva financeira aumentou no comparativo mensal.'
                : 'Sua reserva financeira reduziu. Vale revisar gastos ou investimentos do mês.',
        ];

        if (! empty($ranking)) {
            $principalCategoria = $ranking[0];
            $insights[] = [
                'type' => $principalCategoria['percentage_of_expenses'] >= 40 ? 'warning' : 'info',
                'title' => 'Categoria dominante',
                'description' => "{$principalCategoria['category_name']} representa {$principalCategoria['percentage_of_expenses']}% dos gastos do mês.",
            ];
        }

        if ($kpis['savings_rate'] < 0) {
            $insights[] = [
                'type' => 'danger',
                'title' => 'Fechamento negativo',
                'description' => 'Seu saldo do mês está negativo. O dashboard indica consumo acima das entradas.',
            ];
        } elseif ($kpis['savings_rate'] >= 20) {
            $insights[] = [
                'type' => 'success',
                'title' => 'Boa taxa de economia',
                'description' => 'Você está guardando uma parcela relevante da renda deste mês.',
            ];
        }

        return $insights;
    }

    protected function insightDeGastos(array $comparacao): array
    {
        $diferenca = $comparacao['expense_difference'];
        $percentual = abs($comparacao['expense_percentage']);

        return match (true) {
            $diferenca > 0 => [
                'type' => 'warning',
                'title' => 'Gastos em alta',
                'description' => "Você gastou {$percentual}% a mais que no mês anterior.",
            ],
            $diferenca < 0 => [
                'type' => 'success',
                'title' => 'Gastos controlados',
                'description' => "Você reduziu seus gastos em {$percentual}% versus o mês anterior.",
            ],
            default => [
                'type' => 'info',
                'title' => 'Gastos estáveis',
                'description' => 'Seus gastos ficaram iguais aos do mês anterior.',
            ],
        };
    }
}
