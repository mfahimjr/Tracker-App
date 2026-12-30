# Implementation Plan: Directories

## Overview

Replace the demo Directories with server storage and add versions, permissions, tags, search, multi-upload, previews, secure downloads, trash and invoice attachments. Backend is PHP/Laravel, frontend is TypeScript/React. Tasks marked with `*` are optional tests.

## Tasks

- [x] 1. Schema, config and models
  - [x] 1.1 Create migrations for `folders`, `documents`, `document_versions`, `folder_grants`, `document_tags` with indexes and `->useCurrent()` timestamps
    - _Requirements: 1.1, 4.1, 5.3, 6.2, 7.3_
  - [x] 1.2 Create `config/directories.php`, models, enums (`AccessLevel`) and factories
    - _Requirements: 3.3, 4.3, 10.4_
  - [x] 1.3 Create `DirectoryFolderSeeder` for the demo tree, with the Finance tree managers only, and call it from `DatabaseSeeder` and `DemoSeeder`
    - _Requirements: 1.5, 5.4_

- [x] 2. Access control
  - [x] 2.1 Implement `Support/DirectoryAccess` and `DirectoryPolicy`
    - _Requirements: 5.1, 5.2, 5.4, 5.5_
  - [x] 2.2* Write property tests for access and hidden items
    - **Property 2** and **Property 4**
    - **Validates: Requirements 5.1, 5.2, 5.4, 5.6**

- [x] 3. Folders API
  - [x] 3.1 Implement `NameRules`, `FolderController`, FormRequests, Resources and the tree endpoint with visible counts
    - _Requirements: 1.2, 1.3, 1.4, 2.1, 2.2, 2.3, 2.4_
  - [x] 3.2 Add activity logging for folder and grant changes
    - _Requirements: 2.6, 5.7_
  - [x] 3.3* Write property test for folder names and moves
    - **Property 1**
    - **Validates: Requirements 1.2, 2.3**
  - [x] 3.4 Write feature tests for folders including depth and cycle cases
    - _Requirements: 1.4, 2.3, 13.2_

- [x] 4. Document storage
  - [x] 4.1 Implement `FileScanner`, `NullScanner` and `DocumentStore` with validation, hashing, versions and pruning
    - _Requirements: 3.3, 3.4, 3.5, 3.7, 4.1, 4.3_
  - [x] 4.2 Implement `DocumentController` upload (multi file, per-file results, replace flag), update, delete, and `DocumentVersionController` (list, upload, restore)
    - _Requirements: 3.1, 3.6, 3.8, 4.2, 6.1, 6.2_
  - [x] 4.3* Write property tests for upload validation, versions and tags
    - **Property 5**, **Property 6**, **Property 10**
    - **Validates: Requirements 3.3, 4.1, 4.3, 6.2**
  - [x] 4.4 Write upload tests with crafted hostile files
    - _Requirements: 13.3_

- [x] 5. Search, preview and download
  - [x] 5.1 Implement `GET /documents` with filters, visibility filter before paging and tag suggestions
    - _Requirements: 6.4, 7.1, 7.2, 7.3, 7.5_
  - [x] 5.2 Implement `DocumentResponse` and the preview and download endpoints with headers, rate limits and activity entries
    - _Requirements: 8.2, 8.3, 8.4, 9.1 to 9.6_
  - [x] 5.3* Write property tests for search visibility and safe responses
    - **Property 3**, **Property 7**, **Property 8**
    - **Validates: Requirements 7.2, 9.2, 9.3, 3.5**
  - [x] 5.4 Add the `directories:verify` command with a test
    - _Requirements: 9.7_

- [x] 6. Grants, trash and retention
  - [x] 6.1 Implement `FolderGrantController` with inherited display and managers-only rejection
    - _Requirements: 5.3, 5.4_
  - [x] 6.2 Implement `TrashController` and the `directories:purge` command, schedule it in `routes/console.php`
    - _Requirements: 10.1 to 10.5_
  - [x] 6.3* Write property test for the trash round trip
    - **Property 9**
    - **Validates: Requirements 2.4, 10.1, 10.4**

- [x] 7. Invoice attachments
  - [x] 7.1 Implement `InvoiceDocumentController`, folder auto-creation, `attachments_count` in `InvoiceResource`, and trash on draft delete
    - _Requirements: 11.1 to 11.7_
  - [x] 7.2 Write feature tests including Staff denial and cancelled invoices
    - _Requirements: 11.5, 11.7, 13.2_

- [x] 8. Project link
  - [x] 8.1 Add `project_id` handling and a `GET /projects/{project}/documents` endpoint, replacing the placeholder of the Files tab in `tracker-2-phase2-extras` when it exists
    - _Requirements: 6.3_

- [x] 9. Checkpoint
  - Run `php artisan test` and `vendor/bin/pint`. Ask the user if questions arise.

- [x] 10. Frontend data layer
  - [x] 10.1 Create `api/directories.ts` with an upload helper reporting progress and keeping XSRF handling, and `hooks/useDirectories.ts`
    - _Requirements: 3.2, 12.1_
  - [x] 10.2 Create `features/directories/path.ts` and unit tests
    - _Requirements: 1.6, 12.5_

- [x] 11. Frontend page
  - [x] 11.1 Build `FolderTree`, `Breadcrumbs`, `DocumentList` (list and grid, sort) and the page shell with `?folder=`
    - _Requirements: 1.6, 12.1, 12.2, 12.4_
  - [x] 11.2 Build `UploadZone` with picker, drag and drop, queue, progress, retry
    - _Requirements: 3.2_
  - [x] 11.3 Rewrite `FileViewer` for server preview, with keyboard navigation
    - _Requirements: 8.1, 8.3, 8.5_
  - [x] 11.4 Build `VersionsPanel`, `TagInput`, edit dialog, delete confirmations with counts
    - _Requirements: 2.5, 4.4, 6.4_
  - [x] 11.5 Build `PermissionsDialog` and `TrashView`
    - _Requirements: 5.3, 10.2_
  - [x] 11.6 Build search box and results
    - _Requirements: 7.4_
  - [x] 11.7 Add `InvoiceAttachments` to `InvoicePage` and the Files tab of Project detail
    - _Requirements: 11.4, 6.3_
  - [x] 11.8 Write component tests for queue, drop, viewer and hidden actions
    - _Requirements: 13.6_

- [x] 12. Retire the demo store
  - [x] 12.1 Remove Directories data from `store/demo.ts`, delete `tree.ts` and `fileContent.ts`, and confirm nothing imports them
    - _Requirements: 12.5_

- [x] 13. Documentation and final checks
  - [x] 13.1 Update README, `docs/feature-preservation-checklist.md` and `docs/qa-checklist.md`, and the product steering text
    - _Requirements: 11.8, 13.4, 13.5_
  - [x] 13.2 Run `UnauthenticatedRejectionPropertyTest`, `php artisan test`, `vendor/bin/pint`, `npm run lint`, `npm run build` and frontend tests
    - _Requirements: 13.1, 13.6_

- [x] 14. Final checkpoint
  - Ensure all tests pass. Ask the user if questions arise.
