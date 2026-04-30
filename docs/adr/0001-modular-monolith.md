# ADR 0001: Modular Monolith + Async Workers

## Status

Accepted

## Context

The platform needs to launch quickly with strong maintainability, but must also support high-volume email sending and operational safety.

## Decision

Use a modular monolith in Laravel for synchronous API workflows, and use Redis queues with Supervisor workers for async send pipelines.

## Consequences

- Positive:
  - Fast delivery and lower operational complexity in early stages.
  - Strong code organization through domain module folders.
  - Easy migration path toward service extraction later.
- Tradeoff:
  - Requires strict module boundaries and architecture discipline as team grows.

