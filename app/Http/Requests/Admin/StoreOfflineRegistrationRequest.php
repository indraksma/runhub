<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\StoreRegistrationRequest;
use Illuminate\Validation\Rule;

class StoreOfflineRegistrationRequest extends StoreRegistrationRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage', $this->route('event')) ?? false;
    }

    public function rules(): array
    {
        return array_replace(parent::rules(), [
            'category_id' => ['required', 'integer', Rule::exists('race_categories', 'id')->where('event_id', $this->route('event')->id)],
            'amount' => ['required', 'integer', 'min:1', 'max:9999999999'],
            'payment_received' => ['accepted'],
            'submission_token' => ['required', 'uuid'],
        ]);
    }

    public function attributes(): array
    {
        return [
            'category_id' => 'kategori',
            'amount' => 'nominal yang diterima',
            'payment_received' => 'konfirmasi pembayaran lunas',
        ];
    }
}
