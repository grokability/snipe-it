<?php

namespace App\Http\Requests;

use App\Models\Labels\CustomUserLabel;
use App\Models\Labels\Label;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use App\Models\Setting;
use Illuminate\Contracts\Validation\Validator;
class StoreLabelSettings extends FormRequest
{
    public bool $orphanedTemplate = false;
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return Gate::allows('superuser');
    }

    protected function prepareForValidation(): void
    {
        $template = $this->input('label2_template');
        $storedTemplate = Setting::getSettings()?->label2_template;

        if (is_string($storedTemplate) && str_starts_with($storedTemplate, 'custom:')) {
            $customLabelId = (int)substr($storedTemplate, 7);

            if (!CustomUserLabel::whereKey($customLabelId)->exists()) {
                $this->orphanedTemplate = true;

                $this->merge([
                    'label2_template' => 'DefaultLabel',
                ]);

                return;
            }
        }

        if (empty($template)) {
            $this->merge([
                'label2_template' => 'DefaultLabel',
            ]);
        }
    }
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $names = Label::find()?->map(function ($label) {
            return $label->getName();
        })->values()->toArray() ?? [];

        $customNames = CustomUserLabel::query()
            ->pluck('id')
            ->map(fn ($id) => 'custom:'.$id)
            ->values()
            ->toArray();

        $names = array_merge($names, $customNames);

        return [
            'labels_per_page' => 'numeric',
            'labels_width' => 'numeric|min:0.1',
            'labels_height' => 'numeric|min:0.1',
            'labels_pmargin_left' => 'numeric|nullable',
            'labels_pmargin_right' => 'numeric|nullable',
            'labels_pmargin_top' => 'numeric|nullable',
            'labels_pmargin_bottom' => 'numeric|nullable',
            'labels_display_bgutter' => 'numeric|nullable',
            'labels_display_sgutter' => 'numeric|nullable',
            'labels_fontsize' => 'numeric|min:5',
            'labels_pagewidth' => 'numeric|nullable',
            'labels_pageheight' => 'numeric|nullable',
            'qr_text' => 'max:31|nullable',
            'label2_2d_prefix' => 'nullable|max:191',
            'label2_template' => [
                'required',
                Rule::in($names),
            ],
        ];
    }

    protected function failedValidation(Validator $validator)
    {
        dd([
            'errors' => $validator->errors()->toArray(),
            'submitted_template' => $this->input('label2_template'),
            'stored_template' => Setting::getSettings()?->label2_template,
            'orphaned_template' => $this->orphanedTemplate,
        ]);
    }

}
