# Donorbox Sync for CiviCRM

Imports [Donorbox](https://donorbox.org) donors, donations and recurring plans into CiviCRM:

- **Donors** become contacts, matched with your site's own unsupervised dedupe rule (and by Donorbox donor ID once known).
- **Recurring plans** become recurring contributions, with their status (active, paused, failed, cancelled).
- **Donations** become contributions, linked to their recurring contribution. Refunds are recorded.
- **Memberships** (optional): map Donorbox campaigns to a membership type, and every paid recurring charge extends that person's membership by one plan interval. CiviCRM's membership status rules then move people from Current to Grace to Expired when charges stop.

It syncs from the Donorbox API on a schedule, or imports Donorbox's CSV exports (for a first backfill, or if you don't have API access).

> **Status: in development (alpha).** Not affiliated with Donorbox.

## Requirements

- CiviCRM 6.0 or later, with CiviContribute (and CiviMember if you use memberships).
- For the scheduled sync: Donorbox API access (the "Zapier & API" add-on, or a plan that includes it). CSV import works without it.

## How records are matched (so re-running is safe)

Every import can be re-run. A donation is identified by its payment processor's ID (the Stripe charge or PayPal transaction), stored as the contribution's transaction ID; donations without one (checks, cash, other offline gifts) use Donorbox's donation ID (API) or receipt ID (CSV). Plans are identified by their Donorbox plan ID.

Offline donations are the one case where a CSV import and an API sync can't recognize each other's records (the CSV has a receipt ID, the API a donation ID). Do the historical backfill one way, then let the scheduled sync take over from there; it only looks back a couple of weeks.

## Membership dates

A paid charge on a mapped campaign's plan sets the membership's end date to the charge date plus one plan interval, less a day (CiviCRM's convention: a monthly charge on January 15 covers through February 14). Month arithmetic doesn't overflow: a charge on January 31 runs through February 27 or 28. The join date is the plan's first charge. Refunded charges don't count.

## Development

The import decisions (statuses, dates, matching keys) live in plain PHP classes under `Civi/Donorbox/` with unit tests that don't need a CiviCRM install:

```
composer install
composer test
```

## License

AGPL-3.0, like CiviCRM.
