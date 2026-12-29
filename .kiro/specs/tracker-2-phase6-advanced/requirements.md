# Requirements Document

## Introduction

This spec covers Phase 6 of the master prompt, "Optional advanced integration": LHDN MyInvois e-invoicing, and provider abstractions for alternative payment, AI, vector search, transcription and accounting providers. The master prompt says MyInvois is "an advanced integration, not a launch prerequisite", that it is "separately gated", and that alternatives need "provider abstractions ... avoid redundant implementations". Everything here is behind feature flags and starts disabled.

Existing groundwork (from earlier specs):
- Billplz adapter with `simulator`, `sandbox` and `live` modes, signed webhooks and idempotent payments (`App\Support\Billplz`, `InvoicePayments`).
- `AiProvider`, `Retriever` and `document_chunks` (`tracker-2-phase4-ai`), geocoder, weather and Gmail adapters, and the `IntegrationRegistry`, status and test pattern (`tracker-2-phase5-platform`).
- Invoices with line items, tax, discount, payments and Directories attachments.

Out of scope:
- Production submissions of any kind from demo data. No synthetic production submissions, ever.
- Treating ordinary invoices or Billplz receipts as validated e-Invoices.
- Re-implementing a provider that adds nothing beyond an existing one. Alternatives get an interface and a simulator only, and a real adapter when the business chooses that provider.
- Payroll and statutory contributions, which were removed and must not return.

Assumptions taken without asking, to be confirmed at review:
- **Real adapters in this spec:** MyInvois (sandbox first), Qdrant (the master prompt names it as the vector store) and one alternative payment provider, chosen by the business before the task starts. Default proposal: toyyibPay. Pinecone, Weaviate, Speechmatics, Gladia, CHIP, Bayarcash, Bukku and Invoice Ninja get contracts, simulators and a documented "add an adapter" guide only.
- **Provider facts are not assumed.** Endpoints, authentication, field names, quotas, prices and sandbox rules are read from each provider's official documentation at implementation time and recorded in `docs/providers/{name}.md` with the date checked. Nothing in this spec fixes them.
- **MyInvois onboarding** (a registered taxpayer, an intermediary or direct integration decision, client credentials, certificate for signing where required) is a business step done outside this spec. Until credentials exist, the adapter runs in `simulator` mode, which labels every document "Simulated, not submitted to LHDN".
- **Who may use it:** CEO and Admin only, matching Finance.
- **Qdrant** replaces PHP-side embedding comparison from `tracker-2-phase4-ai` for retrieval when enabled. The MySQL FULLTEXT path stays as the fallback.

## Glossary

- **Tracker**, **Frontend**, **Backend**, **Manager**: as in earlier specs.
- **E_Invoice**: A document submitted to LHDN MyInvois for validation.
- **MyInvois_Adapter**: The Backend adapter for the MyInvois API.
- **Submission**: One attempt to send an invoice, credit note or debit note to MyInvois, with its status and LHDN identifiers.
- **Supplier_Profile**: The company's tax identity data needed on an E_Invoice (name, TIN, registration, SST, address, MSIC code, contact).
- **Customer_Tax_Profile**: The tax identity data of a client needed on an E_Invoice.
- **Payment_Gateway**: The interface implemented by Billplz and any alternative payment provider.
- **Vector_Store**: The interface for storing and querying embeddings, with Qdrant as the real implementation.
- **Transcriber**: The interface for converting meeting audio to text.
- **Accounting_Export**: The interface for pushing invoices and payments to an external accounting system.
- **Feature_Flag**: A Manager-controlled switch, stored in settings, that enables an integration. Default off.

## Requirements

### Requirement 1: Feature flags and gating

**User Story:** As the owner of the system, I want advanced integrations off until I choose to enable them.

#### Acceptance Criteria

1. THE Tracker SHALL provide a Feature_Flag per advanced integration (`einvoice`, `payments.{provider}`, `vector.{provider}`, `transcribe.{provider}`, `accounting.{provider}`), default off, editable by CEO only, recorded in the Audit_Log.
2. WHILE a Feature_Flag is off, THE Backend SHALL return 403 with code `feature_disabled` from its endpoints, and THE Frontend SHALL hide its entry points.
3. THE Tracker SHALL not enable a flag whose provider is `not configured`, and SHALL return 422 explaining what is missing, naming variables and never values.
4. THE Integrations page SHALL show each provider with the statuses Connected, Not configured, Sandbox, Demo, Error, Disabled and Rate limited, and SHALL show Connected only after a successful connection test.
5. THE Tracker SHALL provide `POST /api/v1/integrations/{provider}/test` and `POST /api/v1/integrations/{provider}/sync` for providers that support them, limited to CEO and Admin, rate limited, and recorded in the Audit_Log.
6. THE Tracker SHALL keep every mode default to a simulator or demo value and SHALL never switch to live because credentials are missing or invalid.

