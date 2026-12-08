<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Dashboard\FinancialAnalyticsRequest;
use App\Http\Resources\DashboardAnalyticsResource;
use App\Services\FinancialAnalyticsService;

class DashboardController extends Controller
{
    public function __construct(
        protected FinancialAnalyticsService $financialAnalyticsService,
    ) {}

    public function analytics(FinancialAnalyticsRequest $request): DashboardAnalyticsResource
    {
        return new DashboardAnalyticsResource(
            $this->financialAnalyticsService->obterPainelAnalitico(
                $this->usuarioIdAutenticado(),
                $request->validated('competency'),
                (int) ($request->validated('months') ?? 6),
            )
        );
    }
}
