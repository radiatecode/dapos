<?php

namespace DA\Inventory\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use DA\Inventory\Actions\Report\PrepareSalesSummary;
use DA\Inventory\Http\Requests\Api\V1\Report\SalesSummaryRequest;
use Illuminate\Http\JsonResponse;

class SalesSummaryController extends Controller
{
    public function show(SalesSummaryRequest $request, PrepareSalesSummary $prepare): JsonResponse
    {
        return response()->json([
            'data' => $prepare->handle($request->month()),
        ]);
    }
}
