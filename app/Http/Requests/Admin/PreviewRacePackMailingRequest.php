<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class PreviewRacePackMailingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manage', $this->route('event'));
    }

    protected function prepareForValidation(): void
    {
        $selection = $this->input('selection');
        $this->merge([
            'registration_ids' => is_string($selection) ? json_decode($selection) : null,
        ]);
    }

    public function rules(): array
    {
        return [
            'mode' => ['required', 'in:all,verified,manual'],
            'registration_ids' => ['exclude_unless:mode,manual', 'required', 'array', 'list', 'min:1'],
            'registration_ids.*' => ['required', 'integer', 'min:1', 'distinct'],
        ];
    }

    public function messages(): array
    {
        return [
            'registration_ids.required' => 'Pilih minimal satu pendaftar.',
        ];
    }
}
