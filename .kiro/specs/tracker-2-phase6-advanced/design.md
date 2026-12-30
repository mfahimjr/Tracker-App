# Design Document

## Overview

Phase 6 adds interfaces and adapters behind feature flags. The shared pieces are `FeatureFlags`, the `ProviderException`, an `HttpAdapter` base class (timeouts, retry, backoff, rate-limit handling, sanitised logging) and the contract test suites. Each domain has an interface, a simulator and, where required, one real adapter: `MyInvoisAdapter`, `QdrantVectorStore`, one alternative `PaymentGateway`, one `Transcriber`.

## Architecture

```mermaid
flowchart LR
    subgraph Frontend
        INV[InvoicePage: EInvoicePanel] --> Api[api/einvoice.ts]
        INT[Integrations tab: flags, status, test, sync] --> Api2[api/integrations.ts]
        GW[Gateway chooser in Settings]
    end
    Api & Api2 --> R[routes/api.php]
    R --> EC[EInvoiceController] & IC[IntegrationController] & PC[PaymentLinkController] & WH[Webhook controllers]
    EC --> ES[Support/EInvoice/Submitter] --> MA[MyInvoisAdapter] & MS[MyInvoisSimulator]
    ES --> Map[InvoiceMapper] & Ready[ReadinessCheck]
    PC --> Gw[PaymentGateway] --> BP[Billplz] & TY[ToyyibPay] & Sim[CHIP/Bayarcash simulators]
    Ret[Retriever] --> VS[VectorStore] --> DB[DatabaseVectorStore] & Q[QdrantVectorStore] & FV[FakeVectorStore]
    MJ[SummariseMeeting job] --> Tr[Transcriber] --> Gl[Gladia] & TS[Speechmatics simulator]
    All[Adapters] --> Base[HttpAdapter] --> FF[FeatureFlags]
```

## Components and Interfaces

### Backend

- `Support/Providers/FeatureFlags`: reads and writes the `settings` table key `flags` (json), `enabled(string)`, `set(string, bool, User)`, enforces Requirement 1.3 through `ProviderRegistry::canEnable()`. Middleware `feature:{flag}` returns 403 `feature_disabled`.
- `Support/Providers/ProviderRegistry`: extends the Phase 5 `IntegrationRegistry`, each provider declares `name`, `category`, `docs_url`, `required_env`, `status()`, `test()`, and optional `sync()`. Status mapping adds `Rate limited` and `Disabled`.
- `Support/Providers/HttpAdapter`: wraps `Http::` with timeout, `retry` using exponential backoff and jitter, 429 and `Retry-After` handling (raising `RateLimited` after the retry budget), sanitised logging through a `Redactor` (keys, bearer tokens, TINs, emails), and mapping to `ProviderException`.
- `Support/Providers/TokenCache`: caches OAuth tokens by provider and environment until 60 seconds before expiry.
- `config/providers.php`: per provider mode, base URLs, timeouts, `allow_live`. Secrets only from env. `.env.example` has placeholders and demo defaults.
- E-invoicing:
  - `Support/EInvoice/ReadinessCheck`, `InvoiceMapper` (invoice and tax profiles to the provider document model, with a decimal formatter operating on integer sen strings), `Submitter` (state machine Pending, Valid, Invalid, Cancelled, Failed), `MyInvoisAdapter` (auth token, submit, get document, cancel, per the official SDK documentation checked at implementation time), `MyInvoisSimulator` (deterministic validation rules mimicking common errors, labelled), `Signer` interface with a no-op simulator signer, and a real signer that reads the certificate from a path or secret store (never the database).
  - `SubmitEInvoice` and `PollEInvoiceStatus` jobs with backoff, `EInvoiceController` (`readiness`, `submit`, `show`, `cancel`, `creditNote`, `debitNote`), `EInvoicePolicy` (CEO and Admin), Resources.
  - Tables: `einvoice_submissions` (id, invoice_id, kind `invoice|credit|debit`, parent_submission_id, provider, mode, submission_uid, document_uuid, long_id, status, errors json, document_hash, response_hash, submitted_at, validated_at, cancelled_at, cancel_reason, timestamps), `tax_profiles` columns on `org_settings` (supplier fields) and `contacts` (customer fields, encrypted TIN and registration number), `invoice_items.classification_code`, `invoice_items.tax_type`.
  - Retention: `audit:prune` excludes this table. No update path alters stored hashes.
- Payments:
  - `PaymentGateway` interface and `PaymentGatewayManager` (default from settings, resolve by link provider). `Billplz` implements it by delegating to the current class. Webhook route per provider `POST /webhooks/payments/{provider}` outside the `web` group, verifying signatures through `verifyWebhook` and storing `webhook_events` with `provider` and a unique `(provider, event_id)`.
  - `ToyyibPayGateway` (default alternative) with `ToyyibPaySimulator`. `ChipSimulator` and `BayarcashSimulator` implement the interface only.
  - `payment_links` and `webhook_events` get a `provider` column, backfilled to `billplz`.
  - A shared `PaymentGatewayContractTest` abstract class that each gateway test extends.
- Vectors:
  - `VectorStore` interface. `DatabaseVectorStore` wraps the current retrieval. `QdrantVectorStore` uses the HTTP API with `HttpAdapter`, collection name from config, points carry `document_id`, `version_id`, `folder_id`, `scope`. Query filters by `folder_id` when the visible folder set is within 500 ids, and always post-filters through `DirectoryAccess`.
  - `SyncVectorPoints` job fired on version stored, pruned, trashed, restored, grants changed (re-scope), with `ai:vector-sync` for rebuilds and a count comparison report.
  - Pinecone and Weaviate simulators implement the interface for tests only.
