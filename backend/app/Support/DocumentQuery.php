<?php

namespace App\Support;

use App\Models\Document;
use App\Models\DocumentVersion;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Document listing and search (tracker-2-phase4-directories, requirement 7). The visibility filter is part of
 * the query, so paging and counts only ever see documents the user may view.
 */
class DocumentQuery
{
    public function __construct(private readonly DirectoryAccess $access) {}

    /**
     * @param  array<string, mixed>  $filters  validated filters of SearchDocumentsRequest
     * @return Builder<Document>
     */
    public function build(User $user, array $filters = []): Builder
    {
        $visible = $this->access->visibleFolderIds($user);
        if (isset($filters['folder_id'])) {
            $scope = ! empty($filters['recursive']) ? $this->access->subtreeIds((int) $filters['folder_id']) : [(int) $filters['folder_id']];
            $visible = array_values(array_intersect($visible, $scope));
        }

        $query = Document::query()->whereIn('folder_id', $visible)->with(['currentVersion.uploader:id,name', 'tags']);

        $term = trim((string) ($filters['q'] ?? ''));
        if ($term !== '') {
            $like = NameRules::likeTerm($term);
            $query->where(fn (Builder $q) => $q->whereRaw("LOWER(documents.name) LIKE ? ESCAPE '!'", [$like])
                ->orWhereRaw("LOWER(documents.description) LIKE ? ESCAPE '!'", [$like])
                ->orWhereHas('tags', fn (Builder $t) => $t->whereRaw("LOWER(tag) LIKE ? ESCAPE '!'", [$like])));
        }
        if (! empty($filters['tag'])) {
            $tag = mb_strtolower(trim((string) $filters['tag']));
            $query->whereHas('tags', fn (Builder $t) => $t->where('tag', $tag));
        }
        if (! empty($filters['type'])) {
            $mimes = (array) config("directories.type_groups.{$filters['type']}", []);
            $query->whereHas('currentVersion', fn (Builder $v) => $v->whereIn('mime', $mimes));
        }
        if (! empty($filters['uploaded_by'])) {
            $query->whereHas('currentVersion', fn (Builder $v) => $v->where('uploaded_by', (int) $filters['uploaded_by']));
        }
        if (! empty($filters['project_id'])) {
            $query->where('documents.project_id', (int) $filters['project_id']);
        }
        $tz = (string) config('app.display_timezone');
        if (! empty($filters['from'])) {
            $query->where('documents.updated_at', '>=', Carbon::parse($filters['from'], $tz)->startOfDay()->utc());
        }
        if (! empty($filters['to'])) {
            $query->where('documents.updated_at', '<=', Carbon::parse($filters['to'], $tz)->endOfDay()->utc());
        }

        $given = ($filters['direction'] ?? null) === 'desc' ? 'desc' : (($filters['direction'] ?? null) === 'asc' ? 'asc' : null);
        match ($filters['sort'] ?? 'updated_at') {
            'name' => $query->orderBy('documents.name_key', $given ?? 'asc'),
            'size' => $query->orderBy(DocumentVersion::select('size')->whereColumn('document_versions.id', 'documents.current_version_id'), $given ?? 'desc'),
            'type' => $query->orderBy(DocumentVersion::select('mime')->whereColumn('document_versions.id', 'documents.current_version_id'), $given ?? 'asc'),
            default => $query->orderBy('documents.updated_at', $given ?? 'desc'),
        };

        return $query->orderBy('documents.id');
    }
}
