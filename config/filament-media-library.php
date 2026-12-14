<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Upload compression
    |--------------------------------------------------------------------------
    |
    | Files uploaded through the media library (full page and picker modal)
    | are compressed before being stored. The compressed file replaces the
    | upload, so the original is NOT kept. A file is only replaced when the
    | compressed result is smaller; on any failure the original is kept.
    |
    */

    'compression' => [

        'enabled' => env('MEDIA_LIBRARY_COMPRESSION', true),

        /*
        | Images (jpeg, png, webp). The format is kept, except opaque pngs -> jpg (see png_to_jpg).
        | Animated images, svg and gif are never touched.
        */
        'images' => [
            'enabled' => env('MEDIA_LIBRARY_COMPRESS_IMAGES', true),

            // Longest side in pixels. Larger images are downscaled, smaller are never upscaled.
            'max_dimension' => (int) env('MEDIA_LIBRARY_IMAGE_MAX_DIMENSION', 2560),

            // Starting quality for jpeg and webp (1-100). png is always lossless.
            'quality' => (int) env('MEDIA_LIBRARY_IMAGE_QUALITY', 85),

            // Soft target. If the result is still bigger, quality is lowered in steps
            // (jpeg/webp) and then dimensions are reduced until it fits. null = no target.
            'max_bytes' => env('MEDIA_LIBRARY_IMAGE_MAX_BYTES', 10 * 1024 * 1024),

            // Lowest quality the max_bytes loop may reach before it starts reducing dimensions.
            'min_quality' => (int) env('MEDIA_LIBRARY_IMAGE_MIN_QUALITY', 60),

            // Convert opaque pngs to jpg (much lighter; stored as .jpg). Pngs with real
            // transparency (logos, cutouts) always stay png.
            'png_to_jpg' => (bool) env('MEDIA_LIBRARY_PNG_TO_JPG', true),

            // Lossy png: reduce opaque pngs to a palette of `png_colors` (2-256) when they are
            // still bigger than `png_lossy_above` bytes. Keeps the .png extension. Pngs with
            // transparency are never touched. Can cause banding on smooth gradients.
            'png_lossy' => (bool) env('MEDIA_LIBRARY_PNG_LOSSY', true),
            'png_colors' => (int) env('MEDIA_LIBRARY_PNG_COLORS', 256),
            'png_lossy_above' => (int) env('MEDIA_LIBRARY_PNG_LOSSY_ABOVE', 500 * 1024),

            // Strip EXIF/metadata (orientation is applied first).
            'strip_metadata' => true,
        ],

        /*
        | PDFs, compressed with Ghostscript. Off by default because it needs the
        | `gs` binary on the server; it is skipped silently when `gs` is not found.
        | Note: it downsamples embedded images and can break signed or tagged PDFs.
        */
        'pdf' => [
            'enabled' => env('MEDIA_LIBRARY_COMPRESS_PDF', false),

            // Ghostscript binary name or absolute path.
            'binary' => env('MEDIA_LIBRARY_GS_BINARY', 'gs'),

            // /screen (72dpi, smallest), /ebook (150dpi), /printer (300dpi), /prepress.
            'preset' => env('MEDIA_LIBRARY_PDF_PRESET', '/ebook'),

            // Seconds before Ghostscript is killed and the original is kept.
            'timeout' => (int) env('MEDIA_LIBRARY_PDF_TIMEOUT', 120),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Drag and drop
    |--------------------------------------------------------------------------
    |
    | Lets users drag a file or a folder onto another folder (or a breadcrumb
    | entry, including the root) in the media library page to move it. The
    | "Move" modal keeps working either way. Set to false to turn it off.
    |
    */

    'drag_and_drop' => (bool) env('MEDIA_LIBRARY_DRAG_AND_DROP', true),
];
