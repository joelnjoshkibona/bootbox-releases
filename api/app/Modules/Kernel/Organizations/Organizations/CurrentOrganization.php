<?php

namespace App\Modules\Kernel\Organizations\Organizations;

use App\Modules\Kernel\Places\Locations\LocationsModel;
use Closure;

/**
 * The organization (root location) the current request or job runs in. Bound as a scoped
 * singleton, so it resets between requests and queue jobs. OrganizationScope reads it; while it
 * is empty, organization-scoped queries are not narrowed (console, seeders, unauthenticated routes).
 */
class CurrentOrganization
{
    private ?LocationsModel $organization = null;

    public static function instance(): self
    {
        return app(self::class);
    }

    public function set(?LocationsModel $organization): void
    {
        $this->organization = $organization;
    }

    public function get(): ?LocationsModel
    {
        return $this->organization;
    }

    public function id(): ?int
    {
        return $this->organization?->id;
    }

    /** Run $callback inside $organization, then restore whatever was current before. */
    public function run(LocationsModel|int $organization, Closure $callback): mixed
    {
        $previous = $this->organization;
        $this->organization = is_int($organization) ? Organizations::find($organization) : $organization;

        try {
            return $callback();
        } finally {
            $this->organization = $previous;
        }
    }

    /** Run $callback with no current organization (unscoped; new rows are shared unless they say otherwise). */
    public function outside(Closure $callback): mixed
    {
        $previous = $this->organization;
        $this->organization = null;

        try {
            return $callback();
        } finally {
            $this->organization = $previous;
        }
    }
}
