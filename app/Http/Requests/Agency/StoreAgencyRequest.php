<?php

namespace App\Http\Requests\Agency;

use App\Http\Requests\ApiFormRequest;
use App\Support\PhoneNumber;
use Illuminate\Validation\Rule;

class StoreAgencyRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'category' => ['nullable', Rule::in(['large_company', 'medium_company', 'small_agency', 'individual_agent'])],
            'contact_person' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'regex:/^\+[1-9]\d{3,14}$/', Rule::unique('agencies_companies', 'phone')->whereNull('deleted_at')],
            'whatsapp_group_created' => ['sometimes', 'boolean'],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string'],
            'notes' => ['nullable', 'string'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('phone') && (is_string($this->input('phone')) || $this->input('phone') === null)) {
            $this->merge(['phone' => PhoneNumber::normalize($this->input('phone'))]);
        }
    }
}
