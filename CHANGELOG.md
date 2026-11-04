# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Added

- Client for the GService REST API (Geis Polska, CZ and SK instances, test and production).
- Typed, validating builder for expeditions and orders (packing types, sub-items, COD, insurance, notifications, product categories).
- Labels in PDF, PDFO, ZPL, EPL and BMP, pickup lists, pickups, shipment deletion and number ranges.
- Tracking: batch statuses (200 per request) and the full Track and Trace record.
- Dictionaries, routing table and delivery routing.
- Named connections and runtime credentials; `geis:check` artisan command.