- Transcription: `Transcriber` interface, `GladiaTranscriber`, `SpeechmaticsSimulator`, `FakeTranscriber`. `PollTranscription` job. Meeting flow in `tracker-2-phase4-ai` calls the interface.
- LLM selection: `AiManager` resolves provider and model names from settings (CEO editable) falling back to config.
- Accounting: `AccountingExport` interface, `CsvAccountingExport` (streamed response, decimal strings from sen), Bukku and Invoice Ninja simulators.
- Docs: `docs/providers/*.md` per adapter and `adding-an-adapter.md`. Each real adapter task starts by fetching the official docs and recording URL and date.

### Frontend

- `features/einvoice/{EInvoicePanel,ReadinessList,SubmissionHistory,CancelDialog}.tsx` in `InvoicePage`, with mode labels. Printable invoice shows validation data only for Valid.
- `features/contacts` tax profile section (Managers). Settings Organisation tab gets the Supplier_Profile form.
- Integrations tab: flags toggles (CEO), status chips with text, Test and Sync buttons, docs links.
- `features/billing/GatewayChooser.tsx` and provider name in payment history.
- `api/einvoice.ts`, `api/integrations.ts` (extended), hooks.

## Data Models

| Table | Change |
| --- | --- |
| `einvoice_submissions` | new, see above |
| `org_settings` | adds supplier tax columns |
| `contacts` | adds customer tax columns (encrypted TIN, registration number) |
| `invoice_items` | adds classification_code, tax_type |
| `payment_links`, `webhook_events` | add provider |
| `settings` | keys `flags`, `payments.default`, `ai.provider`, `ai.models`, `vector.provider` |

## Correctness Properties

### Property 1: Flags gate access
For any flag state, the endpoints of a disabled integration return 403 `feature_disabled`, and a flag cannot be enabled for a provider that is not configured. **Validates: 1.2, 1.3**

### Property 2: Modes never escalate
For any configuration, including missing or invalid credentials, the resolved mode is never more live than configured, and `live` requires the explicit allow flag. **Validates: 1.6, 4.1**

### Property 3: Sen to decimal conversion is exact
For any integer sen amount, the decimal string has exactly two decimal places, parses back to the same sen, and sums of line amounts equal the document total in sen. **Validates: 3.4**

### Property 4: Readiness lists exactly the missing data
For any invoice and profiles, the readiness messages are empty exactly when every required field is present and valid. **Validates: 3.3, 4.2**

### Property 5: Submission state machine
For any sequence of provider responses, statuses follow Pending to Valid, Invalid or Failed, and Valid to Cancelled only, and a Valid invoice cannot be submitted again. **Validates: 4.2, 4.4, 4.5, 4.6**

### Property 6: No production call from demo data
For any seeded or simulator-mode invoice, no HTTP request goes to a production URL. **Validates: 4.8**

### Property 7: Gateway contract
For any gateway and event sequence including duplicates, a payment is recorded at most once, only after a verified signature with matching amount, currency and reference, and never from a redirect. **Validates: 5.1, 5.4, 5.7, 2.4**

### Property 8: Existing links keep their gateway
For any payment link, the gateway used for status and webhook handling is the one that created it, whatever the current default. **Validates: 5.3**

### Property 9: Vector results are permission safe
For any user, folder tree, grants and vector store content (including stale payloads), every returned citation is of a Document the user may view at query time. **Validates: 6.3, 6.6**

### Property 10: Vector sync converges
For any sequence of version, trash, restore and permission events, after the sync jobs run the store holds exactly the points of the live, indexed Documents with the current scope. **Validates: 6.4**

### Property 11: Secrets never leak
For any adapter and configured secret values, responses, log output and audit entries contain none of them. **Validates: 2.2, 9.3**

### Property 12: Retry behaviour
For any failure sequence, the adapter retries at most the budget with non-decreasing delays, honours a retry hint, and raises a `ProviderException` with a safe message. **Validates: 2.1**

### Property 13: CSV export round trip
For any invoices and payments, the CSV parses back to the same sen amounts and identifiers. **Validates: 8.1, 8.3**

## Error Handling

- `ProviderException` carries a code and safe message, mapped to 502 for provider failures, 503 for rate limits with `retry_after`, 422 for readiness and validation, 403 for flags.
- Submission failures leave the invoice untouched. A transient failure retries with backoff then marks `Failed` with the code, and the user can retry.
- Qdrant errors fall back to the database store for the request and record the failure for the status chip.
- Webhook failures return 200 only after durable storage of the event, otherwise 5xx so the provider retries. Invalid signatures return 400 without detail.
- Certificate or credential problems at signing time fail the Submission with a clear code and never expose paths or key material.

## Testing Strategy

- Interface contract test suites (`PaymentGatewayContractTest`, `VectorStoreContractTest`, `TranscriberContractTest`, `AccountingExportContractTest`) run against every implementation and simulator.
- `Http::fake()` with sanitised fixtures for each real adapter, and property style tests for Properties 1 to 5, 7 to 13 with seeded generators.
- A "no production host" test sets production base URLs and fails on any outgoing request in simulator and sandbox modes.
- Frontend tests for the e-invoice panel states, readiness list, flags screen, gateway chooser, and mode labels.
- Manual QA with real sandbox credentials is listed and explicitly marked not run when credentials are absent.
