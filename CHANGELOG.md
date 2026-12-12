# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [0.1.0] - 2026-12-15

### Added

- `Bulkhead`: admits or rejects the calls to one resource with a strategy,
  giving a permit to release when the call ends. Calls no strategy can decide
  on are admitted.
- Strategies: `SlotStrategy` (a `Quota` of slots, recovered when a worker is
  killed), `PoolReserveStrategy` (a `Reserve` of free workers), or a custom
  `StrategyInterface`. Quotas and reserves are numbers or percentages of the
  pool.
- Compositions of strategies: `FirstAdmittingStrategy` (a guaranteed quota with
  bursts bounded by the reserve) and `AllAdmittingStrategy` (a ceiling that
  also keeps the reserve).
- `ReportOnlyStrategy`, reporting rejections without enforcing them.
- `BulkheadExecutor`, running synchronous calls inside a permit.
- `FpmStatusProbe`, reading the busy workers from the PHP-FPM pool status, or a
  custom `WorkerPoolProbeInterface`.
- Stores sharing the slots with atomic operations: `ApcuSlotStore`, and
  `InMemorySlotStore` for a single process.
- Events for admitted, rejected and undecided calls, skipped rejections, failed
  strategies and released permits.
- `ClockInterface` to control time in tests.

[Unreleased]: https://github.com/antonioturdo/bulkhead/compare/0.1.0...HEAD
[0.1.0]: https://github.com/antonioturdo/bulkhead/releases/tag/0.1.0
