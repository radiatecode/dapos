<?php

namespace DA\HR\Actions\Salary;

use DA\HR\Models\SalaryPayment;

class DeleteSalaryPayment
{
    /**
     * @param  list<int>  $ids
     */
    public function handle(array $ids): void
    {
        foreach ($ids as $id) {
            $payment = SalaryPayment::queries()->findForTenant((int) $id);
            $payment->delete();
        }
    }
}
