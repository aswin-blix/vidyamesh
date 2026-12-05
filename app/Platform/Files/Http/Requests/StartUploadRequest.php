<?php

namespace App\Platform\Files\Http\Requests;

use App\Platform\Files\FileCategories;
use App\Platform\Files\FileCategory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * What the browser says it is about to upload. Nothing here is trusted: confirm()
 * checks the bytes that arrive. These checks only stop a doomed upload early.
 */
class StartUploadRequest extends FormRequest
{
    public function authorize(): bool
    {
        $key = $this->input('category');

        if (! is_string($key) || ! FileCategories::has($key)) {
            return true; // rules() answers with a validation error
        }

        $category = FileCategories::get($key);
        if ($category->serverOnly) {
            return false;
        }

        $permission = $category->uploadPermission;

        return $permission === null || (bool) $this->user()?->can($permission);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'category' => ['required', 'string', Rule::in(FileCategories::keys())],
            'name' => ['required', 'string', 'max:255'],
            'size' => ['required', 'integer', 'min:1'],
            'type' => ['required', 'string', 'max:100'],
        ];
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $category = $this->category();
            $type = (string) $this->input('type');

            if ($this->integer('size') > $category->maxBytes) {
                $validator->errors()->add('size', __('files.too_large', ['size' => round($category->maxBytes / 1048576, 1).' MB']));
            }

            if (! $category->allows($type) || ! $category->allowsName($type, (string) $this->input('name'))) {
                $validator->errors()->add('type', __('files.wrong_type'));
            }
        }];
    }

    public function category(): FileCategory
    {
        return FileCategories::get((string) $this->input('category'));
    }
}
