<?php

namespace Immera\FilamentMediaLibrary\Livewire;

use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Immera\FilamentMediaLibrary\Concerns\SearchesAcrossFolders;
use Immera\FilamentMediaLibrary\Models\MediaLibraryFolder;
use Immera\FilamentMediaLibrary\Models\MediaLibraryItem;
use Immera\FilamentMediaLibrary\Pages\MediaLibrary;
use Immera\FilamentMediaLibrary\Support\MediaCompressor;
use Immera\FilamentMediaLibrary\Support\UploadGuard;
use Livewire\Attributes\Locked;
use Livewire\Component;

class MediaPickerBrowser extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;
    use SearchesAcrossFolders;

    protected const LAST_FOLDER_SESSION_KEY = 'filament-media-library.picker.last-folder-id';

    public ?int $folderId = null;
    public string $search = '';
    // Locked: these are set by the server in mount() and must not be editable from the browser
    // (a tampered $acceptedFileTypes would widen the upload validation).
    #[Locked]
    public bool $multiple = false;

    /** @var array<string> */
    #[Locked]
    public array $acceptedFileTypes = [];

    /** @var array<int> */
    public array $selected = [];

    #[Locked]
    public string $statePath = '';

    /**
     * @param  array<string>  $acceptedFileTypes
     * @param  array<int>  $initialSelection
     */
    public function mount(bool $multiple = false, array $acceptedFileTypes = [], array $initialSelection = [], string $statePath = ''): void
    {
        $this->multiple = $multiple;
        $this->acceptedFileTypes = $acceptedFileTypes;
        $this->selected = $initialSelection;
        $this->statePath = $statePath;
        $this->folderId = $this->getLastOpenedFolderId();
    }

    public function openFolder(?int $folderId): void
    {
        $this->folderId = $folderId;

        session()->put(static::LAST_FOLDER_SESSION_KEY, $folderId);
    }

    protected function getLastOpenedFolderId(): ?int
    {
        $folderId = session()->get(static::LAST_FOLDER_SESSION_KEY);

        if (! $folderId || ! MediaLibraryFolder::query()->whereKey($folderId)->exists()) {
            return null;
        }

        return (int) $folderId;
    }

    public function toggleSelect(int $itemId): void
    {
        if ($this->multiple) {
            $this->selected = in_array($itemId, $this->selected, true)
                ? array_values(array_diff($this->selected, [$itemId]))
                : [...$this->selected, $itemId];

            return;
        }

        $this->selected = in_array($itemId, $this->selected, true) ? [] : [$itemId];
    }

    public function confirm(): void
    {
        $value = $this->multiple ? $this->selected : ($this->selected[0] ?? null);

        $this->dispatch('media-picker-confirmed', statePath: $this->statePath, value: $value);
    }

    public function close(): void
    {
        $this->dispatch('media-picker-closed', statePath: $this->statePath);
    }

    public function getCurrentFolder(): ?MediaLibraryFolder
    {
        return $this->folderId ? MediaLibraryFolder::find($this->folderId) : null;
    }

    /**
     * @return Collection<int, MediaLibraryFolder>
     */
    public function getBreadcrumbFolders(): Collection
    {
        $breadcrumbs = new Collection;
        $folder = $this->getCurrentFolder();

        while ($folder) {
            $breadcrumbs->prepend($folder);
            $folder = $folder->parent;
        }

        return $breadcrumbs;
    }

    /**
     * @return Collection<int, MediaLibraryFolder>
     */
    public function getFolders(): Collection
    {
        return MediaLibraryFolder::query()
            ->when(! $this->searchesEverywhere(), fn ($query) => $query->where('parent_id', $this->folderId))
            ->when(filled($this->search), fn ($query) => $query->where('name', 'like', "%{$this->search}%"))
            ->withCount(['children', 'items'])
            ->orderBy('name')
            ->get();
    }

    /**
     * @return Collection<int, MediaLibraryItem>
     */
    public function getItems(): Collection
    {
        return MediaLibraryItem::query()
            ->when(! $this->searchesEverywhere(), fn ($query) => $query->where('folder_id', $this->folderId))
            ->when(filled($this->search), fn ($query) => $query->where(function ($query) {
                $query->where('caption', 'like', "%{$this->search}%")
                    ->orWhereHas('media', fn ($media) => $media->where('file_name', 'like', "%{$this->search}%"));
            }))
            ->when(filled($this->acceptedFileTypes), fn ($query) => $query->whereHas(
                'media',
                fn ($media) => $media->where(function ($media) {
                    foreach ($this->acceptedFileTypes as $type) {
                        $media->orWhere('mime_type', 'like', str_replace('*', '%', $type));
                    }
                })
            ))
            ->with(['media', 'tags', 'folder'])
            ->latest()
            ->get();
    }

    /**
     * Fall back to the media library's defaults so the picker never accepts
     * file types that the main media library upload would reject.
     *
     * @return array<string>
     */
    protected function getUploadAcceptedFileTypes(): array
    {
        if (filled($this->acceptedFileTypes)) {
            return $this->acceptedFileTypes;
        }

        return app(MediaLibrary::class)->getAcceptedFileTypes();
    }

    public function uploadAction(): Action
    {
        return Action::make('upload')
            ->label(__('Upload'))
            ->icon('heroicon-o-arrow-up-tray')
            ->schema([
                FileUpload::make('files')
                    ->label(__('file'))
                    ->multiple()
                    ->acceptedFileTypes($this->getUploadAcceptedFileTypes())
                    ->disk('public')
                    ->directory('media-library-uploads')
                    ->storeFileNamesIn('file_names')
                    ->required(),
                Hidden::make('file_names'),
            ])
            ->action(function (array $data): void {
                $newIds = [];
                $originalNames = (array) ($data['file_names'] ?? []);

                $guard = app(UploadGuard::class);
                $rejected = 0;

                foreach ((array) $data['files'] as $path) {
                    if (! $guard->check('public', $path)) {
                        $rejected++;

                        continue;
                    }

                    $item = MediaLibraryItem::create([
                        'uploaded_by_user_id' => auth()->id(),
                        'folder_id' => $this->folderId,
                    ]);

                    $compressor = app(MediaCompressor::class);
                    $originalPath = $path;
                    $path = $compressor->compress('public', $path);

                    $media = $item->addMediaFromDisk($path, 'public');

                    if ($originalName = $originalNames[$originalPath] ?? null) {
                        $originalName = $compressor->matchExtension($originalName, $path);

                        $media->usingFileName($originalName)
                            ->usingName(pathinfo($originalName, PATHINFO_FILENAME));
                    }

                    $media->toMediaCollection('library');
                    $newIds[] = $item->getKey();
                }

                if ($rejected > 0) {
                    Notification::make()
                        ->danger()
                        ->title(ucfirst(__('some files were rejected because their type is not allowed')))
                        ->send();
                }

                if ($newIds === []) {
                    return;
                }

                if ($this->multiple) {
                    $this->selected = [...$this->selected, ...$newIds];

                    return;
                }

                $this->selected = [$newIds[0]];
            });
    }

    public function newFolderAction(): Action
    {
        return Action::make('newFolder')
            ->label(ucfirst(__('new folder')))
            ->icon('heroicon-o-folder-plus')
            ->schema([
                TextInput::make('name')
                    ->label(ucfirst(__('name')))
                    ->required(),
            ])
            ->action(function (array $data): void {
                MediaLibraryFolder::create([
                    'name' => $data['name'],
                    'parent_id' => $this->folderId,
                ]);
            });
    }

    public function render(): View
    {
        return view('filament-media-library::livewire.media-picker-browser');
    }
}
