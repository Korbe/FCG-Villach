<?php

namespace App\Http\Controllers;

use App\Models\Gallery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class GalleryController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Gallery/Index', [
            'photos' => Gallery::current()->photos(),
            'max' => Gallery::MAX_PHOTOS,
        ]);
    }

    /**
     * One photo per request, so that image processing stays within the memory limit.
     */
    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240', 'dimensions:max_width=8000,max_height=8000'],
        ], [
            'photo.mimes' => 'Erlaubt sind JPG, PNG und WebP.',
            'photo.image' => 'Die Datei ist kein Bild. Erlaubt sind JPG, PNG und WebP.',
            'photo.max' => 'Das Foto darf höchstens 10 MB groß sein.',
            'photo.dimensions' => 'Das Foto darf höchstens 8000 × 8000 Pixel groß sein.',
            'photo.uploaded' => 'Das Foto konnte nicht hochgeladen werden, es ist vermutlich zu groß.',
        ]);

        $gallery = Gallery::current();

        // The row lock keeps two simultaneous uploads from exceeding the limit.
        DB::transaction(function () use ($gallery, $request) {
            Gallery::whereKey($gallery->id)->lockForUpdate()->first();

            if ($gallery->media()->where('collection_name', Gallery::COLLECTION)->count() >= Gallery::MAX_PHOTOS) {
                throw ValidationException::withMessages([
                    'photo' => 'Es sind höchstens '.Gallery::MAX_PHOTOS.' Fotos möglich. Bitte zuerst ein Foto löschen.',
                ]);
            }

            $file = $request->file('photo');

            $gallery->addMedia($file)
                ->usingFileName(Str::lower(Str::random(24)).'.'.$file->extension())
                ->toMediaCollection(Gallery::COLLECTION);
        });

        return back();
    }

    public function update(Request $request, int $photo): RedirectResponse
    {
        $validated = $request->validate([
            'caption' => ['nullable', 'string', 'max:100'],
        ]);

        $media = $this->findPhoto($photo);
        $media->setCustomProperty('caption', trim((string) ($validated['caption'] ?? '')));
        $media->save();

        return back();
    }

    public function reorder(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'ids' => ['required', 'array'],
            'ids.*' => ['required', 'integer', 'distinct'],
        ]);

        $ids = array_map('intval', $validated['ids']);
        $own = Gallery::current()->getMedia(Gallery::COLLECTION)->pluck('id')->all();

        if (count($ids) !== count($own) || array_diff($ids, $own) !== []) {
            throw ValidationException::withMessages([
                'ids' => 'Die Reihenfolge passt nicht zu den vorhandenen Fotos. Bitte die Seite neu laden.',
            ]);
        }

        Media::setNewOrder($ids);

        return back();
    }

    public function destroy(int $photo): RedirectResponse
    {
        $this->findPhoto($photo)->delete();

        return back()->with('flash', [
            'bannerStyle' => 'success',
            'banner' => 'Foto gelöscht.',
        ]);
    }

    /**
     * Only media of the gallery may be changed here, never e.g. a sermon recording with a guessed id.
     */
    private function findPhoto(int $id): Media
    {
        return Gallery::current()->media()
            ->where('collection_name', Gallery::COLLECTION)
            ->findOrFail($id);
    }
}
