# Audience API (Recipients and Subscribers)

Base URL: `/api/v1`

All routes require:

- `Authorization: Bearer <token>`
- Tenant context (active account or `X-Account-Id`)

## Recipients

### List recipients

- `GET /accounts/current/recipients`
- Query params:
  - `page`
  - `per_page`
  - `search`
  - `status`
  - `list_id`

### Create recipient

- `POST /accounts/current/recipients`
- Body:
  - `email` (required)
  - `first_name` (optional)
  - `last_name` (optional)
  - `attributes_json` (optional object)
  - `status` (optional: `active`, `inactive`, `bounced`, `suppressed`)
  - `source` (optional)
  - `list_ids` (optional integer array)

### Get recipient

- `GET /accounts/current/recipients/{recipientId}`

### Update recipient

- `PUT /accounts/current/recipients/{recipientId}`
- Body: same fields as create.

### Delete recipient

- `DELETE /accounts/current/recipients/{recipientId}`

## Recipient Lists

### List recipient lists

- `GET /accounts/current/recipient-lists`

### Create recipient list

- `POST /accounts/current/recipient-lists`
- Body:
  - `name` (required)
  - `description` (optional)
  - `is_dynamic` (optional boolean)
  - `filter_json` (optional object)
  - `recipient_ids` (optional integer array for initial members)

### Update recipient list

- `PUT /accounts/current/recipient-lists/{listId}`
- Body:
  - `name` (required)
  - `description` (optional)
  - `is_dynamic` (optional)
  - `filter_json` (optional)

### Delete recipient list

- `DELETE /accounts/current/recipient-lists/{listId}`
- Returns `409` if list is linked to active campaigns.

### Attach recipients to list

- `POST /accounts/current/recipient-lists/{listId}/attach`
- Body:
  - `recipient_ids` (required integer array, min 1)

### Detach recipients from list

- `POST /accounts/current/recipient-lists/{listId}/detach`
- Body:
  - `recipient_ids` (required integer array, min 1)

## Subscribers

### List subscribers

- `GET /accounts/current/subscribers`
- Query params:
  - `page`
  - `per_page`
  - `search`
  - `status`
  - `tag`

### Create subscriber

- `POST /accounts/current/subscribers`
- Body:
  - `email` (required)
  - `status` (optional: `subscribed`, `unsubscribed`, `suppressed`)
  - `tags_json` (optional string array)

### Get subscriber

- `GET /accounts/current/subscribers/{subscriberId}`

### Update subscriber

- `PUT /accounts/current/subscribers/{subscriberId}`
- Body: same fields as create.

### Unsubscribe subscriber

- `POST /accounts/current/subscribers/{subscriberId}/unsubscribe`

### Resubscribe subscriber

- `POST /accounts/current/subscribers/{subscriberId}/resubscribe`

### Delete subscriber

- `DELETE /accounts/current/subscribers/{subscriberId}`

## CSV Upload System

### List recent audience imports

- `GET /accounts/current/audience/imports`
- Query params:
  - `type` (`recipients` or `subscribers`, optional)
  - `page` (optional)
  - `per_page` (optional)

### Upload audience CSV

- `POST /accounts/current/audience/imports/csv`
- Content type: `multipart/form-data`
- Body:
  - `type` (required: `recipients` or `subscribers`)
  - `file` (required, `.csv` or `.txt`)
  - `list_id` (optional, recipient imports only)
  - `default_status` (optional)
  - `default_source` (optional, recipient imports)

#### Recipient CSV Columns

- Required:
  - `email`
- Optional:
  - `first_name`
  - `last_name`
  - `status`
  - `source`
  - Any additional column is saved into recipient `attributes_json`.

#### Subscriber CSV Columns

- Required:
  - `email`
- Optional:
  - `status`
  - `tags` (comma/pipe/semicolon separated)
  - `tags_json` (JSON array string or delimited string)
