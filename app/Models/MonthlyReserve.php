<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Registro de uma competencia na tela de Reservas (observacoes do mes).
 * A coluna legada "investimento" permanece no banco apenas para o arquivo e o
 * rollback da migration de investimentos legados; a aplicacao nao a utiliza.
 */
class MonthlyReserve extends Model
{
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'competency',
        'observations',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
