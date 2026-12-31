<?php

namespace App\Http\Requests;

class ConsumableCheckoutRequest extends Request
{
    protected $rules = [
        'checkout_qty' => 'nullable|integer|min:1',
    ];

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }
}
