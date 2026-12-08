<?php

namespace App\Services;

use App\Exceptions\RecursoNaoEncontradoException;
use App\Models\Category;
use App\Repositories\CategoryRepository;
use DomainException;
use Illuminate\Database\Eloquent\Collection;

class CategoryService
{
    public function __construct(
        protected CategoryRepository $categoryRepository,
    ) {}

    public function listar(int $usuarioId): Collection
    {
        return $this->categoryRepository->listarPorUsuarioId($usuarioId);
    }

    public function obter(int $id, int $usuarioId): Category
    {
        $categoria = $this->categoryRepository->buscarPorIdEUsuarioId($id, $usuarioId);

        if ($categoria === null) {
            throw new RecursoNaoEncontradoException('Categoria nao encontrada para este usuario.');
        }

        return $categoria;
    }

    public function criar(int $usuarioId, array $dados): Category
    {
        return $this->categoryRepository->criar([
            'user_id' => $usuarioId,
            'name' => $dados['name'],
            'type' => $dados['type'],
        ]);
    }

    public function atualizar(int $id, int $usuarioId, array $dados): Category
    {
        $categoria = $this->obter($id, $usuarioId);
        $alteraTipo = isset($dados['type']) && $dados['type'] !== $categoria->type;

        if ($alteraTipo && $this->categoryRepository->possuiTransacoes($categoria)) {
            throw new DomainException(
                'Não é possível alterar o tipo de uma categoria que possui transações. Crie uma nova categoria para o outro tipo.'
            );
        }

        $this->categoryRepository->atualizar($categoria, $dados);

        return $categoria->refresh();
    }

    public function excluir(int $id, int $usuarioId): void
    {
        $categoria = $this->obter($id, $usuarioId);

        if ($this->categoryRepository->possuiTransacoes($categoria)) {
            throw new DomainException(
                'Não é possível excluir uma categoria que possui transações. Altere ou exclua essas transações primeiro.'
            );
        }

        $this->categoryRepository->excluir($categoria);
    }
}
