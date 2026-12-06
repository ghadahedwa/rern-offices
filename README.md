# Offices Management System

An internal administration platform for managing a distributed network of offices — their
facilities, vehicle fleet, correspondence, meetings, warehouses, and a public feedback portal
with results analysis.

Built as a full Arabic / RTL application with an English locale alongside it.

---

## Stack

| Layer | Technology |
|---|---|
| Runtime | PHP 8.3 |
| Framework | Laravel 13 |
| UI | Livewire 4, Flux UI, Alpine.js |
| Styling / build | Tailwind CSS 4, Vite 8 |
| Charts | Chart.js |
| Auth | Laravel Fortify (incl. two-factor challenge) |
| Authorisation | Spatie Laravel Permission |
| Audit | Spatie Laravel ActivityLog |
| Exports | maatwebsite/excel, mPDF, dompdf |
| Testing | Pest 4 |
| Database | MySQL |

---

## Engineering highlights

### Test suite

```
226 tests · 581 assertions · ~104s
```

Feature and regression coverage across authorisation, business rules, Arabic search
normalisation, bulk operations and PDF/Excel export integrity. The suite runs against an
isolated in-memory SQLite database, so it needs no local database to execute.

Every test was validated by deliberately breaking the code it covers and confirming the test
failed before the test was accepted. Three tests that were passing for the wrong reason were
caught this way.

```bash
php artisan test
```

### Arabic text handling as a database concern

Arabic search is not a display problem — users type `أحمد`, `احمد` and `أحمد ` and expect the
same row back. `App\Support\ArabicText` normalises alef forms, yaa/alef-maqsura and taa-marbuta,
and the normalisation is applied **at the SQL level rather than in PHP**.

That choice matters: normalising in PHP would mean pulling every candidate row into memory before
filtering, which breaks pagination at scale. Keeping it in the query lets MySQL do the work and
keeps `LIMIT`/`OFFSET` meaningful.

### Application-layer security

Public, unauthenticated endpoints are treated as hostile input:

- **IDOR prevention** — trusted values are derived on the server, never accepted from the client
- **SQL injection via sort parameters** — sort columns arriving from the URL are checked against a
  mandatory whitelist before reaching `orderBy`
- **Anti-abuse** — honeypot fields, rate limiting, and duplicate-submission guards on public forms
- **Scoped bulk actions** — bulk operations always run through the already-filtered query, so an ID
  injected by the client is never touched
- **Domain validation rules** — `EgyptianNationalId`, `PublicFeedbackOffice`

### One query builder for screen, bulk actions and exports

The list screen, the bulk operations and the Excel/PDF exports all read from a single shared query
builder. An exported file cannot drift from what the user is looking at on screen — a class of bug
that is easy to introduce and hard to notice.

### Timezone handling

`App\Support\LocalTime` stores everything in UTC and renders in local time with daylight-saving
handling, rather than storing local timestamps and hoping they are interpreted consistently.

### Role-based access with an audit trail

Permissions are grouped through `App\Support\PermissionGroups` and enforced per module. Activity
logging records who changed what.

---

## Modules

**Offices & locations** — offices, office types, governorates, location descriptions
**Fleet** — vehicles, brands, types, device types, work systems, working hours
**Facilities & compliance** — fire safety, disability access, structural conditions, cleanliness
contracts, connection types, device types
**Services** — buffet services, document photocopying, microfilm options
**Operations** — correspondence (with per-branch counters), meetings, claims, warehouses (with
ledger), reports
**Public feedback** — public submission portal and feedback results analysis
**Administration** — users, roles, settings

---

## Local setup

```bash
composer install
npm install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
npm run dev
php artisan serve
```

Requires PHP 8.3+, Node 20+, and MySQL.

---

## Notes

This is an internal operational system, so there is no public demo instance. The repository is
published as a code sample — the code and test suite are the artefact, not a deployed product.
