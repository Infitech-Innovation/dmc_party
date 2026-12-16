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
