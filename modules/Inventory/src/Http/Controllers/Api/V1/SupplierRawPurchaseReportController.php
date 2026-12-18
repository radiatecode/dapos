<?php

namespace DA\Inventory\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Barryvdh\Snappy\Facades\SnappyPdf;
use DA\Inventory\Actions\Report\PrepareSupplierRawPurchaseReportExport;
use DA\Inventory\Http\Requests\Api\V1\Report\RawPurchaseReportRequest;
use DA\Inventory\Http\Resources\Api\V1\SupplierRawPurchaseReportResource;
use DA\Inventory\Models\RawPurchase;
use DA\Inventory\Supports\Reports\SupplierRawPurchaseReportExcelExport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class SupplierRawPurchaseReportController extends Controller
{
    public function index(RawPurchaseReportRequest $request): AnonymousResourceCollection
    {
        return SupplierRawPurchaseReportResource::collection(
            RawPurchase::queries()->paginateSupplierReport($request->toDTO(), $request->perPage()),
        );
    }

    public function summary(RawPurchaseReportRequest $request): JsonResponse
    {
        $totals = RawPurchase::queries()->reportTotals($request->toDTO());

        return response()->json([
            'data' => [
                'total_payment' => $totals['total_amount'],
                'total_paid' => $totals['total_paid'],
                'total_due' => $totals['total_due'],
            ],
        ]);
    }

    public function exportPdf(RawPurchaseReportRequest $request, PrepareSupplierRawPurchaseReportExport $prepare): Response
    {
        $report = $prepare->handle($request->toDTO());

        return SnappyPdf::loadView('inventory::reports.supplier-raw-purchases', ['report' => $report])
            ->setPaper('a4', 'landscape')
            ->setOption('margin-top', 10)
            ->setOption('margin-bottom', 10)
            ->setOption('footer-right', 'Page [page] of [toPage]')
            ->setOption('footer-font-size', 8)
            ->download($report->fileName('pdf'));
    }

    public function exportExcel(RawPurchaseReportRequest $request, PrepareSupplierRawPurchaseReportExport $prepare): BinaryFileResponse
    {
        $report = $prepare->handle($request->toDTO());

        return Excel::download(new SupplierRawPurchaseReportExcelExport($report), $report->fileName('xlsx'));
    }
}
