<?php

namespace Immera\FilamentMediaLibrary\Support;

use enshrined\svgSanitize\Sanitizer;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Server-side checks for files that were just uploaded to a disk.
 *
 * The client-side / Filament `acceptedFileTypes` rule is not a security boundary
 * (the picker's state can be tampered with), so every upload is re-checked here:
 * executable and browser-renderable files are rejected and SVGs are sanitized.
 */
class UploadGuard
{
    /** Any dot-separated segment of the file name matching one of these rejects the file. */
    protected const BLOCKED_EXTENSIONS = [
        'php', 'php2', 'php3', 'php4', 'php5', 'php6', 'php7', 'php8', 'phtml', 'pht', 'phps', 'phar', 'inc',
        'htm', 'html', 'xhtml', 'shtml', 'xht', 'htaccess', 'htpasswd',
        'js', 'mjs', 'cgi', 'pl', 'py', 'rb', 'sh', 'bash', 'bat', 'cmd', 'ps1', 'exe', 'dll',
        'jsp', 'jspx', 'asp', 'aspx', 'cfm', 'swf',
    ];

    protected const BLOCKED_MIMES = [
        'text/html',
        'application/xhtml+xml',
        'text/x-php',
        'application/x-php',
        'application/x-httpd-php',
        'application/x-httpd-php-source',
        'text/javascript',
        'application/javascript',
        'application/x-javascript',
        'application/x-sh',
        'application/x-msdownload',
        'application/x-dosexec',
        'application/x-shockwave-flash',
    ];

    /**
     * Validate (and, for SVG, sanitize in place) an uploaded file.
     * A rejected file is deleted from the disk.
     *
     * @return bool true when the file may be kept
     */
    public function check(string $disk, string $path): bool
    {
        $storage = Storage::disk($disk);

        try {
            if (! $storage->exists($path)) {
                return false;
            }

            if ($this->hasBlockedExtension($path)) {
                $storage->delete($path);

                return false;
            }

            $mime = (string) $storage->mimeType($path);

            if (in_array(strtolower($mime), self::BLOCKED_MIMES, true)) {
                $storage->delete($path);

                return false;
            }

            if ($this->isSvg($path, $mime)) {
                return $this->sanitizeSvg($disk, $path);
            }

            return true;
        } catch (Throwable $e) {
            report($e);

            // fail closed: never keep a file we could not verify
            try {
                $storage->delete($path);
            } catch (Throwable) {
            }

            return false;
        }
    }

    protected function hasBlockedExtension(string $path): bool
    {
        $segments = array_slice(explode('.', strtolower(basename($path))), 1);

        return (bool) array_intersect($segments, self::BLOCKED_EXTENSIONS);
    }

    protected function isSvg(string $path, string $mime): bool
    {
        return strtolower(pathinfo($path, PATHINFO_EXTENSION)) === 'svg' || $mime === 'image/svg+xml';
    }

    protected function sanitizeSvg(string $disk, string $path): bool
    {
        $storage = Storage::disk($disk);

        $clean = (new Sanitizer)->sanitize((string) $storage->get($path));

        if (! is_string($clean) || trim($clean) === '') {
            $storage->delete($path);

            return false;
        }

        $storage->put($path, $clean);

        return true;
    }
}
