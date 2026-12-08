<?php

namespace App\Services;

use App\Repositories\TransactionRepository;
use App\Support\Competencia;

/**
 * Resumo financeiro de cada competencia: fluxo das transacoes (pagas e
 * pendentes) e patrimonio declarado em Reservas.
 */
class MonthlySummaryService
{
    public function __construct(
        protected TransactionRepository $transactionRepository,
        protected ReserveAccountService $reserveAccountService,
    ) {}

    /**
     * @param  list<string>  $competencias
     * @return array<string, array<string, float|string|bool>>
     */
    public function obterResumosPorCompetencia(int $usuarioId, array $competencias): array
    {
        $competencias = array_values(array_unique($competencias));
        $anteriores = array_map(
            fn (string $competencia): string => (string) Competencia::de($competencia)->anterior(),
            $competencias,
        );

        $totaisPorCompetencia = $this->transactionRepository
            ->obterTotaisPorTipoEStatus($usuarioId, $competencias)
            ->groupBy('competency');
        $patrimonio = $this->reserveAccountService->obterTotaisPorCompetencia(
            $usuarioId,
            array_values(array_unique([...$competencias, ...$anteriores])),
        );

        $resumos = [];

        foreach ($competencias as $indice => $competencia) {
            $totais = $totaisPorCompetencia->get($competencia, collect());
            $somar = fn (string $tipo, ?string $status = null): float => (float) $totais
                ->where('type', $tipo)
                ->when($status !== null, fn ($itens) => $itens->where('status', $status))
                ->sum('total');

            $entradas = $somar('income');
            $gastos = $somar('expense');
            $atual = $patrimonio[$competencia];
            $anterior = $patrimonio[$anteriores[$indice]];
            $totalGuardado = $atual['reserve'] + $atual['investment'];
            $totalGuardadoAnterior = $anterior['reserve'] + $anterior['investment'];

            $resumos[$competencia] = [
                'competency' => $competencia,
                'total_income' => round($entradas, 2),
                'total_expense' => round($gastos, 2),
                'remaining_amount' => round($entradas - $gastos, 2),
                'pending_income' => round($somar('income', 'pending'), 2),
                'pending_expense' => round($somar('expense', 'pending'), 2),
                'reserve_total' => $atual['reserve'],
                'investment_total' => $atual['investment'],
                'total_saved' => round($totalGuardado, 2),
                'previous_total_saved' => round($totalGuardadoAnterior, 2),
                'asset_variation' => round($totalGuardado - $totalGuardadoAnterior, 2),
                'reserve_variation' => round($atual['reserve'] - $anterior['reserve'], 2),
                'investment_variation' => round($atual['investment'] - $anterior['investment'], 2),
                'has_unresolved_archived_items' => $atual['has_unresolved_archived_items'],
            ];
        }

        return $resumos;
    }
}
