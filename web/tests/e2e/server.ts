import { execFileSync } from 'node:child_process'
import { API_DIR, OWNER, apiEnv } from './env'

/** Runs PHP in the test API, the way the API itself writes; `$org` is the demo organization. */
export function onServer(php: string): string {
  return execFileSync('php', ['artisan', 'tinker', '--execute', `
    $org = App\\Modules\\Kernel\\Organizations\\Organizations\\Organizations::query()->where('slug', '${OWNER.org}')->firstOrFail();
    ${php}
  `], { cwd: API_DIR, env: { ...process.env, ...apiEnv }, stdio: 'pipe', encoding: 'utf8' })
}

/**
 * A user of the demo organization made for one journey, so a changed password or a sign-out reaches no other journey's
 * user. No authenticator app: the second step is the emailed code, 123456 locally.
 */
export function addUser(user: { name: string; email: string; username: string; password: string; mainRole: 'admin' | 'viewer' }): void {
  onServer(`
    App\\Modules\\Kernel\\Organizations\\Organizations\\CurrentOrganization::instance()->run($org, function () use ($org) {
      $amina = App\\Modules\\Kernel\\Users\\Users\\UsersModel::query()->where('username', '${OWNER.username}')->firstOrFail();
      $user = App\\Modules\\Kernel\\Users\\Users\\UsersModel::query()->create(['name' => '${user.name}', 'email' => '${user.email}', 'username' => '${user.username}', 'password' => '${user.password}', 'password_set_at' => now(), 'status_id' => App\\Modules\\Kernel\\Content\\Statuses\\StatusesModel::ACTIVE, 'created_by_id' => $amina->id]);
      App\\Modules\\Kernel\\Users\\UserLocations\\UserLocationsModel::query()->create(['user_id' => $user->id, 'location_id' => $org->id, 'role_id' => App\\Modules\\Kernel\\Access\\Roles\\Seeders\\MainRoles::idFor('${user.mainRole}'), 'is_primary' => true, 'roles' => [], 'created_by_id' => $amina->id]);
    });
  `)
}
