<?php

namespace App\Repositories;

use App\Models\MonthlyReserve;
use Illuminate\Database\Eloquent\Collection;

class MonthlyReserveRepository
{
    public function __construct(
        protected MonthlyReserve $model,
    ) {}

    public function listarPorUsuarioId(int $userId): Collection
    {
        return $this->model
            ->query()
            ->where('user_id', $userId)
            ->orderByDesc('competency')
            ->get();
    }

    public function buscarPorIdEUsuarioId(int $id, int $userId): ?MonthlyReserve
    {
        return $this->model
            ->query()
            ->where('id', $id)
            ->where('user_id', $userId)
            ->first();
    }

    public function salvarPorCompetencia(int $userId, string $competency, array $data): MonthlyReserve
    {
        return $this->model->query()->updateOrCreate(
            ['user_id' => $userId, 'competency' => $competency],
            $data,
        );
    }

    public function excluir(MonthlyReserve $monthlyReserve): ?bool
    {
        return $monthlyReserve->delete();
    }
}
