# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [1.1.0] - 2026-12-08

### Added

- `DhlExpress::fake()` with `assertSent()`, `assertNotSent()`, `assertSentCount()`, `assertNothingSent()`,
  `assertShipmentCreated()`, `assertPickupScheduled()` and `assertTracked()` for application tests.
- Status tracking by polling: `dhl-express:track` command (up to 200 numbers per request), optional tracking number
  resolver and the `ShipmentStatusChanged` event (`dhl-express.tracking`).
- Optional request logging to a log channel without bodies or credentials (`dhl-express.log.channel`).
- `dhl-express:ping` alias of `dhl-express:check` and a DHL Express section in `php artisan about`.

### Changed

- Retries use `dhl-express.retry.attempts` (total attempts, default 3) and `dhl-express.retry.sleep` (default 200 ms,
  doubled for every next retry) and also cover HTTP 429. The `retries` and `retry_delay` keys of previously published
  configuration files are still honoured.

## [1.0.0] - 2026-11-04

### Added

- MyDHL API 3.4.1 client with HTTP Basic credentials, x-version and Message-Reference headers.
- Shipment builder with value added services, payer and duties accounts, pickup booking, notifications, export
  declaration and DHL-generated commercial invoice; decoded labels and documents; validation without creation.
- Rates and products, tracking (single and up to 200 shipments) with typed checkpoints, proof of delivery,
  shipment images, pickups (book and cancel), address validation and reference data.
- Named connections and runtime credentials, Laravel events, `dhl-express:check` command.
