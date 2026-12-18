<?php

namespace App\Http\Requests\Detections;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DeleteAllDetectionsRequest extends FormRequest
{
    /** Kalimat yang wajib diketik persis untuk mengosongkan semua data. */
    public const CONFIRMATION = 'HAPUS SEMUA';

    /** Error ditampilkan di dalam dialog "Kosongkan semua data", bukan di alert halaman. */
    protected $errorBag = 'deleteAll';

    public function authorize(): bool
    {
        return $this->user()->can('delete-detections');
    }

    public function rules(): array
    {
        return [
            'confirmation' => ['required', 'string', Rule::in([self::CONFIRMATION])],
            'clear_imports' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        $message = 'Ketik "'.self::CONFIRMATION.'" persis (huruf kapital) untuk melanjutkan.';

        return ['confirmation.required' => $message, 'confirmation.in' => $message];
    }

    public function clearImports(): bool
    {
        return $this->boolean('clear_imports');
    }
}
