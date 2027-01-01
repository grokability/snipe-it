<?php

namespace App\Services;

/**
 * Registry of extra Blade views to render at the end of the main sidebar menu.
 *
 * This lets packages and plugins add sidebar entries without modifying core
 * views. Register a view from a service provider's boot() method:
 *
 *     $this->app->make(SidebarMenu::class)->addView('my-plugin::sidebar');
 *
 * Each view is included inside the sidebar's <ul class="sidebar-menu">, so it
 * should render one or more <li> elements, following the markup of the core
 * entries in layouts/default.blade.php. Views are responsible for their own
 * permission checks (e.g. @can) and active-state handling.
 */
class SidebarMenu
{
    /**
     * @var list<string>
     */
    private array $views = [];

    /**
     * Register a view to render in the sidebar menu, after any already registered.
     */
    public function addView(string $view): void
    {
        $this->views[] = $view;
    }

    /**
     * @return list<string>
     */
    public function views(): array
    {
        return $this->views;
    }
}
