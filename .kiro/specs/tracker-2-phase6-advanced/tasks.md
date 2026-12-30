# Implementation Plan: Phase 6 Advanced Integrations

## Overview

Add the shared provider framework, then MyInvois, the payment gateway abstraction with one alternative, the Qdrant vector store, transcription and LLM selection, and the accounting export. Every adapter task starts by reading the provider's official documentation and recording it in `docs/providers/`. Tasks marked with `*` are optional tests.

## Tasks

- [ ] 1. Provider framework
  - [ ] 1.1 Create `config/providers.php`, `FeatureFlags`, `ProviderRegistry`, `feature:{flag}` middleware, `ProviderException`, `HttpAdapter`, `Redactor` and `TokenCache`
    - _Requirements: 1.1, 1.2, 2.1, 2.2, 2.3_
  - [ ] 1.2 Add flag endpoints (CEO), `POST /integrations/{provider}/test` and `/sync`, audit entries and status mapping
    - _Requirements: 1.3, 1.4, 1.5, 1.6_
  - [ ] 1.3* Write property tests for flags, mode resolution, retry behaviour and secret redaction
    - **Property 1**, **Property 2**, **Property 11**, **Property 12**
    - **Validates: Requirements 1.2, 1.3, 1.6, 2.1, 2.2, 9.3**
  - [ ] 1.4 Write `docs/providers/adding-an-adapter.md`
    - _Requirements: 2.7_

- [ ] 2. E-invoicing data
  - [ ] 2.1 Create migrations for `einvoice_submissions`, supplier and customer tax columns, and item classification and tax type
    - _Requirements: 3.1, 3.2, 4.3_
  - [ ] 2.2 Add tax profile fields to Org_Settings and contact FormRequests, Resources (hidden from Staff) and encrypted casts
    - _Requirements: 3.1, 3.2_
  - [ ] 2.3 Implement `ReadinessCheck` and the decimal formatter, and the readiness endpoint
    - _Requirements: 3.3, 3.4_
  - [ ] 2.4* Write property tests for sen conversion and readiness
    - **Property 3**, **Property 4**
    - **Validates: Requirements 3.3, 3.4**

- [ ] 3. MyInvois adapter
  - [ ] 3.1 Read the official MyInvois documentation, record it in `docs/providers/myinvois.md` with the check date
    - _Requirements: 2.6_
  - [ ] 3.2 Implement `InvoiceMapper`, `Signer` (simulator and real), `MyInvoisSimulator`, `MyInvoisAdapter`
    - _Requirements: 4.1, 4.3, 4.8_
  - [ ] 3.3 Implement `Submitter` state machine, `SubmitEInvoice` and `PollEInvoiceStatus` jobs
    - _Requirements: 4.2, 4.4, 4.5_
  - [ ] 3.4 Implement `EInvoiceController` (submit, show, cancel, credit note, debit note), policy, Resources, retention exclusion
    - _Requirements: 4.6, 4.7, 4.9_
  - [ ] 3.5* Write property tests for the state machine and the no-production-host rule
    - **Property 5**, **Property 6**
    - **Validates: Requirements 4.2, 4.4, 4.6, 4.8**
  - [ ] 3.6 Write feature tests with `Http::fake()` for success, invalid, cancel, credit note, readiness failure and Staff denial
    - _Requirements: 4.11, 9.2_

- [ ] 4. Checkpoint
  - Run `php artisan test` and `vendor/bin/pint`. Ask the user if questions arise.

