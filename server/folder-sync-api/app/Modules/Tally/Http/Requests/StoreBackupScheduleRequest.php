<?php

namespace App\Modules\Tally\Http\Requests;

use App\Modules\Tally\Support\ScheduleCalculator;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreBackupScheduleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'cron_expression' => ['required', 'string', 'max:100', 'regex:/^\d{1,2}\s+\d{1,2}\s+\*\s+\*\s+\*$/'],
            'timezone' => ['required', 'string', 'timezone'],
            'capture_method' => [
                'required',
                Rule::in(['vss', 'strict_closed', 'verified_native_export', 'plain_folder']),
            ],
            'enabled' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->has('cron_expression')) {
                    return;
                }

                $cron = (string) $this->input('cron_expression');

                if (! ScheduleCalculator::isValid($cron)) {
                    $validator->errors()->add(
                        'cron_expression',
                        'Use the supported 24-hour format "HH MM * * *" (for example "20 30 * * *").',
                    );
                }
            },
        ];
    }
}
