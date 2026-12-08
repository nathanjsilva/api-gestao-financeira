<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    private function painel(string $competencia, int $meses = 6): array
    {
        return $this->getJson("/api/dashboard/analytics?competency={$competencia}&months={$meses}")
            ->assertOk()
            ->json('data');
    }

    private function lancar(Category $categoria, float $valor, string $status, string $competencia = '2026-05'): int
    {
        return $this->postJson('/api/transactions', [
            'category_id' => $categoria->id,
            'description' => 'Lançamento',
            'amount' => $valor,
            'type' => $categoria->type,
            'status' => $status,
            'competency' => $competencia,
            'is_recurring' => false,
        ])->assertCreated()->json('data.id');
    }

    public function test_cadastros_refletem_imediatamente_no_dashboard(): void
    {
        config(['cache.default' => 'database']);
        $usuario = User::factory()->create();
        Sanctum::actingAs($usuario);
        $receita = Category::create(['user_id' => $usuario->id, 'name' => 'Salário', 'type' => 'income']);
        $despesa = $this->postJson('/api/categories', ['name' => 'Mercado', 'type' => 'expense'])->json('data.id');

        $this->assertEquals(0, $this->painel('2026-05')['overview']['total_income']);

        $this->lancar($receita, 1000, 'paid');
        $this->assertEquals(1000, $this->painel('2026-05')['overview']['total_income']);

        $transacaoId = $this->lancar(Category::findOrFail($despesa), 300, 'pending');
        $painel = $this->painel('2026-05');
        $this->assertEquals(300, $painel['overview']['total_expense']);
        $this->assertSame('Mercado', $painel['categories']['ranking'][0]['category_name']);

        $this->putJson("/api/transactions/{$transacaoId}", ['amount' => 450])->assertOk();
        $this->assertEquals(450, $this->painel('2026-05')['overview']['total_expense']);

        $this->deleteJson("/api/transactions/{$transacaoId}")->assertNoContent();
        $this->assertEquals(0, $this->painel('2026-05')['overview']['total_expense']);

        $conta = $this->postJson('/api/reserve-accounts', ['name' => 'Emergência'])->json('data.id');
        $this->putJson('/api/reserve-account-balances', [
            'competency' => '2026-05',
            'entries' => [['account_id' => $conta, 'balance' => 700]],
        ])->assertOk();
        $this->assertEquals(700, $this->painel('2026-05')['overview']['reserve_total']);
    }

    public function test_mes_inclui_transacoes_pagas_e_pendentes(): void
    {
        $usuario = User::factory()->create();
        Sanctum::actingAs($usuario);
        $receita = Category::create(['user_id' => $usuario->id, 'name' => 'Salário', 'type' => 'income']);
        $despesa = Category::create(['user_id' => $usuario->id, 'name' => 'Moradia', 'type' => 'expense']);

        $this->lancar($receita, 5000, 'paid');
        $this->lancar($receita, 500, 'pending');
        $this->lancar($despesa, 2000, 'paid');
        $this->lancar($despesa, 1000, 'pending');

        $painel = $this->painel('2026-05');
        $visaoGeral = $painel['overview'];

        $this->assertEquals(5500, $visaoGeral['total_income']);
        $this->assertEquals(3000, $visaoGeral['total_expense']);
        $this->assertEquals(2500, $visaoGeral['remaining_amount']);
        $this->assertEquals(500, $visaoGeral['pending_income']);
        $this->assertEquals(1000, $visaoGeral['pending_expense']);
        $this->assertEquals(3000, $painel['categories']['ranking'][0]['total']);

        $fluxoDoMes = collect($painel['cash_flow'])->firstWhere('competency', '2026-05');
        $this->assertEquals(5500, $fluxoDoMes['income']);
        $this->assertEquals(3000, $fluxoDoMes['expense']);
    }

    public function test_competencias_corretas_no_ultimo_dia_do_mes(): void
    {
        $this->travelTo('2026-03-31 12:00:00');
        Sanctum::actingAs(User::factory()->create());

        $painel = $this->painel('2026-03', 3);

        $this->assertSame('2026-02', $painel['filters']['previous_competency']);
        $this->assertSame(
            ['2026-01', '2026-02', '2026-03'],
            collect($painel['cash_flow'])->pluck('competency')->all(),
        );
    }

    public function test_janeiro_compara_com_dezembro_do_ano_anterior(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $painel = $this->painel('2026-01', 2);

        $this->assertSame('2025-12', $painel['filters']['previous_competency']);
        $this->assertSame(['2025-12', '2026-01'], collect($painel['cash_flow'])->pluck('competency')->all());
    }

    public function test_dashboard_nao_mistura_dados_de_outros_usuarios(): void
    {
        $outroUsuario = User::factory()->create();
        Sanctum::actingAs($outroUsuario);
        $categoriaAlheia = Category::create(['user_id' => $outroUsuario->id, 'name' => 'Salário', 'type' => 'income']);
        $this->lancar($categoriaAlheia, 9000, 'paid');

        Sanctum::actingAs(User::factory()->create());

        $this->assertEquals(0, $this->painel('2026-05')['overview']['total_income']);
    }

    public function test_periodo_fora_dos_limites_e_rejeitado(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/dashboard/analytics?competency=2026-05&months=13')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('months');
    }
}
