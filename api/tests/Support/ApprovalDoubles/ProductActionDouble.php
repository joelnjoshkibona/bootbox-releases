<?php

namespace Tests\Support\ApprovalDoubles;

/**
 * Test double: a product's own gated action next to the seven samples (as a product module declares in its
 * module.json), so every approval test also runs the way a product does and never assumes the samples are alone.
 */
class ProductActionDouble extends SampleActionDouble
{
    public const CODE = 'Tasks.close';

    public function permission(): string
    {
        return self::CODE;
    }

    protected function ref(): string
    {
        return 'T-0007';
    }

    public function subjectType(): string
    {
        return 'task';
    }

    public function name(): string
    {
        return 'Close task';
    }

    public function icon(): string
    {
        return 'CircleCheck';
    }

    public function effect(): string
    {
        return 'The task is closed.';
    }
}
