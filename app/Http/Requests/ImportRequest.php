<?php

namespace App\Http\Requests;

use App\Rules\MaxUploadSizeRule;
use Illuminate\Foundation\Http\FormRequest;

class ImportRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'catalog_file' => ['required', 'file', 'mimes:xlsx', new MaxUploadSizeRule()],
        ];
    }

    /**
     * Get the custom validation messages for the defined rules.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'catalog_file.mimes' => 'Please upload a valid file. Only .xlsx files are allowed.',
        ];
    }
}
