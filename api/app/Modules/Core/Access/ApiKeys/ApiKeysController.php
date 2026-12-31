<?php

namespace App\Modules\Core\Access\ApiKeys;

use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use App\Platform\Support\Helpers;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * the API keys page. A user lists, makes and revokes their own keys; with ApiKeys.manageAll, every key in the
 * organization. A key's secret is in the answer to its making, once, and never again.
 */
class ApiKeysController
{
    private function seesAll(Request $request): bool
    {
        return Gate::forUser($request->user())->allows('permission', ['ApiKeys.manageAll']);
    }

    /** GET /api-keys: the keys (own, or every one with manageAll), newest first, and the scopes this user may give. */
    public function index(Request $request): JsonResponse
    {
        $keys = ApiKeysModel::query()->with(['token', 'user:id,uuid,name'])
            ->when(! $this->seesAll($request), fn ($q) => $q->where('user_id', $request->user()->id))
            ->latest('id')->get()->map(fn (ApiKeysModel $k) => $k->present())->values();

        return response()->json(Helpers::success(['keys' => $keys, 'scopes' => ApiKeys::scopesFor($request->user()), 'all' => $this->seesAll($request)]));
    }

    /** POST /api-keys { name, scopes[], rate_limit?, expires_at? }: the key, with its secret this once. */
    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        $valid = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'scopes' => ['present', 'array'],
            'scopes.*' => ['string', Rule::in(ApiKeys::scopesFor($user))],
            'rate_limit' => ['nullable', 'integer', 'min:1', 'max:600'],
            'expires_at' => ['nullable', 'date', 'after:today'],
        ], ['scopes.*.in' => __('A key can only be given permissions you hold on routes open to keys.')]);

        $secret = ApiKeys::SECRET_PREFIX.Str::random(44);
        $key = DB::transaction(function () use ($user, $valid, $secret) {
            $token = $user->tokens()->create([
                'name' => ApiKeys::TOKEN_PREFIX.$valid['name'],
                'token' => hash('sha256', $secret),
                'abilities' => array_values(array_unique($valid['scopes'])),
                'expires_at' => isset($valid['expires_at']) ? now()->parse($valid['expires_at'])->endOfDay() : null,
            ]);

            return ApiKeysModel::create([
                'user_id' => $user->id,
                'token_id' => $token->id,
                'name' => $valid['name'],
                'prefix' => substr($secret, 0, 12),
                'rate_limit' => $valid['rate_limit'] ?? 60,
            ]);
        });
        // Sanctum reads a bearer token as "<id>|<secret>"; the secret alone also works, found by its hash
        $data = $key->fresh(['token', 'user'])->present() + ['secret' => $key->token_id.'|'.$secret];

        return response()->json(Helpers::success($data, 'Made: copy the key now, it is not shown again.'), 201);
    }

    /** GET /api-keys/me (open to every key): the calling key, its user and its organization. */
    public function me(Request $request): JsonResponse
    {
        $key = $request->attributes->get(Middlewares\ApiKeyGuardMiddleware::ATTRIBUTE);
        if (! $key instanceof ApiKeysModel) {
            return response()->json(Helpers::error('Call this with an API key.', 422), 422);
        }

        return response()->json(Helpers::success($key->load(['token', 'user'])->present() + ['organization' => CurrentOrganization::instance()->get()?->only(['uuid', 'name', 'slug'])]));
    }

    /** DELETE /api-keys/{uuid}: revoked (the key and its token deleted); its record of calls stays its 30 days. */
    public function destroy(Request $request, string $uuid): JsonResponse
    {
        $key = ApiKeysModel::query()->where('uuid', $uuid)
            ->when(! $this->seesAll($request), fn ($q) => $q->where('user_id', $request->user()->id))
            ->firstOrFail();
        DB::transaction(function () use ($key) {
            $token = $key->token;
            $key->delete();
            $token?->delete();
        });

        return response()->json(Helpers::success(null, 'Revoked'));
    }
}
