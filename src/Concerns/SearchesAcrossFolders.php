<?php

namespace Immera\FilamentMediaLibrary\Concerns;

use Illuminate\Support\Collection;
use Immera\FilamentMediaLibrary\Models\MediaLibraryItem;

/**
 * Shared by the media library page and the picker: searching always looks in
 * every folder, and this decides how the results are laid out.
 */
trait SearchesAcrossFolders
{
    /** When searching everywhere: group the other folders' results under a heading per folder. */
    public bool $groupByFolder = true;

    /** A search always looks in every folder, not only the current one. */
    public function searchesEverywhere(): bool
    {
        return filled($this->search);
    }

    /**
     * Folder name shown before the file name ("Folder/name") when the results are a flat
     * list (grouping off), so you can tell where each file lives. Null when not applicable
     * or when the file is in the root.
     */
    public function folderPrefix(MediaLibraryItem $item): ?string
    {
        if (! $this->searchesEverywhere() || $this->groupByFolder || ! $item->folder) {
            return null;
        }

        return $item->folder->name;
    }

    /**
     * Whether the results come from more than one folder (only then is
     * grouping by folder worth offering).
     *
     * @param  Collection<int, MediaLibraryItem>  $items
     */
    public function resultsSpanFolders(Collection $items): bool
    {
        return $this->searchesEverywhere() && $items->pluck('folder_id')->unique()->count() > 1;
    }

    /**
     * Split the items into display sections: the current folder's items first
     * (no heading), then the rest, either under one heading per folder or as
     * one flat list.
     *
     * @param  Collection<int, MediaLibraryItem>  $items
     * @return array<int, array{title: string|null, count: int, items: Collection<int, MediaLibraryItem>}>
     */
    public function getItemSections(Collection $items): array
    {
        if (! $this->searchesEverywhere()) {
            return $items->isEmpty() ? [] : [['title' => null, 'count' => $items->count(), 'items' => $items]];
        }

        [$current, $others] = $items->partition(fn (MediaLibraryItem $item): bool => $item->folder_id === $this->folderId);

        if (! $this->groupByFolder) {
            // flat list: the current folder's items first, then everything else
            return [['title' => null, 'count' => $items->count(), 'items' => $current->concat($others)->values()]];
        }

        $sections = [];

        if ($current->isNotEmpty()) {
            $sections[] = ['title' => null, 'count' => $current->count(), 'items' => $current->values()];
        }

        if ($others->isEmpty()) {
            return $sections;
        }

        $others
            ->groupBy(fn (MediaLibraryItem $item): string => $item->folder?->path() ?? ucfirst(__('media')))
            ->sortKeys(SORT_NATURAL | SORT_FLAG_CASE)
            ->each(function (Collection $group, string $title) use (&$sections): void {
                $sections[] = ['title' => $title, 'count' => $group->count(), 'items' => $group->values()];
            });

        return $sections;
    }
}
