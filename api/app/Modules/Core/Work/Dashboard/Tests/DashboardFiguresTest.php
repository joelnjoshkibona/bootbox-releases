<?php

namespace App\Modules\Core\Work\Dashboard\Tests;

use App\Modules\Core\Work\Dashboard\DashboardFigure;
use App\Modules\Core\Work\Dashboard\DashboardFigures;
use App\Modules\Core\Work\Dashboard\FigureTrend;
use Tests\Support\WorksInOrganizations;
use Tests\TestCase;

/** A module adds a figure to Home without touching the Dashboard: GET /dashboard/stats and /dashboard/figures (the phone's Home) send it, to the users it allows. */
class DashboardFiguresTest extends TestCase
{
    use WorksInOrganizations;

    protected function tearDown(): void
    {
        DashboardFigures::register('open_jobs', null);
        DashboardFigures::register('secret', null);
        parent::tearDown();
    }

    public function test_a_declared_figure_reaches_home(): void
    {
        DashboardFigures::register('open_jobs', OpenJobsFigure::class);
        DashboardFigures::register('secret', SecretFigure::class);
        $org = $this->makeOrganization('Kilima Retail');

        $figures = $this->getJson('/api/dashboard/stats', $this->asUserIn($this->makeUserIn($org, 'owner'), $org))->assertOk()->json('data.figures');
        $this->assertSame([['key' => 'open_jobs', 'label' => 'Open jobs', 'icon' => 'Briefcase', 'value' => 7, 'hint' => '2 late', 'trend' => -12.5], ['key' => 'secret', 'label' => 'Open jobs', 'icon' => 'Briefcase', 'value' => 7, 'hint' => '2 late', 'trend' => -12.5]], $figures);
    }

    public function test_a_figure_shows_only_to_the_users_its_permission_allows(): void
    {
        DashboardFigures::register('open_jobs', OpenJobsFigure::class);
        DashboardFigures::register('secret', SecretFigure::class);
        $org = $this->makeOrganization('Kilima Retail');

        $figures = $this->getJson('/api/dashboard/stats', $this->asUserIn($this->makeUserIn($org, 'viewer'), $org))->assertOk()->json('data.figures');
        $this->assertSame(['open_jobs'], array_column($figures, 'key'));
        $this->assertSame($figures, $this->getJson('/api/dashboard/figures')->assertOk()->json('data'));
    }

    public function test_a_figure_that_is_not_one_fails_loudly(): void
    {
        DashboardFigures::register('open_jobs', \stdClass::class);
        $this->expectException(\LogicException::class);
        DashboardFigures::all();
    }
}

class OpenJobsFigure implements DashboardFigure, FigureTrend
{
    public function trend(): float
    {
        return -12.5;
    }

    public function key(): string
    {
        return 'open_jobs';
    }

    public function label(): string
    {
        return 'Open jobs';
    }

    public function icon(): string
    {
        return 'Briefcase';
    }

    public function value(): int
    {
        return 7;
    }

    public function hint(): ?string
    {
        return '2 late';
    }

    public function permission(): ?string
    {
        return null;
    }
}

class SecretFigure extends OpenJobsFigure
{
    public function key(): string
    {
        return 'secret';
    }

    public function permission(): ?string
    {
        return 'Locations.edit';
    }
}
