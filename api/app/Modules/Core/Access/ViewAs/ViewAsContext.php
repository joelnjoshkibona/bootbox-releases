<?php

namespace App\Modules\Core\Access\ViewAs;

use App\Modules\Kernel\Access\Auth\Contracts\PreviewedAccess;
use App\Modules\Kernel\Organizations\Organizations\Organizations;
use App\Modules\Kernel\Places\LocationClosures\LocationClosuresModel;
use App\Modules\Kernel\Users\Users\UsersModel;

/**
 * The "view as" state of the current request, bound as a scoped singleton so it
 * resets per request and per queue job. ViewAsMiddleware fills it from the open
 * impersonation_sessions row of the request's token. User mode swaps the request's user for
 * the viewed user, so everything downstream just works. Role mode keeps the admin as the user
 * but the permission gate and the location scope consult this context, whose permissions are a
 * synthetic member's (main role plus an optional custom role) that is never persisted.
 */
class ViewAsContext implements PreviewedAccess
{
    private ?ImpersonationSessionsModel $session = null;

    private ?UsersModel $viewedUser = null;

    /** @var string[] */
    private array $permissionNames = [];

    private ?array $roleLocationIds = null;

    public static function instance(): self
    {
        return app(self::class);
    }

    public function activate(ImpersonationSessionsModel $session, ?UsersModel $viewedUser, array $permissionNames = []): void
    {
        $this->session = $session;
        $this->viewedUser = $viewedUser;
        $this->permissionNames = $permissionNames;
        $this->roleLocationIds = null;
    }

    public function clear(): void
    {
        $this->session = null;
        $this->viewedUser = null;
        $this->permissionNames = [];
        $this->roleLocationIds = null;
    }

    public function active(): bool
    {
        return $this->session !== null;
    }

    public function isRole(): bool
    {
        return $this->session?->mode === ImpersonationSessionsModel::MODE_ROLE;
    }

    public function isUser(): bool
    {
        return $this->session?->mode === ImpersonationSessionsModel::MODE_USER;
    }

    public function session(): ?ImpersonationSessionsModel
    {
        return $this->session;
    }

    public function viewedUser(): ?UsersModel
    {
        return $this->viewedUser;
    }

    /** @return string[] permission names of the previewed role */
    public function permissionNames(): array
    {
        return $this->permissionNames;
    }

    /** Role mode: does the previewed role hold this permission? */
    public function allows(string $permission): bool
    {
        return in_array($permission, $this->permissionNames, true);
    }

    /**
     * Role mode: the locations the previewed role reaches, for the admin who is previewing it
     * (null = not applicable). The whole organization, or the session's location and everything
     * under it; an Admin preview always reaches the whole organization.
     *
     * @return int[]|null
     */
    public function roleLocationIds(UsersModel $user): ?array
    {
        if (! $this->isRole() || (int) $user->id !== (int) $this->session->admin_user_id) {
            return null;
        }

        return $this->roleLocationIds ??= $this->session->location_id && $this->session->viewed_main_role !== 'admin'
            ? LocationClosuresModel::query()->where('ancestor_id', $this->session->location_id)->pluck('descendant_id')->push($this->session->location_id)->unique()->values()->all()
            : Organizations::locationIdsIn((int) $this->session->organization_id)->pluck('id')->all();
    }

    public function current(): ?array
    {
        return $this->session ? ViewAsPresenter::current($this->session) : null;
    }
}
