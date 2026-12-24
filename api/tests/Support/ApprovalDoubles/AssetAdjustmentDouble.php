<?php

namespace Tests\Support\ApprovalDoubles;

/** Test double: Asset adjustment (Assets.adjust) behind its approval workflow. */
class AssetAdjustmentDouble extends SampleActionDouble
{
    public function permission(): string
    {
        return 'Assets.adjust';
    }

    protected function ref(): string
    {
        return 'ADJ-0031';
    }
}
