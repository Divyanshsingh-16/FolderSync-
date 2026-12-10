<?php

namespace App\Modules\Billing\Http\Requests;

use App\Modules\Billing\Enums\PaymentProvider;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreCheckoutRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'plan_code' => ['required', 'string', Rule::exists('plans', 'code')],
            'provider' => ['required', Rule::enum(PaymentProvider::class)],
            'intent' => ['required', Rule::in(['new', 'upgrade', 'downgrade', 'renew'])],
        ];
    }
}
