<?php

namespace App\Repositories;

use App\Models\ReserveAccountStatusEntry;

class ReserveAccountStatusRepository
{
    public function __construct(
        protected ReserveAccountStatusEntry $model,
    ) {}

    public function definirStatus(int $contaId, string $competencia, bool $ativo): ReserveAccountStatusEntry
    {
        return $this->model->query()->updateOrCreate(
            ['reserve_account_id' => $contaId, 'competency' => $competencia],
            ['active' => $ativo],
        );
    }
}
