<x-filament-panels::page>
    @php
        $breadcrumbs = $this->getBreadcrumbFolders();
        $folders = $this->getFolders();
        $items = $this->getItems();
        $sections = $this->getItemSections($items);
        $selectedItem = $this->getSelectedItem();
        $dragAndDrop = (bool) config('filament-media-library.drag_and_drop', true);
    @endphp

    <div
        x-data="{ drag: null, over: null, dnd: @js($dragAndDrop) }"
        class="flex flex-col gap-6 lg:h-[calc(100dvh-13rem)] lg:min-h-[28rem] lg:-m-1 lg:flex-row lg:items-stretch lg:overflow-hidden lg:p-1"
    >
        <div class="flex min-w-0 flex-1 flex-col lg:min-h-0">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <nav class="flex flex-wrap items-center gap-x-1 gap-y-1 text-sm">
                    <button
                        type="button"
                        wire:click="openFolder(null)"
                        x-on:dragover.prevent="if (drag && !(drag.type === 'folder' && drag.id === null)) { over = 'root' }"
x-on:dragleave="if (over === 'root') over = null"
x-on:drop.prevent="if (drag && over === 'root') { $wire.moveByDrop(drag.type, drag.id, null) }; drag = null; over = null"
                        x-bind:class="over === 'root' && 'bg-primary-500/20 ring-2 ring-primary-500'"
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
                            x-on:dragover.prevent="if (drag && !(drag.type === 'folder' && drag.id === {{ $crumb->id }})) { over = 'crumb-{{ $crumb->id }}' }"
