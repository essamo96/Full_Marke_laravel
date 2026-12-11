<?php

namespace App\Http\Requests\Student;

use App\Support\StudentIdentity;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('student') !== null;
    }

    protected function prepareForValidation(): void
    {
        $merge = [];

        if ($this->has('phone')) {
            $merge['phone'] = StudentIdentity::normalizePhone($this->input('phone'));
        }

        if ($this->has('email')) {
            $merge['email'] = StudentIdentity::normalizeEmail($this->input('email'));
        }

        if ($merge !== []) {
            $this->merge($merge);
        }
    }

    public function rules(): array
    {
        return [
            'full_name_en' => ['required', 'string', 'max:255'],
            'full_name_ar' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['required', 'string', 'max:30'],
            'address' => ['nullable', 'string'],
            'image' => ['nullable', 'image', 'max:2048'],
        ];
    }

    public function messages(): array
    {
        return [
            'email.required' => 'البريد الإلكتروني مطلوب.',
            'email.email' => 'صيغة البريد الإلكتروني غير صحيحة.',
            'phone.required' => 'رقم الجوال مطلوب.',
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $student = $this->user('student');
                if (! $student) {
                    return;
                }

                if (StudentIdentity::isBlankName($this->input('full_name_ar'))
                    && StudentIdentity::isBlankName($this->input('full_name_en'))) {
                    $validator->errors()->add('full_name_ar', 'أدخل اسماً واضحاً بالعربية أو الإنجليزية.');
                }

                if (StudentIdentity::emailTaken((string) $this->input('email'), (int) $student->id)) {
                    $validator->errors()->add('email', 'البريد الإلكتروني مستخدم لحساب آخر.');
                }

                if (StudentIdentity::phoneTaken((string) $this->input('phone'), (int) $student->id)) {
                    $validator->errors()->add('phone', 'رقم الجوال مستخدم لحساب آخر.');
                }
            },
        ];
    }
}
