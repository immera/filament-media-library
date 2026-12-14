<div>
    @php
        $breadcrumbs = $this->getBreadcrumbFolders();
        $folders = $this->getFolders();
        $items = $this->getItems();
        $sections = $this->getItemSections($items);
    @endphp

    <div class="flex flex-wrap items-center justify-between gap-3">
        <nav class="flex flex-wrap items-center gap-x-1 gap-y-1 text-sm">
            <button
                type="button"
                wire:click="openFolder(null)"
                @class([
                    'flex items-center gap-1 rounded-md px-2 py-1 font-medium hover:bg-gray-100 dark:hover:bg-white/5',
                    'text-gray-950 dark:text-white' => $breadcrumbs->isEmpty(),
                    'text-gray-500 dark:text-gray-400' => $breadcrumbs->isNotEmpty(),
                ])
            >
                <x-heroicon-o-home class="h-4 w-4" />
                {{ ucfirst(__('media')) }}
            </button>

            @foreach ($breadcrumbs as $crumb)
                <x-heroicon-m-chevron-right class="h-4 w-4 shrink-0 text-gray-400" />

                <button
                    type="button"
                    wire:click="openFolder({{ $crumb->id }})"
                    @class([
                        'rounded-md px-2 py-1 font-medium hover:bg-gray-100 dark:hover:bg-white/5',
                        'text-gray-950 dark:text-white' => $loop->last,
                        'text-gray-500 dark:text-gray-400' => ! $loop->last,
                    ])
                >
                    {{ $crumb->name }}
                </button>
            @endforeach
        </nav>

        <div class="flex items-center gap-2">
            <div
                role="search"
                class="group relative w-72 transition-[width] duration-200 ease-out focus-within:w-96 motion-reduce:transition-none"
            >
                <x-heroicon-m-magnifying-glass
                    class="pointer-events-none absolute start-3 top-1/2 h-4 w-4 -translate-y-1/2 text-gray-400 transition-colors duration-200 group-focus-within:text-primary-500"
                />

                <input
                    type="text"
                    wire:model.live.debounce.300ms="search"
                    x-on:keydown.escape="$wire.set('search', '')"
                    placeholder="{{ __('Enter a term to search') }}"
                    aria-label="{{ __('Enter a term to search') }}"
                    autocomplete="off"
                    spellcheck="false"
                    class="h-9 w-full rounded-lg border-0 bg-gray-950/5 pe-9 ps-9 text-sm text-gray-950 outline-none ring-1 ring-transparent transition duration-200 placeholder:text-gray-500 hover:bg-gray-950/10 focus:bg-white focus:ring-2 focus:ring-primary-500/70 motion-reduce:transition-none dark:bg-white/10 dark:text-white dark:placeholder:text-gray-400 dark:hover:bg-white/15 dark:focus:bg-white/5"
                />

                @if (filled($search))
                    <button
                        type="button"
                        wire:click="$set('search', '')"
                        aria-label="{{ __('Clear search') }}"
                        class="absolute end-2 top-1/2 flex h-5 w-5 -translate-y-1/2 items-center justify-center rounded-full text-gray-400 transition-colors hover:text-gray-600 dark:hover:text-gray-200"
                    >
                        <x-heroicon-m-x-circle class="h-4 w-4" />
                    </button>
                @endif
            </div>

            @if ($this->resultsSpanFolders($items))
                <button
                    type="button"
                    wire:click="$toggle('groupByFolder')"
                    aria-pressed="{{ $this->groupByFolder ? 'true' : 'false' }}"
                    @class([
                        'flex h-9 shrink-0 cursor-pointer items-center gap-2 whitespace-nowrap rounded-lg px-3 text-sm font-medium ring-1 transition',
                        'bg-primary-50 text-primary-700 ring-primary-600/30 dark:bg-primary-500/10 dark:text-primary-300 dark:ring-primary-400/30' => $this->groupByFolder,
                        'bg-white text-gray-700 ring-gray-950/10 hover:bg-gray-50 dark:bg-white/5 dark:text-gray-300 dark:ring-white/20 dark:hover:bg-white/10' => ! $this->groupByFolder,
                    ])
                >
                    <x-heroicon-m-rectangle-group class="h-4 w-4 shrink-0" />
                    <span>{{ __('Group by folder') }}</span>
                </button>
            @endif

            <x-filament::button
                type="button"
                color="gray"
                icon="heroicon-o-folder-plus"
                wire:click="mountAction('newFolder')"
            >
                {{ ucfirst(__('new folder')) }}
            </x-filament::button>

            <x-filament::button
                type="button"
                icon="heroicon-o-arrow-up-tray"
                wire:click="mountAction('upload')"
            >
                {{ ucfirst(__('upload')) }}
            </x-filament::button>
        </div>
    </div>

    <div class="mt-4 max-h-[28rem] space-y-6 overflow-y-auto">
        @if ($folders->isNotEmpty())
            <div class="grid gap-4 grid-cols-[repeat(auto-fill,minmax(135px,135px))]">
                @foreach ($folders as $folder)
                    <button
                        type="button"
                        wire:key="folder-{{ $folder->id }}"
                        wire:click="openFolder({{ $folder->id }})"
                        class="flex flex-col items-start gap-1 text-start"
                    >
                        <div class="flex aspect-square w-full items-center justify-center rounded-lg bg-primary-500/10 dark:bg-white/5">
                            <x-heroicon-s-folder class="h-14 w-14 text-primary-500" />
                        </div>

                        <p class="w-full truncate text-sm font-medium text-gray-950 dark:text-white">
                            {{ $folder->name }}
                        </p>


                        <p class="text-xs text-gray-500 dark:text-gray-400">
                            @if (($folder->children_count + $folder->items_count) === 0)
                                {{ ucfirst(__('this folder is empty')) }}
                            @else
                                {{ $folder->children_count + $folder->items_count }} {{ __('items') }}
                            @endif
                        </p>
                    </button>
                @endforeach
            </div>
        @endif

        @foreach ($sections as $section)
            <section wire:key="section-{{ $loop->index }}-{{ $section['title'] }}" class="space-y-3">
                @if ($section['title'] !== null)
                    <div class="space-y-3 pt-2">
                        <hr class="border-gray-200 dark:border-white/10" />
                        <div class="flex items-center gap-2">
                            <x-heroicon-m-folder class="h-4 w-4 shrink-0 text-gray-400" />
                            <h3 class="truncate text-sm font-semibold text-gray-950 dark:text-white">{{ $section['title'] }}</h3>
                            <span class="text-xs text-gray-500 dark:text-gray-400">{{ $section['count'] }}</span>
                        </div>
                    </div>
                @endif

                <div class="grid gap-4 grid-cols-[repeat(auto-fill,minmax(135px,135px))]">
                    @foreach ($section['items'] as $item)
                            @php
                                $thumb = $item->getFirstMediaUrl('library', 'thumb');
                                $mimeType = $item->getFirstMedia('library')?->mime_type;
                                $isSelected = in_array($item->id, $selected, true);
                            @endphp

                            <button
                                type="button"
                                wire:key="item-{{ $item->id }}"
                                wire:click="toggleSelect({{ $item->id }})"
                                class="flex flex-col items-start gap-1 text-start"
                            >
                                <div
                                    @class([
                                        'relative flex aspect-square w-full items-center justify-center overflow-hidden rounded-lg bg-gray-50 dark:bg-white/5',
                                        'ring-2 ring-primary-500' => $isSelected,
                                    ])
                                >
                                    @if ($thumb)
                                        <img
                                            src="{{ $thumb }}"
                                            alt="{{ $item->alt_text }}"
                                            class="h-full w-full object-cover"
                                        />
                                    @elseif ($mimeType === 'application/pdf')
                                        @include('filament-media-library::pages.partials.pdf-preview', ['big' => false])
                                    @else
                                        <x-heroicon-o-document class="h-10 w-10 text-gray-400" />
                                    @endif

                                    @if ($isSelected)
                                        <div class="absolute end-1.5 top-1.5 flex h-5 w-5 items-center justify-center rounded-full bg-primary-500 text-white">
                                            <x-heroicon-m-check class="h-3.5 w-3.5" />
                                        </div>
                                    @endif
                                </div>

                                @php
                                $folderPrefix = $this->folderPrefix($item);
                                @endphp
                                <p
                                    class="w-full truncate text-sm font-medium text-gray-950 dark:text-white"
                                    title="{{ $item->caption ?: $item->fileName }}"
                                >
                                    {{ $item->caption ?: $item->fileName }}
                                </p>

                                @if ($folderPrefix)
                                    <p class="w-full truncate text-xs text-gray-500 dark:text-gray-400" title="{{ $item->folder->path() }}">
                                        {{ $folderPrefix }}
                                    </p>
                                @endif


                                <p class="text-xs text-gray-500 dark:text-gray-400">
                                    {{ $item->getFirstMedia('library')?->human_readable_size }}
                                </p>
                            </button>
                    @endforeach
                </div>
            </section>
        @endforeach

        @if ($folders->isEmpty() && $items->isEmpty())
            <div class="flex flex-col items-center justify-center gap-2 rounded-xl border border-dashed border-gray-300 py-16 dark:border-white/10">
                <x-heroicon-o-photo class="h-12 w-12 text-gray-400" />
                <p class="text-sm text-gray-500 dark:text-gray-400">
                    {{ ucfirst(__('this folder is empty')) }}
                </p>
            </div>
        @elseif ($folders->isNotEmpty() && $items->isEmpty() && filled($acceptedFileTypes))
            <p class="text-sm text-gray-500 dark:text-gray-400">
                {{ ucfirst(__('no matching files in this folder, check the folders above')) }}
            </p>
        @endif
    </div>

    <div class="mt-4 flex items-center justify-between border-t border-gray-200 pt-4 dark:border-white/10">
        <p class="text-sm text-gray-500 dark:text-gray-400">
            {{ count($selected) }} {{ __('selected') }}
        </p>

        <div class="flex items-center gap-2">
            <x-filament::button type="button" color="gray" wire:click="close">
                {{ ucfirst(__('close')) }}
            </x-filament::button>

            <x-filament::button type="button" wire:click="confirm">
                {{ ucfirst(__('update')) }}
            </x-filament::button>
        </div>
    </div>

    <x-filament-actions::modals />
</div>
