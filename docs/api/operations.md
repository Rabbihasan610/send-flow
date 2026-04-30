# Operations API

Base URL: `/api/v1/accounts/current`

All routes require:

- `Authorization: Bearer <token>`
- Tenant context middleware (`tenant`)

## Sending Limits (Phase 14)

- `GET /limits`
- `PUT /limits`

`PUT /limits` payload:

- `hourly_limit` (integer >= 1)
- `monthly_limit` (integer >= 1, must be >= hourly)
- `per_minute_limit` (integer >= 1)
- `burst_limit` (integer >= per_minute_limit)
- `override_reason` (optional string)
- `expires_at` (optional future datetime)

## Email Logs + Retry (Phase 15)

- `GET /email-logs`
- `GET /email-logs/{messageId}`
- `POST /email-logs/{messageId}/retry`

`GET /email-logs` supports filters:

- `status`
- `campaign_id`
- `search`
- `from`
- `to`
- `per_page`

## Campaign Analytics (Phase 16)

- `GET /campaigns/{campaignId}/analytics`
- `GET /analytics/campaigns/overview?days=30`

Includes:

- status breakdown
- event breakdown
- failure code leaderboard
- daily delivery/failure trend

## Payment Method Integration (Phase 17)

- `GET /billing/summary`
- `GET /billing/payment-methods`
- `POST /billing/payment-methods`
- `POST /billing/payment-methods/{paymentMethodId}/default`
- `DELETE /billing/payment-methods/{paymentMethodId}`
- `POST /billing/subscription`

