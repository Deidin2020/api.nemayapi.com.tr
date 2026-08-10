<?php

namespace App\Http\Requests\Agency;

use App\Http\Requests\ApiFormRequest;
use App\Support\PhoneNumber;
use Illuminate\Validation\Rule;

class UpdateAgencyRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'string', 'max:255'],
            'category' => ['sometimes', 'nullable', Rule::in(['large_company', 'medium_company', 'small_agency', 'individual_agent'])],
            'contact_person' => ['sometimes', 'nullable', 'string', 'max:255'],
            'phone' => [
                'sometimes',
                'nullable',
                'regex:/^\+[1-9]\d{3,14}$/',
                Rule::unique('agencies_companies', 'phone')->whereNull('deleted_at')->ignore($this->route('agency')),
            ],
            'whatsapp_group_created' => ['sometimes', 'boolean'],
            'email' => ['sometimes', 'nullable', 'email', 'max:255'],
            'address' => ['sometimes', 'nullable', 'string'],
            'notes' => ['sometimes', 'nullable', 'string'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('phone') && (is_string($this->input('phone')) || $this->input('phone') === null)) {
            $this->merge(['phone' => PhoneNumber::normalize($this->input('phone'))]);
        }
    }
}
