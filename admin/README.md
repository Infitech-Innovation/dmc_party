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
