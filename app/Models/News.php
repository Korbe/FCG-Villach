<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Spatie\MediaLibrary\HasMedia;
use Illuminate\Database\Eloquent\Model;
use Spatie\MediaLibrary\InteractsWithMedia;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class News extends Model implements HasMedia
{
    use HasFactory, InteractsWithMedia;

    protected $fillable = ['title', 'description'];

    protected $appends = ['title_image_url', 'support_image_url'];

    protected function titleImageUrl(): Attribute
    {
        return Attribute::get(fn () => $this->getFirstMediaUrl('title_image') ?: null);
    }

    protected function supportImageUrl(): Attribute
    {
        return Attribute::get(fn () => $this->getFirstMediaUrl('support_image') ?: null);
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('title_image')->singleFile();
        $this->addMediaCollection('support_image')->singleFile();
    }
}
