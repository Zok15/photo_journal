<?php

namespace App\Http\Requests;

use App\Models\Folder;

/**
 * Валидация создания серии с пакетной загрузкой фото.
 */
class StoreSeriesWithPhotosRequest extends StoreSeriesPhotosRequest
{
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'is_public' => ['nullable', 'boolean'],
            'folder_ids' => ['sometimes', 'array', 'list'],
            'folder_ids.*' => ['integer', 'distinct', Folder::ownedBy($this->user()->id)],
        ] + parent::rules();
    }
}
