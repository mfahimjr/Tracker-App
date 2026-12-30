<?php

namespace App\Support;

use App\Models\Document;
use App\Models\DocumentVersion;
use App\Models\Folder;
use App\Models\User;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;
use ZipArchive;

/**
 * Validates, scans and stores uploads (tracker-2-phase4-directories, requirements 3 and 4). Files get a
 * random ULID name under directories/{yyyy}/{mm}/ on the private disk. The client name is kept only in
 * the database.
 */
class DocumentStore
{
    public function __construct(private readonly FileScanner $scanner) {}

    public function disk(): Filesystem
    {
        return Storage::disk((string) config('directories.disk'));
    }

    /**
     * Stores the upload as a new Document, or as a new Version when `$into` is given, or when a Document of
     * the same name exists and `$replace` is true.
     *
     * @param  array{description?: ?string, project_id?: ?int, invoice_id?: ?int}  $meta
     *
     * @throws UploadRejected
     */
    public function store(UploadedFile $file, Folder $folder, User $user, ?Document $into = null, bool $replace = false, array $meta = []): DocumentVersion
    {
        [$name, $ext, $mime] = $this->validate($file);

        $threat = $this->scanner->scan((string) $file->getRealPath(), $name);
        if ($threat !== null) {
            activity('directories')->causedBy($user)->performedOn($folder)
                ->withProperties(['file' => $name, 'threat' => $threat])->event('threat')->log('upload rejected: threat found');
            throw new UploadRejected('The file was rejected by the security scan.');
        }

        $path = $this->write($file);

        try {
            $version = DB::transaction(function () use ($file, $folder, $user, $into, $replace, $meta, $name, $mime, $path) {
                $document = $into ? Document::query()->lockForUpdate()->find($into->id) : $this->findByName($folder, $name);
                if ($document !== null && $into === null && ! $replace) {
                    throw new UploadRejected("A file named \"{$document->name}\" already exists in this folder.", 409);
                }
                $created = $document === null;
                if ($created) {
                    $document = Document::create([
                        'folder_id' => $folder->id,
                        'name' => $name,
                        'description' => $meta['description'] ?? null,
                        'project_id' => $meta['project_id'] ?? null,
                        'invoice_id' => $meta['invoice_id'] ?? null,
                        'created_by' => $user->id,
                    ]);
                }
                $number = (int) DocumentVersion::where('document_id', $document->id)->max('number') + 1;
                $version = DocumentVersion::create([
                    'document_id' => $document->id,
                    'number' => $number,
                    'disk_path' => $path,
                    'size' => (int) $file->getSize(),
                    'mime' => $mime,
                    'sha256' => (string) hash_file('sha256', (string) $file->getRealPath()),
                    'uploaded_by' => $user->id,
                ]);
                $document->forceFill(['current_version_id' => $version->id])->save();
                $document->touch();
                activity('directories')->causedBy($user)->performedOn($document)
                    ->withProperties(['version' => $number, 'size' => $version->size])->event($created ? 'uploaded' : 'new version')
                    ->log($created ? 'file uploaded' : 'new version uploaded');

                return $version;
            });
        } catch (Throwable $e) {
            // The row never committed, so the file would be an orphan.
            $this->disk()->delete($path);
            throw $e;
        }

        $this->prune($version->document_id);

        return $version;
    }

