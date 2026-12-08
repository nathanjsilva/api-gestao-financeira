<?php

namespace App\Repositories;

use App\Models\ReserveAccount;
use Illuminate\Database\Eloquent\Collection;

class ReserveAccountRepository
{
    public function __construct(
        protected ReserveAccount $model,
    ) {}

    public function listarPorUsuarioId(int $userId, bool $incluirArquivadas = false): Collection
    {
        return $this->model
            ->query()
            ->where('user_id', $userId)
            ->with('statusEntries')
            ->when(! $incluirArquivadas, fn ($query) => $query->where('active', true))
            ->orderBy('name')
            ->get();
    }

    /**
     * Todas as contas do usuario com os saldos declarados ate a competencia
     * maxima e o historico de status, ambos em ordem crescente de competencia.
     */
    public function listarComHistoricoAte(int $userId, string $competenciaMaxima): Collection
    {
        return $this->model
            ->query()
            ->where('user_id', $userId)
            ->with([
                'statusEntries',
                'entries' => fn ($query) => $query
                    ->where('competency', '<=', $competenciaMaxima)
                    ->orderBy('competency'),
            ])
            ->orderBy('name')
            ->get();
    }

    public function buscarPorIdEUsuarioId(int $id, int $userId): ?ReserveAccount
    {
        return $this->model
            ->query()
            ->where('id', $id)
            ->where('user_id', $userId)
            ->with('statusEntries')
            ->first();
    }

    public function criar(int $userId, array $dados): ReserveAccount
    {
        return $this->model->query()->create([
            'user_id' => $userId,
            'name' => $dados['name'],
            'type' => $dados['type'] ?? 'reserve',
            'active' => true,
            'archive_status_needs_review' => false,
        ]);
    }

    public function atualizar(ReserveAccount $reserveAccount, array $dados): bool
    {
        return $reserveAccount->update($dados);
    }
}
