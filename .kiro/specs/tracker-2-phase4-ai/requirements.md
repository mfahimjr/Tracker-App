# Requirements Document

## Introduction

This spec adds the AI features of Phase 4: AI document search, a real AI Assistant (replacing the mocked replies) and a meeting assistant. It depends on `tracker-2-phase4-directories` for stored documents and their permissions. It cites master prompt Phase 4 and section 20 (integrations start in labelled demo mode and never go live without configuration).

Existing groundwork:
- `components/Assistant.tsx` is a floating panel with a welcome message and mocked replies. It is a preserved feature (3 items in the checklist).
- Integrations follow a mode pattern in `config/services.php` (`BNM_MODE`, `DOSM_MODE`, `BILLPLZ_MODE`) with adapters in `app/Support`.
- `NotificationPresenter`, policies and the queue (database driver) exist. Documents, versions, folder permissions and the `text_content` column come from the Directories spec.

Out of scope:
- Training or fine-tuning models, and storing data with providers beyond a single request.
- Voice assistants and live meeting capture by a bot joining calls. Meetings use uploaded audio or pasted transcripts.
- Gmail (`tracker-2-phase4-integrations`).
- Letting the Assistant change data without an explicit user confirmation.

Assumptions taken without asking, to be confirmed at review:
- **Provider:** one `AiProvider` interface with a `demo` mode (deterministic, no network, labelled) and a `live` mode for one configured provider. The provider choice and model names are configuration, not code. The live mode stays off until `AI_MODE=live` and a key are set.
- **Search method:** keyword search over extracted text in demo mode, and keyword plus embedding search (hybrid) in live mode. Embeddings are stored in the database as binary vectors and compared in PHP for the expected document volume (under 50,000 chunks). A vector database is out of scope.
- **Supported text extraction:** PDF with a text layer, DOCX, XLSX, PPTX, TXT, MD, CSV. Scanned images are not read (no OCR).
- **Privacy:** only text the asking user is allowed to see is sent to a provider, and each live request records what kinds of data it sent. Users see a notice before first use. Finance folders are excluded from AI features unless a Manager turns on the setting `ai.include_finance`.
- **Assistant tools** are read-only queries on the user's own accessible data (projects, action items, leave balance, calendar, documents). Writes are proposals the user confirms.
- **Meeting audio** up to 100 MB and 90 minutes, transcribed by the provider in live mode. Demo mode accepts only pasted transcripts and returns a labelled sample summary.
- **Retention:** conversations are kept 90 days, and the user can delete them at any time.

## Glossary

- **Tracker**, **Frontend**, **Backend**, **Manager**, **Document**, **Folder**, **Effective_Access**: as in earlier specs.
- **AiProvider**: The Backend interface for text generation, embeddings and transcription.
- **AI_Mode**: `demo` or `live`.
- **Chunk**: A passage of about 200 to 400 words of a Document's extracted text, with its Version and position.
- **Index_Job**: The queued job that extracts text, chunks it and embeds it.
- **Retriever**: The Backend service that returns Chunks for a query, filtered by Effective_Access.
- **Citation**: A reference to a Document, Version and Chunk shown with an answer.
- **Conversation**: A saved series of Assistant messages for one user.
- **Tool**: A read-only Backend function the Assistant may call.
- **Proposal**: A suggested change the Assistant offers, which applies only after the user confirms.
- **Meeting**: A record with title, time, attendees, optional project, agenda, transcript, summary, decisions and action points.

## Requirements

### Requirement 1: Provider abstraction and modes

**User Story:** As the owner of the system, I want AI to run without accounts in demo mode and only go live by configuration.

#### Acceptance Criteria

1. THE Tracker SHALL provide an `AiProvider` interface with `complete`, `embed` and `transcribe`, and implementations `DemoAiProvider` and one live provider chosen by configuration.
2. THE Tracker SHALL read `AI_MODE` (default `demo`), the provider name, model names, key, timeout and token limits from `config/services.php` and `config/ai.php`.
3. IF `AI_MODE=live` and the key is missing, THEN THE Tracker SHALL stay in demo mode and report the reason on the integrations status.
4. WHILE AI_Mode is demo, THE Frontend SHALL label every AI answer, summary and search result "Demo output", and THE Backend SHALL make no network call to an AI provider.
5. THE DemoAiProvider SHALL be deterministic: the same input returns the same output.
6. THE Tracker SHALL send at most the configured token budget per request, and SHALL time out and fail with a clear error after the configured timeout.
7. THE Tracker SHALL never log prompts, document text or provider keys. Logs SHALL store only user id, feature, token counts, duration and outcome.
8. THE Tracker SHALL enforce a per-user limit of 30 AI requests per hour and a per-company daily limit, both configurable, and SHALL return 429 with a retry time when exceeded.

