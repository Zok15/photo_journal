<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class ImportKey extends Model
{
    protected $appends = ['slug'];
    protected $fillable = ['name', 'folder_id', 'digest'];
    protected $casts = ['last_used_at' => 'datetime'];
    protected $hidden = ['digest', 'user_id', 'updated_at'];

    public function getSlugAttribute(): string
    {
        $base = Str::slug($this->name);

        return ($base === '' ? 'import' : $base).'-'.$this->id;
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
            ->inFolder($this->folder_id);
    }
}
