# Requirements Document

## Introduction

This spec moves Directories from in-browser demo data (`frontend/src/store/demo.ts`) to the server, and extends it with versions, permissions, tags, search, multi-upload, drag and drop, previews and secure downloads. It also brings back invoice file attachments, which Phase 3 left out. It cites master prompt Phase 4 (`Tracker_2.0_Master_Prompt.docx`).

Existing groundwork:
- `DirectoriesPage.tsx`, `features/directories/{tree.ts,fileContent.ts,FileViewer.tsx}` implement nine features held in memory: folder tree with breadcrumbs and Up, new folder (unique name ignoring case), rename, delete with confirmation (stronger wording when not empty), upload with description, view (image, PDF, text), edit name and description, delete file, and folder and file counts. `docs/feature-preservation-checklist.md` marks all nine Preserved.
- Leave attachments and profile photos are stored on the private disk and served through the API. Invoices have no file field. `spatie/laravel-medialibrary` and `spatie/laravel-activitylog` are installed.
- The demo tree: Organisation (All Staff), Operations (with Templates), Engineering, Finance, Inventory, Documentation, Artifacts.

Out of scope:
- AI text extraction and AI search over documents (`tracker-2-phase4-ai`). This spec stores a `text_content` column that stays empty until that spec fills it.
- Moving leave attachments and profile photos into Directories.
- Real-time collaborative editing, and Office document previews. Those files download only.
- Virus scanning engines. A scanner hook is provided and is a no-op by default.

Assumptions taken without asking, to be confirmed at review:
- **Storage:** the private `local` disk, under `directories/{yyyy}/{mm}/` with random names. Moving to S3 compatible storage is a config change.
- **Maximum file size** is 25 MB, and at most 20 files per upload batch. Both are in `config/directories.php`.
- **Allowed types:** PDF, PNG, JPEG, WebP, GIF, TXT, MD, CSV, DOCX, XLSX, PPTX, ZIP. Everything else is rejected. SVG, HTML and executables are never accepted.
- **Permissions:** three levels, View, Edit and Manage, granted to a role or a user on a folder and inherited by sub-folders. CEO and Admin always have Manage everywhere except where stated. Staff default to View on "Organisation (All Staff)" and no access elsewhere. The Finance folder and the Invoices folder below it are Managers only and Staff cannot be granted access.
- **Deleting** moves a folder or file to a Trash for 30 days, then a scheduled job removes it permanently. Managers restore from Trash.
- **Versions:** uploading a new version keeps the previous ones. The latest 20 versions are kept per file.
- **Invoice attachments:** stored as Directory files in an auto-created folder `Finance/Invoices/{invoice number}`, linked to the invoice. Managers only.

## Glossary

- **Tracker**, **Frontend**, **Backend**, **Manager**: as in earlier specs.
- **Folder**: A node of the directory tree with a name and an optional parent.
- **Document**: A logical file in a Folder, with a current Version.
- **Version**: One stored upload of a Document, with number, size, SHA-256 and uploader.
- **Grant**: A permission level (View, Edit or Manage) given to a role or user on a Folder.
- **Effective_Access**: The highest level a user holds on a Folder, from Grants on it or its ancestors, and from the user's role.
- **Tag**: A short label attached to Documents.
- **Trash**: Soft-deleted Folders and Documents, restorable for 30 days.
- **Directories_API**: The endpoints under `/api/v1/directories`.
- **Download_Endpoint**: `GET /api/v1/documents/{document}/download` and its version variant.

## Requirements

### Requirement 1: Folder storage and tree

**User Story:** As a user, I want folders stored on the server, so that everyone sees the same structure.

#### Acceptance Criteria

