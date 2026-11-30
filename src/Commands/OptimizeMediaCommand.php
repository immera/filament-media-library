<?php

namespace Immera\FilamentMediaLibrary\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Immera\FilamentMediaLibrary\Models\MediaLibraryItem;
use Immera\FilamentMediaLibrary\Support\MediaCompressor;
use Spatie\MediaLibrary\Conversions\FileManipulator;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Spatie\MediaLibrary\Support\PathGenerator\PathGeneratorFactory;
use Throwable;

class OptimizeMediaCommand extends Command
{
    protected $signature = 'media-library:optimize
        {--id=* : Only these media ids (media table id, not item id)}
        {--dry-run : Show what would change without touching any file or row}
        {--skip-compression : Only remove the obsolete v1 conversions, keep the original files as they are}
        {--force : Do not ask for confirmation}';

    protected $description = 'Compress existing library files (png -> jpg, resize, pdf) and delete the obsolete 400/800/responsive conversions';

    /** v1 conversions that v2 no longer generates. */
    protected const OBSOLETE = '/-(400|800|responsive)\.[^.\/]+$/';

    public function handle(MediaCompressor $compressor): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $skipCompression = (bool) $this->option('skip-compression');

        if (! $dryRun && ! $this->option('force')) {
            $this->warn('This REPLACES the original files with compressed versions (png may become jpg) and deletes files. It cannot be undone.');

            if (! $this->input->isInteractive()) {
                $this->error('No interactive input available to answer the confirmation. Back up first, then re-run with --force (or use --dry-run to preview).');

                return self::FAILURE;
            }

            if (! $this->confirm('Did you back up the media storage and the media table, and do you want to continue?')) {
                return self::FAILURE;
            }
        }

        $query = Media::query()
            ->where('model_type', (new MediaLibraryItem)->getMorphClass())
            ->where('collection_name', 'library')
            ->orderBy('id');

        if ($ids = array_filter((array) $this->option('id'))) {
            $query->whereIn('id', $ids);
        }

        $stats = ['processed' => 0, 'compressed' => 0, 'converted' => 0, 'missing' => 0, 'failed' => 0, 'saved' => 0, 'files_removed' => 0];

        $bar = $this->output->createProgressBar($query->count());
        $bar->setFormat(" %current%/%max% [%bar%] %percent:3s%%  %message%");
        $bar->setRedrawFrequency(1);
        $bar->setMessage('starting...');
        $bar->start();

        $errors = [];

        $query->each(function (Media $media) use ($compressor, $dryRun, $skipCompression, &$stats, &$errors, $bar): void {
            // show what is being processed now (large files can take a while)
            $bar->setMessage(\Illuminate\Support\Str::limit("#{$media->id} {$media->file_name}", 40));
            $bar->display();

            try {
                $this->optimize($media, $compressor, $dryRun, $skipCompression, $stats);
            } catch (Throwable $e) {
                $stats['failed']++;
                $errors[] = "media #{$media->id}: {$e->getMessage()}";
                report($e);
            }

            $bar->advance();
        }, 50);

        $bar->setMessage('done');
        $bar->finish();
        $this->newLine(2);

        foreach ($errors as $error) {
            $this->error($error);
        }

        $this->table(['', ''], [
            ['Media processed', $stats['processed']],
            ['Originals compressed', $stats['compressed']],
            ['  of which png -> jpg', $stats['converted']],
            ['Obsolete files removed', $stats['files_removed']],
            ['Missing on disk (skipped)', $stats['missing']],
            ['Failed', $stats['failed']],
            ['Space saved on originals', $this->bytes($stats['saved'])],
        ]);

        if ($dryRun) {
            $this->info('Dry run: nothing was changed.');
        }

        return $stats['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }

    protected function optimize(Media $media, MediaCompressor $compressor, bool $dryRun, bool $skipCompression, array &$stats): void
    {
        $disk = Storage::disk($media->disk);
        $path = $media->getPathRelativeToRoot();

        if (! $disk->exists($path)) {
            $stats['missing']++;

            return;
        }

        $stats['processed']++;
        $renamed = false;

        // 1. originals
        if (! $skipCompression && ($result = $compressor->compressToTemp($media->disk, $path))) {
            $stats['compressed']++;
            $stats['saved'] += $result['original_size'] - $result['size'];

            $converted = $result['mime'] === 'image/jpeg' && $result['original_mime'] === 'image/png';
            $converted && $stats['converted']++;

            if ($dryRun) {
                @unlink($result['file']);
            } else {
                $newName = $converted ? preg_replace('/\.[^.]+$/', '', $media->file_name).'.jpg' : $media->file_name;
                $newPath = dirname($path).'/'.$newName;

                $stream = fopen($result['file'], 'rb');
                $disk->writeStream($newPath, $stream);
                is_resource($stream) && fclose($stream);
                @unlink($result['file']);

                if ($newPath !== $path) {
                    $disk->delete($path);
                    $renamed = true;
                }

                $media->forceFill([
                    'file_name' => $newName,
                    'mime_type' => $result['mime'],
                    'size' => $disk->size($newPath),
                ])->saveQuietly();
            }
        }

        // 2. obsolete conversions
        $generator = PathGeneratorFactory::create($media);
        $conversionsDisk = Storage::disk($media->conversions_disk ?: $media->disk);
        $conversionsPath = $generator->getPathForConversions($media);
        $responsivePath = $generator->getPathForResponsiveImages($media);

        $obsolete = collect($conversionsDisk->exists($conversionsPath) ? $conversionsDisk->files($conversionsPath) : [])
            ->filter(fn (string $file): bool => $renamed || preg_match(self::OBSOLETE, $file))
            ->values();

        $responsiveFiles = $conversionsDisk->exists($responsivePath) ? $conversionsDisk->files($responsivePath) : [];

        $stats['files_removed'] += $obsolete->count() + count($responsiveFiles);

        if ($dryRun) {
            return;
        }

        $obsolete->each(fn (string $file) => $conversionsDisk->delete($file));
        $conversionsDisk->deleteDirectory($responsivePath);

        $generated = $renamed ? [] : collect($media->generated_conversions ?? [])->only('thumb')->all();

        $media->forceFill(['generated_conversions' => $generated, 'responsive_images' => []])->saveQuietly();

        // 3. thumb (new name after a rename, or if it was never generated)
        if ($renamed || ! ($generated['thumb'] ?? false)) {
            app(FileManipulator::class)->createDerivedFiles($media->refresh(), ['thumb'], false, false, false);
        }
    }

    protected function bytes(int $bytes): string
    {
        return round($bytes / 1048576, 2).' MB';
    }
}
