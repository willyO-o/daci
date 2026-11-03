<?php

namespace App\Http\Requests;

use App\Support\Evidencias\ReglasEvidencia;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Recojo de un artículo por el ciudadano (D-038). La autorización la da la ruta (`evidencias.recojo`). Los largos
 * caben juntos en `funcionario_recoge` (200): nombre · CI · celular.
 */
class RegistrarRecojoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $desde = $this->route('articulo')->evidencia?->fecha_hora?->format('Y-m-d');

        return [
            'fecha' => array_filter(['required', 'date', 'before_or_equal:today', $desde ? "after_or_equal:{$desde}" : null]),
            'nombre' => ['required', 'string', 'max:140'],
            'ci' => ['required', 'string', 'max:20'],
            'celular' => ['nullable', 'string', 'max:20'],
            'funcionario' => ['nullable', 'string', 'max:200'],
            'observaciones' => ['nullable', 'string', 'max:500'],
            'acta' => ['nullable', 'file', 'mimes:pdf,jpeg,jpg,png,webp', 'max:'.(ReglasEvidencia::MAX_MB_DOCUMENTO * 1024)],
        ];
    }

    public function messages(): array
    {
        return [
            'fecha.before_or_equal' => 'La fecha del recojo no puede ser posterior a hoy.',
            'fecha.after_or_equal' => 'La fecha del recojo no puede ser anterior a la de la evidencia.',
            'acta.mimes' => 'El acta debe ser PDF o una imagen (JPG, PNG o WebP).',
            'acta.max' => 'El acta puede pesar hasta '.ReglasEvidencia::MAX_MB_DOCUMENTO.' MB.',
        ];
    }

    public function attributes(): array
    {
        return [
            'fecha' => 'fecha del recojo',
            'nombre' => 'nombre de quien recoge',
            'ci' => 'CI',
            'funcionario' => 'funcionario que entrega',
        ];
    }
}
