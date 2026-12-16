<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Photo extends Model
{
    protected $fillable = ['series_id', 'path', 'preview_path', 'original_name', 'size', 'mime', 'sort_order'];

    protected $hidden = ['moderation'];

    public function scopeRejected(Builder $query): void
    {
        $query->whereHas('moderation', fn ($review) => $review->whereRaw(
            'COALESCE(manual_status, status) = ?', [Series::MODERATION_REJECTED]
        ));
    }

    public function moderation()
    {
        return $this->hasOne(PhotoModeration::class);
    }

    public function series()
    {
        return $this->belongsTo(Series::class);
    }

    public function metadata()
    {
        return $this->hasOne(PhotoMetadata::class);
    }
}