x-on:dragleave="if (over === 'crumb-{{ $crumb->id }}') over = null"
x-on:drop.prevent="if (drag && over === 'crumb-{{ $crumb->id }}') { $wire.moveByDrop(drag.type, drag.id, {{ $crumb->id }}) }; drag = null; over = null"
                            x-bind:class="over === 'crumb-{{ $crumb->id }}' && 'bg-primary-500/20 ring-2 ring-primary-500'"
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

                    <x-filament::input.wrapper>
                        <x-filament::input.select wire:model.live="sort">
                            <option value="newest">{{ ucfirst(__('newest first')) }}</option>
                            <option value="oldest">{{ ucfirst(__('oldest first')) }}</option>
                            <option value="name_asc">{{ ucfirst(__('name (a-z)')) }}</option>
                            <option value="name_desc">{{ ucfirst(__('name (z-a)')) }}</option>
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                </div>
            </div>

            <div class="mt-6 space-y-8 lg:min-h-0 lg:flex-1 lg:overflow-y-auto lg:overscroll-contain lg:pb-4 lg:pe-2">
                @if ($folders->isNotEmpty())
                    <div class="grid gap-4 grid-cols-[repeat(auto-fill,minmax(135px,135px))]">
                        @foreach ($folders as $folder)
                            <div
                                wire:key="folder-{{ $folder->id }}"
                                x-bind:draggable="dnd"
                                x-on:dragstart="if (!dnd) return; drag = { type: 'folder', id: {{ $folder->id }} }; $event.dataTransfer.effectAllowed = 'move'; $event.dataTransfer.setData('text/plain', 'folder:{{ $folder->id }}')"
                                x-on:dragend="drag = null; over = null"
                                x-bind:class="drag && drag.type === 'folder' && drag.id === {{ $folder->id }} && 'opacity-40'"
                                class="flex flex-col items-start gap-1 transition-opacity duration-150"
                            >
                                <div
                                    x-on:dragover.prevent="if (drag && !(drag.type === 'folder' && drag.id === {{ $folder->id }})) { over = 'folder-{{ $folder->id }}' }"
                                    x-on:dragleave="if (over === 'folder-{{ $folder->id }}') over = null"
                                    x-on:drop.prevent="if (drag && over === 'folder-{{ $folder->id }}') { $wire.moveByDrop(drag.type, drag.id, {{ $folder->id }}) }; drag = null; over = null"
                                    x-bind:class="over === 'folder-{{ $folder->id }}' && 'bg-primary-500/20 ring-2 ring-primary-500'"
                                    class="relative flex aspect-square w-full items-center justify-center rounded-lg bg-primary-500/10 transition duration-150 dark:bg-white/5"
                                >
                                    <button
                                        type="button"
                                        wire:click="openFolder({{ $folder->id }})"
                                        class="absolute inset-0 flex items-center justify-center"
                                    >
                                        <x-heroicon-s-folder class="h-14 w-14 text-primary-500" />
                                    </button>

                                    <div class="absolute end-1.5 top-1.5">
                                        <x-filament::dropdown placement="bottom-end">
                                            <x-slot name="trigger">
                                                <x-filament::icon-button
                                                    icon="heroicon-m-ellipsis-vertical"
                                                    :label="ucfirst(__('options'))"
                                                    size="sm"
                                                />
                                            </x-slot>

                                            <x-filament::dropdown.list>
                                                <x-filament::dropdown.list.item
                                                    icon="heroicon-m-pencil-square"
                                                    wire:click="mountAction('editFolder', { folder: {{ $folder->id }} })"
                                                >
                                                    {{ ucfirst(__('rename')) }}
                                                </x-filament::dropdown.list.item>

                                                <x-filament::dropdown.list.item
                                                    icon="heroicon-m-arrows-right-left"
                                                    wire:click="mountAction('moveFolder', { folder: {{ $folder->id }} })"
                                                >
                                                    {{ ucfirst(__('move folder')) }}
                                                </x-filament::dropdown.list.item>

                                                <x-filament::dropdown.list.item
                                                    icon="heroicon-m-trash"
                                                    color="danger"
                                                    wire:click="mountAction('deleteFolder', { folder: {{ $folder->id }} })"
                                                >
                                                    {{ ucfirst(__('delete')) }}
                                                </x-filament::dropdown.list.item>
                                            </x-filament::dropdown.list>
                                        </x-filament::dropdown>
                                    </div>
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
                            </div>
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
                                    @endphp

                                    <div
                                        wire:key="item-{{ $item->id }}"
                                        x-bind:draggable="dnd"
                                        x-on:dragstart="if (!dnd) return; drag = { type: 'item', id: {{ $item->id }} }; $event.dataTransfer.effectAllowed = 'move'; $event.dataTransfer.setData('text/plain', 'item:{{ $item->id }}')"
                                        x-on:dragend="drag = null; over = null"
                                        x-bind:class="drag && drag.type === 'item' && drag.id === {{ $item->id }} && 'opacity-40'"
                                        class="transition-opacity duration-150"
                                    >
                                    <button
                                        type="button"
                                        wire:click="selectItem({{ $item->id }})"
                                        class="flex w-full flex-col items-start gap-1 text-start"
                                    >
                                        <div
                                            @class([
                                                'flex aspect-square w-full items-center justify-center overflow-hidden rounded-lg bg-gray-50 dark:bg-white/5',
                                                'ring-2 ring-primary-500' => $selectedItem?->id === $item->id,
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
                                    </div>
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
                @endif
            </div>
        </div>

        @if ($selectedItem)
            @php
                $selectedThumb = $selectedItem->getFirstMediaUrl('library', 'thumb');
                $selectedMedia = $selectedItem->getFirstMedia('library');
                $pageCount = $this->getPdfPageCount($selectedItem);
            @endphp

            <aside
                wire:key="item-details-{{ $selectedItem->id }}"
                class="flex w-full shrink-0 flex-col gap-4 rounded-xl bg-[#27272a] p-4 lg:h-full lg:w-80 lg:overflow-y-auto lg:overscroll-contain"
            >
                <div class="relative aspect-[4/3] w-full overflow-hidden rounded-lg bg-[#3f3f46]">
                    <div class="relative h-full w-full">
                        @if ($selectedThumb)
                            <img
                                src="{{ $selectedThumb }}"
                                alt="{{ $selectedItem->alt_text }}"
                                class="block h-full w-full object-cover"
                            />
                        @elseif ($selectedMedia?->mime_type === 'application/pdf')
                            @include('filament-media-library::pages.partials.pdf-preview', ['big' => true])
                        @else
                            <div class="flex h-full w-full items-center justify-center">
                                <x-heroicon-o-document class="h-16 w-16 text-gray-300" />
                            </div>
                        @endif

                        <button
                            type="button"
                            wire:click="mountAction('regenerateItem', { item: {{ $selectedItem->id }} })"
                            title="{{ ucfirst(__('regenerate')) }}"
                            class="absolute end-1.5 top-1.5 flex h-8 w-8 items-center justify-center rounded-full bg-[#3f3f46]/90 text-white backdrop-blur hover:opacity-80"
                        >
                            <x-heroicon-m-arrow-path class="h-4 w-4" />
                        </button>

                        <button
                            type="button"
                            wire:click="closeItem"
                            title="{{ ucfirst(__('close')) }}"
                            class="absolute start-1.5 top-1.5 flex h-8 w-8 items-center justify-center rounded-full bg-[#3f3f46]/90 text-white backdrop-blur hover:opacity-80"
                        >
                            <x-heroicon-m-x-mark class="h-4 w-4" />
                        </button>
                    </div>
                </div>

                <div>
                    <p class="truncate font-medium text-white">
                        {{ $selectedItem->caption ?: $selectedItem->fileName }}
                    </p>
                    <p class="text-sm text-gray-400">
                        {{ $selectedMedia?->human_readable_size }}
                    </p>
                </div>

                <div>
                    <p class="mb-1.5 text-sm font-semibold uppercase tracking-wide text-white">
                        {{ __('information') }}
                    </p>

                    <dl class="space-y-1.5 text-sm">
                        <div class="flex items-center justify-between gap-2">
                            <dt class="text-gray-400">{{ ucfirst(__('uploaded by')) }}</dt>
                            <dd class="font-medium text-white">{{ $selectedItem->user?->name ?? '—' }}</dd>
                        </div>

                        <div class="flex items-center justify-between gap-2">
                            <dt class="text-gray-400">{{ ucfirst(__('uploaded at')) }}</dt>
                            <dd class="font-medium text-white">{{ $selectedItem->created_at?->format('d/m/Y') }}</dd>
                        </div>

                        <div class="flex items-center justify-between gap-2">
                            <dt class="text-gray-400">{{ ucfirst(__('size')) }}</dt>
                            <dd class="font-medium text-white">
                                @if ($pageCount)
                                    {{ $pageCount }} {{ $pageCount === 1 ? __('page') : __('pages') }}
                                @else
                                    {{ $selectedMedia?->human_readable_size }}
                                @endif
                            </dd>
                        </div>
                    </dl>
                </div>

                <div class="space-y-2">
                    <button
                        type="button"
                        wire:click="mountAction('editItem', { item: {{ $selectedItem->id }} })"
                        title="{{ ucfirst(__('edit information')) }}"
                        class="flex w-full items-center justify-between gap-3 rounded-xl bg-white/5 px-3 py-2.5 text-start transition duration-150 hover:bg-white/10 active:scale-[0.99] motion-reduce:transition-none"
                    >
                        <span class="min-w-0">
                            <span class="block text-sm font-semibold text-white">{{ ucfirst(__('edit')) }}</span>
                            <span class="block truncate text-xs text-gray-400">{{ ucfirst(__('add information to this file')) }}</span>
                        </span>
                        <x-heroicon-m-pencil-square class="h-4 w-4 shrink-0 text-gray-400" />
                    </button>

                    <button
                        type="button"
                        wire:click="mountAction('moveItem', { item: {{ $selectedItem->id }} })"
                        title="{{ ucfirst(__('move file')) }}"
                        class="flex w-full items-center justify-between gap-3 rounded-xl bg-white/5 px-3 py-2.5 text-start transition duration-150 hover:bg-white/10 active:scale-[0.99] motion-reduce:transition-none"
                    >
                        <span class="min-w-0">
                            <span class="block text-sm font-semibold text-white">{{ ucfirst(__('move file to')) }}</span>
                            <span class="block truncate text-xs text-gray-400">{{ ucfirst(__('currently in')) }} {{ $selectedItem->folder?->name ?? ucfirst(__('root folder')) }}</span>
                        </span>
                        <x-heroicon-m-arrows-right-left class="h-4 w-4 shrink-0 text-gray-400" />
                    </button>
                </div>


                <div class="mt-auto">
                    <div class="flex items-center gap-2">
                        <x-filament::button
                            tag="a"
                            href="{{ $selectedItem->getUrl() }}"
                            target="_blank"
                            color="info"
                            class="flex-1 justify-center"
                        >
                            {{ ucfirst(__('view')) }}
                        </x-filament::button>

                        <x-filament::button
                            wire:click="mountAction('deleteItem', { item: {{ $selectedItem->id }} })"
                            class="flex-1 justify-center"
                            style="background-color: #3f3f46 !important; border-color: #3f3f46 !important; color: #fff !important;"
                        >
                            {{ ucfirst(__('remove')) }}
                        </x-filament::button>
                    </div>
                </div>
            </aside>
        @endif
    </div>
</x-filament-panels::page>
