<?php

namespace Tests\Feature\Billing;

use App\Modules\Billing\Models\Plan;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_plan_seeder_creates_configured_plans_idempotently(): void
    {
        $this->seed(PlanSeeder::class);
        $this->assertDatabaseCount('plans', count(config('foldersync.plans')));

        $this->seed(PlanSeeder::class);
        $this->assertDatabaseCount('plans', count(config('foldersync.plans')));

        $starter = Plan::where('code', 'starter')->firstOrFail();
        $this->assertSame('Starter', $starter->name);
        $this->assertSame('INR', $starter->currency);
    }

    public function test_plan_seeder_restores_configured_values_for_an_existing_plan(): void
    {
        $this->seed(PlanSeeder::class);
        Plan::where('code', 'starter')->update(['name' => 'Locally Renamed']);

        $this->seed(PlanSeeder::class);

        $this->assertSame('Starter', Plan::where('code', 'starter')->value('name'));
    }
}
