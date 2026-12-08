<?php

use Inertia\Inertia;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Auth;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\LlmsController;
use App\Http\Controllers\NewsController;
use App\Http\Controllers\PostController;
use App\Http\Controllers\TeamController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\GalleryController;
use App\Http\Controllers\StatisticsController;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/

Route::name('public.')->group(function () {

    Route::get('/', [HomeController::class, 'home'])->name('home');
    Route::get('/about', [HomeController::class, 'about'])->name('about');
    Route::get('/about/{name}', [TeamController::class, 'index'])->name('about.team');

    Route::get('/veranstaltungen', [HomeController::class, 'events'])->name('events');
    Route::get('/spenden', [HomeController::class, 'donate'])->name('donate');
    Route::get('/kontakt', [HomeController::class, 'contact'])->name('contact');
    Route::get('/predigten', [HomeController::class, 'blog'])->name('blog');
    Route::get('/heferlcafe', [HomeController::class, 'heferlcafe'])->name('heferlCafe');
    
    Route::post('/predigten/stats/{post}/viewed', [HomeController::class, 'postAudioViewed'])->name('blog.post.viewed');
    Route::post('/predigten/stats/{post}/completed', [HomeController::class, 'postAudioCompleted'])->name('blog.post.completed');
    
    Route::get('/predigten/archiv', [HomeController::class, 'archive'])->name('blog.archive');

    Route::get('/impressum', [HomeController::class, 'imprint'])->name('imprint');
    Route::get('/datenschutz', [HomeController::class, 'privacy'])->name('privacy');

});

Route::get('/llms.txt', LlmsController::class)->name('seo.llms');

Route::name('dashboard.')->middleware(['auth:sanctum', 'verified'])->group(function () {


    Route::get("dashboard", [DashboardController::class, 'index'])->name('home');
    Route::get("statistics", [StatisticsController::class, 'index'])->name('statistics');


    Route::resource("posts", PostController::class)->except("show");
    Route::post("posts/{post}/audio", [PostController::class, 'updateAudio'])->name('posts.audio');
    Route::post("posts/{post}/photo", [PostController::class, 'updatePhoto'])->name('posts.photo');

    Route::resource("news", NewsController::class)->except("show");

    Route::get('gallery', [GalleryController::class, 'index'])->name('gallery.index');
    Route::post('gallery/photos', [GalleryController::class, 'store'])->name('gallery.store');
    Route::put('gallery/order', [GalleryController::class, 'reorder'])->name('gallery.order');
    Route::patch('gallery/photos/{photo}', [GalleryController::class, 'update'])->whereNumber('photo')->name('gallery.update');
    Route::delete('gallery/photos/{photo}', [GalleryController::class, 'destroy'])->whereNumber('photo')->name('gallery.destroy');
});


Route::fallback(function () {
    // Fehlende Build-Assets (z.B. nach einem Deploy gelöschte, alte
    // gehashte Dateien aus einem gecachten Browser-/Service-Worker-Stand)
    // sollen ein echtes 404 liefern statt der vollen Inertia-HTML-Seite,
    // sonst bricht das Laden von <script type="module"> mit einem
    // MIME-Type-Fehler ab.
    if (request()->is('build/*')) {
        abort(404);
    }

    return Inertia::render('PageNotFound')->toResponse(request())->setStatusCode(404);
});
