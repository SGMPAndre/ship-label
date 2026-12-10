# ShipLabel — Database Schema

Status: approved design for the prototype. Migrations require separate package authorization.
Target: MySQL 26.10 via Docker Compose (`mysql:26.10.0.1`), Laravel/Eloquent. This document defines the persistence contract for SPEC.md, DESIGN.md, and PLAN.md.

## Context and scope

The application uses Laravel, React/Inertia, and Fortify sessions with login, logout, and registration only. The backend calls the EasyPost REST API synchronously through Laravel's HTTP Client using test credentials. Labels are stored on Laravel's private local disk. MySQL stores metadata and relative file paths.

The workflow has two steps. The backend creates an EasyPost shipment and persists it locally with the cheapest usable USPS rate in USD. The user reviews the saved quote and explicitly confirms purchase. The backend claims the confirmation before calling `/buy` and storing the label.

Shipment records support the active confirmation flow, concurrency control, and traceability. Persistent user history is a list of successfully generated shipping labels. Abandoned shipment records remain internal and expire lazily.

## Domain entities and relationships

```mermaid
erDiagram
    users ||--o{ shipments : owns
    shipments ||--o| shipping_labels : produces
```

The design uses three domain tables alongside Laravel's infrastructure tables. A shipment can exist without a label. Every label belongs to exactly one shipment and inherits its ownership.

## users

Retain the starter kit's existing users migration, authentication fields, primary key and unique email constraint. Do not recreate or modify it without a demonstrated requirement.

## shipments

| Column | MySQL type | Nullable | Notes |
|---|---|---|---|
| id | BIGINT UNSIGNED | No | PK, auto increment |
| user_id | BIGINT UNSIGNED | No | FK to users.id |
| easypost_shipment_id | VARCHAR(255) | No | Unique external identifier |
| from_address | JSON | No | Validated origin snapshot |
| to_address | JSON | No | Validated destination snapshot |
| weight | DECIMAL(10,3) | No | Ounces, positive |
| length | DECIMAL(10,3) | No | Inches, positive |
| width | DECIMAL(10,3) | No | Inches, positive |
| height | DECIMAL(10,3) | No | Inches, positive |
| easypost_rate_id | VARCHAR(255) | No | Selected rate identifier |
| carrier | VARCHAR(50) | No | USPS only |
| service | VARCHAR(100) | No | Selected USPS service |
| rate_amount | DECIMAL(10,2) | No | Quoted amount, nonnegative |
| currency | CHAR(3) | No | USD for this prototype |
| quote_revision | INT UNSIGNED | No | Defaults to 1 and remains part of confirmation validation |
| status | VARCHAR(30) | No | Application lifecycle; defaults to pending |
| expires_at | TIMESTAMP | No | Confirmation deadline |
| purchased_at | TIMESTAMP | Yes | When purchase is confirmed |
| created_at | TIMESTAMP | No | Creation time |
| updated_at | TIMESTAMP | No | Last update time |

Create the initial local record before purchase, after EasyPost returns a shipment and a usable USPS rate in USD. If no usable rate is available, return an actionable error without creating a confirmable local shipment.

Addresses are shipment-specific snapshots (value objects), not independently managed entities. Example shape:

```json
{
  "name": "John Smith",
  "street1": "123 Main Street",
  "street2": null,
  "city": "San Francisco",
  "state": "CA",
  "zip": "94104",
  "country": "US",
  "phone": "4155550100"
}
```

Validate both address objects and their required fields on the backend; enforce US-only addresses. Confirm required/optional fields against the integration contract. Preserve ZIP codes and phone numbers as strings. Use Eloquent JSON/array casts; JSON storage does not replace validation. Store money as decimal, not floating point. Validate precision and supported currency before persisting or comparing rates. Keep timestamps consistently in UTC.

## shipping_labels

| Column | MySQL type | Nullable | Notes |
|---|---|---|---|
| id | BIGINT UNSIGNED | No | PK, auto increment |
| shipment_id | BIGINT UNSIGNED | No | FK to shipments.id; unique |
| easypost_label_id | VARCHAR(255) | No | Unique external label identifier |
| file_path | VARCHAR(255) | No | Relative path on private disk |
| mime_type | VARCHAR(50) | No | e.g. image/png |
| tracking_code | VARCHAR(100) | Yes | External tracking code, if provided |
| created_at | TIMESTAMP | No | Creation time |
| updated_at | TIMESTAMP | No | Last update time |

Example path: `shipping-labels/42/label.png`. Store the actual file privately, not merely its remote URL. Do not expose public storage paths or provider URLs to the browser. A label record represents a successfully stored artifact; a purchased shipment may temporarily have no label record if downloading or storing the file fails.

## Constraints and access patterns

