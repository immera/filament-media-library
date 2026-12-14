<?php

namespace Immera\FilamentMediaLibrary\Support;

use Illuminate\Support\Facades\Storage;
use Imagick;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * Compresses an uploaded file (images and PDFs).
 * Never throws: on any failure the original file is left untouched.
 */
class MediaCompressor
{
    protected const IMAGE_MIMES = ['image/jpeg', 'image/png', 'image/webp'];

    /**
     * Compress a file in place on a disk. Opaque pngs may be converted to jpg
     * (see `png_to_jpg`), in which case the file is stored with a new extension.
     *
     * @return string the final path on the disk (differs from $path only when the extension changed)
     */
    public function compress(string $disk, string $path): string
    {
        $result = $this->compressToTemp($disk, $path);

        if ($result === null) {
            return $path;
        }

        $storage = Storage::disk($disk);
        $finalPath = $path;

        try {
            if ($result['mime'] === 'image/jpeg' && $result['original_mime'] === 'image/png') {
                $finalPath = preg_replace('/\.[^.\/]+$/', '', $path).'.jpg';
            }

            $out = fopen($result['file'], 'rb');
            $storage->writeStream($finalPath, $out);
            is_resource($out) && fclose($out);

            if ($finalPath !== $path) {
                $storage->delete($path);
            }
        } catch (Throwable $e) {
            report($e);

            return $path;
        } finally {
            @unlink($result['file']);
        }

        return $finalPath;
    }

    /**
     * Compress a file from a disk into a temp file without touching the original.
     * Returns null when nothing was gained, unsupported, or on failure. The caller
     * must delete the returned temp file.
     *
     * @return array{file: string, mime: string, original_mime: string, original_size: int, size: int}|null
     */
    public function compressToTemp(string $disk, string $path): ?array
    {
        if (! config('filament-media-library.compression.enabled', true)) {
            return null;
        }

        $storage = Storage::disk($disk);
        $tmp = null;

        try {
            $mime = $storage->mimeType($path);

            if (! $this->supports($mime)) {
                return null;
            }

            $tmp = tempnam(sys_get_temp_dir(), 'fml');
            $in = $storage->readStream($path);
            file_put_contents($tmp, $in);
            is_resource($in) && fclose($in);

            $originalSize = filesize($tmp);
            $result = $this->compressFile($tmp, $mime);

            $forced = (bool) ($result['forced'] ?? false);

            if ($result === null || filesize($result['file']) === 0 || (! $forced && filesize($result['file']) >= $originalSize)) {
                $result && @unlink($result['file']);

                return null;
            }

            return [
                'file' => $result['file'],
                'mime' => $result['mime'],
                'original_mime' => $mime,
                'original_size' => $originalSize,
                'size' => filesize($result['file']),
            ];
        } catch (Throwable $e) {
            report($e);

            return null;
        } finally {
            if ($tmp && file_exists($tmp)) {
                @unlink($tmp);
            }
        }
    }

    public function supports(?string $mime): bool
    {
        return match (true) {
            in_array($mime, self::IMAGE_MIMES, true) => (bool) config('filament-media-library.compression.images.enabled', true),
            $mime === 'application/pdf' => (bool) config('filament-media-library.compression.pdf.enabled', false),
            default => false,
        };
    }

    /**
     * Keep a display name's extension in sync with the stored file.
     */
    public function matchExtension(string $name, string $path): string
    {
        $extension = pathinfo($path, PATHINFO_EXTENSION);

        if ($extension === '' || strcasecmp(pathinfo($name, PATHINFO_EXTENSION), $extension) === 0) {
            return $name;
        }

        return pathinfo($name, PATHINFO_FILENAME).'.'.$extension;
    }

    /**
     * Compress a local file. Returns the compressed temp file and its mime
     * type, or null when nothing was done.
     *
     * @return array{file: string, mime: string}|null
     */
    public function compressFile(string $file, string $mime): ?array
    {
        if ($mime === 'application/pdf') {
            $out = $this->compressPdf($file);

            return $out ? ['file' => $out, 'mime' => $mime] : null;
        }

        return $this->compressImage($file, $mime);
    }

    protected function compressImage(string $file, string $mime): ?array
    {
        if (! extension_loaded('imagick')) {
            return null;
        }

        $config = config('filament-media-library.compression.images');
        $maxDimension = max(1, (int) $config['max_dimension']);
        $quality = min(100, max(1, (int) $config['quality']));
        $minQuality = min($quality, max(1, (int) ($config['min_quality'] ?? 60)));
        $maxBytes = $config['max_bytes'] ? (int) $config['max_bytes'] : null;

        Imagick::setResourceLimit(Imagick::RESOURCETYPE_MEMORY, 256 * 1024 * 1024);
        Imagick::setResourceLimit(Imagick::RESOURCETYPE_MAP, 512 * 1024 * 1024);

        $image = new Imagick;

        try {
            $image->readImage($file);

            if ($image->getNumberImages() > 1) {
                return null; // animated
            }

            if (method_exists($image, 'autoOrient')) {
                $image->autoOrient();
            }

            // CMYK / wide-gamut images must be converted to sRGB BEFORE the ICC profile is
            // stripped, otherwise browsers render the raw values with the wrong colors.
            $colorConverted = $this->toSrgb($image);

            if ($config['strip_metadata'] ?? true) {
                $image->stripImage();
            }

            // Opaque png -> jpg (much lighter). Pngs with real transparency stay png.
            if ($mime === 'image/png' && ($config['png_to_jpg'] ?? false) && $this->isOpaque($image)) {
                $mime = 'image/jpeg';
                $image->setImageAlphaChannel(Imagick::ALPHACHANNEL_REMOVE);
            }

            $lossy = $mime !== 'image/png';

            $this->fit($image, $maxDimension);

            for ($attempt = 0; $attempt < 10; $attempt++) {
                $blob = $this->encode($image, $mime, $quality);

                if ($mime === 'image/png') {
                    $blob = $this->quantizePng($image, $blob, $config);
                }

                if ($maxBytes === null || strlen($blob) <= $maxBytes) {
                    break;
                }

                if ($lossy && $quality > $minQuality) {
                    $quality = max($minQuality, $quality - 10);

                    continue;
                }

                $this->fit($image, (int) (max($image->getImageWidth(), $image->getImageHeight()) * 0.85));
            }

            $out = tempnam(sys_get_temp_dir(), 'fmlo');
            file_put_contents($out, $blob);

            return ['file' => $out, 'mime' => $mime, 'forced' => $colorConverted];
        } finally {
            $image->clear();
        }
    }

