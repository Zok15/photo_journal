<?php

namespace App\Http\Requests;

use App\Models\Folder;

class ImportSeriesRequest extends StoreSeriesWithPhotosRequest
{
    public function rules(): array
    {
        return [
            // Keep older clients working while always importing into private drafts.
            'is_public' => ['exclude'],
            'external_id' => ['nullable', 'string', 'max:255'],
            'folder_key' => ['sometimes', 'required', 'string', 'regex:/^.+-[1-9][0-9]*$/D', 'prohibits:folder_id'],
            'folder_id' => ['nullable', 'integer', Folder::ownedBy($this->user()->id)],
            'folder_ids' => ['missing'],
            'defer_post_upload_jobs' => ['missing'],
        ] + parent::rules();
    }
}
