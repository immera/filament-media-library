# Filament Media Library

A folder-based media library and picker field for [Filament](https://filamentphp.com) v4 and v5, built on top of [Spatie Media Library](https://spatie.be/docs/laravel-medialibrary).

## Features

- A full-page media manager (folders, search, sort, upload, tagging, PDF page-count preview) registered as a Filament page.
- A `MediaPicker` form field (extends `ModalTableSelect`) for selecting media from within any Filament form/resource.
- Folder tree organization on top of Spatie Media Library's `media` table.
- Automatic PDF thumbnail placeholder generation.
- Upload compression for images and (optionally) PDFs, with opaque png -> jpg conversion.
- Only one derived image per file (`thumb`), no unused conversions.
- `media-library:optimize` command to compress and clean up existing media.

## Installation

```bash
composer require immera/filament-media-library
```

This package builds on [Spatie Media Library](https://spatie.be/docs/laravel-medialibrary) and [Spatie Tags](https://github.com/spatie/laravel-tags), neither of which run their migrations automatically. If your app doesn't already have `media` and `tags`/`taggables` tables, publish and run them:

```bash
php artisan vendor:publish --provider="Spatie\MediaLibrary\MediaLibraryServiceProvider" --tag="medialibrary-migrations"
php artisan vendor:publish --provider="Spatie\Tags\TagsServiceProvider" --tag="tags-migrations"
php artisan migrate
```

Register the plugin on your panel:

```php
use Immera\FilamentMediaLibrary\FilamentMediaLibraryPlugin;

public function panel(Panel $panel): Panel
{
    return $panel
        // ...
        ->plugins([
            FilamentMediaLibraryPlugin::make(),
        ]);
}
```

No asset publishing is needed. The package ships a precompiled, self-contained stylesheet and serves it itself (route `filament-media-library/styles.css`, with a content-hash in the URL), so updating the package updates the styles. No Vite/Node setup is required either.

> Coming from an earlier version that required `php artisan filament:assets`? The published copy in `public/css/immera/filament-media-library/` is no longer used and can be deleted.

Optionally publish the default PDF thumbnail placeholder image to customize it:

```bash
php artisan vendor:publish --tag=filament-media-library-assets
```

## Usage

```php
use Immera\FilamentMediaLibrary\Forms\Components\MediaPicker;

MediaPicker::make('featured_image')
    ->showFileName()
    ->downloadable()
    ->acceptedFileTypes(['image/*']);
```

## Upgrading to v2

v2 is the version with upload compression and a lighter storage layout. Require it with:

```bash
composer require "immera/filament-media-library:2.x-dev"
```

### What changes

| | v1 | v2 |
| --- | --- | --- |
| Original file | stored as uploaded (can be huge) | compressed on upload: resized to max 2560px, metadata stripped, re-encoded (see [Upload compression](#upload-compression)) |
| Opaque `.png` | stored as png | stored as **`.jpg`** (file name, extension and mime type change). Pngs with transparency stay png |
| Conversions | `responsive`, `800`, `400` and `thumb` | **only `thumb`** (600x600 crop, used by the library grid, detail panel and picker) |
| Files per upload | original + 3 conversions + a `responsive-images/` folder (dozens of files) | original + `conversions/<name>-thumb.jpg` |
| Existing media | unchanged | cleaned up with `php artisan media-library:optimize` |

Stored layout for each item, with the media id as folder:

```
storage/app/public/<media id>/<name>.jpg
storage/app/public/<media id>/conversions/<name>-thumb.jpg
```

### Breaking changes

- The `400`, `800` and `responsive` conversions no longer exist. If your app calls `$item->getUrl('400')`, `getFirstMediaUrl('library', '800')`, uses `->img()` / `srcset` or `responsive-images`, switch to the original (`$item->getUrl()`) or register your own conversion. `getUrl()` without arguments (the original) is unaffected.
- Uploaded opaque pngs now end as `.jpg`. Anything that matches on the `.png` extension or mime type needs to account for that. Set `MEDIA_LIBRARY_PNG_TO_JPG=false` to keep png (it is then only palette-reduced when large).
- Compression replaces the upload: the original full-size file is **not kept**.
- Requires the `imagick` PHP extension for image compression. Without it images are stored untouched.

### Upgrade steps

1. Require v2 (above).
2. Optional: publish and review the config: `php artisan vendor:publish --tag=filament-media-library-config`.
3. **Back up** `storage/app/public` and the `media` table. The next command replaces files.
4. Preview what would change, without touching anything:
   ```bash
   php artisan media-library:optimize --dry-run
   ```
5. Run it (it asks for confirmation; add `--force` to skip the prompt, e.g. in a deploy script):
   ```bash
   php artisan media-library:optimize
   ```
6. Optional: make sure a queue worker or `sync` is available, since a renamed file gets its thumb regenerated.

### New command: `media-library:optimize`

Brings existing library files in line with v2. For every media item in the library it:

1. **Compresses the original** with the same rules as an upload (resize, re-encode, PDF if enabled). Opaque pngs become jpg: the file is renamed, and `file_name`, `mime_type` and `size` are updated in the `media` table.
2. **Deletes the obsolete conversions**: `*-400.*`, `*-800.*`, `*-responsive.*` and the whole `responsive-images/` folder, and cleans `generated_conversions` / `responsive_images`.
3. **Regenerates the `thumb`** when the file was renamed (or the thumb is missing).

A file is only replaced when the result is smaller. Records whose file is missing on disk (for example a database dump restored without the storage folder) are skipped and counted. One failing record does not stop the run.

| Option | Description |
| --- | --- |
| `--dry-run` | Report what would change (counts and space saved) without touching files or rows. |
| `--id=ID` | Only these `media` ids (repeatable: `--id=12 --id=13`). Handy to test on one record first. |
| `--skip-compression` | Only delete the obsolete conversions; leave the original files as they are. |
| `--force` | Do not ask for confirmation. |

Examples:

```bash
# see the impact first
php artisan media-library:optimize --dry-run

# try it on a single record
php artisan media-library:optimize --id=42

# only remove the unused v1 conversions, keep originals untouched
php artisan media-library:optimize --skip-compression

# full run in a deploy script
php artisan media-library:optimize --force
```

While it runs it shows a single progress line that updates in place (`123/1200 [▓▓░░] 10%  #42 file.png`). Errors are listed after the run, not in the middle of the bar. The summary table shows media processed, originals compressed (and how many png -> jpg), obsolete files removed, missing and failed records, and the space saved on originals.

> The command is irreversible and rewrites files and `media` rows. Always take a backup first and run `--dry-run`. The original png is deleted when it is converted to jpg.

## Drag and drop

On the media library page you can drag a file or a folder (one at a time) onto a folder tile, or onto a breadcrumb entry (including **Media** for the root), to move it. A folder cannot be moved into itself or its own subfolders. The existing **Move** action keeps working, and is the way to move items on touch devices.

It is on by default. To turn it off, set `drag_and_drop` to `false` in the published config, or use the env var:

```env
MEDIA_LIBRARY_DRAG_AND_DROP=false
```

## Upload security

Every upload (full page and picker) is re-checked on the server after it is received, independently of the form's `acceptedFileTypes`:

- Files with an executable or browser-renderable extension (`php`, `phtml`, `phar`, `html`, `js`, ... in **any** dot-separated part of the name, so `shell.php.jpg` is rejected too) or MIME type are rejected and deleted.
- SVG files are sanitized with [`enshrined/svg-sanitize`](https://github.com/darylldoyle/svg-sanitizer) (scripts, event handlers and external references are stripped). An SVG that cannot be sanitized is rejected.

Also make sure your web server never executes scripts from the `storage/` directory.

## Upload compression

Files uploaded through the media library (full page and picker modal) are compressed before being stored. **The compressed file replaces the upload; the original is not kept.** A file is only replaced when the result is smaller, and if compression fails for any reason the original is stored untouched.

| Type | Behaviour | Default |
| --- | --- | --- |
| jpeg, png, webp | Downscaled to `max_dimension` (never upscaled), EXIF orientation applied then metadata stripped, re-encoded at `quality` (jpeg/webp). **Opaque pngs are converted to jpg** (`png_to_jpg`). Pngs with real transparency stay png and, if still bigger than `png_lossy_above`, are never palette-reduced. | on |
| pdf | Recompressed with Ghostscript. Needs the `gs` binary; silently skipped if it is not found. | **off** |
| svg, gif, animated images, video, everything else | Never compressed (svg is still sanitized, see above). | n/a |

Images require the `imagick` PHP extension (skipped without it). If `max_bytes` is set and the result is still larger, quality is lowered in steps down to `min_quality` and then dimensions are reduced until it fits.

> PDF compression downsamples embedded images and can break digitally signed PDFs, forms and accessibility tags. Text-only PDFs may not shrink at all. It runs during the upload request (bounded by `timeout`), so keep it off if you upload very large PDFs.
>
> The compressor works on files already received by PHP, so `upload_max_filesize`, `post_max_size` and Spatie's `max_file_size` still apply. Raising them only makes sense if the server has enough memory to decode the images.

### Color profiles (CMYK and wide-gamut images)

Images exported for print (CMYK, e.g. from Photoshop with a SWOP profile) or with a wide-gamut profile (Adobe RGB, Display P3) look wrong in browsers once their ICC profile is removed: CMYK shows green/blue-shifted colors and wide-gamut images look dull. Before metadata is stripped, the compressor converts these images to **sRGB using the embedded profile** (the sRGB 2014 profile from the International Color Consortium is bundled in `resources/icc/`). Such a conversion is always applied, even when the result is not smaller than the original. Plain sRGB images are not affected.

- With compression disabled, or without the `imagick` extension, CMYK originals are stored as-is and may show wrong colors in thumbnails. Set `IMAGE_DRIVER=imagick` in your Spatie Media Library config so thumbnails are generated with Imagick.
- Files that were already processed by a version without this fix (CMYK saved without its profile) cannot be recovered; re-upload the original export.

Publish the config to change the settings:

```bash
php artisan vendor:publish --tag=filament-media-library-config
```

```php
// config/filament-media-library.php
'compression' => [
    'enabled' => true,              // master switch
    'images' => [
        'enabled' => true,
        'max_dimension' => 2560,    // longest side, px
        'quality' => 85,            // jpeg/webp
        'max_bytes' => 10485760,    // soft target (10MB), null to disable
        'min_quality' => 60,
        'png_to_jpg' => true,       // opaque png -> jpg (transparent pngs stay png)
        'png_lossy' => true,        // palette-reduce big opaque pngs that stay png (png_to_jpg off)
        'png_colors' => 256,
        'png_lossy_above' => 512000, // bytes
        'strip_metadata' => true,
    ],
    'pdf' => [
        'enabled' => false,
        'binary' => 'gs',
        'preset' => '/ebook',       // /screen, /ebook, /printer, /prepress
        'timeout' => 120,           // seconds
    ],
],
```

Every option can also be set from `.env`:

```dotenv
MEDIA_LIBRARY_COMPRESSION=true
MEDIA_LIBRARY_COMPRESS_IMAGES=true
MEDIA_LIBRARY_IMAGE_MAX_DIMENSION=2560
MEDIA_LIBRARY_IMAGE_QUALITY=85
MEDIA_LIBRARY_IMAGE_MAX_BYTES=10485760
MEDIA_LIBRARY_IMAGE_MIN_QUALITY=60
MEDIA_LIBRARY_PNG_TO_JPG=true
MEDIA_LIBRARY_PNG_LOSSY=true
MEDIA_LIBRARY_PNG_COLORS=256
MEDIA_LIBRARY_PNG_LOSSY_ABOVE=512000
MEDIA_LIBRARY_COMPRESS_PDF=false
MEDIA_LIBRARY_GS_BINARY=gs
MEDIA_LIBRARY_PDF_PRESET=/ebook
MEDIA_LIBRARY_PDF_TIMEOUT=120
```

To use it in your own code, call `$path = app(\Immera\FilamentMediaLibrary\Support\MediaCompressor::class)->compress('public', $path)`. It returns the final path, which has a different extension when an opaque png was converted to jpg.

## License

MIT
