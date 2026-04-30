# Contributing

## Structure Rules

- Backend business logic belongs under `backend/app/Domain` and `backend/app/Application`.
- Framework adapters belong under `backend/app/Infrastructure`.
- Vue feature pages live under `frontend/src/modules/<feature>`.
- Shared UI components live under `frontend/src/components/ui`.

## Coding Rules

- Keep tenant boundaries explicit (`account_id` checks on every account-owned query).
- Avoid business logic directly in controllers.
- Add feature tests for new endpoints and middleware.

## Pull Request Checklist

- Migrations are forward and rollback safe.
- Role and tenant authorization paths are tested.
- No secrets are committed to repository files.

