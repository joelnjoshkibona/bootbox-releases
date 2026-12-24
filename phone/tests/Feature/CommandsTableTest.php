<?php

namespace Tests\Feature;

use PHPUnit\Framework\TestCase;

/**
 * One runner, so a part taken alone still says how to run it: every task of the phone app runs through `npm run` in its folder (package.json, which passes the
 * interface's own tasks on into ui/), the files behind them sit in scripts/, and the README opens with a Commands table
 * that names each task, no more and no fewer.
 */
class CommandsTableTest extends TestCase
{
    private const ROOT = __DIR__.'/../..';

    public function test_the_readme_opens_with_the_commands_table(): void
    {
        preg_match('/^## (.+)$/m', $this->readme(), $first);

        $this->assertSame('Commands', $first[1] ?? null, 'README.md\'s first section is ## Commands');
    }

    public function test_the_table_and_package_json_name_the_same_tasks(): void
    {
        preg_match_all('/^\|\s*`npm run ([^\s`]+)[^`]*`\s*\|/m', $this->readme(), $rows);
        $tasks = array_keys($this->scripts());

        $this->assertSame([], array_values(array_diff($tasks, $rows[1])), 'package.json has tasks the README\'s Commands table does not name');
        $this->assertSame([], array_values(array_diff($rows[1], $tasks)), 'the README\'s Commands table names tasks package.json does not have');
    }

    public function test_every_file_in_scripts_runs_from_a_task_or_another_script(): void
    {
        $files = array_values(array_filter(scandir(self::ROOT.'/scripts'), fn ($f) => is_file(self::ROOT.'/scripts/'.$f)));
        $callers = implode("\n", [...array_values($this->scripts()), ...array_map(fn ($f) => (string) file_get_contents(self::ROOT.'/scripts/'.$f), $files)]);

        $this->assertSame([], array_values(array_filter($files, fn ($f) => ! str_contains($callers, pathinfo($f, PATHINFO_FILENAME)))), 'a script nothing runs');
        $this->assertDirectoryDoesNotExist(self::ROOT.'/ui/scripts', 'the phone app\'s scripts sit in one folder, scripts/');
    }

    /** @return array<string, string> */
    private function scripts(): array
    {
        return json_decode((string) file_get_contents(self::ROOT.'/package.json'), true, flags: JSON_THROW_ON_ERROR)['scripts'];
    }

    private function readme(): string
    {
        return (string) file_get_contents(self::ROOT.'/README.md');
    }
}
