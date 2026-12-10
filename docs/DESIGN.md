# Technical design

Status: approved design for the prototype. Implementation proceeds through the review gates in PLAN.md.

## Architecture
A single Laravel application serves React through Inertia. Fortify provides session-based login, logout, and registration only. Docker Compose provisions MySQL using `mysql:26.10.0.1`. Laravel's HTTP Client calls the EasyPost REST API in test mode. Shipment creation, purchase, and label download run synchronously on the backend.

```mermaid
flowchart LR
    U[React / Inertia] --> B[Laravel application]
    B --> E[EasyPost API - test mode]
    B --> D[(MySQL 26.10 via Docker Compose)]
    B --> F[Private local storage]
```

## Responsibility boundaries
- HTTP layer authenticates, validates, authorizes access, and returns Inertia responses or streams files.
- Shipping operations create and save quotes, claim confirmations, handle purchases, and store labels.
- The EasyPost adapter uses Laravel's HTTP Client to handle credentials, requests, and response mapping.
- Eloquent persists the three domain entities. Laravel Storage writes and retrieves private label files.
- React collects shipment inputs, shows the quote and confirmation deadline, displays progress and errors, and provides label history and printing.

## Core operation

### Create and review a quote

1. Validate the authenticated user's US addresses and parcel, then create an EasyPost shipment.
2. Filter for USPS rates in USD with a valid rate ID for the shipment and a purchase amount that fits the schema. Compare those amounts numerically. If no rate qualifies, return a clear error.
3. Persist the owner, input snapshots, external shipment ID, and selected quote as pending, with revision 1 and a 15-minute deadline. Show the saved service, price, and deadline for explicit confirmation.

Show the shipment details only to the authenticated owner during the active review and confirmation flow. Users who leave the flow start a new shipment. The pending quote expires lazily at its original deadline. The application has no shipment history, resume flow, or mechanism that detects when a page is abandoned.

### Confirm and store a label

1. Require the reviewed rate ID and quote revision. Atomically claim the owner's pending, unexpired, unpurchased shipment only when both values match and the persisted external IDs and USPS USD quote are valid. Commit the claim before making HTTP calls.
2. Call EasyPost's buy endpoint in test mode using the persisted shipment and rate IDs.
3. On confirmed purchase, record the purchase and download the label server-side using the provider response. Apply bounded timeouts and file type and size checks. Store the file under a generated private path, persist the label metadata, and report label success once both are available.
4. On a definitive rejection, mark the shipment failed. For a rejected rate, direct the user to request a new shipment quotation. On an ambiguous purchase outcome, mark the shipment unknown and block further confirmation.

### View label history

Build history from saved shipping labels joined to the authenticated owner's shipments. Shipments without a saved label stay out of history, including purchases whose labels could not be stored. For viewing or downloading, authorize access through shipment ownership and stream the private local file. Printing uses browser controls. History, viewing, and downloading make no EasyPost calls.

## Data model

[SCHEMA.md](SCHEMA.md) defines Users, Shipments, and Shipping Labels. A user owns many shipments. Each shipment holds the reviewed quote and can have one stored label. Label authorization follows shipment ownership. Use restrictive foreign keys. The prototype exposes no account deletion flow.

`App\Shipping\Quote` is a read-only PHP snapshot of the selected rate and the shipment state needed for confirmation. Its values come from the shipment record. The typed constructor accepts any values of the declared types, including expired deadlines and unsupported amounts. `isUsable()` checks whether the amount is nonnegative USD and fits `DECIMAL(10,2)`. `allows()` evaluates whether the user can confirm the exact quote at the supplied time. The purchase claim must still enforce those rules atomically against the current shipment row.

## Failure boundaries
- Ordinary expiration is derived when accessing a pending shipment at or after its deadline. Reject confirmation and require a new shipment quote without calling EasyPost.
- Use a small allowlist of documented EasyPost codes in client-error responses from buy. HTTP status alone cannot establish a definitive rejection. A failed pre-buy verification releases the claim because no buy request was sent.
- Treat timeouts and other unverified outcomes as unknown. Confirmations of unknown or still-purchasing shipments remain blocked. Automatic rerating, purchase reconciliation, and label recovery are deferred.
- EasyPost, MySQL, and the local filesystem commit independently. If purchase is confirmed but the file or label row cannot be saved, report the label as unavailable, preserve the confirmed purchase where possible, and clean up an orphaned local file where possible. A repeated confirmation must never issue another buy after this failure.

## Security and configuration
- Require authentication for shipment creation, quote review, confirmation, label history, viewing, and downloading. Derive the user ID from the session and enforce resource ownership on quote and label access. Reject unauthorized, expired, and stale confirmations before making any EasyPost call.
- Store labels on the private filesystem and serve them from authenticated streaming routes.
- Keep the provider test key in server-side environment configuration. Include placeholders in `.env.example`.
- Use Laravel validation, authenticated web sessions, CSRF protection, and sanitized errors.
- Ensure local storage survives application restarts; if containerized, use a persistent volume. Multi-instance deployment would require shared storage (e.g. S3) and recovery improvements.

## Verification references
EasyPost documents shipment creation, purchase, the default PNG format, and checking for an existing postage label after an uncertain buy. [Shipment API](https://docs.easypost.com/docs/shipments) · [Rate API](https://docs.easypost.com/docs/shipments/rates)

The prototype recognizes `SHIPMENT.MISSING_RATE` and `SHIPMENT.RATE.CARRIER_ACCOUNT_INVALID` as rate rejections and `SHIPMENT.MISSING_INFORMATION` as a purchase rejection. The JSON confirmation response uses `rate_rejected`, `purchase_rejected`, `purchase_unknown`, or `label_unavailable` as applicable. Provider behavior has been exercised with fakes. [EasyPost Errors Guide](https://docs.easypost.com/guides/errors-guide)
