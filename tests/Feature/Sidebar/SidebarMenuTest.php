<?php

namespace Tests\Feature\Sidebar;

use App\Models\User;
use App\Services\SidebarMenu;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\View;
use Tests\TestCase;

class SidebarMenuTest extends TestCase
{
    private string $viewPath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->viewPath = sys_get_temp_dir().'/snipeit-sidebar-menu-test-'.uniqid();
        File::ensureDirectoryExists($this->viewPath);
        File::put($this->viewPath.'/first.blade.php', '<li><a href="#">First Plugin Entry</a></li>');
        File::put($this->viewPath.'/second.blade.php', '<li><a href="#">Second Plugin Entry</a></li>');

        View::addNamespace('sidebar-menu-test', $this->viewPath);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->viewPath);

        parent::tearDown();
    }

    public function test_registered_views_are_rendered_in_the_sidebar_in_registration_order(): void
    {
        $sidebarMenu = $this->app->make(SidebarMenu::class);
        $sidebarMenu->addView('sidebar-menu-test::first');
        $sidebarMenu->addView('sidebar-menu-test::second');

        $this->actingAs(User::factory()->superuser()->create())
            ->get(route('home'))
            ->assertOk()
            ->assertSeeInOrder([
                'class="sidebar-menu"',
                'First Plugin Entry',
                'Second Plugin Entry',
                '<!-- /.sidebar -->',
            ], false);
    }
}
