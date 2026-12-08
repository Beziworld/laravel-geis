# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [1.1.0] - 2026-12-08

### Added

- `Geis::fake()` with `assertSent()`, `assertNotSent()`, `assertSentCount()`, `assertNothingSent()`,
  `assertShipmentCreated()`, `assertShipmentDeleted()` and `assertLabelRequested()` for application tests.
- Status tracking by polling: `geis:track` command (up to 200 numbers per request), optional shipment number resolver
  and the `ShipmentStatusChanged` event (`geis.tracking`).
- Optional request logging to a log channel without bodies or credentials (`geis.log.channel`).
- `geis:ping` alias of `geis:check` and a Geis section in `php artisan about`.

### Changed

- Read retries use `geis.retry.attempts` (total attempts, default 3) and `geis.retry.sleep` (default 200 ms, doubled
  for every next retry) and cover every HTTP 5xx and HTTP 429 without Retry-After. The `read_retries` key of
  previously published configuration files is still honoured.

## [1.0.0] - 2026-11-04

### Added

- Client for the GService REST API (Geis Polska, CZ and SK instances, test and production).
- Typed, validating builder for expeditions and orders (packing types, sub-items, COD, insurance, notifications, product categories).
- Labels in PDF, PDFO, ZPL, EPL and BMP, pickup lists, pickups, shipment deletion and number ranges.
- Tracking: batch statuses (200 per request) and the full Track and Trace record.
- Dictionaries, routing table and delivery routing.
- Named connections and runtime credentials; `geis:check` artisan command.
