<?php

namespace App\Modules\Kernel\Access\Auth\SignIn;

/** The sign-in methods every module tagged `sign-in-methods`, by key. */
class SignInMethods
{
    public const TAG = 'sign-in-methods';

    /** @return array<string, SignInMethod> */
    public function all(): array
    {
        $out = [];
        foreach (app()->tagged(self::TAG) as $method) {
            if ($method instanceof SignInMethod) {
                $out[$method->key()] = $method;
            }
        }

        return $out;
    }

    /** @return array<string, SignInMethod> the ones the server is set up for */
    public function enabled(): array
    {
        return array_filter($this->all(), fn (SignInMethod $m) => $m->enabled());
    }

    public function find(string $key): ?SignInMethod
    {
        return $this->enabled()[$key] ?? null;
    }
}
