# Implementation plan — 240-minute budget

Use this as a review checklist, not an autonomous agent queue. Each package requires explicit developer authorization. Timeboxes are suggestions, not estimates of agent execution.

| Package | Time | Scope / review gate |
|---|---:|---|
| P0 | 25 min | Inspect repository and runtime. Review the EasyPost create, buy, retrieve, and rerate REST contracts and verify which documented buy errors establish a definitive rate rejection. Check test-mode configuration. No implementation by default. |
| P1 | 25 min | Set up Laravel with React/Inertia, Fortify login, logout, and registration only, and MySQL through Compose using `mysql:26.10.0.1`. Preserve the Starter Kit auth tests and verify the protected routes delivered by this package and database connectivity. |
| P2 | 35 min | Implement the approved schema, restrictive foreign keys, owner-scoped access, and shipment input validation. Review persistence of the quote revision and confirmation deadline. Test invalid input and cross-user access. |
| P3 | 50 min | Create and save the cheapest usable USPS quote in USD. Atomically claim confirmation, buy in EasyPost test mode, and store confirmed labels privately. P3.4 and P3.5 are combined as Basic Failure Handling. Use fakes for purchase and failure cases. |
| P4 | 45 min | Build the shipment form, active quote review, and explicit confirmation with the reviewed rate ID and revision. Show the quote deadline and distinguish expired, failed, and unknown outcomes. Add the frontend for label history, viewing, downloading, and printing. |
| P5 | 35 min | Run focused automated tests and the end-to-end smoke check. Verify migrations and the purchase claim against MySQL as well as running the default test suite. Fix scope-critical issues. |
| P6 | 25 min | Complete README, check fresh setup, remove secrets, review diff, document known limitations and next steps. |

## Focused test checklist

Introduce each scenario through TDD in the package that delivers the behavior. P1 covers authentication and the protected routes it ships. Add domain route tests when those routes are introduced. Test the response, saved records or files, and outbound requests as applicable.

### Authentication (P1)

- [ ] Preserve and run existing Starter Kit tests for registration, valid and invalid login, and logout. Add coverage only for gaps.

### Route protection (as routes are introduced)

- [ ] Guests cannot create shipments, access quote review or confirmation, or access label history, viewing, or downloading.

### Resource authorization (P2–P4, as routes are introduced)

- [ ] With two users and persisted records, the non-owner cannot review or confirm the other user's quote or view or download the other user's label.
- [ ] Guest and cross-user confirmation attempts make zero EasyPost calls. Use `Http::fake()` to verify the absence of outbound requests.

### Shipment and confirmation behavior (P2–P3)

- [ ] Invalid address fields, non-US addresses, and invalid package attributes are rejected before calling the provider.
- [ ] An authenticated user creates a shipment and reviews its shipping details and cheapest usable USPS rate in USD within the active flow. Creation and review make no buy call. Without a usable rate, there is no confirmable shipment.
- [ ] Confirmation uses the persisted rate. With a wrong rate ID, a stale revision even when the rate ID matches, or a quote at or past its deadline, confirmation makes zero EasyPost calls. Concurrent confirmations of the same quote initiate at most one buy.
- [ ] A definitive buy rejection marks the shipment failed. A rejected rate directs the user to request a new shipment quotation.
- [ ] Timeouts and other ambiguous buy outcomes mark the shipment unknown and produce no retry. A label error after purchase leaves the shipment purchased and reports an unavailable label. Repeated confirmations in these states make zero EasyPost calls.
- [ ] Successful generation stores the file with the correct ownership and metadata.

### Label access and history (P3–P4, as routes are introduced)

- [ ] History contains exactly the signed-in user's successfully generated labels. Seed a second owner's label and shipments without stored labels to check that they are excluded.
- [ ] With `Storage::fake()`, the owner can view and download the saved private label. History, viewing, and downloading make zero EasyPost calls.
- [ ] A missing label file yields a controlled error.

### End-to-end verification (P5)

- [ ] Manual smoke follows login → quote → review → confirm in test mode → view and download → history → print. A second account cannot access the first account's quote or label.

Use `Http::fake()` at the EasyPost boundary and `Storage::fake()` for private label files. Add a small pure rate-selection unit test in P3 if appropriate. Automated tests use fake credentials. Test the deadline through lazy expiration. Shipment listing, resuming an abandoned flow, and browser abandonment detection are outside the test scope.

Automatic rerating, quote refresh and revision increments, purchase reconciliation, and label recovery are deferred.

## README checklist (1–2 pages)
Include the project overview, exact prerequisites, Compose MySQL startup and migrations, any optional seed accounts, and test API key setup with placeholders. Include run and test commands, assumptions A01–A07 as implemented, and the limits of quote expiry and purchase recovery. Verify the instructions before claiming reproducibility.

## Progress tracking
Mark packages complete only after developer review. If time is tight, favor the complete secure happy path and reproducibility over optional features. Do not silently drop explicit requirements.
