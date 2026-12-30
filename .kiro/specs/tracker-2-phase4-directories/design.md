# Design Document

## Overview

Directories moves to MySQL and the private disk. The design adds `Folder`, `Document`, `DocumentVersion`, `FolderGrant` and `Tag` models, a `DirectoryAccess` helper that is the single source of Effective_Access, thin controllers, and a rewritten Directories page. Invoice attachments reuse the same Document model.

## Architecture

```mermaid
flowchart LR
    subgraph Frontend
        DPg[DirectoriesPage] --> FT[FolderTree] & DL[DocumentList] & UP[UploadZone] & VW[FileViewer] & PM[PermissionsDialog] & TR[TrashView]
        IP[InvoicePage] --> IA[InvoiceAttachments]
    end
    FT & DL & UP & VW & PM & TR & IA --> Api[api/directories.ts]
    Api --> R[routes/api.php]
    R --> FC[FolderController] & DC[DocumentController] & DVC[DocumentVersionController] & DFC[DocumentFileController] & GC[FolderGrantController] & TC[TrashController] & IDC[InvoiceDocumentController]
    FC & DC & DVC & DFC & GC & TC & IDC --> Pol[DirectoryPolicy]
    Pol --> Acc[Support/DirectoryAccess]
    DC & DVC & IDC --> Store[Support/DocumentStore]
    Store --> Scan[FileScanner] & Disk[(private disk)]
```

## Components and Interfaces

### Backend

Routes (all under `api/v1`, session auth):
- `GET /directories/tree`, `POST /folders`, `PATCH /folders/{folder}`, `DELETE /folders/{folder}`
- `GET /folders/{folder}/documents` and `POST /folders/{folder}/documents` (multipart)
- `GET /documents` (search), `GET/PATCH/DELETE /documents/{document}`
- `GET /documents/{document}/preview`, `GET /documents/{document}/download`
- `GET/POST /documents/{document}/versions`, `POST /documents/{document}/versions/{version}/restore`, `GET /documents/{document}/versions/{version}/download`
- `GET/PUT/DELETE /folders/{folder}/grants`
- `GET /trash`, `POST /trash/{type}/{id}/restore`, `DELETE /trash/{type}/{id}`
- `GET/POST /invoices/{invoice}/documents`, `DELETE /invoices/{invoice}/documents/{document}`
- `GET /documents/tags` for suggestions

Support classes:
- `DirectoryAccess::level(User, Folder): ?Level`. Walks the ancestor chain (loaded once per request as an id to parent map, and cached on the request), takes the highest of: Manager role gives Manage, the role Grants, the user Grants. Restricted trees (a `managers_only` flag on the Finance root, inherited) cap the result for Staff at none. `visibleFolderIds(User)` returns the id set used by tree and search queries (`whereIn` through a CTE or precomputed list; the tree is small).
- `DocumentStore::store(UploadedFile, Folder, User, ?Document)` validates extension and content MIME (`finfo`), runs `FileScanner`, writes under a random ULID name, computes SHA-256, creates the Version in a transaction, prunes versions beyond 20 after commit and deletes pruned files.
- `FileScanner` interface with `NullScanner` default, selected by `config('directories.scanner')`.
- `NameRules`: shared normalisation and validation for Folder and Document names, used by FormRequests.
- `DocumentResponse::stream()` builds the preview and download responses with the headers of Requirements 8 and 9.

Models and tables:

| Table | Columns |
| --- | --- |
| `folders` | id, parent_id, name, name_key (lower), managers_only, created_by, deleted_at, deleted_by, timestamps. Unique `(parent_id, name_key)` where not deleted (via generated column) |
| `documents` | id, folder_id, name, name_key, description, current_version_id, project_id, invoice_id, text_content (longtext null), created_by, deleted_at, deleted_by, timestamps. Index on `(folder_id, name_key)`, FULLTEXT on `(name, description)` |
| `document_versions` | id, document_id, number, disk_path, size, mime, sha256, uploaded_by, created_at |
| `folder_grants` | id, folder_id, role (nullable), user_id (nullable), level, timestamps. Check: exactly one of role or user_id |
| `document_tags` | id, document_id, tag. Unique `(document_id, tag)`, index on `tag` |

Search uses `LIKE` with escaped wildcards on name, description and tag join, plus a visibility `whereIn('folder_id', ...)`. `text_content` is not searched here, and `tracker-2-phase4-ai` adds it.

Scheduled: `directories:purge` daily at 02:00 display time. Command `directories:verify`.

`config/directories.php`: `disk`, `max_size_kb`, `max_batch`, `allowed` (extension to MIME map), `versions_keep`, `trash_days`, `scanner`.

