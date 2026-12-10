<?php

namespace App\Http\Requests;

use Closure;
use Illuminate\Foundation\Http\FormRequest;

class ConfirmShipmentRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'rate_id' => ['required', 'string', 'max:255', 'regex:/\Arate_[a-zA-Z0-9]+\z/'],
            'quote_revision' => [
                'bail',
                'required',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (! is_int($value) && ! is_string($value)) {
                        $fail('The :attribute field must be an integer.');
                    }
                },
                'integer',
                'min:1',
                'max:4294967295',
            ],
            'user_id' => ['missing'],
            'rate_amount' => ['missing'],
            'easypost_shipment_id' => ['missing'],
            'easypost_rate_id' => ['missing'],
        ];
    }
}
