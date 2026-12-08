<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TransactionTest extends TestCase
{
    use RefreshDatabase;

    private function payload(Category $categoria, array $dados = []): array
    {
        return array_merge([
            'category_id' => $categoria->id,
            'description' => 'Supermercado',
            'amount' => 250.9,
            'type' => $categoria->type,
            'status' => 'pending',
            'competency' => '2026-05',
            'is_recurring' => false,
        ], $dados);
    }

    public function test_crud_de_transacao(): void
    {
        $usuario = User::factory()->create();
        Sanctum::actingAs($usuario);
        $categoria = Category::create(['user_id' => $usuario->id, 'name' => 'Mercado', 'type' => 'expense']);

        $transacao = $this->postJson('/api/transactions', $this->payload($categoria))
            ->assertCreated()
            ->assertJsonPath('data.category.name', 'Mercado')
            ->json('data');

        $this->getJson('/api/transactions?competency=2026-05')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson("/api/transactions/{$transacao['id']}")->assertOk();

        $this->putJson("/api/transactions/{$transacao['id']}", ['status' => 'paid'])
            ->assertOk()
            ->assertJsonPath('data.status', 'paid');

        $this->deleteJson("/api/transactions/{$transacao['id']}")->assertNoContent();
        $this->assertDatabaseMissing('transactions', ['id' => $transacao['id']]);
    }

    public function test_listagem_exige_competencia(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/transactions')->assertUnprocessable()->assertJsonValidationErrors('competency');
    }

    public function test_categoria_precisa_ter_o_mesmo_tipo_da_transacao(): void
    {
        $usuario = User::factory()->create();
        Sanctum::actingAs($usuario);
        $receita = Category::create(['user_id' => $usuario->id, 'name' => 'Salário', 'type' => 'income']);
        $despesa = Category::create(['user_id' => $usuario->id, 'name' => 'Mercado', 'type' => 'expense']);

        $this->postJson('/api/transactions', $this->payload($receita, ['type' => 'expense']))
            ->assertUnprocessable();

        $transacao = $this->postJson('/api/transactions', $this->payload($despesa))->assertCreated()->json('data');

        $this->putJson("/api/transactions/{$transacao['id']}", ['type' => 'income'])->assertUnprocessable();
        $this->putJson("/api/transactions/{$transacao['id']}", ['type' => 'income', 'category_id' => $receita->id])
            ->assertOk()
            ->assertJsonPath('data.type', 'income');
    }

    public function test_usuario_nao_acessa_transacao_de_outro_usuario(): void
    {
        $outroUsuario = User::factory()->create();
        $categoriaAlheia = Category::create(['user_id' => $outroUsuario->id, 'name' => 'Privada', 'type' => 'expense']);
        $transacaoAlheia = Transaction::create(array_merge(
            $this->payload($categoriaAlheia),
            ['user_id' => $outroUsuario->id],
        ));

        $usuario = User::factory()->create();
        Sanctum::actingAs($usuario);
        $categoria = Category::create(['user_id' => $usuario->id, 'name' => 'Mercado', 'type' => 'expense']);

        $this->getJson('/api/transactions?competency=2026-05')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("/api/transactions/{$transacaoAlheia->id}")->assertNotFound();
        $this->putJson("/api/transactions/{$transacaoAlheia->id}", ['description' => 'Invadida'])->assertNotFound();
        $this->deleteJson("/api/transactions/{$transacaoAlheia->id}")->assertNotFound();
        $this->postJson('/api/transactions', $this->payload($categoria, ['category_id' => $categoriaAlheia->id]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('category_id');

        $this->assertSame('Supermercado', $transacaoAlheia->fresh()->description);
    }
}