1. THE Tracker SHALL store Folders in a `folders` table with `parent_id`, `name`, `created_by`, soft delete and timestamps.
2. THE Tracker SHALL reject a Folder name that is empty after trimming, longer than 120 characters, contains `/`, `\` or control characters, or equals a sibling name ignoring case, with 422.
3. THE `GET /api/v1/directories/tree` endpoint SHALL return only the Folders on which the user has at least View, with sub-folder and Document counts that count only items the user may see.
4. THE Tracker SHALL limit nesting depth to 10 levels.
5. THE Tracker SHALL seed the demo tree of the Introduction through a seeder, with the Finance folder restricted as stated.
6. THE tree and breadcrumbs SHALL behave as today, including Up, and SHALL keep the selected Folder in the URL (`?folder=`).

### Requirement 2: Folder operations

**User Story:** As a user with Edit rights, I want to create, rename, move and delete folders.

#### Acceptance Criteria

1. THE Tracker SHALL let a user with Edit on the parent create a Folder.
2. THE Tracker SHALL let a user with Manage on a Folder rename it, move it to a Folder on which they have Manage, and delete it.
3. IF a move would place a Folder inside itself or a descendant, THEN THE Tracker SHALL return 422.
4. WHEN a Folder is deleted, THE Tracker SHALL move it and all its contents to Trash in one transaction.
5. THE delete confirmation SHALL name the number of Folders and Documents affected when the Folder is not empty.
6. THE Tracker SHALL record each create, rename, move and delete in the activity log.

### Requirement 3: Upload

**User Story:** As a user with Edit rights, I want to upload many files at once, by button or drag and drop.

#### Acceptance Criteria

1. THE Tracker SHALL accept `POST /api/v1/folders/{folder}/documents` with one or more files, each with an optional description of up to 500 characters, from a user with Edit on the Folder.
2. THE Frontend SHALL accept files through a file picker that allows multiple selection and through dropping files or folders' files on the Folder view, showing per-file progress, success and error, and SHALL continue the batch when one file fails.
3. THE Tracker SHALL reject a file larger than the configured size, a batch above the configured count, a file whose extension or real MIME type (from content) is not allowed, or an empty file, with a per-file error.
4. THE Tracker SHALL store each file under a random name on the private disk, and SHALL keep the original name only in the database, sanitised for display.
5. THE Tracker SHALL compute the SHA-256 of each upload and store it with the size and detected MIME type.
6. IF a Document with the same name (ignoring case) exists in the Folder, THEN THE Tracker SHALL add the upload as a new Version only when the client sends `replace=true`, and otherwise return 409 for that file.
7. THE Tracker SHALL call a configurable `FileScanner` before storing. IF the scanner reports a threat, THEN THE Tracker SHALL reject the file and record an activity entry.
8. THE Tracker SHALL apply a rate limit of 60 upload requests per minute per user.

### Requirement 4: Versions

**User Story:** As a user, I want to keep earlier versions of a document and restore them.

#### Acceptance Criteria

1. THE Tracker SHALL give each Version a number starting at 1, increasing by 1.
2. THE Tracker SHALL let a user with Edit on the Folder upload a new Version and let a user with Manage restore an earlier Version, which creates a new Version copying it.
3. THE Tracker SHALL keep the latest 20 Versions and delete older files when a 21st is added.
4. THE Frontend SHALL list Versions with number, uploader, UTC time shown in Malaysia time, size and actions Download and Restore.
5. THE Document SHALL expose its current Version's size, type and updated time.

### Requirement 5: Permissions

**User Story:** As a Manager, I want to control who can see or change each folder.

#### Acceptance Criteria

1. THE Tracker SHALL compute Effective_Access on the server for every Directories_API and Download_Endpoint request through `DirectoryPolicy`, and SHALL never rely on the client.
2. THE Tracker SHALL let CEO and Admin have Manage on every Folder, and SHALL give Staff no access unless a Grant or a default Grant gives it.
3. THE Tracker SHALL let a user with Manage add, change and remove Grants on a Folder for a role (Admin or Staff) or a user, and SHALL show inherited Grants as read-only with their source Folder.
4. IF a Folder is restricted to Managers (the Finance tree), THEN THE Tracker SHALL reject any Grant to Staff with 422.
5. WHEN Grants change, THE Tracker SHALL apply them on the next request and SHALL NOT cache Effective_Access beyond the request.
6. THE Tracker SHALL return 404 for a Folder or Document the user cannot view, so existence is not leaked.
7. THE Tracker SHALL record Grant changes in the activity log.

### Requirement 6: Tags and metadata

**User Story:** As a user, I want to tag and describe documents, so that I can find them later.

#### Acceptance Criteria

1. THE Tracker SHALL let a user with Edit on the Folder edit a Document's name (same rules as Folder names, unique in the Folder ignoring case), description and Tags.
2. THE Tracker SHALL accept at most 10 Tags per Document, each 1 to 30 characters, normalised to lower case, trimmed, with duplicates removed.
3. THE Tracker SHALL let a Document be linked to one Project, and SHALL show linked Documents in the Project Files tab, to users who may view both.
4. THE Frontend SHALL offer Tag entry with suggestions of existing Tags the user can see.

### Requirement 7: Search

**User Story:** As a user, I want to search documents by name, description, tag and more.

#### Acceptance Criteria

1. THE `GET /api/v1/documents` endpoint SHALL accept `q`, `folder_id` (with `recursive`), `tag`, `type`, `uploaded_by`, `from`, `to`, `project_id`, `sort` and `direction`, and SHALL return 422 for invalid values.
2. THE endpoint SHALL return only Documents in Folders where the user has View, and SHALL apply this filter in the query, before paging and counting.
3. THE `q` search SHALL match name, description and Tags, case-insensitively, treating `%` and `_` as literal characters.
4. THE Frontend SHALL show search results with their Folder path and open the Folder or the preview on selection, and SHALL debounce input.
5. THE results SHALL be paginated, 25 per page by default and 100 at most.

### Requirement 8: Previews

**User Story:** As a user, I want to preview common files without downloading.

#### Acceptance Criteria

1. THE Frontend SHALL preview images, PDFs and plain text (TXT, MD, CSV, up to 1 MB shown) in the viewer, and SHALL offer Download only for other types.
2. THE Preview endpoint SHALL send `Content-Disposition: inline` only for image types (PNG, JPEG, WebP, GIF), PDF and text types, with `X-Content-Type-Options: nosniff`, and SHALL send `attachment` for every other type.
3. THE Preview endpoint for text SHALL return `text/plain; charset=utf-8` and the Frontend SHALL render it as text, not HTML.
4. THE PDF SHALL be shown in a sandboxed frame or the browser viewer, and the response SHALL include `Content-Security-Policy: sandbox`.
5. THE viewer SHALL support keyboard close and Next and Previous inside the current Folder listing.

### Requirement 9: Secure download

**User Story:** As the owner of the system, I want files served only to people allowed to see them.

#### Acceptance Criteria

1. THE Download_Endpoint SHALL require a signed-in session, SHALL check View on the Folder through the policy, and SHALL stream the file from the private disk.
2. THE Tracker SHALL never expose the storage path, random name or a public URL.
3. THE Download_Endpoint SHALL set `Content-Disposition: attachment` with a sanitised file name (RFC 6266 encoding), the stored MIME type, `Cache-Control: private, no-store` and `X-Content-Type-Options: nosniff`.
4. THE Tracker SHALL record each download in the activity log with the user, Document and Version, and SHALL rate limit downloads to 120 per minute per user.
5. IF the file is missing on disk, THEN THE Tracker SHALL return 404 and log an error without the path.
6. THE Tracker SHALL provide `GET /api/v1/documents/{document}/versions/{version}/download` with the same checks.
7. THE Tracker SHALL verify the stored SHA-256 on request of a Manager through an Artisan command `directories:verify`, reporting mismatches.

### Requirement 10: Trash and retention

**User Story:** As a Manager, I want to recover deleted items for a while.

#### Acceptance Criteria

1. WHEN a Document is deleted, THE Tracker SHALL soft delete it and keep its files.
2. THE Frontend SHALL offer a Trash view to Managers listing deleted items with deleter, deletion time and days left, with Restore and Delete permanently.
3. WHEN a Folder is restored whose parent is deleted, THE Tracker SHALL restore it to the root and report that.
4. THE scheduler SHALL run `directories:purge` daily, permanently deleting items trashed more than 30 days ago together with their files.
5. THE restore of a Document whose name now exists in the Folder SHALL return 409.

### Requirement 11: Invoice attachments

**User Story:** As a Manager, I want to attach files such as signed invoices to an invoice.

#### Acceptance Criteria

1. THE Tracker SHALL let Managers upload, list, download and detach Documents on an invoice through `/api/v1/invoices/{invoice}/documents`.
2. THE Tracker SHALL store each attachment as a Document in the Folder `Finance/Invoices/{invoice number}`, creating it on first use, with the Managers only restriction.
3. THE Tracker SHALL apply the allowed types, size limit, scanner and versioning rules of Requirement 3 and 4.
4. THE `InvoiceResource` SHALL return an `attachments_count`, and the invoice page SHALL show the attachment list with upload, download and detach.
5. WHEN an invoice is cancelled, THE Tracker SHALL keep its attachments.
6. WHEN a draft invoice is deleted, THE Tracker SHALL move its attachments to Trash.
7. IF a Staff user requests an invoice attachment, THEN THE Tracker SHALL return 403 or 404 according to Requirement 5.6.
8. THE feature preservation checklist note on invoice files SHALL be updated.

### Requirement 12: Preserved features and the Directories page

**User Story:** As an existing user, I want everything Directories did before to still work.

#### Acceptance Criteria

1. THE Directories page SHALL keep all nine preserved features of the checklist, now served by the API.
2. THE Directories page SHALL show loading, empty and error states, a list and a grid layout, sorting by name, type, size and date, and per-folder counts.
3. THE Directories page SHALL hide actions the user lacks rights for, while the server remains the authority.
4. THE Frontend SHALL show "Last modified" and "Uploaded by" in Malaysia time.
5. THE demo Directories data, `store/demo.ts` and `fileContent.ts` in-memory file content SHALL be removed once the page uses the API, and no module SHALL import them.

### Requirement 13: Quality and operations

**User Story:** As the owner of the system, I want the module to be tested and documented.

#### Acceptance Criteria

1. THE Tracker SHALL put every new route behind authentication, and `UnauthenticatedRejectionPropertyTest` SHALL pass.
2. THE Tracker SHALL add a feature test for each endpoint, including Staff denial, cross-folder access and 404 for hidden items.
3. THE Tracker SHALL test upload validation with generated filenames, MIME mismatches (for example an HTML file named `.pdf`), oversize files and path traversal names.
4. THE Tracker SHALL document configuration in `config/directories.php` and the README, including the storage disk, limits and the scanner hook.
5. THE Tracker SHALL add a QA checklist section and update the feature preservation checklist.
6. THE Frontend SHALL pass `npm run lint` and `npm run build` and have component tests for upload progress, drag and drop, viewer and permission-hidden actions.
