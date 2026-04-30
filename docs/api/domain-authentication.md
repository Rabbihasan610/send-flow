# Domain Authentication API

Base URL: `/api/v1/accounts/current`

All routes require:

- `Authorization: Bearer <token>`
- Tenant context

## Create Domain Identity

- `POST /domain-identities`
- Payload:
  - `domain` (string)
- Response includes generated DKIM tokens.

## Fetch DNS Records

- `GET /domain-identities/{domainIdentityId}/dns-records`
- Returns expected SPF, DKIM, and DMARC records for DNS setup.

## Verify Domain Identity

- `POST /domain-identities/{domainIdentityId}/verify`
- Optional payload:
  - `dns_snapshot` (array of `{type,host,value}` records)
- If no snapshot is provided, server attempts live DNS checks.
- Response includes:
  - `spf_verified`
  - `dkim_verified`
  - `dmarc_verified`
  - `status` (`verified` or `pending`)
  - `missing_records`
