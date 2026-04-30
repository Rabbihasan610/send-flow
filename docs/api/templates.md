# Template Management API

Base URL: `/api/v1`

All routes require:

- `Authorization: Bearer <token>`
- Tenant context (usually automatic via active account; optional header `X-Account-Id`)

## List Templates

- `GET /accounts/current/templates`
- Query params:
  - `page`
  - `per_page`
  - `search`
  - `category`
  - `active` (`true` or `false`)

## Create Template

- `POST /accounts/current/templates`
- Body:
  - `name` (required)
  - `category` (optional)
  - `subject` (required)
  - `from_name` (optional)
  - `from_email` (required)
  - `html_body` (required)
  - `text_body` (optional)
  - `is_active` (optional)
  - `change_note` (optional)

## Get Template Detail

- `GET /accounts/current/templates/{templateId}`
- Returns template and recent versions.

## Update Template

- `PUT /accounts/current/templates/{templateId}`
- Body is the same as create payload.
- A new version is created when subject/html/text content changes.

## Delete Template

- `DELETE /accounts/current/templates/{templateId}`
- Returns `409` if template is linked to active campaigns.

## Change Active Status

- `POST /accounts/current/templates/{templateId}/status`
- Body:
  - `is_active` (required boolean)

## List Template Versions

- `GET /accounts/current/templates/{templateId}/versions`

## Restore Template Version

- `POST /accounts/current/templates/{templateId}/restore-version`
- Body:
  - `version_id` (required)
  - `change_note` (optional)
