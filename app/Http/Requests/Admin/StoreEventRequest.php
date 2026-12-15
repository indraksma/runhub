<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreEventRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['required', 'alpha_dash', 'max:255', 'unique:events,slug,'.($this->route('event')?->id ?? 'NULL')],
            'description' => ['nullable', 'string', 'max:100000'],
            'location' => ['required', 'string', 'max:255'],
            'event_date' => ['required', 'date'],
            'registration_opens_at' => ['required', 'date'],
            'registration_closes_at' => ['required', 'date', 'after:registration_opens_at', 'before:event_date'],
            'status' => ['required', 'in:draft,published,closed,archived'],
            'bib_prefix' => ['nullable', 'alpha_num', 'max:10'],
            'racepack_information' => ['nullable', 'string', 'max:5000'],
            'racepack_information_html' => ['nullable', 'string', 'max:32000'],
            'racepack_images' => ['sometimes', 'array', 'list'],
            'racepack_images.*' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'racepack_image_order' => ['sometimes', 'array', 'list'],
            'racepack_image_order.*' => ['required', 'string', 'max:255', 'distinct'],
            'remove_racepack_images' => ['sometimes', 'array', 'list'],
            'remove_racepack_images.*' => ['required', 'string', 'max:255', 'distinct'],
            'show_racepack_announcement' => ['sometimes', 'boolean'],
            'banner' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'size_chart' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096', Rule::prohibitedIf($this->boolean('remove_size_chart'))],
            'remove_size_chart' => ['nullable', 'boolean', Rule::prohibitedIf($this->hasFile('size_chart'))],
        ];
    }
}
