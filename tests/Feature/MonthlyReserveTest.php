<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\MonthlyReserve;
use App\Models\ReserveAccount;
use App\Models\ReserveAccountEntry;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MonthlyReserveTest extends TestCase
{
    use RefreshDatabase;

    private function criarContaComSaldo(int $usuarioId, string $competencia, float $saldo, string $tipo = 'reserve'): ReserveAccount
    {
        $conta = ReserveAccount::create([
            'user_id' => $usuarioId,
            'name' => $tipo === 'investment' ? 'Fundo DI' : 'Reserva',
            'type' => $tipo,
            'active' => true,
        ]);

        ReserveAccountEntry::create([
            'reserve_account_id' => $conta->id,
            'competency' => $competencia,
            'balance' => $saldo,
        ]);

        return $conta;
    }

    public function test_salvar_competencia_cria_e_depois_atualiza_o_mesmo_registro(): void
    {
        $usuario = User::factory()->create();
        Sanctum::actingAs($usuario);

        $criada = $this->postJson('/api/monthly-reserves', [
            'competency' => '2026-01',
            'observations' => 'observacao original',
        ])->assertCreated()->json('data');

        $atualizada = $this->postJson('/api/monthly-reserves', [
            'competency' => '2026-01',
            'observations' => 'observacao atualizada',
        ])->assertOk()->json('data');

        $this->assertSame($criada['id'], $atualizada['id']);
        $this->assertSame('observacao atualizada', $atualizada['observations']);
        $this->assertSame(1, MonthlyReserve::query()->where('user_id', $usuario->id)->count());
    }

    public function test_listagem_usa_os_saldos_dos_itens_e_soma_transacoes_pagas_e_pendentes(): void
    {
        $usuario = User::factory()->create();
        Sanctum::actingAs($usuario);

        $categoriaEntrada = Category::create(['user_id' => $usuario->id, 'name' => 'Salário', 'type' => 'income']);
        $categoriaSaida = Category::create(['user_id' => $usuario->id, 'name' => 'Contas', 'type' => 'expense']);
        $this->criarContaComSaldo($usuario->id, '2026-01', 10000);
        $this->criarContaComSaldo($usuario->id, '2026-01', 500, 'investment');
        MonthlyReserve::create(['user_id' => $usuario->id, 'competency' => '2026-01']);

        Transaction::create([
            'user_id' => $usuario->id, 'category_id' => $categoriaEntrada->id, 'description' => 'Salário',
            'amount' => 5200, 'type' => 'income', 'status' => 'paid', 'competency' => '2026-01', 'is_recurring' => false,
        ]);
        Transaction::create([
            'user_id' => $usuario->id, 'category_id' => $categoriaSaida->id, 'description' => 'Contas do mês',
            'amount' => 5000, 'type' => 'expense', 'status' => 'pending', 'competency' => '2026-01', 'is_recurring' => false,
        ]);

        $reserva = collect($this->getJson('/api/monthly-reserves')->assertOk()->json('data'))
            ->firstWhere('competency', '2026-01');

        $this->assertNotNull($reserva);
        $this->assertEquals(200, $reserva['remaining_amount']);
        $this->assertEquals(10000, $reserva['reserve_total']);
        $this->assertEquals(500, $reserva['investment_total']);
        $this->assertEquals(10500, $reserva['total_saved']);
        $this->assertArrayNotHasKey('investimento', $reserva);
    }

    public function test_excluir_competencia_remove_os_saldos_declarados_nela(): void
    {
        $usuario = User::factory()->create();
        Sanctum::actingAs($usuario);

        $conta = $this->criarContaComSaldo($usuario->id, '2026-01', 5000);
        ReserveAccountEntry::create(['reserve_account_id' => $conta->id, 'competency' => '2026-02', 'balance' => 2000]);
        $reserva = MonthlyReserve::create(['user_id' => $usuario->id, 'competency' => '2026-02']);

        $this->deleteJson("/api/monthly-reserves/{$reserva->id}")->assertNoContent();

        $this->assertModelMissing($reserva);
        $this->assertDatabaseMissing('reserve_account_entries', ['reserve_account_id' => $conta->id, 'competency' => '2026-02']);
        $this->assertDatabaseHas('reserve_account_entries', ['reserve_account_id' => $conta->id, 'competency' => '2026-01']);

        $contaListada = $this->getJson('/api/reserve-accounts?competency=2026-02')->assertOk()->json('data.0');
        $this->assertEquals(5000, $contaListada['current_balance']);
        $this->assertTrue($contaListada['is_inherited']);
    }

    public function test_excluir_competencia_nao_afeta_saldos_de_outro_usuario(): void
    {
        $usuario = User::factory()->create();
        $outroUsuario = User::factory()->create();
        Sanctum::actingAs($usuario);

        $contaAlheia = $this->criarContaComSaldo($outroUsuario->id, '2026-02', 900);
        $reservaAlheia = MonthlyReserve::create(['user_id' => $outroUsuario->id, 'competency' => '2026-02']);
        $reserva = MonthlyReserve::create(['user_id' => $usuario->id, 'competency' => '2026-02']);

        $this->deleteJson("/api/monthly-reserves/{$reservaAlheia->id}")->assertNotFound();
        $this->deleteJson("/api/monthly-reserves/{$reserva->id}")->assertNoContent();

        $this->assertModelExists($reservaAlheia);
        $this->assertDatabaseHas('reserve_account_entries', ['reserve_account_id' => $contaAlheia->id, 'competency' => '2026-02']);
    }
}
