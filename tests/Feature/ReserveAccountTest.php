<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\ReserveAccount;
use App\Models\ReserveAccountEntry;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ReserveAccountTest extends TestCase
{
    use RefreshDatabase;

    private function declararSaldo(int $contaId, string $competencia, float $saldo, ?string $nota = null): void
    {
        $this->putJson('/api/reserve-account-balances', [
            'competency' => $competencia,
            'entries' => [['account_id' => $contaId, 'balance' => $saldo, 'note' => $nota]],
        ])->assertOk();
    }

    private function resumo(string $competencia): array
    {
        return $this->getJson("/api/dashboard/analytics?competency={$competencia}")
            ->assertOk()
            ->json('data.overview');
    }

    public function test_criar_conta_e_declarar_saldo_do_mes(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $conta = $this->postJson('/api/reserve-accounts', ['name' => '  Nathan  '])
            ->assertCreated()
            ->json('data');
        $this->assertSame('Nathan', $conta['name']);

        $this->declararSaldo($conta['id'], '2026-01', 5000, 'Saldo inicial');

        $contaListada = collect($this->getJson('/api/reserve-accounts?competency=2026-01')->assertOk()->json('data'))
            ->firstWhere('id', $conta['id']);

        $this->assertEquals(5000, $contaListada['current_balance']);
        $this->assertSame('Saldo inicial', $contaListada['note']);
        $this->assertFalse($contaListada['is_inherited']);
    }

    public function test_saldo_e_herdado_automaticamente_quando_mes_nao_e_declarado(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $conta = $this->postJson('/api/reserve-accounts', ['name' => 'Esposa'])->assertCreated()->json('data');
        $this->declararSaldo($conta['id'], '2026-01', 3000);
        $this->declararSaldo($conta['id'], '2026-02', 3500);

        $contaListada = collect($this->getJson('/api/reserve-accounts?competency=2026-03')->assertOk()->json('data'))
            ->firstWhere('id', $conta['id']);

        $this->assertEquals(3500, $contaListada['current_balance']);
        $this->assertEquals(3500, $contaListada['previous_balance']);
        $this->assertEquals(0, $contaListada['delta']);
        $this->assertTrue($contaListada['is_inherited']);
    }

    public function test_reserva_atual_soma_somente_saldos_declarados_das_contas_ativas(): void
    {
        $usuario = User::factory()->create();
        Sanctum::actingAs($usuario);

        $categoriaEntrada = Category::create(['user_id' => $usuario->id, 'name' => 'Salário', 'type' => 'income']);
        $categoriaSaida = Category::create(['user_id' => $usuario->id, 'name' => 'Contas', 'type' => 'expense']);

        $nathan = $this->postJson('/api/reserve-accounts', ['name' => 'Nathan'])->json('data');
        $esposa = $this->postJson('/api/reserve-accounts', ['name' => 'Esposa'])->json('data');
        $this->declararSaldo($nathan['id'], '2026-05', 5000);
        $this->declararSaldo($esposa['id'], '2026-05', 3000);

        Transaction::create([
            'user_id' => $usuario->id, 'category_id' => $categoriaEntrada->id, 'description' => 'Salário',
            'amount' => 9000, 'type' => 'income', 'status' => 'paid', 'competency' => '2026-05', 'is_recurring' => false,
        ]);
        Transaction::create([
            'user_id' => $usuario->id, 'category_id' => $categoriaSaida->id, 'description' => 'Contas do mês',
            'amount' => 8500, 'type' => 'expense', 'status' => 'paid', 'competency' => '2026-05', 'is_recurring' => false,
        ]);

        $resumo = $this->resumo('2026-05');

        $this->assertEquals(500, $resumo['remaining_amount']);
        $this->assertEquals(8000, $resumo['reserve_total']);
        $this->assertEquals(8000, $resumo['total_saved']);
    }

    public function test_dashboard_separa_reservas_e_investimentos_e_soma_transacoes_pendentes(): void
    {
        $usuario = User::factory()->create();
        Sanctum::actingAs($usuario);

        $categoria = Category::create(['user_id' => $usuario->id, 'name' => 'Renda', 'type' => 'income']);
        $categoriaDespesa = Category::create(['user_id' => $usuario->id, 'name' => 'Contas', 'type' => 'expense']);
        $reserva = $this->postJson('/api/reserve-accounts', ['name' => 'Conta corrente'])->assertCreated()->json('data');
        $investimento = $this->postJson('/api/reserve-accounts', ['name' => 'CDB', 'type' => 'investment'])
            ->assertCreated()->json('data');
        $this->declararSaldo($reserva['id'], '2026-04', 800);
        $this->declararSaldo($investimento['id'], '2026-04', 300);
        $this->declararSaldo($reserva['id'], '2026-05', 900);
        $this->declararSaldo($investimento['id'], '2026-05', 400);

        Transaction::create([
            'user_id' => $usuario->id, 'category_id' => $categoria->id, 'description' => 'Recebido',
            'amount' => 100, 'type' => 'income', 'status' => 'paid', 'competency' => '2026-05', 'is_recurring' => false,
        ]);
        Transaction::create([
            'user_id' => $usuario->id, 'category_id' => $categoria->id, 'description' => 'A receber',
            'amount' => 50, 'type' => 'income', 'status' => 'pending', 'competency' => '2026-05', 'is_recurring' => false,
        ]);
        Transaction::create([
            'user_id' => $usuario->id, 'category_id' => $categoriaDespesa->id, 'description' => 'Conta pendente',
            'amount' => 20, 'type' => 'expense', 'status' => 'pending', 'competency' => '2026-05', 'is_recurring' => false,
        ]);

        $resumo = $this->resumo('2026-05');

        $this->assertEquals(900, $resumo['reserve_total']);
        $this->assertEquals(400, $resumo['investment_total']);
        $this->assertEquals(1300, $resumo['total_saved']);
        $this->assertEquals(200, $resumo['asset_variation']);
        $this->assertEquals(150, $resumo['total_income']);
        $this->assertEquals(20, $resumo['total_expense']);
        $this->assertEquals(130, $resumo['remaining_amount']);
        $this->assertEquals(50, $resumo['pending_income']);
        $this->assertEquals(20, $resumo['pending_expense']);
    }

    public function test_conta_arquivada_sem_data_conhecida_exige_revisao_e_preserva_o_historico(): void
    {
        $usuario = User::factory()->create();
        Sanctum::actingAs($usuario);
        $conta = ReserveAccount::create([
            'user_id' => $usuario->id,
            'name' => 'Conta legada arquivada',
            'active' => false,
            'archive_status_needs_review' => true,
        ]);
        ReserveAccountEntry::create([
            'reserve_account_id' => $conta->id,
            'competency' => '2026-01',
            'balance' => 1000,
        ]);

        $antesDaRevisao = $this->resumo('2026-01');
        $this->assertEquals(0, $antesDaRevisao['reserve_total']);
        $this->assertTrue($antesDaRevisao['has_unresolved_archived_items']);

        $this->putJson("/api/reserve-accounts/{$conta->id}", ['active' => true, 'competency' => '2026-02'])
            ->assertUnprocessable();

        $this->putJson("/api/reserve-accounts/{$conta->id}", [
            'active' => false,
            'competency' => '2026-02',
        ])->assertOk();

        $historicoConfirmado = $this->resumo('2026-01');
        $this->assertEquals(1000, $historicoConfirmado['reserve_total']);
        $this->assertFalse($historicoConfirmado['has_unresolved_archived_items']);
        $this->assertEquals(0, $this->resumo('2026-02')['reserve_total']);
    }

    public function test_conta_arquivada_deixa_de_somar_mas_mantem_historico(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $conta = $this->postJson('/api/reserve-accounts', ['name' => 'Viagem'])->json('data');
        $this->declararSaldo($conta['id'], '2026-01', 1000);

        $this->putJson("/api/reserve-accounts/{$conta['id']}", ['active' => false, 'competency' => '2026-02'])->assertOk();

        $this->assertEquals(1000, $this->resumo('2026-01')['reserve_total']);
        $this->assertEquals(0, $this->resumo('2026-02')['reserve_total']);

        $this->getJson('/api/reserve-accounts?competency=2026-02')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $arquivada = $this->getJson('/api/reserve-accounts?competency=2026-02&include_archived=1')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->json('data.0');
        $this->assertFalse($arquivada['active']);
        $this->assertEquals(1000, $arquivada['current_balance']);

        $this->assertDatabaseHas('reserve_account_entries', [
            'reserve_account_id' => $conta['id'],
            'competency' => '2026-01',
            'balance' => '1000.00',
        ]);
    }

    public function test_atualizar_saldos_de_varias_contas_em_lote(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $contaA = $this->postJson('/api/reserve-accounts', ['name' => 'Emergencia'])->json('data');
        $contaB = $this->postJson('/api/reserve-accounts', ['name' => 'Viagem'])->json('data');

        $this->putJson('/api/reserve-account-balances', [
            'competency' => '2026-05',
            'entries' => [
                ['account_id' => $contaA['id'], 'balance' => 1500, 'note' => 'Conta de emergencia'],
                ['account_id' => $contaB['id'], 'balance' => 800],
            ],
        ])->assertOk()->assertJsonCount(2, 'data');

        $this->assertDatabaseHas('reserve_account_entries', [
            'reserve_account_id' => $contaA['id'],
            'competency' => '2026-05',
            'balance' => '1500.00',
        ]);
        $this->assertDatabaseHas('reserve_account_entries', [
            'reserve_account_id' => $contaB['id'],
            'competency' => '2026-05',
            'balance' => '800.00',
        ]);
    }

    public function test_lote_invalido_nao_persiste_saldo_de_outra_conta(): void
    {
        $usuario = User::factory()->create();
        $outroUsuario = User::factory()->create();
        Sanctum::actingAs($usuario);

        $contaDoUsuario = $this->postJson('/api/reserve-accounts', ['name' => 'Emergencia'])->json('data');
        $contaDeOutroUsuario = $this->actingAs($outroUsuario)
            ->postJson('/api/reserve-accounts', ['name' => 'Privada'])
            ->json('data');

        Sanctum::actingAs($usuario);

        $this->putJson('/api/reserve-account-balances', [
            'competency' => '2026-05',
            'entries' => [
                ['account_id' => $contaDoUsuario['id'], 'balance' => 1500],
                ['account_id' => $contaDeOutroUsuario['id'], 'balance' => 900],
            ],
        ])->assertUnprocessable();

        $this->assertDatabaseMissing('reserve_account_entries', [
            'reserve_account_id' => $contaDoUsuario['id'],
            'competency' => '2026-05',
        ]);
    }

    public function test_usuario_nao_altera_conta_de_outro_usuario(): void
    {
        $outroUsuario = User::factory()->create();
        $conta = ReserveAccount::create(['user_id' => $outroUsuario->id, 'name' => 'Privada', 'active' => true]);
        Sanctum::actingAs(User::factory()->create());

        $this->putJson("/api/reserve-accounts/{$conta->id}", ['name' => 'Invadida'])->assertNotFound();
        $this->assertSame('Privada', $conta->fresh()->name);
    }
}
