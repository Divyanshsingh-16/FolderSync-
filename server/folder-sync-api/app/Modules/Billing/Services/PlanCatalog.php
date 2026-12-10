<?php

namespace App\Modules\Billing\Services;

use App\Modules\Billing\Models\Plan;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;

final class PlanCatalog
{
    /**
     * Create any configured plan that is missing. Existing rows are left untouched
     * so a deployment cannot silently change a customer's pricing.
     */
    public function ensureConfiguredPlans(): void
    {
        foreach (config('foldersync.plans', []) as $definition) {
            Plan::firstOrCreate(
                ['code' => $definition['code']],
                Arr::except($definition, ['code']),
            );
        }
    }

    /**
     * Apply configured values to plan rows. Used only by the seeder.
     */
    public function syncSeededPlans(): void
    {
        foreach (config('foldersync.plans', []) as $definition) {
            Plan::updateOrCreate(
                ['code' => $definition['code']],
                Arr::except($definition, ['code']),
            );
        }
    }

    public function default(): Plan
    {
        $this->ensureConfiguredPlans();

        $code = config('foldersync.default_plan');

        return Plan::where('code', $code)->where('active', true)->firstOrFail();
    }

    /**
     * @return Collection<int, Plan>
     */
    public function available(): Collection
    {
        $this->ensureConfiguredPlans();

        return Plan::where('active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
    }
}
