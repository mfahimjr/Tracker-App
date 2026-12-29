# Implementation Plan: AI Document Search, Assistant and Meetings

## Overview

Build the provider abstraction, indexing, permission-safe retrieval, the AI Assistant, Proposals and the meeting assistant. This spec starts after `tracker-2-phase4-directories` is delivered. Tasks marked with `*` are optional tests.

## Tasks

- [ ] 1. Configuration, provider and usage
  - [ ] 1.1 Create `config/ai.php`, env entries, `AiProvider`, `AiManager`, `DemoAiProvider`, `LiveAiProvider` and `AiUnavailable`
    - _Requirements: 1.1, 1.2, 1.3, 1.5, 1.6_
  - [ ] 1.2 Create `ai_usage`, settings storage and `EnsureAiEnabled`, `EnsureAiNoticeAccepted` middleware and the `ai` rate limiter with the daily counter
    - _Requirements: 1.8, 4.6, 9.3, 9.4_
  - [ ] 1.3 Extend `/app-config` with `ai: { enabled, mode }` and the Manager settings endpoint
    - _Requirements: 1.4, 9.4_
  - [ ] 1.4* Write property tests for demo determinism, no network in demo and no content in logs
    - **Property 2**, **Property 8**, **Property 10**
    - **Validates: Requirements 1.4, 1.5, 1.7, 1.8**

- [ ] 2. Indexing
  - [ ] 2.1 Create the `document_chunks` migration and `index_status` columns
    - _Requirements: 2.2, 2.3_
  - [ ] 2.2 Implement `TextExtractor`, `Chunker` with limits and hardened XML parsing
    - _Requirements: 2.2, 2.6_
  - [ ] 2.3 Implement `IndexDocumentVersion`, the event listener, pruning hooks and `ai:reindex`
    - _Requirements: 2.1, 2.3, 2.4, 2.5, 2.7_
  - [ ] 2.4* Write property test for the chunker and tests with fixture files and a malicious XML fixture
    - **Property 7**
    - **Validates: Requirements 2.2, 2.6**

- [ ] 3. Retrieval and document search
  - [ ] 3.1 Implement `Retriever` with demo and live (hybrid) paths and exclusion rules
    - _Requirements: 3.1 to 3.5_
  - [ ] 3.2 Implement `AiSearchController` and `AiNoticeController`
    - _Requirements: 4.1, 4.2, 4.3, 4.6_
  - [ ] 3.3* Write property tests for permission filtering and citations
    - **Property 1**, **Property 3**
    - **Validates: Requirements 3.1, 3.2, 3.4, 4.2, 4.3**
  - [ ] 3.4 Write feature tests for search, notice and disabled states
    - _Requirements: 4.6, 9.4, 10.1_

- [ ] 4. Checkpoint
  - Run `php artisan test` and `vendor/bin/pint`. Ask the user if questions arise.

- [ ] 5. Assistant backend
  - [ ] 5.1 Create conversation, message and proposal migrations, models, policies, Resources and routes
    - _Requirements: 5.1, 5.2, 7.2_
  - [ ] 5.2 Implement `AiTool`, `ToolRegistry` and the Tools, reusing existing queries and policies
    - _Requirements: 6.1, 6.2, 6.3, 6.4_
  - [ ] 5.3 Implement `AssistantLoop` with tool cap, delimiters and the system prompt
    - _Requirements: 5.3, 6.5, 6.6, 5.7_
  - [ ] 5.4 Implement `ProposalExecutor`, `ProposalController` and activity logging
    - _Requirements: 7.1, 7.3, 7.4, 7.6_
  - [ ] 5.5 Add `ai:prune` and schedule it
    - _Requirements: 5.5_
  - [ ] 5.6* Write property tests for tool bounds, Staff finance exclusion, confirmation-only writes and ownership, plus the injection corpus test
    - **Property 4**, **Property 5**, **Property 6**, **Property 9**
    - **Validates: Requirements 5.1, 6.2 to 6.5, 7.2 to 7.4, 9.6**
  - [ ] 5.7 Write feature tests for the endpoints
    - _Requirements: 10.1, 10.3_

- [ ] 6. Meetings backend
  - [ ] 6.1 Create meeting migrations, models, `MeetingPolicy`, FormRequests, Resources and CRUD routes
    - _Requirements: 8.1, 8.2_
  - [ ] 6.2 Add transcript and audio handling through `DocumentStore`, the consent record and calendar events
    - _Requirements: 8.3, 8.4, 8.8_
  - [ ] 6.3 Implement `SummariseMeeting` job, the endpoint, status polling and action point Proposals
    - _Requirements: 8.5, 8.6, 8.7, 8.10_
  - [ ] 6.4 Write feature tests including attendees, Staff denial and failure paths
    - _Requirements: 8.2, 10.1_

- [ ] 7. Checkpoint
  - Run `php artisan test`. Ask the user if questions arise.

- [ ] 8. Frontend Assistant
  - [ ] 8.1 Create `api/assistant.ts`, `api/ai.ts`, hooks, `useAiStatus` and `AiNoticeDialog`
    - _Requirements: 4.6, 5.4_
  - [ ] 8.2 Build `SafeText` with unit tests for escaping and link rules
    - _Requirements: 5.4, 9.5_
  - [ ] 8.3 Rework `Assistant.tsx` with `ConversationView`, `HistoryList`, `ProposalCard`, labels and states
    - _Requirements: 5.4, 5.6, 7.5_
  - [ ] 8.4 Write component tests for the panel, history, proposals and demo label
    - _Requirements: 10.4_

- [ ] 9. Frontend documents and meetings
  - [ ] 9.1 Build `AskDocuments` mode in Directories search with citations and labels
    - _Requirements: 4.4, 4.5_
  - [ ] 9.2 Build `MeetingsPage` and parts, with the lazy route, navigation, quick-create, palette and calendar entries
    - _Requirements: 8.3, 8.9_
  - [ ] 9.3 Build the summary editor, progress and consent notice, with component tests
    - _Requirements: 8.5, 8.7, 8.8, 10.4_
  - [ ] 9.4 Add the Manager AI settings and usage panel (placed in Settings)
    - _Requirements: 9.3, 9.4_

- [ ] 10. Documentation and final checks
  - [ ] 10.1 Update README, `docs/` privacy notes, `.env.example`, preservation and QA checklists, and product steering text
    - _Requirements: 10.5_
  - [ ] 10.2 Run `UnauthenticatedRejectionPropertyTest`, `php artisan test`, `vendor/bin/pint`, `npm run lint`, `npm run build` and frontend tests
    - _Requirements: 9.1, 10.4_

- [ ] 11. Final checkpoint
  - Ensure all tests pass. Ask the user if questions arise.
