<?php

namespace Tests\Support\ApprovalDoubles;

/** Test double: Claim (Claims.create) behind its approval workflow. */
class ClaimDouble extends SampleActionDouble
{
    public function permission(): string
    {
        return 'Claims.create';
    }

    protected function ref(): string
    {
        return 'CL-0412';
    }
}
