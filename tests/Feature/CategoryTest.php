<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CategoryTest extends TestCase
{
    use RefreshDatabase;

    private function criarTransacao(Category $categoria): Transaction
    {
        return Transaction::create([
            'user_id' => $categoria->user_id,
            'category_id' => $categoria->id,
            'description' => 'Lançamento',
            'amount' => 100,
            'type' => $categoria->type,
            'status' => 'paid',
            'competency' => '2026-05',
            'is_recurring' => false,
        ]);
    }

    public function test_crud_de_categoria(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $categoria = $this->postJson('/api/categories', ['name' => '  Mercado ', 'type' => 'expense'])
            ->assertCreated()
            ->json('data');
        $this->assertSame('Mercado', $categoria['name']);

        $this->getJson('/api/categories')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson("/api/categories/{$categoria['id']}")->assertOk();

        $this->putJson("/api/categories/{$categoria['id']}", ['name' => 'Supermercado', 'type' => 'expense'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Supermercado');

        $this->deleteJson("/api/categories/{$categoria['id']}")->assertNoContent();
        $this->assertDatabaseMissing('categories', ['id' => $categoria['id']]);
    }

    public function test_nao_exclui_categoria_com_transacoes(): void
    {
        $usuario = User::factory()->create();
        Sanctum::actingAs($usuario);
        $categoria = Category::create(['user_id' => $usuario->id, 'name' => 'Mercado', 'type' => 'expense']);
        $this->criarTransacao($categoria);

        $this->deleteJson("/api/categories/{$categoria->id}")
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Não é possível excluir uma categoria que possui transações. Altere ou exclua essas transações primeiro.');

        $this->assertModelExists($categoria);
    }

    public function test_nao_altera_tipo_de_categoria_com_transacoes(): void
    {
        $usuario = User::factory()->create();
        Sanctum::actingAs($usuario);
        $categoria = Category::create(['user_id' => $usuario->id, 'name' => 'Freela', 'type' => 'expense']);
        $this->criarTransacao($categoria);

        $this->putJson("/api/categories/{$categoria->id}", ['name' => 'Freela', 'type' => 'income'])
            ->assertUnprocessable();
        $this->assertSame('expense', $categoria->fresh()->type);

        $this->putJson("/api/categories/{$categoria->id}", ['name' => 'Freelas', 'type' => 'expense'])
            ->assertOk();
    }

    public function test_altera_tipo_de_categoria_sem_transacoes(): void
    {
        $usuario = User::factory()->create();
        Sanctum::actingAs($usuario);
        $categoria = Category::create(['user_id' => $usuario->id, 'name' => 'Freela', 'type' => 'expense']);

        $this->putJson("/api/categories/{$categoria->id}", ['type' => 'income'])
            ->assertOk()
            ->assertJsonPath('data.type', 'income');
    }

    public function test_trocar_apenas_o_tipo_respeita_a_unicidade_de_nome_e_tipo(): void
    {
        $usuario = User::factory()->create();
        Sanctum::actingAs($usuario);
        Category::create(['user_id' => $usuario->id, 'name' => 'Outros', 'type' => 'income']);
        $categoria = Category::create(['user_id' => $usuario->id, 'name' => 'Outros', 'type' => 'expense']);

        $this->putJson("/api/categories/{$categoria->id}", ['type' => 'income'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('type');
    }

    public function test_usuario_nao_acessa_categoria_de_outro_usuario(): void
    {
        $categoriaAlheia = Category::create([
            'user_id' => User::factory()->create()->id,
            'name' => 'Privada',
            'type' => 'expense',
        ]);
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/categories')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("/api/categories/{$categoriaAlheia->id}")->assertNotFound();
        $this->putJson("/api/categories/{$categoriaAlheia->id}", ['name' => 'Invadida'])->assertNotFound();
        $this->deleteJson("/api/categories/{$categoriaAlheia->id}")->assertNotFound();
        $this->assertSame('Privada', $categoriaAlheia->fresh()->name);
    }
}