- [ ] 5. Payment gateways
  - [ ] 5.1 Create the `provider` column migration with backfill, the `PaymentGateway` interface and `PaymentGatewayManager`
    - _Requirements: 5.1, 5.2, 5.3_
  - [ ] 5.2 Refactor Billplz to implement the interface, with the existing Billplz tests unchanged and passing
    - _Requirements: 5.1_
  - [ ] 5.3 Write `PaymentGatewayContractTest` and run it for Billplz
    - _Requirements: 5.7_
  - [ ] 5.4 Read the alternative provider's official documentation, record it, implement its adapter, simulator and webhook route
    - _Requirements: 2.6, 5.4_
  - [ ] 5.5 Add CHIP and Bayarcash simulators and the gateway chooser endpoint (CEO)
    - _Requirements: 5.3, 5.5_
  - [ ] 5.6* Write property tests for the gateway contract and link ownership
    - **Property 7**, **Property 8**
    - **Validates: Requirements 5.3, 5.4, 5.7**

- [ ] 6. Vector store
  - [ ] 6.1 Define `VectorStore`, wrap current retrieval as `DatabaseVectorStore`, add `FakeVectorStore` and `VectorStoreContractTest`
    - _Requirements: 6.1_
  - [ ] 6.2 Read the Qdrant documentation, record it, implement `QdrantVectorStore` with collection checks and fallback
    - _Requirements: 2.6, 6.2, 6.5, 6.6_
  - [ ] 6.3 Implement `SyncVectorPoints`, event hooks, and `ai:vector-sync` with a count report
    - _Requirements: 6.4_
  - [ ] 6.4 Apply post-query permission filtering and citation re-check in the Retriever
    - _Requirements: 6.3_
  - [ ] 6.5 Add Pinecone and Weaviate simulators
    - _Requirements: 6.7_
  - [ ] 6.6* Write property tests for permission safety and sync convergence
    - **Property 9**, **Property 10**
    - **Validates: Requirements 6.3, 6.4, 6.6**

- [ ] 7. Transcription, LLM selection, accounting
  - [ ] 7.1 Define `Transcriber`, `FakeTranscriber`, `TranscriberContractTest`, implement the chosen provider after reading its documentation, add the Speechmatics simulator and `PollTranscription`
    - _Requirements: 2.6, 7.1, 7.2_
  - [ ] 7.2 Add settings-driven provider and model selection in `AiManager` and the shared AI contract tests
    - _Requirements: 7.3, 7.4, 7.5_
  - [ ] 7.3 Define `AccountingExport`, implement `CsvAccountingExport` and its endpoint, add Bukku and Invoice Ninja simulators
    - _Requirements: 8.1, 8.2, 8.3_
  - [ ] 7.4* Write property test for the CSV round trip
    - **Property 13**
    - **Validates: Requirements 8.1, 8.3**

- [ ] 8. Checkpoint
  - Run `php artisan test`. Ask the user if questions arise.

- [ ] 9. Frontend
  - [ ] 9.1 Build the Supplier_Profile form, contact tax profile section and `api/einvoice.ts` with hooks
    - _Requirements: 3.1, 3.2_
  - [ ] 9.2 Build `EInvoicePanel`, `ReadinessList`, `SubmissionHistory`, `CancelDialog`, mode labels and the printable validation data
    - _Requirements: 4.4 to 4.8, 4.10_
  - [ ] 9.3 Extend the Integrations tab with flags, statuses, Test and Sync, and add `GatewayChooser` and provider names in payment history
    - _Requirements: 1.2, 1.4, 5.2, 5.3_
  - [ ] 9.4 Add accounting export to Billing
    - _Requirements: 8.1_
  - [ ] 9.5 Write component tests for these screens
    - _Requirements: 9.5_

- [ ] 10. Documentation and final checks
  - [ ] 10.1 Update README, runbook (going live per provider), security review, preservation and QA checklists with the sandbox steps marked not run without credentials
    - _Requirements: 9.4, 9.6_
  - [ ] 10.2 Run `UnauthenticatedRejectionPropertyTest`, route authorisation test, `php artisan test`, `vendor/bin/pint`, `npm run lint`, `npm run build` and frontend tests
    - _Requirements: 9.1, 9.5_

- [ ] 11. Final checkpoint
  - Ensure all tests pass. Ask the user if questions arise.
