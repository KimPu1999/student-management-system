<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class LoginRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        return ['email' => ['required', 'email', 'max:190'], 'password' => ['required', 'string', 'min:8', 'max:255'], 'remember' => ['sometimes', 'boolean'], 'device_name' => ['sometimes', 'string', 'max:120']];
    }
}
