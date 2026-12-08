<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\MonthlyReserve\StoreMonthlyReserveRequest;
use App\Http\Resources\MonthlyReserveResource;
use App\Services\MonthlyReserveService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class MonthlyReserveController extends Controller
{
    public function __construct(
        protected MonthlyReserveService $monthlyReserveService,
    ) {}

    public function index(): AnonymousResourceCollection
    {
        return MonthlyReserveResource::collection(
            $this->monthlyReserveService->listar($this->usuarioIdAutenticado())
        );
    }

    public function store(StoreMonthlyReserveRequest $request): JsonResponse
    {
        $reservaMensal = $this->monthlyReserveService->salvar($this->usuarioIdAutenticado(), $request->validated());

        return (new MonthlyReserveResource($reservaMensal))
            ->response()
            ->setStatusCode($reservaMensal->wasRecentlyCreated ? 201 : 200);
    }

    public function destroy(int $id): Response
    {
        $this->monthlyReserveService->excluir($id, $this->usuarioIdAutenticado());

        return response()->noContent();
    }
}
