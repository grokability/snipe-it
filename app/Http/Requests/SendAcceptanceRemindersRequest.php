<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class SendAcceptanceRemindersRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('canCheckoutAtLeastOneItemType');
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'ids' => ['nullable', 'array'],
            'ids.*' => ['required', 'integer', 'min:1'],
        ];
    }
}
