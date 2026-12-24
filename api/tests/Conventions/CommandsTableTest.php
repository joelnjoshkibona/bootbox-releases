<?php

namespace Tests\Conventions;

use PHPUnit\Framework\TestCase;

/**
 * One runner, so a part taken alone still says how to run it: every task of the API runs through `composer run`, and the README opens with a Commands table that
 * names each of them, no more and no fewer. Composer's own hooks (pre-…, post-…) are not tasks.
 */
class CommandsTableTest extends TestCase
{
    private const ROOT = __DIR__.'/../..';

    public function test_the_readme_opens_with_the_commands_table(): void
    {
        preg_match('/^## (.+)$/m', $this->readme(), $first);

        $this->assertSame('Commands', $first[1] ?? null, 'README.md\'s first section is ## Commands');
    }

    public function test_the_table_and_composer_name_the_same_tasks(): void
    {
        preg_match_all('/^\|\s*`composer run ([^\s`]+)[^`]*`\s*\|/m', $this->readme(), $rows);
        $scripts = json_decode((string) file_get_contents(self::ROOT.'/composer.json'), true, flags: JSON_THROW_ON_ERROR)['scripts'];
        $tasks = array_values(array_filter(array_keys($scripts), fn ($k) => ! preg_match('/^(pre|post)-/', $k)));

        $this->assertSame([], array_values(array_diff($tasks, $rows[1])), 'composer.json has tasks the README\'s Commands table does not name');
        $this->assertSame([], array_values(array_diff($rows[1], $tasks)), 'the README\'s Commands table names tasks composer.json does not have');
    }

    public function test_every_file_in_scripts_runs_from_a_task_or_another_script(): void
    {
        $dir = self::ROOT.'/scripts';
        $files = is_dir($dir) ? array_values(array_filter(scandir($dir), fn ($f) => is_file($dir.'/'.$f))) : [];
        $tasks = json_encode(json_decode((string) file_get_contents(self::ROOT.'/composer.json'), true)['scripts']);
        $callers = implode("\n", [(string) $tasks, ...array_map(fn ($f) => (string) file_get_contents($dir.'/'.$f), $files)]);

        $this->assertSame([], array_values(array_filter($files, fn ($f) => ! str_contains($callers, pathinfo($f, PATHINFO_FILENAME)))), 'a script nothing runs');
    }

    private function readme(): string
    {
        return (string) file_get_contents(self::ROOT.'/README.md');
    }
}
