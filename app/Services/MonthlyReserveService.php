<?php

namespace App\Services;

use App\Exceptions\RecursoNaoEncontradoException;
use App\Models\MonthlyReserve;
use App\Repositories\MonthlyReserveRepository;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Registro de uma competencia na tela de Reservas: guarda as observacoes do mes
 * e expoe o resumo financeiro e patrimonial daquela competencia.
 */
class MonthlyReserveService
{
    public function __construct(
        protected MonthlyReserveRepository $monthlyReserveRepository,
        protected MonthlySummaryService $monthlySummaryService,
        protected ReserveAccountService $reserveAccountService,
    ) {}

    public function listar(int $usuarioId): Collection
    {
        $reservas = $this->monthlyReserveRepository->listarPorUsuarioId($usuarioId);
        $this->anexarResumos($usuarioId, $reservas);

        return $reservas;
    }

    /**
     * Cria ou atualiza o registro da competencia.
     */
    public function salvar(int $usuarioId, array $dados): MonthlyReserve
    {
        $reserva = $this->monthlyReserveRepository->salvarPorCompetencia(
            $usuarioId,
            $dados['competency'],
            ['observations' => $dados['observations'] ?? null],
        );

        $this->anexarResumos($usuarioId, [$reserva]);

        return $reserva;
    }

    /**
     * Exclui o registro da competencia e os saldos declarados nela. As
     * competencias seguintes sem declaracao propria voltam a herdar o saldo
     * declarado anteriormente.
     */
    public function excluir(int $id, int $usuarioId): void
    {
        $reserva = $this->monthlyReserveRepository->buscarPorIdEUsuarioId($id, $usuarioId);

        if ($reserva === null) {
            throw new RecursoNaoEncontradoException('Reserva mensal nao encontrada para este usuario.');
        }

        DB::transaction(function () use ($reserva, $usuarioId): void {
            $this->reserveAccountService->excluirSaldosDaCompetencia($usuarioId, $reserva->competency);
            $this->monthlyReserveRepository->excluir($reserva);
        });
    }

    /**
     * @param  iterable<MonthlyReserve>  $reservas
     */
    protected function anexarResumos(int $usuarioId, iterable $reservas): void
    {
        $competencias = collect($reservas)->pluck('competency')->all();

        if (empty($competencias)) {
            return;
        }

        $resumos = $this->monthlySummaryService->obterResumosPorCompetencia($usuarioId, $competencias);

        foreach ($reservas as $reserva) {
            $reserva->setAttribute('resumo', $resumos[$reserva->competency]);
        }
    }
}
