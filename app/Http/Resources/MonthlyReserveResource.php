<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MonthlyReserveResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $resumo = $this->resumo ?? [];

        return [
            'id' => $this->id,
            'competency' => $this->competency,
            'observations' => $this->observations,
            'total_income' => $resumo['total_income'] ?? null,
            'total_expense' => $resumo['total_expense'] ?? null,
            'remaining_amount' => $resumo['remaining_amount'] ?? null,
            'reserve_total' => $resumo['reserve_total'] ?? null,
            'investment_total' => $resumo['investment_total'] ?? null,
            'reserve_variation' => $resumo['reserve_variation'] ?? null,
            'investment_variation' => $resumo['investment_variation'] ?? null,
            'total_saved' => $resumo['total_saved'] ?? null,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