### Requirement 2: Adapter standards

**User Story:** As a maintainer, I want every adapter to behave the same way.

#### Acceptance Criteria

1. THE Tracker SHALL give each real adapter server-side credentials only, configurable timeouts, retries with exponential backoff and jitter, rate limit handling that honours the provider's retry hint, sanitised logs, and provider-specific error mapping into a common `ProviderException` with a safe message.
2. THE Tracker SHALL never log request bodies containing personal or tax data, credentials, tokens or signatures.
3. THE Tracker SHALL cache access tokens until shortly before expiry in the cache store, encrypted at rest where stored in the database.
4. THE Tracker SHALL verify webhook signatures and reject replays for every provider that sends webhooks, and SHALL process each event at most once by an idempotency key.
5. THE Tracker SHALL provide for each adapter a simulator or fake that is deterministic and makes no network call, and SHALL label its output.
6. THE Tracker SHALL document in `docs/providers/{name}.md` the official documentation URL, the date it was checked, authentication, sandbox rules, limits, required variables and known restrictions, and SHALL NOT state unverified limits or prices.
7. THE Tracker SHALL provide `docs/providers/adding-an-adapter.md` describing the contract, simulator, tests, status and flag steps.

### Requirement 3: Tax profiles for e-invoicing

**User Story:** As a Manager, I want the tax details needed for e-invoices stored once.

#### Acceptance Criteria

1. THE Tracker SHALL store a Supplier_Profile in Org_Settings with fields validated in a FormRequest (TIN, business registration number, optional SST registration, MSIC code and description, address with state and country codes, phone, email).
2. THE Tracker SHALL store a Customer_Tax_Profile on a client contact (TIN, registration or identity type and number, address, email), editable by Managers only, and SHALL treat these values as personal data hidden from Staff.
3. THE Tracker SHALL provide a readiness check per invoice that lists missing Supplier_Profile fields, missing Customer_Tax_Profile fields, line items without a classification code, and tax types not mapped, as a list of messages.
4. THE Tracker SHALL keep money as integer sen and SHALL convert to the decimal format the provider requires only inside the adapter, with tests showing no rounding drift.

### Requirement 4: MyInvois submission

**User Story:** As a Manager, I want to submit an issued invoice to LHDN and see the result.

#### Acceptance Criteria

1. THE Tracker SHALL read `MYINVOIS_MODE` (`simulator` default, `sandbox`, `live`), the client id and secret, base URLs and an optional intermediary TIN from configuration, with the missing-configuration rule of Requirement 1.6, and `live` SHALL additionally require `MYINVOIS_ALLOW_LIVE=true`.
2. THE Tracker SHALL allow submission only for invoices whose status is Sent, Partially paid or Paid, that pass the readiness check, and that are not already submitted successfully, with 422 otherwise.
3. THE MyInvois_Adapter SHALL map an invoice to the provider's document format, sign it where the provider requires it, submit it, and store a Submission with the provider's submission identifier, document UUID, long identifier, status, validation errors, timestamps and the submitted document hash. THE Tracker SHALL NOT store the signing certificate's private key in the database.
4. THE Tracker SHALL queue each submission, track its status by polling or provider notification with backoff, and show statuses Pending, Valid, Invalid, Cancelled and Failed.
5. WHEN a submission is Invalid, THE Tracker SHALL show the provider's validation messages in plain text, keep the invoice unchanged and allow a corrected resubmission as a new Submission.
6. THE Tracker SHALL support cancelling a Valid document within the provider's allowed period, with a reason, and SHALL support credit notes and debit notes linked to the original invoice, each as its own Submission.
7. THE Tracker SHALL show the validation link or QR data the provider returns on the invoice page and printable invoice only for Valid documents.
8. THE Tracker SHALL label simulator and sandbox submissions "Simulated, not submitted to LHDN" or "Sandbox", on screen, in the PDF and in exports, and SHALL NOT make a production call from any seeded or demo invoice.
9. THE Tracker SHALL store the original and the provider response payload hashes for audit, and SHALL keep Submission records for at least 7 years, excluded from the audit log purge.
10. THE Tracker SHALL state in the UI that ordinary invoices and Billplz receipts are not validated e-Invoices unless a Submission is Valid.
11. THE Tracker SHALL provide a feature test per endpoint with the adapter faked, including readiness failure, invalid, cancel and credit note paths.

### Requirement 5: Payment gateway abstraction and an alternative provider

**User Story:** As a Manager, I want to choose a payment provider without changing invoices.

#### Acceptance Criteria

