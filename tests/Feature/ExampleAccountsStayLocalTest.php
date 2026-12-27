<?php

namespace Tests\Feature;

use App\Models\Registration;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\TenaDatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

/** The example accounts' password is in the code, so the live site must never get them. */
class ExampleAccountsStayLocalTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_live_site_refuses_the_example_accounts(): void
    {
        $this->app['env'] = 'production';

        try {
            $this->app->make(TenaDatabaseSeeder::class)->run();
            $this->fail('The example accounts were added on the live site.');
        } catch (RuntimeException) {
            $this->assertSame(0, User::count());
        }
    }

    public function test_seeding_the_live_site_adds_its_settings_but_no_example_people(): void
    {
        $this->app['env'] = 'production';

        $this->app->make(DatabaseSeeder::class)->setContainer($this->app)->run();

        $this->assertSame(0, User::count());
        $this->assertSame(0, Registration::count());
        $this->assertGreaterThan(0, Setting::count());
    }

    public function test_a_local_copy_still_gets_them(): void
    {
        $this->seed();

        $this->assertDatabaseHas('users', ['username' => 'superadmin', 'role' => 'admin']);
        $this->assertSame(3, Registration::count());
    }
}
