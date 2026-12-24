<?php

namespace App\Modules\Core\Work\Dashboard;

/** A figure that can be compared with an earlier one implements this too: the phone's Home shows it beside the figure. */
interface FigureTrend
{
    /** The change in percent since the time hint() names (12, -4.5), or null when there is nothing to compare with. */
    public function trend(): int|float|null;
}
