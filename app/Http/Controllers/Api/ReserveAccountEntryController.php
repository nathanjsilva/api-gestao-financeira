<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ReserveAccount\UpsertReserveAccountEntriesRequest;
use App\Http\Resources\ReserveAccountEntryResource;
use App\Services\ReserveAccountService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ReserveAccountEntryController extends Controller
{
    public function __construct(
        protected ReserveAccountService $reserveAccountService,
    ) {}

    public function upsertMany(UpsertReserveAccountEntriesRequest $request): AnonymousResourceCollection
    {
        return ReserveAccountEntryResource::collection(
            $this->reserveAccountService->definirSaldosDoMesEmLote(
                $this->usuarioIdAutenticado(),
                $request->validated(),
            )
        );
    }
}
