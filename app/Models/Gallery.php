<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Spatie\Image\Enums\Fit;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * The single gallery shown on the start page. Its photos live in the media table.
 */
class Gallery extends Model implements HasMedia
{
    use InteractsWithMedia;

    public const MAX_PHOTOS = 10;

    public const COLLECTION = 'photos';

    public static function current(): self
    {
        return static::first() ?? static::create();
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection(self::COLLECTION);
    }

    public function registerMediaConversions(?Media $media = null): void
    {
        // nonQueued: the shared hosting runs no queue worker, queued conversions would never be created.
        // nonOptimized: the external optimizer binaries are not available there.
        $this->addMediaConversion('large')
            ->fit(Fit::Max, 1600, 1600)
            ->format('jpg')
            ->quality(82)
            ->nonOptimized()
            ->nonQueued();

        $this->addMediaConversion('thumb')
            ->fit(Fit::Crop, 800, 600)
            ->format('jpg')
            ->quality(80)
            ->nonOptimized()
            ->nonQueued();
    }

    /**
     * @return array<int, array{id: int, thumb: string, large: string, caption: string}>
     */
    public function photos(): array
    {
        return $this->getMedia(self::COLLECTION)
            ->map(fn (Media $media) => [
                'id' => $media->id,
                'thumb' => $media->hasGeneratedConversion('thumb') ? $media->getUrl('thumb') : $media->getUrl(),
                'large' => $media->hasGeneratedConversion('large') ? $media->getUrl('large') : $media->getUrl(),
                'caption' => (string) $media->getCustomProperty('caption', ''),
            ])
            ->values()
            ->all();
    }
}
