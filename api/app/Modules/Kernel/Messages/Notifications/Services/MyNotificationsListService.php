<?php

namespace App\Modules\Kernel\Messages\Notifications\Services;

use App\Modules\Kernel\Messages\Notifications\NotificationsModel;
use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use App\Modules\Kernel\Organizations\Organizations\Organizations;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

/**
 * GET /my-notifications?limit=10: the bell. The signed-in user's in-app notifications, newest
 * first, with the unread count. Notifications carry the organization as their location_id (the
 * root) when they belong to one; those of other organizations are left out, and platform-wide
 * ones (no location) show everywhere. One that names the permission it takes to read it (data.needs_permission) is left
 * out, and not counted, while the user does not hold it.
 */
class MyNotificationsListService
{
    public const DEFAULT_LIMIT = 10;

    public const MAX_LIMIT = 50;

    /** @return array{data: array, unread: int} */
    public function execute(array $data): array
    {
        $validated = validator($data, ['limit' => ['nullable', 'integer', 'min:1', 'max:'.self::MAX_LIMIT]])->validate();

        return $this->process((int) ($validated['limit'] ?? self::DEFAULT_LIMIT));
    }

    public function process(int $limit): array
    {
        $rows = $this->mine()->orderByDesc('created_at')->orderByDesc('id')->limit($limit)->get();

        return [
            'data' => $rows->map(fn (NotificationsModel $n) => [
                'uuid' => $n->uuid,
                'title' => (string) $n->subject,
                'body' => $n->body_text ?? ($n->body_html ? strip_tags($n->body_html) : null),
                'url' => $this->orgRelative($n->data['action_url'] ?? null),
                // the icon its sender named (data.icon, an icon's name: 'Truck'), else the bell's own
                'icon' => is_string($n->data['icon'] ?? null) && preg_match('/^[A-Z][A-Za-z0-9]{1,40}$/', $n->data['icon']) ? $n->data['icon'] : null,
                'read_at' => $n->read_at?->toIso8601String(),
                'created_at' => $n->created_at?->toIso8601String(),
            ])->all(),
            'unread' => (clone $this->mine())->whereNull('read_at')->count(),
        ];
    }

    /** The unread count of the bell (this organization's in-app rows only). */
    public function unread(): int
    {
        return $this->mine()->whereNull('read_at')->count();
    }

    /**
     * The web prefixes /{org}/ itself: a stored "/{slug}/approvals/…" (approval notices, kept whole for email and push)
     * is answered as "approvals/…", so the bell no longer doubles the slug.
     */
    public function orgRelative(?string $url): ?string
    {
        $slug = CurrentOrganization::instance()->get()?->slug;
        if ($url !== null && $slug && str_starts_with($url, '/'.$slug.'/')) {
            return substr($url, strlen($slug) + 2);
        }

        return $url;
    }

    private function mine(): Builder
    {
        $organizationId = CurrentOrganization::instance()->id();

        $own = NotificationsModel::query()->where('recipient_user_id', Auth::id())->where('channel', 'inapp');
        $needs = (clone $own)->whereNotNull('data->needs_permission')->select('data->needs_permission as needs')->distinct()->toBase()->pluck('needs')
            ->map(fn ($name) => trim((string) $name, '"'))->filter(fn (string $name) => Gate::allows('permission', [$name]))->values()->all();

        return $own
            ->where(fn (Builder $q) => $q->whereNull('data->needs_permission')->orWhereIn('data->needs_permission', $needs))
            ->when($organizationId, fn (Builder $q) => $q->where(fn ($q) => $q
                ->whereNull('location_id')
                ->orWhereIn('location_id', Organizations::locationIdsIn($organizationId))));
    }
}
