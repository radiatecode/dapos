<?php

use App\Enums\Permission;
use DA\HR\Http\Controllers\Api\V1\DepartmentController;
use DA\HR\Http\Controllers\Api\V1\DesignationController;
use DA\HR\Http\Controllers\Api\V1\EmployeeController;
use DA\HR\Http\Controllers\Api\V1\SalaryPaymentController;
use DA\HR\Http\Controllers\Api\V1\SalaryReportController;
use DA\HR\Http\Controllers\Api\V1\StaffSalaryController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('api.v1.')->middleware(['auth:sanctum'])->group(function (): void {
    Route::middleware('feature:hr')->group(function (): void {
        Route::get('departments', [DepartmentController::class, 'index'])
            ->middleware('permission:'.Permission::DepartmentsView->value)
            ->name('departments.index');
        Route::post('departments', [DepartmentController::class, 'store'])
            ->middleware('permission:'.Permission::DepartmentsCreate->value)
            ->name('departments.store');
        Route::post('departments/delete', [DepartmentController::class, 'destroy'])
            ->middleware('permission:'.Permission::DepartmentsDelete->value)
            ->name('departments.destroy');
        Route::get('departments/{id}', [DepartmentController::class, 'show'])
            ->middleware('permission:'.Permission::DepartmentsView->value)
            ->name('departments.show');
        Route::put('departments/{id}', [DepartmentController::class, 'update'])
            ->middleware('permission:'.Permission::DepartmentsUpdate->value)
            ->name('departments.update');

        Route::get('designations', [DesignationController::class, 'index'])
            ->middleware('permission:'.Permission::DesignationsView->value)
            ->name('designations.index');
        Route::post('designations', [DesignationController::class, 'store'])
            ->middleware('permission:'.Permission::DesignationsCreate->value)
            ->name('designations.store');
        Route::post('designations/delete', [DesignationController::class, 'destroy'])
            ->middleware('permission:'.Permission::DesignationsDelete->value)
            ->name('designations.destroy');
        Route::get('designations/{id}', [DesignationController::class, 'show'])
            ->middleware('permission:'.Permission::DesignationsView->value)
            ->name('designations.show');
        Route::put('designations/{id}', [DesignationController::class, 'update'])
            ->middleware('permission:'.Permission::DesignationsUpdate->value)
            ->name('designations.update');

        Route::get('employees', [EmployeeController::class, 'index'])
            ->middleware('permission:'.Permission::EmployeesView->value)
            ->name('employees.index');
        Route::get('employees/{id}', [EmployeeController::class, 'show'])
            ->middleware('permission:'.Permission::EmployeesView->value)
            ->name('employees.show');
        Route::put('employees/{id}', [EmployeeController::class, 'update'])
            ->middleware('permission:'.Permission::EmployeesUpdate->value)
            ->name('employees.update');

        Route::get('staff-salaries', [StaffSalaryController::class, 'index'])
            ->middleware('permission:'.Permission::SalariesView->value)
            ->name('staff-salaries.index');
        Route::get('users/{id}/salary', [StaffSalaryController::class, 'show'])
            ->middleware('permission:'.Permission::SalariesView->value)
            ->name('staff-salaries.show');
        Route::put('users/{id}/salary', [StaffSalaryController::class, 'update'])
            ->middleware('permission:'.Permission::SalariesUpdate->value)
            ->name('staff-salaries.update');
        Route::get('salary-periods/preview', [StaffSalaryController::class, 'preview'])
            ->middleware('permission:'.Permission::SalariesView->value)
            ->name('salary-periods.preview');

        Route::get('salary-payments', [SalaryPaymentController::class, 'index'])
            ->middleware('permission:'.Permission::SalariesView->value)
            ->name('salary-payments.index');
        Route::post('salary-payments', [SalaryPaymentController::class, 'store'])
            ->middleware('permission:'.Permission::SalariesCreate->value)
            ->name('salary-payments.store');
        Route::get('salary-payments/bulk', [SalaryPaymentController::class, 'bulkPreview'])
            ->middleware('permission:'.Permission::SalariesCreate->value)
            ->name('salary-payments.bulk-preview');
        Route::post('salary-payments/bulk', [SalaryPaymentController::class, 'bulkStore'])
            ->middleware('permission:'.Permission::SalariesCreate->value)
            ->name('salary-payments.bulk');
        Route::post('salary-payments/delete', [SalaryPaymentController::class, 'destroy'])
            ->middleware('permission:'.Permission::SalariesDelete->value)
            ->name('salary-payments.destroy');
        Route::get('salary-payments/{id}', [SalaryPaymentController::class, 'show'])
            ->middleware('permission:'.Permission::SalariesView->value)
            ->name('salary-payments.show');
        Route::put('salary-payments/{id}', [SalaryPaymentController::class, 'update'])
            ->middleware('permission:'.Permission::SalariesUpdate->value)
            ->name('salary-payments.update');
    });

    Route::prefix('reports/salaries')
        ->name('reports.salaries.')
        ->middleware(['permission:'.Permission::SalariesReportsView->value, 'feature:salary_report'])
        ->group(function (): void {
            Route::get('/', [SalaryReportController::class, 'index'])->name('index');
            Route::get('summary', [SalaryReportController::class, 'summary'])->name('summary');
            Route::get('export/pdf', [SalaryReportController::class, 'exportPdf'])->name('export.pdf');
            Route::get('export/excel', [SalaryReportController::class, 'exportExcel'])->name('export.excel');
        });
});
