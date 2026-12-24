<?php

namespace Tests\Support\ApprovalDoubles;

/** Test double: Transfer (Assets.transfer) behind its approval workflow. */
class TransferDouble extends SampleActionDouble
{
    public function permission(): string
    {
        return 'Assets.transfer';
    }

    protected function ref(): string
    {
        return 'T-0019';
    }
}
