<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Category\StoreCategoryRequest;
use App\Http\Requests\Category\UpdateCategoryRequest;
use App\Http\Resources\CategoryResource;
use App\Services\CategoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class CategoryController extends Controller
{
    public function __construct(
        protected CategoryService $categoryService,
    ) {}

    public function index(): AnonymousResourceCollection
    {
        return CategoryResource::collection(
            $this->categoryService->listar($this->usuarioIdAutenticado())
        );
    }

    public function show(int $id): CategoryResource
    {
        return new CategoryResource(
            $this->categoryService->obter($id, $this->usuarioIdAutenticado())
        );
    }

    public function store(StoreCategoryRequest $request): JsonResponse
    {
        $categoria = $this->categoryService->criar($this->usuarioIdAutenticado(), $request->validated());

        return (new CategoryResource($categoria))
            ->response()
            ->setStatusCode(201);
    }

    public function update(UpdateCategoryRequest $request, int $id): CategoryResource
    {
        return new CategoryResource(
            $this->categoryService->atualizar($id, $this->usuarioIdAutenticado(), $request->validated())
        );
    }

    public function destroy(int $id): Response
    {
        $this->categoryService->excluir($id, $this->usuarioIdAutenticado());

        return response()->noContent();
    }
}
