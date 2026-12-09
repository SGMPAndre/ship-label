# Lightweight specification — USPS shipping labels

## Source and scope
Based on the supplied “Full-stack Software Engineer - 4-Hour Take-Home Project” brief. The exercise includes research, design, implementation and testing. Deliver a prototype, not a polished product.

### Explicit requirements
| ID | Requirement |
|---|---|
| R01 | Backend: latest stable Laravel/PHP; frontend: React.js; database: MySQL. |
| R02 | Accept user credentials and isolate each user's labels. |
| R03 | Accept origin and destination addresses in the United States only. |
| R04 | Accept package attributes such as weight and dimensions. |
| R05 | Generate printable USPS shipping labels through EasyPost; all EasyPost API calls originate from the backend. |
| R06 | Persist all created labels and allow users to view and print them later. |
| R07 | Provide user-specific label history. |
| R08 | Deliver a public GitHub repository or zip and a 1–2 page README including quick start/database setup, assumptions and future improvements. |

Test labels are explicitly acceptable. The brief encourages AI use, but the developer must explain the work.

## Adopted working assumptions (reviewable)
- A01: Credentials authenticate a local application account; users do not re-enter them for each shipment. The server derives ownership from the authenticated identity. EasyPost credentials are centralized server-side.
- A02: Both origin and destination are entered for every shipment. No address book or default origin is required.
- A03: Automatically select the cheapest usable USPS rate in USD. Save the shipment and selected quote before purchase, then show the service, price, and confirmation deadline for explicit review. A pending quote expires after 15 minutes. An expired quote requires a new shipment quote. Refresh the existing shipment's rates only after a definitive purchase rejection for an invalid or unavailable rate. Every refreshed quote requires explicit confirmation.
- A04: Persist the label file on Laravel's private local filesystem, with ownership and metadata in MySQL. Historical viewing must not need EasyPost.
- A05: Use EasyPost test mode only. Use the documented default PNG format for browser preview and printing and validate the downloaded file.
- A06: Use Laravel with React and Inertia, Fortify-backed sessions with login, logout, and registration, and MySQL provisioned through Docker Compose using `mysql:26.10.0.1`. All EasyPost operations run synchronously on the backend through Laravel's HTTP Client.
- A07: Persist shipments internally for quote review, purchase confirmation, concurrency control, and traceability. Users review and confirm their own quote within the active flow. Users who leave the flow start a new shipment, while abandoned quotes expire lazily at their existing deadline. Persistent history contains only the user's successfully generated labels.

## Validation and UI defaults
- Seeded accounts may supplement registration for local verification.
- Fix the country to US in the form and enforce it server-side. Validate the address fields and positive package weight in ounces and dimensions in inches. Postal deliverability verification is outside the scope of these input checks.
- Provide basic accessible forms, loading and error states, and a label history page.

## Acceptance criteria
| ID | Observable outcome |
|---|---|
| AC01 | A user can register, log in, and log out. Guests cannot create shipments, review or confirm quotes, or access labels or label history. |
| AC02 | Missing or invalid address fields, non-US addresses, and invalid package attributes are rejected before EasyPost calls. |
| AC03 | An authenticated user can create a shipment and review its shipping details, confirmation deadline, and cheapest usable USPS rate in USD within the active flow. Creating and reviewing a quote makes no purchase call. Confirming the current unexpired quote uses the persisted rate. |
| AC04 | If no usable rate exists or purchase or label storage fails, show the applicable outcome without claiming label success. An ambiguous purchase outcome triggers neither another purchase nor a refresh before verification. |
| AC05 | Label generation succeeds once the label metadata and file are saved and can be retrieved later. |
| AC06 | Only the owner can review or confirm a quote and view, download, or print a label, including access by guessed ID or file path. Denied confirmation attempts make zero EasyPost calls. |
| AC07 | Label history contains only the authenticated user's successfully generated labels. The owner can view, download, and print those labels using private local files without contacting EasyPost. |
| AC08 | The UI guards against repeated submissions while processing. The server rejects expired quotes and mismatched rate IDs or quote revisions without calling EasyPost. It atomically claims at most one purchase attempt per quote revision. Every refresh invalidates earlier confirmations, even when the provider rate ID is unchanged. |
| AC09 | A reviewer can set up the app from the README without committed secrets. |
| AC10 | Only a definitive purchase rejection for an invalid or unavailable rate triggers a refresh on the existing shipment. A usable replacement starts a new 15-minute window and requires explicit reconfirmation. A refresh with no usable replacement leaves the shipment failed. Ordinary expiration does not trigger a refresh. |

## Non-goals
Live postage, payment processing, international shipping, tracking updates, refunds, address book, manual rate selection, shipment listing and history, abandoned shipment recovery, browser navigation tracking and abandonment detection, account deletion, advanced distributed recovery, microservices, queues, Kubernetes, and elaborate UI.
