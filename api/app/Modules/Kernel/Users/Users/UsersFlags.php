<?php

namespace App\Modules\Kernel\Users\Users;

/**
 * what the users list says beside a user's role ("On leave until 5 Dec"). A product's module registers a
 * flagger in its service provider; each is asked once per page, for that page's users, and the first that names a
 * user wins. None by default; a flagger that fails is reported and skipped (the list never fails for a flag).
 */
final class UsersFlags
{
    /** @var list<callable(int[]): array<int, string>> */
    private static array $flaggers = [];

    /** @param callable(int[] $userIds): array<int, string> $flagger user id => the flag's words */
    public static function register(callable $flagger): void
    {
        self::$flaggers[] = $flagger;
    }

    public static function forget(): void
    {
        self::$flaggers = [];
    }

    /** @return array<int, array{text: string}> */
    public static function for(array $userIds): array
    {
        $out = [];
        foreach (self::$flaggers as $flagger) {
            try {
                foreach ($flagger($userIds) as $id => $text) {
                    if (is_string($text) && $text !== '' && ! isset($out[(int) $id])) {
                        $out[(int) $id] = ['text' => $text];
                    }
                }
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return $out;
    }
}
