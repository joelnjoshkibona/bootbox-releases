<?php

namespace Tests\Support;

use Illuminate\Support\Facades\File;
use PhpToken;

/**
 * The sentences the API's code can answer with: every string written inside a call that reaches a user (a response's
 * message, a refusal, a field's error), and every string looked up with __(). A sentence is its own key, so its words in
 * another language are found by it (docs/guide/4-translations.md).
 */
final class SaidSentences
{
    /** What reaches a user: the text in these calls is read by one. */
    private const SAYS = '/^(success|error|ok|abort|abort_if|abort_unless|ApplicationException|LineTotalsChangedException|withMessages|failure|deny|refuseLocked|said|__)$/';

    /** What only a developer reads: a log line, a mistake in the code. */
    private const LOGS = '/^(LogicException|RuntimeException|InvalidArgumentException|Log|warning|info|debug|report|recordFailure)$/';

    /** Where a sentence is kept until it is said: an answer's part, a field's own message, a reason. */
    private const KEPT_KEY = '/^(message|reason|subject|body)$|\.(required|required_if|exists|in|min|max|regex|file|mimetypes|string|integer)$/';

    private const KEPT_IN = '/^\$(why|reason|errors|user|noun)$/';

    /** @return list<array{file: string, line: int, text: string, built: bool, in: string}> `built`: put together in the code, so no language can look it up */
    public static function in(string $folder): array
    {
        $found = [];
        foreach (File::allFiles($folder) as $file) {
            $path = str_replace('\\', '/', $file->getRelativePathname());
            if ($file->getExtension() === 'php' && ! preg_match('#(^|/)(Tests|Lang|Migrations|Seeders|Factories|Console|Commands|stubs)/#', $path)) {
                array_push($found, ...self::inCode($file->getContents(), $path));
            }
        }

        return $found;
    }

    /** @return list<array{file: string, line: int, text: string, built: bool, in: string}> */
    public static function inCode(string $code, string $path = ''): array
    {
        $tokens = array_values(array_filter(PhpToken::tokenize($code), fn (PhpToken $t) => ! $t->isIgnorable()));
        $found = [];
        $calls = []; // the open brackets, innermost last: whether each belongs to a call that says something
        $quoted = false; // inside "…{$x}…"
        foreach ($tokens as $i => $token) {
            if ($token->text === '"') {
                $quoted = ! $quoted;
            } elseif ($token->text === '(') {
                $name = $tokens[$i - 1] ?? null;
                $calls[] = $name !== null && ($name->is([T_STRING, T_NAME_FULLY_QUALIFIED, T_NAME_QUALIFIED]) && preg_match(self::SAYS, self::short($name->text)) || $name->text === '$fail' || preg_match(self::LOGS, self::short($name->text))) ? (in_array(($tokens[$i - 3] ?? null)?->text, ['Log', 'AppLog'], true) ? 'Log' : self::short($name->text)) : '';
            } elseif ($token->text === ')') {
                array_pop($calls);
            } elseif ($token->is([T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE]) && ! self::isLogged($calls) && (array_filter($calls) !== [] || self::isGiven($tokens, $i, $quoted))) {
                $text = $token->is(T_CONSTANT_ENCAPSED_STRING) ? self::unquoted($token->text) : $token->text;
                $joined = ! $quoted && (($tokens[$i - 1] ?? null)?->text === '.' || ($tokens[$i + 1] ?? null)?->text === '.');
                if (self::isSentence($text) || (($quoted || $joined) && preg_match('/[a-z]{2,} [a-z]{2,}/', $text))) {
                    $found[] = ['file' => $path, 'line' => $token->line, 'text' => $text, 'built' => $quoted || $joined, 'in' => (string) (array_values(array_filter($calls))[count(array_filter($calls)) - 1] ?? '')];
                }
            }
        }

        return $found;
    }

    /** Kept to be said later: `'message' => '…'`, `$why = '…'`, `return '…'`, `const ONLY_OWNER = '…'`. */
    private static function isGiven(array $tokens, int $i, bool $quoted): bool
    {
        for ($at = $i - 1; $at >= 0 && $i - $at < 60 && ! in_array($tokens[$at]->text, [';', '{', '}', ','], true); $at--) {
            if ($tokens[$at]->text === '=>') {
                $key = $tokens[$at - 1];

                return $key->is(T_CONSTANT_ENCAPSED_STRING) && ! str_starts_with($key->text, "'uuid.") && preg_match(self::KEPT_KEY, self::unquoted($key->text));
            }
            if ($tokens[$at]->is([T_RETURN, T_CONST]) || ($tokens[$at]->is(T_VARIABLE) && preg_match(self::KEPT_IN, $tokens[$at]->text) && ! $quoted)) {
                return true;
            }
        }

        return false;
    }

    private static function isLogged(array $calls): bool
    {
        $innermost = array_values(array_filter($calls));

        return $innermost !== [] && preg_match(self::LOGS, (string) end($innermost));
    }

    private static function short(string $name): string
    {
        return ltrim((string) strrchr('\\'.$name, '\\'), '\\');
    }

    /** Words a user reads, not a key, a column or a value. */
    private static function isSentence(string $text): bool
    {
        return (bool) preg_match('/^[A-Z][\w\'’-]*,? .*[a-z]/u', $text) || (bool) preg_match('/^[a-z]+ [a-z]+ [a-z]+/', $text) && ! preg_match('/^(select|insert|update|delete|case|coalesce|exists) /', $text);
    }

    private static function unquoted(string $literal): string
    {
        return $literal[0] === "'" ? str_replace(["\\'", '\\\\'], ["'", '\\'], substr($literal, 1, -1)) : stripcslashes(substr($literal, 1, -1));
    }
}
