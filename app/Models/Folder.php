<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class Folder extends Model
{
    protected $fillable = ['name', 'sort_order'];
    protected $hidden = ['user_id', 'created_at', 'updated_at'];

    protected $appends = ['slug'];

    public function getSlugAttribute(): string
    {
        $base = Str::slug($this->name);

        return ($base === '' ? 'folder' : $base).'-'.$this->id;
    }

    public function series()
    {
        return $this->belongsToMany(Series::class);
    }

    public static function ownedBy(int $userId)
    {
        return Rule::exists('folders', 'id')->where('user_id', $userId);
    }
}
