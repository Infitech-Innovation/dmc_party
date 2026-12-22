# dmc_party

## Contact form configuration

`contact.php` requires these environment variables to store and email contact
submissions:

- `DMC_DB_DSN` — PDO MySQL DSN, for example
  `mysql:host=localhost;dbname=dmc_party;charset=utf8mb4`
- `DMC_DB_USER`
- `DMC_DB_PASSWORD`
- `DMC_SMTP_HOST`
- `DMC_SMTP_USERNAME`
- `DMC_SMTP_PASSWORD`
- `DMC_SMTP_PORT` — SMTP SSL port, typically `465`

Configure them in the PHP hosting environment before running the site. Do not
put credential values in source control.

## Seed registration locations

Before using the membership application, create and seed its location tables
from `database/csv-Kenya-Counties-Constituencies-Wards.csv`:

```sh
php admin/api/seed-locations.php
```

The command uses the database settings already configured for the application.
It is safe to rerun after updating the CSV. The registration form loads counties,
constituencies, and wards from these tables.

The CSV `COUNTY ID`, `CONSTITUENCY ID`, and `WARD ID` values are stored as
`county_code`, `constituency_code`, and `ward_code`; the corresponding `NAME`
columns are stored as display names. For databases seeded before code columns
were added, apply `database/migrate-location-codes.sql` once and rerun the seed
command. The seeder also adds a special Diaspora county option (code `0`),
which has no constituency or ward. For an existing members table, apply
`database/allow-diaspora-members.sql` once so these fields can be stored as
`NULL`.

## Polling station field

For an existing database, apply `database/add-polling-station.sql` once before
deploying the registration form. The column is nullable because the field is
optional.

## Resignation requests

Apply `database/resignation-requests.sql`, then `database/resignation-processing.sql`
before enabling the resignation page and dashboard queue. The second migration
extends the existing `members.status` enum with `withdrawn` if necessary and
creates the audit log and notification queue if absent. Back up the database
before applying schema changes. The workflow requires configured SMTP and the
existing admin accounts. Only active members with a registered email address can
request resignation. Codes and verified sessions expire after ten minutes.
Administrators can process requests from the resignation page; reviewers can
only view them. Notification attempts are recorded, but the page does not offer
retry controls. A notification marked sent was accepted by the SMTP server,
which does not guarantee delivery. A retry after a server interruption may send
a duplicate email.

For member approval and rejection, apply `database/membership-audit-log.sql` if
the audit table does not already exist. Status updates and their audit entries
are saved together. Apply `database/allow-withdrawn-status.sql` if the member
status column is an enum that does not yet include `withdrawn`; the resignation
processing migration also adds this value.