### Frontend

- `pages/DirectoriesPage.tsx` becomes a shell; parts live in `features/directories/`: `FolderTree`, `Breadcrumbs`, `DocumentList` (list and grid), `UploadZone` (picker plus drop target, a queue with per-file status using `XMLHttpRequest` for progress through a small wrapper in `api/` that keeps the XSRF handling of `client.ts`), `FileViewer` (rewritten to load from the preview URL), `VersionsPanel`, `PermissionsDialog`, `TagInput`, `TrashView`.
- `api/directories.ts` and `hooks/useDirectories.ts` (TanStack Query, invalidating tree and list after mutations).
- `InvoicePage` gets `InvoiceAttachments`, using the same `UploadZone` and list.
- `store/demo.ts` Directories data, `tree.ts` in-memory helpers and `fileContent.ts` are deleted once unused. Pure helpers still needed (breadcrumb path building) move to `features/directories/path.ts`.

## Data Models

Effective_Access levels are ordered View < Edit < Manage. Document JSON:

```json
{ "id": 1, "name": "SOP-v1.pdf", "description": "Onboarding steps", "tags": ["sop"],
  "folder_id": 4, "project_id": null, "size": 120331, "mime": "application/pdf",
  "version": 3, "updated_at": "2026-12-10T03:00:00Z", "uploaded_by": { "id": 2, "name": "A" },
  "can": { "edit": true, "delete": false, "manage": false } }
```

The `can` object only controls the UI. The server re-checks every request.

## Correctness Properties

### Property 1: Folder names are unique per parent ignoring case
For any sequence of create, rename and move operations, no two live siblings share a name ignoring case, and invalid names are rejected. **Validates: 1.2, 2.3**

### Property 2: Effective_Access matches the grant model
For any folder tree, grants and user, access equals the highest of role default, Manager override and Grants on the folder and its ancestors, and is never above None for Staff in managers-only trees. **Validates: 5.1, 5.2, 5.4**

### Property 3: Listings and search return only visible documents
For any user, tree and query, every returned document is in a folder where the user has View, and counts match the returned set. **Validates: 1.3, 7.2**

### Property 4: Hidden items are indistinguishable from missing ones
For any document or folder the user cannot view, the response equals the response for a non-existent id. **Validates: 5.6**

### Property 5: Upload validation accepts exactly the allowed files
For any file name, content and size, the upload is accepted exactly when extension and sniffed MIME are on the allow list, size is within limits and content is non-empty. **Validates: 3.3**

### Property 6: Versions are numbered contiguously and capped
For any series of uploads and restores, numbers increase by one, at most 20 remain, and the current Version is the highest. **Validates: 4.1, 4.3**

### Property 7: Stored bytes match the recorded hash
For any stored Version, the SHA-256 of the file equals the recorded value. **Validates: 3.5, 9.7**

### Property 8: Responses never expose paths and force safe disposition
For any document, the response headers contain no storage path, and inline disposition occurs only for allowed preview types. **Validates: 8.2, 9.2, 9.3**

### Property 9: Trash round trip
For any folder subtree, delete then restore yields the original tree, and purge after the retention removes rows and files. **Validates: 2.4, 10.1, 10.4**

### Property 10: Tag normalisation
For any tag input list, stored tags are trimmed, lower case, unique and at most 10, and invalid input is rejected. **Validates: 6.2**

## Error Handling

- 422 for validation (per-file errors in a batch response `{ results: [{ name, ok, error? }] }`, status 207 style handled as 200 with per-file results when at least one file was processed, and 422 when the request itself is invalid).
- 404 for hidden or missing, 403 for visible but not permitted, 409 for name conflicts and non-empty replace conflicts, 413 for oversize at the web server limit (the client shows the same message as the per-file error).
- A failed disk write inside a transaction rolls back the database rows. A database failure after the write deletes the orphan file in a `finally` block. A nightly check logs orphans.
- The Frontend keeps failed files in the queue with Retry and shows the server message.

## Testing Strategy

- Feature tests per endpoint with factories for folders, grants and users, covering Admin, Staff with and without grants, and CEO.
- Property style tests for Properties 1, 2, 3, 4, 5, 6, 9 and 10 with seeded generators. Properties 7 and 8 use the fake disk.
- Upload tests with crafted files: HTML renamed `.pdf`, double extensions, traversal names, zero bytes, oversize.
- Vitest for `UploadZone` queue behaviour, `FileViewer`, permission-hidden actions and path helpers.
- Manual QA: drag and drop from the desktop, large file progress, preview of each type, Staff views of Finance.
