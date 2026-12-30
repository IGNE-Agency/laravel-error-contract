<?php

declare(strict_types=1);

namespace Igne\ErrorContract\Tests\Fixtures;

use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

final class StoreArticleRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'title' => ['required_without_all:slug,subtitle', 'string', 'max:255'],
            'slug' => ['nullable', new Lowercase],
            'summary' => ['nullable', 'string', 'regex:/^[A-Z]/'],
            'rating' => ['nullable', 'integer', 'between:1,5'],
            'alias' => ['nullable', new Slug],
            'password' => ['nullable', Password::min(8)->letters()->numbers()],
            'new_password' => ['nullable', 'string', Password::min(8)->max(12)->mixedCase()->symbols(), 'confirmed'],
            'leaked_password' => ['nullable', Password::min(8)->uncompromised()],
            'pin' => ['nullable', Password::min(4)->rules(['starts_with:1', static function (string $attribute, mixed $value, Closure $fail): void {
                $fail('The :attribute is too easy to guess.');
            }])],
            'tags' => ['nullable', 'array'],
            'tags.*' => ['string', 'max:20'],
        ];
    }
}
