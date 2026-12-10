<?php

namespace App\Modules\Billing\Http\Controllers\Api\V1;

use App\Modules\Billing\Http\Resources\PlanResource;
use App\Modules\Billing\Services\PlanCatalog;
use Illuminate\Http\JsonResponse;

final class PlanController
{
    public function __construct(private readonly PlanCatalog $catalog) {}

    public function index(): JsonResponse
    {
        return PlanResource::collection($this->catalog->available())->response();
    }
}
