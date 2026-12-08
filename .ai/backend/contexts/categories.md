# Contexto: categorias financeiras

## Responsabilidade

CRUD de categorias do usuário para classificar transações de entrada ou saída.

## Estrutura e restrições

Category contém user_id, name e type. type aceita income ou expense. Há unicidade por usuário, nome e tipo. A listagem filtra o usuário e ordena por type e name.

## Endpoints

Rotas sob auth:sanctum:

- GET /api/categories lista categorias próprias.
- POST /api/categories cria.
- GET /api/categories/{id} consulta categoria própria.
- PUT/PATCH /api/categories/{id} atualiza parcialmente.
- DELETE /api/categories/{id} exclui.

## Validação e regras

- StoreCategoryRequest e UpdateCategoryRequest removem espaços do name. A unicidade é conferida sobre o par nome + tipo resultante, inclusive quando a edição envia só o tipo ou só o nome.
- **Excluir** uma categoria que possui transações é bloqueado com 422 e mensagem orientando a alterar ou excluir as transações antes.
- **Alterar o tipo** de uma categoria que possui transações é bloqueado com 422. Sem transações, o tipo pode ser alterado.
- A compatibilidade entre o tipo da categoria e o da transação é verificada por TransactionService na criação e na atualização da transação.
- Categoria de outro usuário é tratada como inexistente (404).

## Repositório usado por transações

~~~php
buscarPorIdTipoEUsuarioId(int $id, int $userId, string $type): ?Category
~~~

## Arquivos principais

- Controller: app/Http/Controllers/Api/CategoryController.php
- Service: app/Services/CategoryService.php
- Repository: app/Repositories/CategoryRepository.php
- Requests: app/Http/Requests/Category/
- Resource: app/Http/Resources/CategoryResource.php
- Model: app/Models/Category.php
- Migration: database/migrations/2026_05_17_000003_create_categories_table.php
