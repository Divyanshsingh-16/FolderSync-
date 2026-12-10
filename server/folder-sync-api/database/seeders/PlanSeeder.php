<?php

namespace Database\Seeders;

use App\Modules\Billing\Services\PlanCatalog;
use Illuminate\Database\Seeder;

class PlanSeeder extends Seeder
{
    public function __construct(private readonly PlanCatalog $catalog) {}

    public function run(): void
    {
        $this->catalog->syncSeededPlans();
    }
}
