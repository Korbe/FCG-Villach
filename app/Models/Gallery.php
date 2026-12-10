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

    public const MAX_PHOTOS = 20;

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

        // Uncropped and small, for the masonry layout on the start page.
        $this->addMediaConversion('tile')
            ->fit(Fit::Max, 800, 1200)
            ->format('jpg')
            ->quality(80)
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
     * @return array<int, array{id: int, thumb: string, tile: string, large: string, width: int, height: int, caption: string}>
     */
    public function photos(): array
    {
        $url = fn (Media $media, string $conversion) => $media->hasGeneratedConversion($conversion)
            ? $media->getUrl($conversion)
            : null;

        return $this->getMedia(self::COLLECTION)
            ->map(fn (Media $media) => [
                'id' => $media->id,
                'thumb' => $url($media, 'thumb') ?? $media->getUrl(),
                // Photos uploaded before "tile" existed fall back to the (also uncropped) large version.
                'tile' => $url($media, 'tile') ?? $url($media, 'large') ?? $media->getUrl(),
                'large' => $url($media, 'large') ?? $media->getUrl(),
                ...$this->tileSize($media),
                'caption' => (string) $media->getCustomProperty('caption', ''),
            ])
            ->values()
            ->all();
    }

    /**
     * Size of the uncropped version, so the page can balance the columns before any image has loaded.
     *
     * @return array{width: int, height: int}
     */
    private function tileSize(Media $media): array
    {
        $path = match (true) {
            $media->hasGeneratedConversion('tile') => $media->getPath('tile'),
            $media->hasGeneratedConversion('large') => $media->getPath('large'),
            default => $media->getPath(),
        };

        $size = is_file($path) ? getimagesize($path) : false;

        return $size ? ['width' => $size[0], 'height' => $size[1]] : ['width' => 4, 'height' => 3];
    }
}
