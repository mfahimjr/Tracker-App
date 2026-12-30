<?php

namespace App\Support;

use App\Enums\AccessLevel;
use App\Models\Folder;
use App\Models\FolderGrant;
use App\Models\User;
use Illuminate\Http\Request;
use WeakReference;

/**
 * Single source of Effective_Access (tracker-2-phase4-directories, requirement 5). The folder map and the
 * user's grants are loaded once per HTTP request. The cache is tied to the Request object, so grants that
 * change are read again on the next request (requirement 5.5).
 */
class DirectoryAccess
{
    private ?WeakReference $cachedFor = null;

    /** @var array<int, array{parent_id: ?int, name: string, managers_only: bool, trashed: bool}> */
    private array $folders = [];

    /** @var array<int, array<int, AccessLevel>> folder id => user id => level, for the loaded users */
    private array $grants = [];

    /** @var array<int, bool> */
    private array $loadedUsers = [];

    /** @var array<string, ?AccessLevel> */
    private array $memo = [];

    /** Drops the cache after a change inside the same request (a new folder or grant). */
    public function refresh(): void
    {
        $this->cachedFor = null;
    }

    public function isManager(User $user): bool
    {
        return $user->hasAnyRole(['CEO', 'Admin']);
    }

    public function level(User $user, Folder|int $folder): ?AccessLevel
    {
        $this->load($user);
        $id = $folder instanceof Folder ? $folder->id : $folder;
        $key = $user->id.':'.$id;
        if (array_key_exists($key, $this->memo)) {
            return $this->memo[$key];
        }

        return $this->memo[$key] = $this->compute($user, $id);
    }

    /**
     * Ids of live folders the user may at least view.
     *
     * @return list<int>
     */
    public function visibleFolderIds(User $user): array
    {
        $this->load($user);
        $ids = [];
        foreach ($this->folders as $id => $row) {
            if (! $row['trashed'] && $this->level($user, $id) !== null) {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    /**
     * Folder and all its live descendants.
     *
     * @return list<int>
     */
    public function subtreeIds(Folder|int $folder): array
    {
        $this->load(null);
        $root = $folder instanceof Folder ? $folder->id : $folder;
        $out = [$root];
        for ($i = 0; $i < count($out); $i++) {
            foreach ($this->folders as $id => $row) {
                if ($row['parent_id'] === $out[$i] && ! in_array($id, $out, true)) {
                    $out[] = $id;
                }
            }
        }

        return $out;
    }

    /**
     * Names from the root to the folder.
     *
     * @return list<string>
     */
    public function path(Folder|int $folder): array
    {
        $this->load(null);
        $id = $folder instanceof Folder ? $folder->id : $folder;
        $names = [];
        for ($guard = 0; $id !== null && isset($this->folders[$id]) && $guard < 50; $guard++) {
            array_unshift($names, $this->folders[$id]['name']);
            $id = $this->folders[$id]['parent_id'];
        }

        return $names;
    }

    /** Level of the folder in the tree, the root being 1. */
    public function depth(Folder|int $folder): int
    {
        return count($this->path($folder));
    }

    /** Height of the deepest descendant of the folder, the folder itself being 1. */
    public function height(Folder|int $folder): int
    {
        $this->load(null);
        $id = $folder instanceof Folder ? $folder->id : $folder;
        $deepest = 1;
        foreach ($this->folders as $childId => $row) {
            if ($row['parent_id'] === $id && ! $row['trashed']) {
                $deepest = max($deepest, 1 + $this->height($childId));
            }
        }

        return $deepest;
    }

    /** True when the folder or an ancestor is flagged managers only. */
    public function isRestricted(Folder|int $folder): bool
    {
        $this->load(null);

        return $this->restrictedChain($folder instanceof Folder ? $folder->id : $folder);
    }

    /**
     * Grants that reach the folder from an ancestor, with the folder they come from.
     *
     * @return list<array{grant: FolderGrant, source_id: int}>
     */
    public function inheritedGrants(Folder $folder): array
    {
        $this->load(null);
        $ancestors = [];
        $id = $this->folders[$folder->id]['parent_id'] ?? $folder->parent_id;
        for ($guard = 0; $id !== null && isset($this->folders[$id]) && $guard < 50; $guard++) {
            $ancestors[] = $id;
            $id = $this->folders[$id]['parent_id'];
        }
        if ($ancestors === []) {
            return [];
        }

        return FolderGrant::query()->whereIn('folder_id', $ancestors)->get()
            ->sortBy(fn (FolderGrant $g) => array_search($g->folder_id, $ancestors, true))
            ->map(fn (FolderGrant $g) => ['grant' => $g, 'source_id' => $g->folder_id])->values()->all();
    }

    public function folderName(int $id): ?string
    {
        $this->load(null);

        return $this->folders[$id]['name'] ?? null;
    }

    private function compute(User $user, int $id): ?AccessLevel
    {
        if (! isset($this->folders[$id]) || $this->folders[$id]['trashed']) {
            return null;
        }
        if ($this->isManager($user)) {
            return AccessLevel::Manage;
        }
        if ($this->restrictedChain($id)) {
            return null;
        }
        $best = null;
        for ($guard = 0; $id !== null && isset($this->folders[$id]) && $guard < 50; $guard++) {
            if (isset($this->grants[$id][$user->id])) {
                $best = AccessLevel::highest($best, $this->grants[$id][$user->id]);
            }
            $id = $this->folders[$id]['parent_id'];
        }

        return $best;
    }

    private function restrictedChain(int $id): bool
    {
        for ($guard = 0; $id !== null && isset($this->folders[$id]) && $guard < 50; $guard++) {
            if ($this->folders[$id]['managers_only']) {
                return true;
            }
            $id = $this->folders[$id]['parent_id'];
        }

        return false;
    }

    private function load(?User $user): void
    {
        $request = request();
        if ($this->cachedFor?->get() !== $request) {
            $this->cachedFor = WeakReference::create($request);
            $this->folders = [];
            $this->grants = [];
            $this->loadedUsers = [];
            $this->memo = [];
        }
        if ($this->folders === []) {
            foreach (Folder::withTrashed()->get(['id', 'parent_id', 'name', 'managers_only', 'deleted_at']) as $row) {
                $this->folders[$row->id] = [
                    'parent_id' => $row->parent_id,
                    'name' => $row->name,
                    'managers_only' => (bool) $row->managers_only,
                    'trashed' => $row->deleted_at !== null,
                ];
            }
        }
        if ($user !== null && ! isset($this->loadedUsers[$user->id])) {
            $this->loadedUsers[$user->id] = true;
            $roles = $user->getRoleNames()->all();
            $grants = FolderGrant::query()
                ->where(fn ($q) => $q->where('user_id', $user->id)->orWhereIn('role', $roles === [] ? [''] : $roles))
                ->get();
            foreach ($grants as $grant) {
                $current = $this->grants[$grant->folder_id][$user->id] ?? null;
                $this->grants[$grant->folder_id][$user->id] = AccessLevel::highest($current, $grant->level);
            }
        }
    }
}
