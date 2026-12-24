<?php

namespace Tests\Support\ApprovalDoubles;

/** Test double: Visit check (Visits.confirm) behind its approval workflow. */
class VisitCheckDouble extends SampleActionDouble
{
    public function permission(): string
    {
        return 'Visits.confirm';
    }

    protected function ref(): string
    {
        return 'V-0057';
    }
}
