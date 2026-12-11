# Dental Shop API

Laravel 13 API for the Dental Shop single-seller pilot. One monolith, one MySQL database, serving
the admin web app, the customer web app and the Flutter customer app.

## Requirements

- PHP 8.3 or 8.4 with `bcmath`, `mbstring`, `pdo_mysql`, `gd` and `intl`
- Composer 2
- MySQL 8.4, or Docker for the bundled compose files

## Setup

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate
```

Firebase credentials are read from the environment. Never commit a service account file or a key.

## Checks

```bash
vendor/bin/pint --test    # code style
composer test             # architecture suite, then unit and feature tests
```

`composer test` runs on SQLite in memory by default. The MySQL integration suite is separate and
runs through `compose.foundation.yml`; see the manual `foundation.yml` workflow for the exact steps.

## Documentation

Start at [`docs/README.md`](../docs/README.md) for the approved API design, database rules and
backend architecture. Engineering conventions are in [`STANDARDS.md`](../STANDARDS.md).
