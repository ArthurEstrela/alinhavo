<?php

namespace App\Http\Requests;

use App\Enums\Perfil;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class UsuarioRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->eAdministrador();
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $editando = $this->route('usuario') !== null;

        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required', 'string', 'lowercase', 'email', 'max:255',
                Rule::unique('users', 'email')->ignore($this->route('usuario')),
            ],
            'perfil' => ['required', Rule::enum(Perfil::class)],
            'password' => [$editando ? 'nullable' : 'required', 'confirmed', Password::min(8)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => 'nome',
            'email' => 'e-mail',
            'perfil' => 'perfil',
            'password' => 'senha',
        ];
    }
}
