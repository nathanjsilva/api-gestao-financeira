<?php

namespace App\Repositories;

use App\Models\ReserveAccountEntry;

class ReserveAccountEntryRepository
{
    public function __construct(
        protected ReserveAccountEntry $model,
    ) {}

    public function upsert(int $contaId, string $competencia, array $dados): ReserveAccountEntry
    {
        return $this->model->query()->updateOrCreate(
            ['reserve_account_id' => $contaId, 'competency' => $competencia],
            ['balance' => $dados['balance'], 'note' => $dados['note'] ?? null],
        );
    }

    /**
     * Remove os saldos declarados na competencia em todas as contas do usuario.
     */
    public function excluirPorUsuarioIdECompetencia(int $userId, string $competencia): int
    {
        return $this->model
            ->query()
            ->where('competency', $competencia)
            ->whereHas('reserveAccount', fn ($query) => $query->where('user_id', $userId))
            ->delete();
    }
}
