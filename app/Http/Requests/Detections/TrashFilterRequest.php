<?php

namespace App\Http\Requests\Detections;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Halaman sampah (admin): filter node opsional. */
class TrashFilterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('delete-detections');
    }

    public function rules(): array
    {
        return [
            'node' => ['nullable', Rule::in(array_keys(config('hamapintar.nodes')))],
        ];
    }

    /** Jika filter tidak valid, kembali ke halaman sampah tanpa query string. */
    protected function getRedirectUrl(): string
    {
        return $this->url();
    }

    public function node(): ?string
    {
        return $this->validated('node');
    }
}
