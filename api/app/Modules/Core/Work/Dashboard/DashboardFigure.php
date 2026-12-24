<?php

namespace App\Modules\Core\Work\Dashboard;

/**
 * One figure a module adds to Home, beside the platform's (users, roles, background work, notifications), declared in
 * its module.json: `"dashboard_figures": ["App\\Modules\\Custom\\…\\OpenTasksFigure"]`. GET /dashboard/stats sends it in
 * `figures`, and Home shows it as a tile, for the users its permission allows.
 */
interface DashboardFigure
{
    /** Unique among the figures: "open_tasks". */
    public function key(): string;

    /** Its label, in the request's language: __('tasks.figures.open'). */
    public function label(): string;

    /** A Lucide icon name: "ListTodo". */
    public function icon(): string;

    /** The figure, counted in the current organization. */
    public function value(): int|float|string;

    /** The line under it, or null. */
    public function hint(): ?string;

    /** The permission that shows it ("Tasks.list"), or null for everyone. */
    public function permission(): ?string;
}
