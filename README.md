# ShipLabel

ShipLabel is a full-stack prototype for generating, storing, viewing, and printing USPS shipping labels through EasyPost. Users review a shipping quotation before confirming a purchase and can access their own generated labels through a persistent history. The prototype is intended for EasyPost test mode only.

**Stack:** Laravel, PHP, React, TypeScript, Inertia.js, MySQL 8.4, and Docker Compose.

## Quick Start

Requirements: PHP and Composer compatible with the project's `composer.json`, Node.js and npm, and Docker with Docker Compose.

From the repository root:

```bash
composer install
npm ci
cp .env.example .env
php artisan key:generate
```

Configure the MySQL connection and EasyPost **Test API Key** in `.env` using the variables provided in `.env.example`. Never commit API credentials.

```bash
docker compose up -d mysql
# Wait until MySQL is ready before running migrations.
php artisan migrate
npm run build
php artisan serve
```

Open `http://localhost:8000`. Register an account or use the demo accounts if provided by the project seeders.

Run the automated tests with `php artisan test`, using a dedicated test database rather than the development database. Follow the repository's test environment configuration.


## Development Approach

I began by analyzing the business domain and requirements, identifying ambiguities, and studying the EasyPost API and its label generation workflow. I then defined an incremental implementation plan using lightweight Spec-Driven Development (SDD) and Test-Driven Development (TDD).

AI-assisted development helped accelerate requirement analysis, design discussions, testing, and implementation. I deliberately constrained agent autonomy during the initial stages to maintain ownership of technical decisions and familiarity with the codebase. As the deadline approached, I prioritized functional delivery over optional recovery mechanisms.

## Assumptions and Scope

- User credentials refer to application authentication; EasyPost credentials are managed centrally by the backend.
- Origin and destination addresses are provided for each shipment. Only US addresses are accepted, with input validation; postal deliverability verification is not implied by format validation alone.
- Package weight is expressed in ounces (oz), dimensions in inches (in), and shipping rates in USD, similar to EasyPost API requirements.
- The cheapest available valid USPS rate is selected automatically and presented for explicit user confirmation. Manual selection and a predefined service were considered but would add complexity and I deemed unnecessary.
- Only generated labels are exposed in persistent user history. The interface does not provide a mechanism for resuming abandoned incomplete shipments.


## Architecture and Design Decisions

**Frontend and authentication.** Laravel, React, and Inertia.js provide an integrated monolithic application with a single-page experience. Fortify-backed session authentication avoids a separate API authentication layer. Keeping business logic outside the presentation layer preserves the option of introducing a dedicated REST API later.

**Database and storage.** MySQL 26.10 runs through Docker Compose with a named volume; Laravel migrations manage the schema. The application runs natively to minimize infrastructure overhead. The three core domain entities are Users, Shipments, and Shipping Labels. Addresses are stored as JSON snapshots, while package attributes and the selected rate belong to the shipment. Label files are stored in Laravel's private filesystem, with metadata and relative paths in MySQL. This avoids depending on external label URLs for subsequent access; ownership is enforced by the backend.

**EasyPost integration.** Laravel's native HTTP Client is used directly rather than adding using their SDK for a small set of endpoints. All external API calls and label downloads occur on the backend. Shipment creation and purchase are synchronous; queue infrastructure was deferred to keep the prototype simple.

**Shipment lifecycle and concurrency.** A shipment is persisted with its selected quotation before purchase. Users have a 15-minute confirmation window, enforced on demand through lazy expiration rather than scheduled jobs. This deadline is a local business rule, not a guarantee of rate validity from EasyPost. Atomic state transitions protect against concurrent purchase attempts. Automated quote refresh and revision increments were deferred; a local revision counter was considered as a foundation for future stale-quotation protection.

## Failure Handling and What I'd Do Next

The prototype prioritizes safe failure handling over automated recovery. Invalid input, unavailable quotes, and provider failures should produce actionable errors rather than permit invalid purchases. Definitively rejected purchases require a new quotation; ambiguous purchase outcomes must not trigger blind retries. A confirmed external purchase must remain distinguishable from a local label storage failure.

With additional time, I would implement:

- Automated rerating with explicit reconfirmation and quote versioning when buying.
- Purchase reconciliation for ambiguous outcomes and recovery of labels after persistence failures.
- Separate storage system, probably S3
- Service-oriented architecture
- Reusable sender addresses based on Users, manual rate selection, and stronger address verification as needed.
- Object storage for multi-instance deployments, queue-based processing if justified by workload, and enhanced observability and concurrency testing.

Further requirements, design rationale, and implementation planning are documented in `docs/`.

## Running tests

Set the local MySQL passwords in `.env` as shown in `.env.example`. Keep `DB_PASSWORD` tied to `MYSQL_PASSWORD` so Laravel can authenticate to the test container. PHP needs the `pdo_mysql` extension.

```sh
docker compose up -d --wait mysql-test
php artisan config:clear
vendor/bin/phpunit --do-not-cache-result
```

PHPUnit uses the dedicated `ship_label_test` database on `127.0.0.1:3307`. The test database is reset by Laravel's database tests, and the container discards its data when stopped. Stop it with `docker compose stop mysql-test`.
