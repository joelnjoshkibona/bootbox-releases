<?php

namespace Tests\Support\ApprovalDoubles;

/** Test double: Count gap (Assets.count) behind its approval workflow. */
class CountGapDouble extends SampleActionDouble
{
    public function permission(): string
    {
        return 'Assets.count';
    }

    protected function ref(): string
    {
        return 'C-0102';
    }
}
