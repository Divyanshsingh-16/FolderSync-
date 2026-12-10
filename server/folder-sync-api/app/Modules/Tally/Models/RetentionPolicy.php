<?php

namespace App\Modules\Tally\Models;

use App\Modules\Tenancy\Concerns\BelongsToTenant;
use Database\Factories\RetentionPolicyFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RetentionPolicy extends Model
{
    /** @use HasFactory<RetentionPolicyFactory> */
    use BelongsToTenant, HasFactory;

    protected $fillable = [
        'tenant_id',
        'tally_company_id',
        'daily_count',
        'weekly_count',
        'monthly_count',
        'max_age_days',
    ];

    protected static function newFactory(): RetentionPolicyFactory
    {
        return RetentionPolicyFactory::new();
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(TallyCompany::class, 'tally_company_id');
    }
}
