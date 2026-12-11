<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Image\Enums\Fit;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class Asset extends Model implements HasMedia
{
    use InteractsWithMedia;

    protected $guarded = ['id'];

    public function folder(): BelongsTo
    {
        return $this->belongsTo(MediaFolder::class, 'media_folder_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('file')->singleFile();
    }

    public function registerMediaConversions(?Media $media = null): void
    {
        if ($media && ! str_starts_with((string) $media->mime_type, 'image/')) {
            return;
        }
        $this->addMediaConversion('thumb')->fit(Fit::Crop, 400, 300)->format('webp')->nonQueued();
        $this->addMediaConversion('medium')->fit(Fit::Max, 1024, 1024)->format('webp')->nonQueued();
        $this->addMediaConversion('large')->fit(Fit::Max, 1920, 1920)->format('webp')->nonQueued();
    }

    public function getUrlAttribute(): ?string
    {
        return $this->getFirstMediaUrl('file') ?: null;
    }

    public function getThumbUrlAttribute(): ?string
    {
        $m = $this->getFirstMedia('file');
        if (! $m) {
            return null;
        }

        return $m->hasGeneratedConversion('thumb') ? $m->getUrl('thumb') : $m->getUrl();
    }
}