1. THE Tracker SHALL define a `PaymentGateway` interface with `createLink`, `status`, `verifyWebhook` and `normaliseEvent`, and SHALL refactor Billplz to implement it with no change in behaviour, proved by the existing Billplz tests passing unchanged.
2. THE Tracker SHALL store the provider name on each payment link and webhook event, and SHALL show it in the invoice payment history.
3. THE Tracker SHALL allow one active default gateway chosen by a CEO setting, and SHALL keep existing links working with the gateway that issued them.
4. THE Tracker SHALL implement one alternative provider adapter, the one named in the Assumptions, with a simulator, and SHALL follow the same rules as Billplz: never mark paid from a browser redirect, verify the signature, confirm amount, currency and reference, and apply idempotently.
5. THE Tracker SHALL provide simulators only for the other listed payment providers (CHIP, Bayarcash) to prove the interface, behind their flags, and SHALL NOT claim they work in live mode.
6. THE Tracker SHALL never execute or start a payment from the AI Assistant.
7. THE Tracker SHALL test each gateway with the same shared contract test suite.

### Requirement 6: Vector store abstraction with Qdrant

**User Story:** As a Manager, I want large document collections searched with a vector database.

#### Acceptance Criteria

1. THE Tracker SHALL define a `VectorStore` interface with `upsert`, `delete`, `query` and `health`, and implementations `DatabaseVectorStore` (existing behaviour), `QdrantVectorStore` and a `FakeVectorStore`.
2. THE Qdrant adapter SHALL store with each point the Document id, Version id, Folder id and a permission scope tag, and SHALL NOT store the text of restricted documents beyond what retrieval needs.
3. THE Tracker SHALL apply the user's Effective_Access in the Backend after the query and again before returning a citation, so that a stale payload never exposes an inaccessible document, and SHALL also filter in the query by folder ids where the list is within a size bound.
4. THE Tracker SHALL synchronise deletes, trash, restore, permission changes and version changes to Qdrant through queued jobs, and provide `ai:vector-sync` to rebuild a collection, reporting counts that differ.
5. THE Tracker SHALL create collections with the embedding dimension of the configured model and refuse to query a collection whose dimension differs.
6. THE Tracker SHALL fall back to the database store and show a warning on the Integrations page when Qdrant is unreachable, and SHALL never return results from a different permission scope.
7. THE Tracker SHALL provide contracts and simulators only for Pinecone and Weaviate.

### Requirement 7: Transcription and LLM alternatives

**User Story:** As a Manager, I want to change AI providers without changing features.

#### Acceptance Criteria

1. THE Tracker SHALL define a `Transcriber` interface with `submit`, `status` and `fetch`, implement the provider chosen in the Assumptions' follow-up (default Gladia, per the master prompt's provider list) with a simulator, and keep Speechmatics as a contract and simulator.
2. THE Tracker SHALL process transcription as a queued, polled job, never hold a web request open, and delete provider-side audio after fetching where the provider allows it.
3. THE Tracker SHALL allow a CEO to set the provider and model names for text generation and embeddings in settings, from a list of configured providers, without code changes.
4. THE Tracker SHALL keep a provider-independent request and response shape, and SHALL pass the shared AI contract tests (determinism of the fake, tool call format, error mapping) for every adapter.
5. THE Tracker SHALL keep the rules of `tracker-2-phase4-ai` for permission filtering, citations, confirmations and privacy for every provider, and SHALL show the active provider name to Managers only.

### Requirement 8: Accounting export contract

**User Story:** As a Manager, I want a path to an external accounting system later.

#### Acceptance Criteria

1. THE Tracker SHALL define an `AccountingExport` interface (`pushInvoice`, `pushPayment`, `status`) and implement a `CsvAccountingExport` that produces a downloadable CSV of invoices and payments for a date range, for CEO and Admin.
2. THE Tracker SHALL provide simulators only for Bukku and Invoice Ninja behind their flags.
3. THE CSV SHALL use integer sen converted to a decimal string without floating point, a fixed column order documented in `docs/`, and UTF-8 with a byte order mark option.

### Requirement 9: Security and quality

**User Story:** As the owner of the system, I want these integrations safe and tested.

#### Acceptance Criteria

1. THE Tracker SHALL put every new route behind authentication and authorisation, and the route authorisation test and `UnauthenticatedRejectionPropertyTest` SHALL pass, with the webhook routes in the documented allow-list.
2. THE Tracker SHALL test every adapter with `Http::fake()` and recorded sanitised fixtures, and SHALL include a contract test suite per interface that every adapter and simulator passes.
3. THE Tracker SHALL provide a test that no response, log line or audit entry contains a configured secret value, for every adapter.
4. THE Tracker SHALL add a QA checklist section with the sandbox steps that need real provider credentials, marked "not run without credentials", and SHALL report in the final summary which live checks were not performed.
5. THE Frontend SHALL pass `npm run lint` and `npm run build`, and have component tests for the e-invoice panel, readiness list, gateway chooser and flags screen.
6. THE Tracker SHALL update the preservation and QA checklists, README, runbook (including how to go live with each provider) and the security review.
