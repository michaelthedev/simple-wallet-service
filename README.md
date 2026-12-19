# Simple Wallet Service

A small wallet API (Laravel + PostgreSQL) with separate bonus and cash balances, idempotent deposits via webhook, digital product purchases against an unreliable (mock) supplier, cash-only withdrawals, and an append-only wallet history.

> Work in progress. Setup, environment, testing and API usage docs are added as the features land.

## Quick start

```bash
composer setup          # install, copy .env, generate key, migrate
php artisan serve
./vendor/bin/pest       # requires the wallet_service_test database
```
