<?php

namespace DA\Inventory\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Barryvdh\Snappy\Facades\SnappyPdf;
use DA\Inventory\Actions\Report\PrepareSupplierPurchaseReportExport;
use DA\Inventory\Http\Requests\Api\V1\Report\PurchaseReportRequest;
use DA\Inventory\Http\Resources\Api\V1\SupplierPurchaseReportResource;
use DA\Inventory\Models\Purchase;
use DA\Inventory\Supports\Reports\SupplierPurchaseReportExcelExport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class SupplierPurchaseReportController extends Controller
{
    public function index(PurchaseReportRequest $request): AnonymousResourceCollection
    {
        return SupplierPurchaseReportResource::collection(
            Purchase::queries()->paginateSupplierReport($request->toDTO(), $request->perPage()),
        );
    }

    public function summary(PurchaseReportRequest $request): JsonResponse
    {
        $totals = Purchase::queries()->reportTotals($request->toDTO());

        return response()->json([
            'data' => [
                'total_payment' => $totals['total_amount'],
                'total_paid' => $totals['total_paid'],
                'total_due' => $totals['total_due'],
            ],
        ]);
    }

    public function exportPdf(PurchaseReportRequest $request, PrepareSupplierPurchaseReportExport $prepare): Response
    {
        $report = $prepare->handle($request->toDTO());

        return SnappyPdf::loadView('inventory::reports.supplier-purchases', ['report' => $report])
            ->setPaper('a4', 'landscape')
            ->setOption('margin-top', 10)
            ->setOption('margin-bottom', 10)
            ->setOption('footer-right', 'Page [page] of [toPage]')
            ->setOption('footer-font-size', 8)
            ->download($report->fileName('pdf'));
    }

    public function exportExcel(PurchaseReportRequest $request, PrepareSupplierPurchaseReportExport $prepare): BinaryFileResponse
    {
        $report = $prepare->handle($request->toDTO());

        return Excel::download(new SupplierPurchaseReportExcelExport($report), $report->fileName('xlsx'));
    }
}
