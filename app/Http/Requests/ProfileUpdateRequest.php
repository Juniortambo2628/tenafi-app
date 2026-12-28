<?php

namespace App\Http\Requests;

use App\Models\User;
use App\Support\Phone;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProfileUpdateRequest extends FormRequest
{
    /** Kept in the one shape people sign in with, however it was typed. */
    protected function prepareForValidation(): void
    {
        if ($this->has('phone_number')) {
            $this->merge(['phone_number' => Phone::toE164($this->input('phone_number'))]);
        }
    }

    public function messages(): array
    {
        return [
            'email.required_without' => 'Add an email or a phone number: you sign in with one of them.',
            'phone_number.unique' => 'Another TenaFi login uses this number.',
        ];
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['nullable', 'string', 'max:255'],
            // An email or a phone number: one of them is how they sign in.
            'email' => [
                'nullable',
                'required_without:phone_number',
                'string',
                'lowercase',
                'email',
                'max:255',
                Rule::unique(User::class)->ignore($this->user()->id),
            ],
            'phone_number' => [
                'nullable',
                fn ($attribute, $value, $fail) => Phone::isValid($value) ?: $fail('Enter a phone number such as 0712 345 678.'),
                Rule::unique(User::class)->ignore($this->user()->id),
            ],
            'avatar' => ['nullable', 'image', 'mimes:jpeg,png,webp', 'max:2048'],
        ];
    }
}
