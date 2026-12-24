<?php

namespace Tests\Support\ApprovalDoubles;

/** Test double: Budget change (Budgets.edit) behind its approval workflow. */
class BudgetChangeDouble extends SampleActionDouble
{
    public function permission(): string
    {
        return 'Budgets.edit';
    }

    protected function ref(): string
    {
        return 'B-0881';
    }
}