- Primary keys on all tables; foreign keys for `shipments.user_id` and `shipping_labels.shipment_id`.
- Unique `shipments.easypost_shipment_id`, `shipping_labels.easypost_label_id` and `shipping_labels.shipment_id`.
- For label history, join stored labels through shipments and filter by `shipments.user_id`. Verify index suitability against that query.
- Use `User::shipments()` (hasMany), `Shipment::user()` (belongsTo), `Shipment::shippingLabel()` (hasOne), `ShippingLabel::shipment()` (belongsTo).
- Use `ON DELETE RESTRICT` for both foreign keys. The prototype exposes no account deletion flow.
- Apply `EnsureShipmentOwner` to authenticated quote review and confirmation routes with a bound `shipment` parameter. Scope label history, viewing, and downloading to the authenticated owner through the shipment. Use the submitted rate ID and revision only to check that confirmation matches the saved quote. Use persisted provider identifiers and quote values for purchase.

## Shipment lifecycle

Use a PHP backed enum with an Eloquent cast and a VARCHAR column. Proposed persisted values:

| Status | Meaning |
|---|---|
| pending | Quoted; awaiting confirmation |
| purchasing | Confirmation claimed by one request while it handles verification and purchase |
| purchased | EasyPost purchase confirmed; label persistence may still be incomplete |
| failed | Definitive purchase rejection. A rejected rate requires a new shipment quotation. |
| unknown | Purchase outcome uncertain (e.g. timeout) |

`expired` is derived only for pending shipments with `expires_at <= now`. The 15-minute window is a local confirmation deadline, independent of the provider's rate validity. Reject expired confirmations before contacting EasyPost and require a new shipment quote and review. Purchased and uncertain shipments retain their state when the deadline passes.

```mermaid
stateDiagram-v2
    [*] --> pending
    pending --> expired: deadline passes (derived)
    pending --> purchasing: atomic confirmation claim
    purchasing --> purchased: confirmed success
    purchasing --> pending: pre-buy verification failed
    purchasing --> failed: definitive rejection
    purchasing --> unknown: uncertain outcome
```

## Purchase consistency and failure boundaries

1. Authenticate and authorize ownership. In the same atomic transition from `pending` to `purchasing`, check the owner, `expires_at > now`, `purchased_at IS NULL`, valid persisted shipment and rate identifiers, a usable saved USPS rate in USD, and equality with both the submitted rate ID and submitted `quote_revision`. Use a conditional update or short row-lock transaction. Only the successful claimant may call EasyPost. Commit before network I/O.
2. Buy in test mode using the persisted shipment and rate IDs. On confirmed purchase, persist `purchased` and `purchased_at`. Download the label on the backend and create its metadata only after successful private storage. A purchase with unavailable label data remains purchased. If metadata cannot be saved, report the unavailable label and attempt cleanup of any orphaned file.
3. Apply a definitive buy rejection to the claimed shipment as `failed`. A rejected rate requires a new shipment quotation. Preserve the original quote, revision, and deadline.
4. On an ambiguous buy response or timeout, mark the shipment `unknown` and block another confirmation. A claim interrupted in `purchasing` also remains blocked. Automatic reconciliation is deferred. See [DESIGN.md](DESIGN.md#verification-references) for the EasyPost error codes.

The unique label FK prevents duplicate local label rows, not duplicate external purchases. SQL transactions cannot roll back EasyPost calls or filesystem writes. The design does not claim exactly-once execution across systems.

## Why no additional domain tables?

- Addresses: no reusable address book; snapshots suffice.
- Parcels: one parcel per shipment.
- Rates: one automatically selected quote per shipment; no rate comparison history required.
- Carriers/services: USPS only; service comes from the provider.
- Payments/audit history: not required for the test-mode prototype.

## Acceptance checks for schema review

- A user can own multiple shipments; a pending shipment can have no label.
- A shipment cannot have two local labels or duplicate external shipment IDs.
- A user cannot review or confirm another user's quote or view or download another user's label. Denied confirmations make zero EasyPost calls.
- Address and quote snapshots survive between requests. Confirmation checks the submitted rate ID and revision against the persisted quote.
- Expired pending shipments cannot be confirmed and make no EasyPost calls.
- Concurrent confirmations do not initiate two purchase calls for the same shipment.
- A definitive rate rejection leaves the shipment failed and requires a new shipment quotation. An ambiguous purchase leaves it unknown. Neither state can be confirmed again.
- A failed label download or write leaves the shipment purchased and blocks a second purchase.
- Label history contains only the authenticated owner's successfully generated labels. Private label files remain accessible through authorized backend routes after creation.

## Verification before implementation

Verify the buy error classification, required address and parcel fields, and expected response fields, including whether every supported purchase provides a label ID. Confirm the migrations and purchase claim on MySQL. See [PLAN.md](PLAN.md) for package review gates.
