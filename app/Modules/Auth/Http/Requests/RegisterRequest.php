<?php

namespace App\Modules\Auth\Http\Requests;

use App\Models\User;
use App\Modules\Auth\Support\PasswordPolicy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email:rfc', 'max:190', function ($attribute, $value, $fail) {
                if (User::withTrashed()->whereRaw('lower(email) = ?', [Str::lower($value)])->exists()) {
                    $fail(__('auth::auth.email_taken'));
                }
            }],
            'password' => PasswordPolicy::rules(),
        ];
    }

    public function attributes(): array
    {
        return ['name' => __('auth::auth.name'), 'email' => __('auth::auth.email'), 'password' => __('auth::auth.password')];
    }
}