    /**
     * New Version that copies an earlier one (requirement 4.2). The file is copied, so each Version owns
     * its stored file and pruning one cannot break another.
     */
    public function restore(Document $document, DocumentVersion $source, User $user): DocumentVersion
    {
        $path = $this->newPath();
        if (! $this->disk()->exists($source->disk_path) || ! $this->disk()->copy($source->disk_path, $path)) {
            throw new UploadRejected('The stored file for that version is missing.', 404);
        }

        try {
            $version = DB::transaction(function () use ($document, $source, $user, $path) {
                $locked = Document::query()->lockForUpdate()->findOrFail($document->id);
                $number = (int) DocumentVersion::where('document_id', $locked->id)->max('number') + 1;
                $version = DocumentVersion::create([
                    'document_id' => $locked->id,
                    'number' => $number,
                    'disk_path' => $path,
                    'size' => $source->size,
                    'mime' => $source->mime,
                    'sha256' => $source->sha256,
                    'uploaded_by' => $user->id,
                ]);
                $locked->forceFill(['current_version_id' => $version->id])->save();
                $locked->touch();
                activity('directories')->causedBy($user)->performedOn($locked)
                    ->withProperties(['version' => $number, 'restored_from' => $source->number])->event('version restored')
                    ->log('version restored');

                return $version;
            });
        } catch (Throwable $e) {
            $this->disk()->delete($path);
            throw $e;
        }

        $this->prune($document->id);

        return $version;
    }

    /** Keeps the latest N Versions and deletes the older rows and files (requirement 4.3). */
    public function prune(int $documentId): void
    {
        $keep = (int) config('directories.versions_keep');
        $old = DocumentVersion::where('document_id', $documentId)->orderByDesc('number')->get()->slice($keep);
        foreach ($old as $version) {
            $version->delete();
            $this->disk()->delete($version->disk_path);
        }
    }

    /**
     * @return array{0: string, 1: string, 2: string} sanitised name, extension and the mime to store
     *
     * @throws UploadRejected
     */
    public function validate(UploadedFile $file): array
    {
        if (! $file->isValid()) {
            throw new UploadRejected($file->getError() === UPLOAD_ERR_INI_SIZE || $file->getError() === UPLOAD_ERR_FORM_SIZE
                ? 'The file is larger than the server accepts.' : 'The upload failed. Try again.');
        }
        $name = NameRules::sanitiseUpload($file->getClientOriginalName());
        $ext = mb_strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $rule = config("directories.allowed.{$ext}");
        if ($ext === '' || ! is_array($rule)) {
            throw new UploadRejected('This file type is not allowed.');
        }
        $size = (int) $file->getSize();
        if ($size === 0) {
            throw new UploadRejected('The file is empty.');
        }
        if ($size > (int) config('directories.max_size_kb') * 1024) {
            throw new UploadRejected('The file is larger than '.(int) (config('directories.max_size_kb') / 1024).' MB.');
        }
        $real = (string) $file->getRealPath();
        $sniffed = (new \finfo(FILEINFO_MIME_TYPE))->file($real) ?: '';
        if (! in_array($sniffed, $rule['sniff'], true)) {
            throw new UploadRejected('The content does not match the file type.');
        }
        if (isset($rule['ooxml']) && ! $this->isOoxml($real, $rule['ooxml'])) {
            throw new UploadRejected('The content does not match the file type.');
        }

        return [$name, $ext, $rule['mime']];
    }

    private function isOoxml(string $path, string $part): bool
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            return false;
        }
        $ok = $this->hasPart($zip, $part);
        $zip->close();

        return $ok;
    }

    private function hasPart(ZipArchive $zip, string $prefix): bool
    {
        if ($zip->locateName('[Content_Types].xml') === false) {
            return false;
        }
        for ($i = 0; $i < $zip->numFiles; $i++) {
            if (str_starts_with((string) $zip->getNameIndex($i), $prefix)) {
                return true;
            }
        }

        return false;
    }

    private function findByName(Folder $folder, string $name): ?Document
    {
        return Document::query()->where('folder_id', $folder->id)->where('name_key', mb_strtolower($name))->lockForUpdate()->first();
    }

    private function newPath(): string
    {
        return 'directories/'.now()->format('Y/m').'/'.Str::ulid();
    }

    private function write(UploadedFile $file): string
    {
        $path = $this->newPath();
        $stream = fopen((string) $file->getRealPath(), 'rb');
        try {
            $ok = $stream !== false && $this->disk()->put($path, $stream);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
        if (! $ok) {
            throw new \RuntimeException('The file could not be stored.');
        }

        return $path;
    }
}
