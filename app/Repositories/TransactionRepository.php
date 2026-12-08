<?php

namespace App\Repositories;

use App\Models\Transaction;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class TransactionRepository
{
    public function __construct(
        protected Transaction $model,
    ) {}

    public function listarPorUsuarioIdECompetencia(int $userId, string $competency): Collection
    {
        return $this->model
            ->query()
            ->with('category:id,name,type')
            ->where('user_id', $userId)
            ->where('competency', $competency)
            ->latest()
            ->get();
    }

    public function buscarPorIdEUsuarioId(int $id, int $userId): ?Transaction
    {
        return $this->model
            ->query()
            ->with('category:id,name,type')
            ->where('id', $id)
            ->where('user_id', $userId)
            ->first();
    }

    public function criar(array $data): Transaction
    {
        return $this->model->query()->create($data);
    }

    public function atualizar(Transaction $transaction, array $data): bool
    {
        return $transaction->update($data);
    }

    public function excluir(Transaction $transaction): ?bool
    {
        return $transaction->delete();
    }

    /**
     * Totais por competencia, tipo e status (pagas e pendentes).
     *
     * @param  list<string>  $competencias
     */
    public function obterTotaisPorTipoEStatus(int $userId, array $competencias): Collection
    {
        return $this->model
            ->query()
            ->select('competency', 'type', 'status', DB::raw('SUM(amount) as total'))
            ->where('user_id', $userId)
            ->whereIn('competency', $competencias)
            ->groupBy('competency', 'type', 'status')
            ->get();
    }

    /**
     * Gastos da competencia agrupados por categoria, pagos e pendentes.
     */
    public function obterGastosPorCategoria(int $userId, string $competency): Collection
    {
        return $this->model
            ->query()
            ->select('category_id', DB::raw('SUM(amount) as total'))
            ->with('category:id,name,type')
            ->where('user_id', $userId)
            ->where('competency', $competency)
            ->where('type', 'expense')
            ->groupBy('category_id')
            ->orderByDesc('total')
            ->get();
    }
}
