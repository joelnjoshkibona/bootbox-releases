<?php

namespace App\Modules\Kernel\Access\Auth\Services\Profile;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class UpdateProfileService
{
    public function execute(array $data)
    {
        DB::beginTransaction();
        try {
            $validData = $this->validateData($data);
            $result = $this->process($validData);
            DB::commit();

            return $result;
        } catch (\Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    protected function validateData(array $data): array
    {
        return validator($data, [
            // Only the name. The username, email and phone change through their own steps (password, and a code sent
            // to a new address), so a signed-in browser left open cannot quietly take the account.
            'name' => 'required|string|max:255',
        ])->validate();
    }

    public function process(array $data): array
    {
        $user = Auth::user();
        $user->update($data);

        return $user->fresh()->toArray();
    }
}
