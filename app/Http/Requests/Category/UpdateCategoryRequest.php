<?php

namespace App\Http\Requests\Category;

use App\Models\Category;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCategoryRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if ($this->has('name')) {
            $this->merge([
                'name' => trim((string) $this->input('name')),
            ]);
        }
    }

    public function authorize(): bool
    {
        return true;
    }

    /**
     * A unicidade e conferida sobre o par nome + tipo resultante da edicao,
     * mesmo quando apenas um dos dois campos e enviado.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $categoriaId = (int) $this->route('category');
        $usuarioId = $this->user()?->id;
        $categoria = Category::query()
            ->where('user_id', $usuarioId)
            ->find($categoriaId);
        $nome = $this->input('name', $categoria?->name);
        $tipo = $this->input('type', $categoria?->type);

        return [
            'name' => [
                'sometimes',
                'required',
                'string',
                'max:255',
                Rule::unique('categories', 'name')
                    ->ignore($categoriaId)
                    ->where(fn ($query) => $query->where('user_id', $usuarioId)->where('type', $tipo)),
            ],
            'type' => [
                'sometimes',
                'required',
                Rule::in(['income', 'expense']),
                Rule::unique('categories', 'type')
                    ->ignore($categoriaId)
                    ->where(fn ($query) => $query->where('user_id', $usuarioId)->where('name', $nome)),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'type.unique' => 'Já existe uma categoria com este nome para o tipo informado.',
        ];
    }
}
