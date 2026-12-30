<?php

namespace App\Http\Requests;

use App\Helpers\Helper;
use Illuminate\Support\Facades\Gate;

class UpdateComponentRequest extends ImageUploadRequest
{
    public function authorize(): bool
    {
        // `$this->component` resolves the request INPUT named
        // `component` before the route parameter, so a caller could
        // smuggle `"component": "App\\Models\\Asset"` in the body
        // and have the gate resolve `AssetPolicy::update()` instead.
        // Fetching the route parameter explicitly closes that path.
        return Gate::allows('update', $this->route('component'));
    }

    public function prepareForValidation(): void
    {
        if ($this->filled('purchase_cost') && ! is_float($this->input('purchase_cost')) && preg_match('/^[\d.,]+$/', (string) $this->input('purchase_cost'))) {
            $this->merge(['purchase_cost' => Helper::ParseCurrency($this->input('purchase_cost'))]);
        }
    }

    public function response(array $errors)
    {
        return $this->redirector->back()->withInput()->withErrors($errors, $this->errorBag);
    }
}
