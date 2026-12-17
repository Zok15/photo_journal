<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class ImportKey extends Model
{
    protected $appends = ['slug', 'unfiled_only'];
    protected $fillable = ['name', 'folder_id', 'digest'];
    protected $casts = ['last_used_at' => 'datetime', 'secret' => 'encrypted'];
    protected $hidden = ['secret', 'digest', 'user_id', 'updated_at'];

    public function getSlugAttribute(): string
    {
        $base = Str::slug($this->name);

        return ($base === '' ? 'import' : $base).'-'.$this->id;
    }

    public function getUnfiledOnlyAttribute(): bool
    {
        // Older keys with no folder can target any folder. Profile tokens cannot.
        return $this->folder_id === null && $this->getRawOriginal('secret') !== null;
    }

    public function scopeIssued($query)
    {
        return $query->whereNotLike('digest', 'account:%');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function series()
    {
        return $this->belongsToMany(Series::class, 'series_imports')
            ->where('series.user_id', $this->user_id)
            ->inFolder($this->unfiled_only ? 'none' : $this->folder_id);
    }
}
