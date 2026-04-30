# Campaign API

Base URL: `/api/v1`

All campaign routes require:

- `Authorization: Bearer <token>`
- Tenant context (active account or `X-Account-Id`)

## Send Campaign Now

- `POST /accounts/current/campaigns/{campaignId}/send`
- Queues the campaign on the Redis-backed `emails-bulk` queue and starts the send pipeline.

### Targeting Setup

During campaign create/update, include:

- `recipient_list_ids` (integer array)

This syncs rows in `campaign_targets`.

### Preconditions

- Campaign status must be `draft` or `scheduled`
- Campaign must have `email_template_id`
- Campaign must have at least one row in `campaign_targets`

### Response

- `200` with:
  - `message`
  - `campaign`

## SES Webhook

- `POST /webhooks/ses`
- Accepts AWS SNS style SES notifications and updates:
  - `email_events`
  - `email_messages` status (`delivered` or `failed`)
  - `suppression_list` on bounce/complaint events

If `SES_WEBHOOK_SECRET` is set, the request must include header:

- `X-Sendflow-Webhook-Secret: <secret>`
