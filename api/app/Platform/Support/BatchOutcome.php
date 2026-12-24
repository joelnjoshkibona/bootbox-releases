<?php

namespace App\Platform\Support;

/**
 * BatchOutcome — unified result shape for bulk actions and import operations.
 *
 * `processBulkAction()` returns this
 * shape so the frontend can use a single `<BatchResultDrawer>` component for all
 * batch operations. The TypeScript mirror lives at FRONTEND/src/types.ts (BatchOutcome).
 */
class BatchOutcome
{
    /** @var array<int, array{id: int|string, message?: string}> */
    public array $succeeded = [];

    /** @var array<int, array{id: int|string, errors: array<int, string>}> */
    public array $failed = [];

    public int $total = 0;

    public int $succeeded_count = 0;

    public int $failed_count = 0;

    public bool $dry_run = false;

    /**
     * Dispatch mode: 'ids' (explicit UUID list) or 'filter' (server-resolved set).
     * Set by processBulkAction(); unused for import operations (remains null).
     */
    public ?string $mode = null;

    public function recordSuccess(int|string $id, ?string $message = null): void
    {
        $entry = ['id' => $id];
        if ($message !== null) {
            $entry['message'] = $message;
        }
        $this->succeeded[] = $entry;
        $this->succeeded_count++;
        $this->total++;
    }

    public function recordFailure(int|string $id, array|string $errors): void
    {
        $errorList = is_array($errors) ? $errors : [$errors];
        $this->failed[] = ['id' => $id, 'errors' => $errorList];
        $this->failed_count++;
        $this->total++;
    }

    public function toArray(): array
    {
        $result = [
            'succeeded' => $this->succeeded,
            'failed' => $this->failed,
            'total' => $this->total,
            'succeeded_count' => $this->succeeded_count,
            'failed_count' => $this->failed_count,
            'dry_run' => $this->dry_run,
        ];

        if ($this->mode !== null) {
            $result['mode'] = $this->mode;
        }

        return $result;
    }
}
