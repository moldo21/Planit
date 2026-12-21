<?php

namespace App\Http\Requests;

use App\Models\PasajeroFrecuente;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class PasajeroFrecuenteRequest extends FormRequest
{
    public ?PasajeroFrecuente $pasajero = null;

    public function authorize(): bool
    {
        if ($this->route('id') !== null) {
            $this->pasajero = $this->user()->pasajerosFrecuentes()->findOrFail($this->route('id'));
            $this->errorBag = 'pasajero_edit';
            $this->redirectRoute = 'pasajeros-frecuentes.index';
        }

        return true;
    }

    public function rules(): array
    {
        return [
            'nombre' => 'required|string|max:100',
            'apellidos' => 'required|string|max:150',
            'fecha_nacimiento' => 'required|date|before:today',
            'pais' => 'nullable|string|max:100',
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isEmpty()) {
                $consulta = $this->user()->pasajerosFrecuentes();
                if ($this->pasajero) {
                    $consulta->whereKeyNot($this->pasajero->id);
                }
                $nombre = mb_strtolower($this->input('nombre'));
                $apellidos = mb_strtolower($this->input('apellidos'));
                $duplicado = $consulta->get(['nombre', 'apellidos'])->contains(fn (PasajeroFrecuente $p) => mb_strtolower($p->nombre) === $nombre && mb_strtolower($p->apellidos) === $apellidos);
                if ($duplicado) {
                    $validator->errors()->add('duplicado', $this->pasajero
                        ? __('Ya existe otro pasajero con este nombre y apellidos en tu cuenta.')
                        : __('Ya existe un pasajero con este nombre y apellidos en tu cuenta.'));
                }
            }
            if ($this->pasajero && $validator->errors()->isNotEmpty()) {
                $this->session()->flash('edit_modal_id', $this->pasajero->id);
            }
        }];
    }
}
