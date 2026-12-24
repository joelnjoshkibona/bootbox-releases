<?php

namespace App\Modules\Kernel\Users\Users\Services;

use App\Modules\Kernel\System\Logs\Services\RequestLogsListService;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Support\Helpers;

/**
 * Delegates to RequestLogsListService with user_id pre-injected as a locked filter.
 *
 * The user is resolved from the UUID route parameter, so the frontend only
 * needs a clean endpoint — no filter parameters embedded in the URL.
 * The user_id constraint is enforced server-side and cannot be bypassed.
 */
class UsersRequestLogsService
{
    public function execute(array $data, array $params = []): array
    {
        try {
            $user = UsersModel::where('uuid', $params['uuid'])->first();

            if (! $user) {
                return Helpers::error(__('messages.not_found', ['resource' => 'User']), 404);
            }

            // Inject user_id as a locked filter — overrides anything the client sends
            $data['filters']['user_id'] = [
                'operator' => 'eq',
                'value' => $user->id,
            ];

            $result = app(RequestLogsListService::class)->execute($data);

            // Strip user_id from filterFields — it is locked and should not
            // appear as a user-configurable filter in the UI
            if (isset($result['data']['filterFields'])) {
                $result['data']['filterFields'] = array_values(
                    array_filter(
                        $result['data']['filterFields'],
                        fn ($field) => ($field['key'] ?? '') !== 'user_id'
                    )
                );
            }

            return $result;
        } catch (\Exception $e) {
            return Helpers::error($e->getMessage(), 500);
        }
    }
}
