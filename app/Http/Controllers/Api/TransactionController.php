<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Transaction\ListTransactionRequest;
use App\Http\Requests\Transaction\StoreTransactionRequest;
use App\Http\Requests\Transaction\UpdateTransactionRequest;
use App\Http\Resources\TransactionResource;
use App\Services\TransactionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class TransactionController extends Controller
{
    public function __construct(
        protected TransactionService $transactionService,
    ) {}

    public function index(ListTransactionRequest $request): AnonymousResourceCollection
    {
        return TransactionResource::collection(
            $this->transactionService->listar($this->usuarioIdAutenticado(), $request->validated('competency'))
        );
    }

    public function show(int $id): TransactionResource
    {
        return new TransactionResource(
            $this->transactionService->obter($id, $this->usuarioIdAutenticado())
        );
    }

    public function store(StoreTransactionRequest $request): JsonResponse
    {
        $transacao = $this->transactionService->criar($this->usuarioIdAutenticado(), $request->validated());

        return (new TransactionResource($transacao))
            ->response()
            ->setStatusCode(201);
    }

    public function update(UpdateTransactionRequest $request, int $id): TransactionResource
    {
        return new TransactionResource(
            $this->transactionService->atualizar($id, $this->usuarioIdAutenticado(), $request->validated())
        );
    }

    public function destroy(int $id): Response
    {
        $this->transactionService->excluir($id, $this->usuarioIdAutenticado());

        return response()->noContent();
    }
}