    /**
     * Convert CMYK (or any image with a non-sRGB ICC profile) to sRGB, honoring the
     * embedded profile. Returns true when the pixels were converted.
     */
    protected function toSrgb(Imagick $image): bool
    {
        $isCmyk = $image->getImageColorspace() === Imagick::COLORSPACE_CMYK;
        $profiles = $image->getImageProfiles('icc', true);
        $hasProfile = isset($profiles['icc']);

        if (! $isCmyk && ! $hasProfile) {
            return false;
        }

        $srgb = __DIR__.'/../../resources/icc/sRGB2014.icc';

        if ($hasProfile && is_file($srgb)) {
            // converts from the embedded profile to sRGB
            $image->profileImage('icc', file_get_contents($srgb));
        }

        if ($image->getImageColorspace() !== Imagick::COLORSPACE_SRGB) {
            $image->transformImageColorspace(Imagick::COLORSPACE_SRGB);
        }

        return $isCmyk || $hasProfile;
    }

    protected function fit(Imagick $image, int $maxDimension): void
    {
        if (max($image->getImageWidth(), $image->getImageHeight()) > $maxDimension) {
            $image->thumbnailImage($maxDimension, $maxDimension, true);
        }
    }

    /**
     * Lossy png: reduce to a palette (png8). Only for opaque pngs that are
     * still larger than `png_lossy_above` after the lossless pass.
     */
    protected function quantizePng(Imagick $image, string $blob, array $config): string
    {
        $above = (int) ($config['png_lossy_above'] ?? 0);

        if (! ($config['png_lossy'] ?? false) || strlen($blob) <= $above || ! $this->isOpaque($image)) {
            return $blob;
        }

        $clone = clone $image;

        try {
            $clone->setImageAlphaChannel(Imagick::ALPHACHANNEL_REMOVE);
            $clone->quantizeImage(max(2, min(256, (int) ($config['png_colors'] ?? 256))), Imagick::COLORSPACE_SRGB, 0, true, false);
            $clone->setImageFormat('PNG8');
            $clone->setImageCompressionQuality(95);
            $lossy = $clone->getImagesBlob();

            return strlen($lossy) < strlen($blob) ? $lossy : $blob;
        } finally {
            $clone->clear();
        }
    }

    /** True when the image has no alpha channel or the channel is fully opaque. */
    protected function isOpaque(Imagick $image): bool
    {
        if (! $image->getImageAlphaChannel()) {
            return true;
        }

        $range = $image->getImageChannelRange(Imagick::CHANNEL_ALPHA);

        return $range['minima'] >= $image->getQuantumRange()['quantumRangeLong'];
    }

    protected function encode(Imagick $image, string $mime, int $quality): string
    {
        $clone = clone $image;

        try {
            match ($mime) {
                'image/jpeg' => $clone->setImageFormat('jpeg') && $clone->setInterlaceScheme(Imagick::INTERLACE_PLANE),
                'image/webp' => $clone->setImageFormat('webp'),
                default => $clone->setImageFormat('png'),
            };

            if ($mime === 'image/png') {
                $clone->setImageCompressionQuality(95); // zlib level 9, lossless
            } else {
                $clone->setImageCompressionQuality($quality);
            }

            return $clone->getImagesBlob();
        } finally {
            $clone->clear();
        }
    }

    protected function compressPdf(string $file): ?string
    {
        $config = config('filament-media-library.compression.pdf');

        $binary = (new ExecutableFinder)->find($config['binary'] ?? 'gs')
            ?? (is_executable($config['binary'] ?? '') ? $config['binary'] : null);

        if (! $binary) {
            return null;
        }

        $out = tempnam(sys_get_temp_dir(), 'fmlp');

        $process = new Process([
            $binary,
            '-sDEVICE=pdfwrite',
            '-dCompatibilityLevel=1.4',
            '-dPDFSETTINGS='.($config['preset'] ?? '/ebook'),
            '-dNOPAUSE',
            '-dQUIET',
            '-dBATCH',
            '-dSAFER',
            '-sOutputFile='.$out,
            $file,
        ]);
        $process->setTimeout((float) ($config['timeout'] ?? 120));

        try {
            $process->run();
        } catch (Throwable $e) {
            @unlink($out);
            report($e);

            return null;
        }

        if (! $process->isSuccessful() || filesize($out) === 0) {
            @unlink($out);

            return null;
        }

        return $out;
    }
}
