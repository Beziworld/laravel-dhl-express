# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Added

- MyDHL API 3.4.1 client with HTTP Basic credentials, x-version and Message-Reference headers.
- Shipment builder with value added services, payer and duties accounts, pickup booking, notifications, export
  declaration and DHL-generated commercial invoice; decoded labels and documents; validation without creation.
- Rates and products, tracking (single and up to 200 shipments) with typed checkpoints, proof of delivery,
  shipment images, pickups (book and cancel), address validation and reference data.
- Named connections and runtime credentials, Laravel events, `dhl-express:check` command.