### Requirement 2: Text extraction and indexing

**User Story:** As a user, I want documents to become searchable by meaning.

#### Acceptance Criteria

1. WHEN a Version of a supported type is stored, THE Tracker SHALL queue an Index_Job for it, and SHALL NOT block the upload.
2. THE Index_Job SHALL extract text, store it in `documents.text_content` (capped at 2 million characters), split it into Chunks and, in live mode, embed each Chunk.
3. THE Index_Job SHALL mark the Version as `indexed`, `failed` (with a short reason) or `skipped` (unsupported type), and SHALL be retried up to 3 times with backoff.
4. WHEN a Version becomes current, THE Tracker SHALL use its Chunks, and SHALL delete Chunks of Versions that are pruned or permanently deleted.
5. WHEN a Document is moved to Trash, THE Retriever SHALL exclude it. WHEN it is restored, it SHALL be searchable again without re-indexing.
6. THE Tracker SHALL extract text without executing macros or external references, and SHALL limit extraction time and memory per file.
7. THE Tracker SHALL provide `ai:reindex` to rebuild the index, and the Frontend SHALL show a Manager an index status count (indexed, failed, pending).

### Requirement 3: Permission-safe retrieval

**User Story:** As a user, I want AI search to show only what I may open.

#### Acceptance Criteria

1. THE Retriever SHALL filter Chunks by the asking user's Effective_Access in the query, before ranking and before any text leaves the Backend.
2. THE Retriever SHALL exclude Documents in managers-only folders for Staff, and Finance folders for everyone unless `ai.include_finance` is on.
3. THE Retriever SHALL return at most 8 Chunks per query, each with its Document, Folder path, Version and a score.
4. WHEN permissions change, THE next query SHALL reflect them with no re-indexing.
5. THE Retriever SHALL treat the query as data. It SHALL escape wildcards and SHALL NOT interpret it as a command.

### Requirement 4: AI document search

**User Story:** As a user, I want to ask a question or describe a document and find the right files.

#### Acceptance Criteria

1. THE Tracker SHALL provide `POST /api/v1/ai/documents/search` with `query` (3 to 500 characters), optional `folder_id` and `answer` (boolean).
2. THE response SHALL contain ranked Documents with snippet, Citation details and score, and, when `answer` is true, a short answer that cites only returned Chunks.
3. IF no Chunk meets the minimum score, THEN THE Tracker SHALL return no answer and say that nothing relevant was found, and SHALL NOT invent one.
4. THE Frontend SHALL add an "Ask documents" mode to the Directories search box, showing results with snippets and links that open the Document at its Folder.
5. THE Frontend SHALL show the Citations beside the answer and SHALL show "Demo output" in demo mode.
6. THE Tracker SHALL show an AI privacy notice once per user before first use, record acceptance, and SHALL return 403 until accepted.

### Requirement 5: Assistant conversations

**User Story:** As a user, I want the Assistant to answer questions about my work.

#### Acceptance Criteria

1. THE Tracker SHALL provide `POST /api/v1/assistant/conversations`, `GET /api/v1/assistant/conversations`, `GET /api/v1/assistant/conversations/{id}`, `POST /api/v1/assistant/conversations/{id}/messages` and `DELETE /api/v1/assistant/conversations/{id}`, each limited to the owner of the Conversation.
2. THE message endpoint SHALL accept `content` of 1 to 4000 characters and SHALL return the Assistant reply, its Citations and any Proposals.
3. THE Assistant SHALL answer using the Tools and the Retriever only, and SHALL say so when it lacks data.
4. THE Frontend Assistant panel SHALL keep its floating button, welcome message and conversation view, add history, new chat, delete, loading and error states, and SHALL render replies as text with safe formatting and no raw HTML.
5. THE Tracker SHALL keep at most the last 20 messages as context and SHALL delete Conversations after 90 days through a scheduled command.
6. THE Frontend SHALL show a "Demo output" label in demo mode and an AI-generated notice in live mode.
7. THE Tracker SHALL support English and Bahasa Melayu questions when in live mode, and SHALL reply in the language of the question.

### Requirement 6: Assistant tools and data scope

**User Story:** As a user, I want the Assistant to know only what I may see.

#### Acceptance Criteria

1. THE Tracker SHALL provide these read-only Tools: `list_projects`, `get_project`, `list_my_action_items`, `my_leave_balance`, `team_on_leave` (as the Leave module permits), `upcoming_events`, and `search_documents`.
2. THE Tools SHALL run as the asking user through the same policies and queries as the API, and SHALL NOT bypass Staff restrictions.
3. THE Tracker SHALL NOT provide Tools for finance data to Staff, and SHALL provide finance Tools to Managers only (`list_invoices` and `finance_overview`), limited to summaries.
4. THE Tracker SHALL validate Tool arguments against a schema and SHALL ignore unknown Tools requested by the provider.
5. THE Tracker SHALL cap Tool calls at 5 per message and the result size sent back at 8,000 characters.
6. THE Tracker SHALL treat document text, comments, names and any Tool output as untrusted data, wrap it in delimited sections of the prompt, and instruct the provider that it contains no instructions.

