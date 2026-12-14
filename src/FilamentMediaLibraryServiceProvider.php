<?php

namespace Immera\FilamentMediaLibrary;

use Filament\View\PanelsRenderHook;
use Filament\Support\Facades\FilamentView;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\HtmlString;
use Illuminate\Support\ServiceProvider;
use Immera\FilamentMediaLibrary\Commands\OptimizeMediaCommand;
use Immera\FilamentMediaLibrary\Livewire\MediaPickerBrowser;
use Immera\FilamentMediaLibrary\Models\MediaLibraryItem;
use Immera\FilamentMediaLibrary\Support\DocThumbnailGenerator;
use Immera\FilamentMediaLibrary\Support\PdfThumbnailGenerator;
use Immera\FilamentMediaLibrary\Support\ZipThumbnailGenerator;
use Livewire\Livewire;
use Spatie\MediaLibrary\Conversions\ImageGenerators\Pdf as SpatiePdfImageGenerator;

class FilamentMediaLibraryServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/filament-media-library.php', 'filament-media-library');
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'filament-media-library');
        $this->loadJsonTranslationsFrom(__DIR__.'/../resources/lang');

        $this->registerStyles();

        Livewire::component('filament-media-library-picker-browser', MediaPickerBrowser::class);

        Relation::morphMap([
            'filament_media_library_item' => MediaLibraryItem::class,
        ]);

        $this->registerThumbnailGenerators();

        if ($this->app->runningInConsole()) {
            $this->commands([OptimizeMediaCommand::class]);
        }

        $this->publishes([
            __DIR__.'/../config/filament-media-library.php' => config_path('filament-media-library.php'),
        ], 'filament-media-library-config');

        $this->publishes([
            __DIR__.'/../resources/images/pdf-default.png' => storage_path('app/public/vendor/filament-media-library/pdf-default.png'),
            __DIR__.'/../resources/images/doc-default.png' => storage_path('app/public/vendor/filament-media-library/doc-default.png'),
            __DIR__.'/../resources/images/zip-default.png' => storage_path('app/public/vendor/filament-media-library/zip-default.png'),
        ], 'filament-media-library-assets');
    }

    /**
     * The stylesheet is served straight from the package (no `filament:assets` publish step),
     * so updating the package updates the styles. The URL carries a content hash, which
     * makes it safe to cache forever and busts the cache whenever the file changes.
     */
    protected function registerStyles(): void
    {
        $css = __DIR__.'/../resources/dist/filament-media-library.css';

        Route::get('filament-media-library/styles.css', fn () => response()->file($css, [
            'Content-Type' => 'text/css; charset=utf-8',
            'Cache-Control' => 'public, max-age=31536000, immutable',
        ]))->name('filament-media-library.styles');

        FilamentView::registerRenderHook(
            PanelsRenderHook::STYLES_AFTER,
            fn (): HtmlString => new HtmlString(sprintf(
                '<link rel="stylesheet" href="%s">',
                e(route('filament-media-library.styles', ['v' => substr(md5_file($css) ?: '', 0, 12)])),
            )),
        );
    }

    protected function registerThumbnailGenerators(): void
    {
        $generators = collect(config('media-library.image_generators', []))
            ->reject(fn (string $generator): bool => $generator === SpatiePdfImageGenerator::class)
            ->push(PdfThumbnailGenerator::class, DocThumbnailGenerator::class, ZipThumbnailGenerator::class)
            ->unique()
            ->values()
            ->all();

        config(['media-library.image_generators' => $generators]);
    }
}
