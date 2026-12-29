<?php

namespace App\Support;

use App\Http\Resources\DocumentResource;
use App\Models\Document;
use App\Models\Folder;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;

/**
 * Stores the files of one request and reports each one (tracker-2-phase4-directories, requirements 3.2, 3.3
 * and 3.6): a failing file never stops the others.
 */
class UploadBatch
{
    public function __construct(private readonly DocumentStore $store) {}

    /**
     * @param  array{project_id?: ?int, invoice_id?: ?int}  $meta
     * @return list<array<string, mixed>>
     */
    public function run(Request $request, Folder $folder, User $user, array $meta = []): array
    {
        $files = $request->file('files');
        $files = is_array($files) ? array_values($files) : [$files];
        $descriptions = array_values((array) $request->input('descriptions', []));
        $replace = $request->boolean('replace');
        $limit = (int) config('directories.max_batch');
        $results = [];

        foreach ($files as $i => $file) {
            $name = $file instanceof UploadedFile ? NameRules::sanitiseUpload($file->getClientOriginalName()) : 'file';
            if ($i >= $limit) {
                $results[] = ['name' => $name, 'ok' => false, 'status' => 422, 'error' => "At most {$limit} files can be uploaded at once."];

                continue;
            }
            try {
                if (! $file instanceof UploadedFile) {
                    throw new UploadRejected('The upload could not be read.');
                }
                $description = isset($descriptions[$i]) ? trim((string) $descriptions[$i]) : null;
                $version = $this->store->store($file, $folder, $user, null, $replace, $meta + ['description' => $description ?: null]);
                $document = Document::with(['currentVersion.uploader:id,name', 'tags'])->findOrFail($version->document_id);
                $results[] = ['name' => $name, 'ok' => true, 'status' => 201, 'document' => (new DocumentResource($document))->resolve($request)];
            } catch (UploadRejected $e) {
                $results[] = ['name' => $name, 'ok' => false, 'status' => $e->status, 'error' => $e->getMessage()];
            }
        }

        return $results;
    }
}
