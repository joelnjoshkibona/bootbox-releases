<?php

namespace Tests\Support\ApprovalDoubles;

/** Test double: Reopen job (Jobs.reopen) behind its approval workflow. */
class ReopenJobDouble extends SampleActionDouble
{
    public function permission(): string
    {
        return 'Jobs.reopen';
    }

    protected function ref(): string
    {
        return 'J-1297';
    }
}
