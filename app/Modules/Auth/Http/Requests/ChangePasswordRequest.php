<?php

namespace App\Modules\Auth\Http\Requests;

use App\Modules\Auth\Support\PasswordPolicy;
use Illuminate\Foundation\Http\FormRequest;

class ChangePasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['current_password' => ['required', 'string', 'max:1024'], 'password' => PasswordPolicy::rules()];
    }

    public function attributes(): array
    {
        return ['current_password' => __('auth::auth.profile.current_password'), 'password' => __('auth::auth.profile.new_password')];
    }
}
