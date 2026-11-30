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
        | Images (jpeg, png, webp). The format and file extension are kept.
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
];