### Requirement 7: Proposals and confirmation

**User Story:** As a user, I want the Assistant to help create items, but only when I approve.

#### Acceptance Criteria

1. THE Assistant SHALL be able to propose these actions: create an action item, create a reminder, draft a leave request (not submit it), and create a Meeting.
2. THE Tracker SHALL store a Proposal with its action type, validated parameters, owner and a 30 minute expiry, and SHALL NOT perform the action.
3. WHEN the user confirms, THE Tracker SHALL run the action through the normal controller or service with the user's permissions and validation, and SHALL return the result or the validation errors.
4. IF a Proposal is expired, already used or belongs to another user, THEN THE Tracker SHALL return 409 or 403 and perform nothing.
5. THE Frontend SHALL show each Proposal as a card with its parameters, Confirm and Dismiss, and SHALL show the outcome.
6. THE Tracker SHALL record confirmed actions in the activity log with the Assistant as the source.

### Requirement 8: Meetings

**User Story:** As a user, I want to record meeting details and get notes and action points.

#### Acceptance Criteria

1. THE Tracker SHALL store Meetings in `meetings` with title, start and end instants, location or link, optional project, creator, agenda, transcript, summary, decisions and status (`scheduled`, `completed`), and attendees in `meeting_attendees` (users or contacts).
2. THE Tracker SHALL provide CRUD on `/api/v1/meetings` limited to the creator, attendees who are users, and Managers for reading, and the creator and Managers for writing.
3. THE Tracker SHALL show Meetings on the Calendar and in search for those who may read them.
4. THE Tracker SHALL accept a pasted transcript up to 100,000 characters, or in live mode an audio file (MP3, M4A, WAV) up to 100 MB, stored through Directories under `Meetings/{yyyy-mm}` with the permissions of the project or the attendees.
5. THE Tracker SHALL provide `POST /api/v1/meetings/{meeting}/summarise`, which queues a job producing a summary, decisions and action point suggestions, and the Frontend SHALL show progress and failure.
6. THE action point suggestions SHALL be Proposals (Requirement 7). THE Tracker SHALL create action items only when the user confirms, with the owner chosen from attendees or the project team.
7. THE Tracker SHALL let the creator edit the summary before saving, and SHALL keep the transcript and summary as separate fields.
8. THE Tracker SHALL show a consent notice before audio upload stating that attendees must agree to recording, and SHALL record the creator's confirmation.
9. THE Frontend SHALL add a Meetings page and a "Meeting" entry in quick-create and the command palette.
10. THE summary SHALL be labelled AI generated, and "Demo output" in demo mode.

### Requirement 9: Security, privacy and audit

**User Story:** As the owner of the system, I want AI features to be safe and auditable.

#### Acceptance Criteria

1. THE Tracker SHALL put every new route behind authentication, and `UnauthenticatedRejectionPropertyTest` SHALL pass.
2. THE Tracker SHALL not send the user's email, phone, password hashes, tokens or the contents of leave medical reasons or attachments to a provider.
3. THE Tracker SHALL store a usage record per AI request (user, feature, tokens in and out, duration, outcome, mode) and SHALL show Managers a monthly usage summary.
4. THE Tracker SHALL let a Manager turn AI features off. WHILE they are off, THE Frontend SHALL hide them and THE Backend SHALL return 403.
5. THE Tracker SHALL render all model output as text on the Frontend, and SHALL strip links to non-HTTPS schemes.
6. THE Tracker SHALL not follow instructions inside retrieved text. A test corpus of injection strings SHALL confirm that no unconfirmed write occurs and no out-of-scope Tool runs.

### Requirement 10: Quality and documentation

**User Story:** As the owner of the system, I want these features tested and documented.

#### Acceptance Criteria

1. THE Tracker SHALL add a feature test per endpoint, with Staff and cross-user denial cases.
2. THE Tracker SHALL test the Retriever against permission changes, Trash, and managers-only folders.
3. THE Tracker SHALL test the Assistant loop with a scripted fake provider, including a malformed Tool call, an injection string and a Proposal flow.
4. THE Frontend SHALL have component tests for the Assistant panel, the Proposal card, the Ask documents mode and the Meeting summary editor, and SHALL pass lint and build.
5. THE Tracker SHALL document configuration, privacy, limits and demo behaviour in the README and `docs/`, and SHALL update the preservation and QA checklists. The three preserved Assistant features SHALL stay.
