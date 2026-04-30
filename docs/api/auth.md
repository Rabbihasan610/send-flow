# Auth API

Base URL: `/api/v1`

## Register

- `POST /auth/register`
- Body:
  - `name`
  - `email`
  - `password`
  - `account_name`
  - `timezone` (optional)

## Login

- `POST /auth/login`
- Body:
  - `email`
  - `password`
  - `device_name` (optional)

## Me

- `GET /me`
- Headers:
  - `Authorization: Bearer <token>`

## Logout

- `POST /auth/logout`
- Headers:
  - `Authorization: Bearer <token>`

