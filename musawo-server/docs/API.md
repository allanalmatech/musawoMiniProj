# Musawo REST API (v1)

Base URL: `https://<your-domain>/api/v1` (development: `http://127.0.0.1:8000/api/v1`).

The examples on this page are **real responses** captured from the API running on the demo seed data
(long tokens and lists are shortened). The same calls are in `postman/Musawo.postman_collection.json`.

## Conventions

- **JSON only.** Send `Content-Type: application/json` (except the clinician sign-up, which is `multipart/form-data`).
- **Envelope** for every response:

```json
{ "success": true,  "data": { ... }, "error": null }
{ "success": false, "data": null, "error": { "code": "validation_failed", "message": "...", "fields": { "email": "..." } } }
```

- **Authentication:** `Authorization: Bearer <access_token>`. Access tokens (JWT, HS256) last 15 minutes (`JWT_TTL`).
  On `401` with `token_expired`, call `POST /auth/refresh` and repeat the request. Refresh tokens last 30 days
  (`REFRESH_TTL`), rotate on every use and are stored only as hashes.
- **Access column:** `public` needs no token; `auth` needs a valid token; `auth*` works even while a forced password change is pending.
- **Permissions** come from the database (`roles`, `permissions`, `role_permissions`, `user_roles`) and are checked on every endpoint,
  together with the **facility scope**: Facility Admins and clinicians only reach records of their own facility. Records outside the scope answer `404`.
- **Pagination:** list endpoints take `?page=&per_page=` and return `data = { items: [...], pagination: { page, per_page, total, total_pages } }`.
- **Rate limits:** login 5/min per IP + email; case creation 3 per 10 min per student; 120 requests/min per access token
  (anonymous: 120/min per IP). Exceeding one answers `429 rate_limited` with a `Retry-After` header.
- **Times** are local Africa/Kampala times (`YYYY-MM-DD HH:MM:SS`, UTC+3, no daylight saving).
- **Maintenance mode** (Dashboard, Settings) answers `503 maintenance` on every endpoint.

## Error codes

| HTTP | code | Meaning |
|---|---|---|
| 400 | `invalid_json`, `invalid_token` | Malformed body, or a bad / used reset token |
| 401 | `unauthenticated`, `token_expired`, `token_invalid` | Missing or bad access token (refresh on `token_expired`) |
| 401 | `invalid_credentials`, `account_suspended` | Login failed (generic) or suspended account |
| 401 | `refresh_invalid`, `refresh_reused`, `refresh_expired` | The refresh token cannot be used: sign in again |
| 403 | `forbidden`, `doctor_not_verified`, `password_change_required` | Missing permission, unverified clinician, forced password change |
| 404 | `not_found` | Unknown endpoint, or a record outside your scope |
| 405 | `method_not_allowed` | Known path, wrong method |
| 409 | `already_taken`, `has_active_case`, `cannot_cancel`, `invalid_transition`, `cannot_reassign` | The action conflicts with the current state |
| 419 | `csrf_failed` | Dashboard only: expired form |
| 422 | `validation_failed` | Field errors in `error.fields` |
| 429 | `rate_limited` | Too many requests |
| 500 | `server_error` | Logged in `storage/logs/`; details hidden in production |
| 503 | `maintenance` | Maintenance mode is on |

## Endpoint summary

| Method | Path | Access | Permission |
|---|---|---|---|
| POST | `/auth/register/student` | public | - |
| POST | `/auth/register/doctor` | public | - |
| POST | `/auth/login` | public | - |
| POST | `/auth/refresh` | public | - |
| POST | `/auth/logout` | public (token optional) | - |
| POST | `/auth/forgot-password` | public | - |
| POST | `/auth/reset-password` | public | - |
| GET | `/me` | auth* | - |
| PUT | `/me` | auth | - |
| POST | `/me/change-password` | auth* | - |
| POST | `/devices` | auth* | - |
| DELETE | `/devices/{token}` | auth* | - |
| POST | `/heartbeat` | auth* | - |
| GET | `/facilities` | public | - |
| GET | `/facilities/{id}` | public | - |
| GET | `/facilities/approved-list` | public | - |
| GET | `/services` | public | - |
| GET | `/triage/categories` | public | - |
| POST | `/cases` | auth | case.create |
| GET | `/cases/mine` | auth | case.view_own |
| GET | `/cases/{id}` | auth | case.view_own / case.view_assigned / case.view_facility / case.view_all |
| POST | `/cases/{id}/cancel` | auth | case.cancel_own |
| GET | `/cases/{id}/status` | auth | as GET /cases/{id} |
| GET | `/doctor/availability` | auth | availability.update_own + verified |
| PUT | `/doctor/availability` | auth | availability.update_own + verified |
| GET | `/doctor/shifts` | auth | availability.update_own + verified |
| PUT | `/doctor/shifts` | auth | availability.update_own + verified |
| GET | `/doctor/cases` | auth | case.accept + verified |
| POST | `/doctor/cases/{id}/accept` | auth | case.accept + verified |
| POST | `/doctor/cases/{id}/decline` | auth | case.accept + verified |
| POST | `/doctor/cases/{id}/status` | auth | case.update_status + verified |
| GET | `/notifications` | auth | notification.view_own |
| GET | `/notifications/unread-count` | auth | notification.view_own |
| POST | `/notifications/{id}/read` | auth | notification.view_own |
| POST | `/notifications/read-all` | auth | notification.view_own |

## Endpoints


---

## Authentication

### POST /auth/register/student

Access: **public** · Permission: `-`

Create a student account. `consent` must be `true` (privacy notice, Data Protection and Privacy Act 2019). Phone numbers are normalised to E.164 (`0772...` becomes `+256772...`). Sends an email-verification link; login is not blocked by it. Returns tokens, like login. Limit: 10 sign-ups per hour per IP.

**Request body**

```json
{
  "full_name": "Jane Student",
  "email": "jane@example.com",
  "phone": "0772100200",
  "password": "Passw0rd!",
  "student_reg_no": "2026/BSE/001/PS",
  "emergency_contact_name": "Mary Student",
  "emergency_contact_phone": "0772100201",
  "consent": true
}
```
**Response** `201`

```json
{
  "success": true,
  "data": {
    "tokens": {
      "token_type": "Bearer",
      "access_token": "eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9...",
      "expires_in": 900,
      "refresh_token": "fe89d3e0b962edf0...",
      "refresh_expires_in": 2592000
    },
    "user": {
      "id": 19,
      "full_name": "Jane Student",
      "email": "jane@example.com",
      "phone": "+256772100200",
      "status": "active",
      "email_verified": false,
      "must_change_password": false,
      "roles": [
        "student"
      ],
      "permissions": [
        "facility.view",
        "case.create",
        "... (3 more)"
      ],
      "facility_id": null,
      "student": {
        "student_reg_no": "2026/BSE/001/PS",
        "emergency_contact_name": "Mary Student",
        "emergency_contact_phone": "+256772100201"
      },
      "doctor": null
    }
  },
  "error": null
}
```

**Request body**

```json
{
  "full_name": "A",
  "email": "bad",
  "phone": "12",
  "password": "short",
  "consent": false
}
```
**Validation error** `422`

```json
{
  "success": false,
  "data": null,
  "error": {
    "code": "validation_failed",
    "message": "Please correct the highlighted fields.",
    "fields": {
      "full_name": "Full name must be at least 3 characters.",
      "email": "Enter a valid email address.",
      "phone": "Enter a valid phone number, for example +256772123456.",
      "password": "Password must be at least 8 characters."
    }
  }
}
```

### POST /auth/register/doctor

Access: **public** · Permission: `-`

Clinician sign-up as `multipart/form-data`. Optional file field `licence_document` (PDF, JPG or PNG, max 5 MB, checked with finfo). `facility_id` must be an approved facility (`GET /facilities/approved-list`), `specialty_service_id` from `GET /services`, `cadre` one of `doctor`, `clinical_officer`, `nurse`, `midwife`. The account starts as `pending_verification` and receives no cases until the Facility Admin verifies it.

**Request body** (multipart/form-data)

```json
{
  "full_name": "Dr John Clinician",
  "email": "john@example.com",
  "phone": "0772100300",
  "password": "Passw0rd!",
  "facility_id": "2",
  "cadre": "doctor",
  "specialty_service_id": "1",
  "licence_number": "UMDPC-12345",
  "licence_document": "@file"
}
```
**Response** `201`

```json
{
  "success": true,
  "data": {
    "tokens": {
      "token_type": "Bearer",
      "access_token": "eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9...",
      "expires_in": 900,
      "refresh_token": "9260de3d96ccfe95...",
      "refresh_expires_in": 2592000
    },
    "user": {
      "id": 20,
      "full_name": "Dr John Clinician",
      "email": "john@example.com",
      "phone": "+256772100300",
      "status": "pending",
      "email_verified": false,
      "must_change_password": false,
      "roles": [
        "doctor"
      ],
      "permissions": [
        "facility.view",
        "availability.update_own",
        "... (6 more)"
      ],
      "facility_id": 2,
      "student": null,
      "doctor": {
        "facility_id": 2,
        "facility_name": "DEMO - Kakoba Health Centre",
        "cadre": "doctor",
        "specialty": {
          "id": 1,
          "key": "general",
          "name": "General"
        },
        "licence_number": "UMDPC-12345",
        "licensing_council": "UMDPC",
        "verification_status": "pending_verification",
        "rejection_reason": null,
        "availability": "off_duty"
      }
    }
  },
  "error": null
}
```

### POST /auth/login

Access: **public** · Permission: `-`

Returns an access token (JWT, 15 minutes), a rotating refresh token (30 days), the user, roles and permissions. Rate limit: 5 attempts per minute per IP + email. 5 failures in 15 minutes lock the account for 15 minutes. Errors are generic on purpose.

**Request body**

```json
{
  "email": "jane@example.com",
  "password": "Passw0rd!"
}
```
**Response** `200`

```json
{
  "success": true,
  "data": {
    "tokens": {
      "token_type": "Bearer",
      "access_token": "eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9...",
      "expires_in": 900,
      "refresh_token": "1db849b916339ebd...",
      "refresh_expires_in": 2592000
    },
    "user": {
      "id": 19,
      "full_name": "Jane Student",
      "email": "jane@example.com",
      "phone": "+256772100200",
      "status": "active",
      "email_verified": false,
      "must_change_password": false,
      "roles": [
        "student"
      ],
      "permissions": [
        "facility.view",
        "case.create",
        "... (3 more)"
      ],
      "facility_id": null,
      "student": {
        "student_reg_no": "2026/BSE/001/PS",
        "emergency_contact_name": "Mary Student",
        "emergency_contact_phone": "+256772100201"
      },
      "doctor": null
    }
  },
  "error": null
}
```

**Request body**

```json
{
  "email": "jane@example.com",
  "password": "wrong"
}
```
**Wrong password** `401`

```json
{
  "success": false,
  "data": null,
  "error": {
    "code": "invalid_credentials",
    "message": "Invalid email or password, or the account is temporarily locked."
  }
}
```

### POST /auth/refresh

Access: **public** · Permission: `-`

Exchange the refresh token for a new pair. Each refresh token works once. Re-using an old one revokes the whole session family (`refresh_reused`) and the user must sign in again.

**Request body**

```json
{
  "refresh_token": "0701a67f8c1295bb..."
}
```
**Response** `200`

```json
{
  "success": true,
  "data": {
    "tokens": {
      "token_type": "Bearer",
      "access_token": "eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9...",
      "expires_in": 900,
      "refresh_token": "f0491e5f61553a12...",
      "refresh_expires_in": 2592000
    },
    "user": {
      "id": 19,
      "full_name": "Jane Student",
      "email": "jane@example.com",
      "phone": "+256772100200",
      "status": "active",
      "email_verified": false,
      "must_change_password": false,
      "roles": [
        "student"
      ],
      "permissions": [
        "facility.view",
        "case.create",
        "... (3 more)"
      ],
      "facility_id": null,
      "student": {
        "student_reg_no": "2026/BSE/001/PS",
        "emergency_contact_name": "Mary Student",
        "emergency_contact_phone": "+256772100201"
      },
      "doctor": null
    }
  },
  "error": null
}
```

**Request body**

```json
{
  "refresh_token": "0701a67f8c1295bb..."
}
```
**Old refresh token used again** `401`

```json
{
  "success": false,
  "data": null,
  "error": {
    "code": "refresh_reused",
    "message": "This session was ended for your security. Sign in again."
  }
}
```

### POST /auth/logout

Access: **public (token optional)** · Permission: `-`

Revokes the refresh token (and its family). Send `fcm_token` to unregister this device from push in the same call.

**Request body**

```json
{
  "refresh_token": "1db849b916339ebd...",
  "fcm_token": "fcm-token-example-1234567890abcdef"
}
```
**Response** `200`

```json
{
  "success": true,
  "data": {
    "message": "Signed out."
  },
  "error": null
}
```

### POST /auth/forgot-password

Access: **public** · Permission: `-`

Emails a reset link (valid 60 minutes, single use) to the dashboard page `/dashboard/reset-password.php`, which app users can use too. Always answers the same, whether or not the email exists. Limit: 3 per 15 minutes per IP + email.

**Request body**

```json
{
  "email": "jane@example.com"
}
```
**Response** `200`

```json
{
  "success": true,
  "data": {
    "message": "If that email address is registered, a reset link has been sent to it."
  },
  "error": null
}
```

### POST /auth/reset-password

Access: **public** · Permission: `-`

Set a new password with the token from the email. Revokes every existing session.

**Request body**

```json
{
  "token": "expired-or-wrong",
  "password": "An0ther-pass"
}
```
**Invalid or used token** `400`

```json
{
  "success": false,
  "data": null,
  "error": {
    "code": "invalid_token",
    "message": "This reset link is invalid or has expired. Request a new one."
  }
}
```


---

## Own profile

### GET /me

Access: **auth*** · Permission: `-`

The signed-in user (same shape as `user` in the login response). `must_change_password` is `true` only in production for demo / admin-created accounts; then every endpoint except `/me`, `/me/change-password`, `/devices` and `/heartbeat` answers `403 password_change_required`.

**Response** `200`

```json
{
  "success": true,
  "data": {
    "id": 19,
    "full_name": "Jane Student",
    "email": "jane@example.com",
    "phone": "+256772100200",
    "status": "active",
    "email_verified": false,
    "must_change_password": false,
    "roles": [
      "student"
    ],
    "permissions": [
      "facility.view",
      "case.create",
      "... (3 more)"
    ],
    "facility_id": null,
    "student": {
      "student_reg_no": "2026/BSE/001/PS",
      "emergency_contact_name": "Mary Student",
      "emergency_contact_phone": "+256772100201"
    },
    "doctor": null
  },
  "error": null
}
```

### PUT /me

Access: **auth** · Permission: `-`

Update own name and phone; students also `student_reg_no`, `emergency_contact_name`, `emergency_contact_phone`.

**Request body**

```json
{
  "full_name": "Jane Student",
  "phone": "+256772100200",
  "student_reg_no": "2026/BSE/001/PS",
  "emergency_contact_name": "Mary Student",
  "emergency_contact_phone": "+256772100201"
}
```
**Response** `200`

```json
{
  "success": true,
  "data": {
    "id": 19,
    "full_name": "Jane Student",
    "email": "jane@example.com",
    "phone": "+256772100200",
    "status": "active",
    "email_verified": false,
    "must_change_password": false,
    "roles": [
      "student"
    ],
    "permissions": [
      "facility.view",
      "case.create",
      "... (3 more)"
    ],
    "facility_id": null,
    "student": {
      "student_reg_no": "2026/BSE/001/PS",
      "emergency_contact_name": "Mary Student",
      "emergency_contact_phone": "+256772100201"
    },
    "doctor": null
  },
  "error": null
}
```

### POST /me/change-password

Access: **auth*** · Permission: `-`

Change the password. All other sessions are ended and a fresh token pair is returned.

**Request body**

```json
{
  "current_password": "Passw0rd!",
  "new_password": "N3w-passw0rd"
}
```
**Response** `200`

```json
{
  "success": true,
  "data": {
    "tokens": {
      "token_type": "Bearer",
      "access_token": "eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9...",
      "expires_in": 900,
      "refresh_token": "be4f7bc50ab31eb5...",
      "refresh_expires_in": 2592000
    },
    "user": {
      "id": 19,
      "full_name": "Jane Student",
      "email": "jane@example.com",
      "phone": "+256772100200",
      "status": "active",
      "email_verified": false,
      "must_change_password": false,
      "roles": [
        "student"
      ],
      "permissions": [
        "facility.view",
        "case.create",
        "... (3 more)"
      ],
      "facility_id": null,
      "student": {
        "student_reg_no": "2026/BSE/001/PS",
        "emergency_contact_name": "Mary Student",
        "emergency_contact_phone": "+256772100201"
      },
      "doctor": null
    }
  },
  "error": null
}
```


---

## Devices and heartbeat

### POST /devices

Access: **auth*** · Permission: `-`

Register (or refresh) this device's FCM token. `platform`: `android`, `ios` or `web`. A token moves to the new user when someone else signs in on the same phone.

**Request body**

```json
{
  "token": "fcm-token-example-1234567890abcdef",
  "platform": "android",
  "device_name": "Pixel 7",
  "app_version": "1.0.0"
}
```
**Response** `201`

```json
{
  "success": true,
  "data": {
    "registered": true
  },
  "error": null
}
```

### DELETE /devices/{token}

Access: **auth*** · Permission: `-`

Unregister a push token (URL-encode it).

**Response** `200`

```json
{
  "success": true,
  "data": {
    "removed": true
  },
  "error": null
}
```

### POST /heartbeat

Access: **auth*** · Permission: `-`

Sent by the app every 10 minutes while open and on resume. For verified clinicians it keeps `available` / `on_call` from expiring to `unknown` after `AVAILABILITY_TIMEOUT_HOURS`.

**Response** `200`

```json
{
  "success": true,
  "data": {
    "server_time": "2026-11-14 12:59:14",
    "availability": {
      "status": "on_call",
      "source": "manual",
      "last_heartbeat_at": "2026-11-14 12:59:14",
      "expires_at": "2026-11-14 16:59:14",
      "timeout_hours": 4,
      "updated_at": "2026-11-14 12:59:14",
      "allowed": [
        "available",
        "on_call",
        "... (1 more)"
      ]
    },
    "unread_notifications": 0
  },
  "error": null
}
```


---

## Facilities and services (public)

### GET /facilities

Access: **public** · Permission: `-`

Approved facilities for the map, nearest first. Query: `lat`, `lng` (default: MUST campus), `service` (service key), `radius_km`, `page`, `per_page` (default 100). Only facility data: clinician **counts**, never names. `marker`: `green` (2+ available), `amber` (1 available or on call only), `grey` (closed, emergency unit closed or nobody available).

**Response** `200`

```json
{
  "success": true,
  "data": {
    "items": [
      {
        "id": 1,
        "name": "DEMO - Campus Referral Hospital",
        "type": "hospital",
        "district": "Mbarara",
        "address": "Near MUST town campus, Kabale Road, Mbarara",
        "lat": -0.6168,
        "lng": 30.6589,
        "emergency_phone": "+256700000101",
        "is_24_7": true,
        "is_open": true,
        "emergency_unit_open": true,
        "beds_available": 12,
        "ambulance_available": true,
        "distance_km": 0.19,
        "available_doctors": 2,
        "on_call_doctors": 1,
        "marker": "green",
        "services": [
          {
            "key": "general",
            "name": "General"
          },
          {
            "key": "maternity",
            "name": "Maternity"
          },
          "... (6 more)"
        ]
      },
      {
        "id": 4,
        "name": "DEMO - Kihumuro Medical Centre",
        "type": "hospital",
        "district": "Mbarara",
        "address": "Near MUST Kihumuro campus, Mbarara-Bushenyi Road",
        "lat": -0.5853,
        "lng": 30.6079,
        "emergency_phone": "+256700000104",
        "is_24_7": true,
        "is_open": true,
        "emergency_unit_open": true,
        "beds_available": 8,
        "ambulance_available": true,
        "distance_km": 6.51,
        "available_doctors": 1,
        "on_call_doctors": 0,
        "marker": "amber",
        "services": [
          {
            "key": "general",
            "name": "General"
          },
          {
            "key": "trauma",
            "name": "Trauma"
          },
          "... (3 more)"
        ]
      }
    ],
    "pagination": {
      "page": 1,
      "per_page": 100,
      "total": 2,
      "total_pages": 1
    }
  },
  "error": null
}
```

### GET /facilities/{id}

Access: **public** · Permission: `-`

One approved facility with its weekly hours. Optional `lat`/`lng` for the distance.

**Response** `200`

```json
{
  "success": true,
  "data": {
    "id": 1,
    "name": "DEMO - Campus Referral Hospital",
    "type": "hospital",
    "district": "Mbarara",
    "address": "Near MUST town campus, Kabale Road, Mbarara",
    "lat": -0.6168,
    "lng": 30.6589,
    "emergency_phone": "+256700000101",
    "is_24_7": true,
    "is_open": true,
    "emergency_unit_open": true,
    "beds_available": 12,
    "ambulance_available": true,
    "distance_km": 0.19,
    "available_doctors": 2,
    "on_call_doctors": 1,
    "marker": "green",
    "services": [
      {
        "key": "general",
        "name": "General"
      },
      {
        "key": "maternity",
        "name": "Maternity"
      },
      "... (6 more)"
    ],
    "hours": []
  },
  "error": null
}
```

### GET /facilities/approved-list

Access: **public** · Permission: `-`

Approved facilities for the clinician sign-up dropdown. Optional `q` searches the name.

**Response** `200`

```json
{
  "success": true,
  "data": {
    "items": [
      {
        "id": 2,
        "name": "DEMO - Kakoba Health Centre",
        "type": "health_centre",
        "district": "Mbarara"
      }
    ],
    "pagination": {
      "page": 1,
      "per_page": 200,
      "total": 1,
      "total_pages": 1
    }
  },
  "error": null
}
```

### GET /services

Access: **public** · Permission: `-`

Services offered by facilities (also the clinician specialties).

**Response** `200`

```json
{
  "success": true,
  "data": [
    {
      "id": 1,
      "key": "general",
      "name": "General"
    },
    {
      "id": 2,
      "key": "maternity",
      "name": "Maternity"
    },
    "... (7 more)"
  ],
  "error": null
}
```


---

## Triage

### GET /triage/categories

Access: **public** · Permission: `-`

Emergency categories with their yes/no red-flag questions, the emergency numbers to show and the SMS number for offline reports. The app caches this for offline use.

**Response** `200`

```json
{
  "success": true,
  "data": {
    "categories": [
      {
        "id": 1,
        "key": "injury_trauma",
        "name": "Injury / Trauma",
        "description": "Falls, road accidents, sports injuries, burns, cuts",
        "icon": "personal_injury",
        "default_service": "trauma",
        "questions": [
          {
            "id": 1,
            "key": "heavy_bleeding",
            "text": "Is there heavy bleeding that will not stop?"
          },
          {
            "id": 2,
            "key": "reduced_consciousness",
            "text": "Did they pass out, or are they confused or very drowsy?"
          },
          "... (3 more)"
        ]
      },
      {
        "id": 2,
        "key": "breathing_difficulty",
        "name": "Breathing Difficulty",
        "description": "Shortness of breath, asthma attack, choking",
        "icon": "air",
        "default_service": "general",
        "questions": [
          {
            "id": 6,
            "key": "cannot_speak",
            "text": "Are they too breathless to speak a full sentence?"
          },
          {
            "id": 7,
            "key": "blue_lips",
            "text": "Are their lips or face turning blue or grey?"
          },
          "... (3 more)"
        ]
      },
      "... (10 more)"
    ],
    "emergency_numbers": [
      {
        "label": "Campus emergency line",
        "number": "+256700000999"
      },
      {
        "label": "National emergency number",
        "number": "112"
      }
    ],
    "sms_number": "+256700000998"
  },
  "error": null
}
```


---

## Cases (student)

### POST /cases

Access: **auth** · Permission: `case.create`

Report an emergency. `answers` maps question id to `true`/`false` and must answer every question of the category. `patient_type`: `self` or `other`. `location_source`: `gps` or `manual`. The rule-based triage runs, the case is routed and clinicians are alerted before the response returns. For `critical` cases `show_call_buttons` is `true`. Limit: 3 reports per 10 minutes per student.

**Request body**

```json
{
  "category_id": 3,
  "answers": {
    "11": true,
    "12": true,
    "13": false,
    "14": false,
    "15": false
  },
  "patient_type": "self",
  "description": "Sudden chest pain spreading to the left arm",
  "lat": -0.6152,
  "lng": 30.6582,
  "location_source": "gps",
  "location_accuracy_m": 12
}
```
**Response** `201`

```json
{
  "success": true,
  "data": {
    "id": 1,
    "case_ref": "MSW-20261114-0001",
    "status": "pending",
    "severity": "critical",
    "triage_score": 100,
    "category": {
      "id": 3,
      "key": "chest_pain",
      "name": "Chest Pain"
    },
    "required_service": {
      "key": "general",
      "name": "General"
    },
    "triage_summary": [
      "Category: Chest Pain (base score 50)",
      "Chest pain spreading to arm, jaw, neck or back (+30, at least critical)",
      "... (2 more)"
    ],
    "patient_type": "self",
    "lat": -0.6152,
    "lng": 30.6582,
    "location_source": "gps",
    "escalation_round": 1,
    "assigned": false,
    "facility": {
      "id": 1,
      "name": "DEMO - Campus Referral Hospital",
      "type": "hospital",
      "emergency_phone": "+256700000101",
      "address": "Near MUST town campus, Kabale Road, Mbarara",
      "lat": -0.6168,
      "lng": 30.6589,
      "distance_km": 0.19
    },
    "created_at": "2026-11-14 12:59:13",
    "assigned_at": null,
    "closed_at": null,
    "cancelled_at": null,
    "can_cancel": true,
    "description": "Sudden chest pain spreading to the left arm",
    "answers": [
      {
        "question": "Is the pain spreading to the arm, jaw, neck or back?",
        "answer": true
      },
      {
        "question": "Are they sweating, feeling sick or short of breath?",
        "answer": true
      },
      "... (3 more)"
    ],
    "emergency_numbers": [
      {
        "label": "Campus emergency line",
        "number": "+256700000999"
      },
      {
        "label": "National emergency number",
        "number": "112"
      }
    ],
    "show_call_buttons": true,
    "assigned_clinician": null,
    "triage": {
      "severity": "critical",
      "score": 100,
      "required_service": "general",
      "explanation": [
        "Category: Chest Pain (base score 50)",
        "Chest pain spreading to arm, jaw, neck or back (+30, at least critical)",
        "... (2 more)"
      ]
    }
  },
  "error": null
}
```

**Request body**

```json
{
  "category_id": 3,
  "answers": [],
  "lat": -0.6152,
  "lng": 30.6582
}
```
**Missing answers** `422`

```json
{
  "success": false,
  "data": null,
  "error": {
    "code": "validation_failed",
    "message": "Please correct the highlighted fields.",
    "fields": {
      "answers": "Answers is required."
    }
  }
}
```

**Rate limit reached** `429`

```json
{
  "success": false,
  "data": null,
  "error": {
    "code": "rate_limited",
    "message": "You have reported several emergencies in a short time. If this is life-threatening, call the emergency number now."
  }
}
```

### GET /cases/mine

Access: **auth** · Permission: `case.view_own`

The student's own cases, newest first (paginated).

**Response** `200`

```json
{
  "success": true,
  "data": {
    "items": [
      {
        "id": 1,
        "case_ref": "MSW-20261114-0001",
        "status": "pending",
        "severity": "critical",
        "category": "Chest Pain",
        "facility": "DEMO - Campus Referral Hospital",
        "created_at": "2026-11-14 12:59:13",
        "closed_at": null,
        "is_open": true
      }
    ],
    "pagination": {
      "page": 1,
      "per_page": 20,
      "total": 1,
      "total_pages": 1
    }
  },
  "error": null
}
```

### GET /cases/{id}

Access: **auth** · Permission: `case.view_own / case.view_assigned / case.view_facility / case.view_all`

Case detail with timeline. What is included depends on who asks: the description, answers and student identity only for the student, the **assigned** clinician, the facility admin of the assigned facility and the Super Admin. A clinician who was only alerted sees the case without them. Students never see the clinician's name or phone. Records outside the caller's scope answer `404`. Every view by staff is written to the audit log.

**Response for an alerted clinician (before accepting)** `200`

```json
{
  "success": true,
  "data": {
    "id": 1,
    "case_ref": "MSW-20261114-0001",
    "status": "pending",
    "severity": "critical",
    "triage_score": 100,
    "category": {
      "id": 3,
      "key": "chest_pain",
      "name": "Chest Pain"
    },
    "required_service": {
      "key": "general",
      "name": "General"
    },
    "triage_summary": [
      "Category: Chest Pain (base score 50)",
      "Chest pain spreading to arm, jaw, neck or back (+30, at least critical)",
      "... (2 more)"
    ],
    "patient_type": "self",
    "lat": -0.6152,
    "lng": 30.6582,
    "location_source": "gps",
    "escalation_round": 1,
    "assigned": false,
    "facility": {
      "id": 1,
      "name": "DEMO - Campus Referral Hospital",
      "type": "hospital",
      "emergency_phone": "+256700000101",
      "address": "Near MUST town campus, Kabale Road, Mbarara",
      "lat": -0.6168,
      "lng": 30.6589,
      "distance_km": 0.19
    },
    "created_at": "2026-11-14 12:59:13",
    "assigned_at": null,
    "closed_at": null,
    "cancelled_at": null,
    "can_cancel": true,
    "cancel_reason": null,
    "my_response": "pending",
    "awaiting_my_response": true,
    "respond_by": "2026-11-14 13:00:13",
    "is_mine": false,
    "next_statuses": [],
    "timeline": [
      {
        "event": "created",
        "from": null,
        "to": "pending",
        "facility": null,
        "created_at": "2026-11-14 12:59:13"
      },
      {
        "event": "routed",
        "from": "pending",
        "to": "pending",
        "facility": "DEMO - Campus Referral Hospital",
        "created_at": "2026-11-14 12:59:13"
      }
    ]
  },
  "error": null
}
```

**Response for the student** `200`

```json
{
  "success": true,
  "data": {
    "id": 1,
    "case_ref": "MSW-20261114-0001",
    "status": "en_route",
    "severity": "critical",
    "triage_score": 100,
    "category": {
      "id": 3,
      "key": "chest_pain",
      "name": "Chest Pain"
    },
    "required_service": {
      "key": "general",
      "name": "General"
    },
    "triage_summary": [
      "Category: Chest Pain (base score 50)",
      "Chest pain spreading to arm, jaw, neck or back (+30, at least critical)",
      "... (2 more)"
    ],
    "patient_type": "self",
    "lat": -0.6152,
    "lng": 30.6582,
    "location_source": "gps",
    "escalation_round": 1,
    "assigned": true,
    "facility": {
      "id": 1,
      "name": "DEMO - Campus Referral Hospital",
      "type": "hospital",
      "emergency_phone": "+256700000101",
      "address": "Near MUST town campus, Kabale Road, Mbarara",
      "lat": -0.6168,
      "lng": 30.6589,
      "distance_km": 0.19
    },
    "created_at": "2026-11-14 12:59:13",
    "assigned_at": "2026-11-14 12:59:14",
    "closed_at": null,
    "cancelled_at": null,
    "can_cancel": false,
    "description": "Sudden chest pain spreading to the left arm",
    "answers": [
      {
        "question": "Is the pain spreading to the arm, jaw, neck or back?",
        "answer": true
      },
      {
        "question": "Are they sweating, feeling sick or short of breath?",
        "answer": true
      },
      "... (3 more)"
    ],
    "emergency_numbers": [
      {
        "label": "Campus emergency line",
        "number": "+256700000999"
      },
      {
        "label": "National emergency number",
        "number": "112"
      }
    ],
    "show_call_buttons": true,
    "assigned_clinician": {
      "cadre": "doctor"
    },
    "timeline": [
      {
        "event": "created",
        "from": null,
        "to": "pending",
        "facility": null,
        "created_at": "2026-11-14 12:59:13"
      },
      {
        "event": "routed",
        "from": "pending",
        "to": "pending",
        "facility": "DEMO - Campus Referral Hospital",
        "created_at": "2026-11-14 12:59:13"
      },
      "... (2 more)"
    ]
  },
  "error": null
}
```

**Facility Admin of another facility** `404`

```json
{
  "success": false,
  "data": null,
  "error": {
    "code": "not_found",
    "message": "The case was not found."
  }
}
```

### POST /cases/{id}/cancel

Access: **auth** · Permission: `case.cancel_own`

Cancel own case while it is `pending` or `unassigned_alert`. Alerted clinicians are told.

**Request body**

```json
{
  "reason": "Feeling better"
}
```
**Response** `200`

```json
{
  "success": true,
  "data": {
    "id": 2,
    "case_ref": "MSW-20261114-0002",
    "status": "cancelled",
    "severity": "critical",
    "triage_score": 100,
    "category": {
      "id": 3,
      "key": "chest_pain",
      "name": "Chest Pain"
    },
    "required_service": {
      "key": "general",
      "name": "General"
    },
    "triage_summary": [
      "Category: Chest Pain (base score 50)",
      "Chest pain spreading to arm, jaw, neck or back (+30, at least critical)",
      "... (2 more)"
    ],
    "patient_type": "self",
    "lat": -0.6152,
    "lng": 30.6582,
    "location_source": "gps",
    "escalation_round": 1,
    "assigned": false,
    "facility": {
      "id": 1,
      "name": "DEMO - Campus Referral Hospital",
      "type": "hospital",
      "emergency_phone": "+256700000101",
      "address": "Near MUST town campus, Kabale Road, Mbarara",
      "lat": -0.6168,
      "lng": 30.6589,
      "distance_km": 0.19
    },
    "created_at": "2026-11-14 12:59:14",
    "assigned_at": null,
    "closed_at": null,
    "cancelled_at": "2026-11-14 12:59:14",
    "can_cancel": false,
    "description": null,
    "answers": [
      {
        "question": "Is the pain spreading to the arm, jaw, neck or back?",
        "answer": true
      },
      {
        "question": "Are they sweating, feeling sick or short of breath?",
        "answer": true
      },
      "... (3 more)"
    ],
    "emergency_numbers": [
      {
        "label": "Campus emergency line",
        "number": "+256700000999"
      },
      {
        "label": "National emergency number",
        "number": "112"
      }
    ],
    "show_call_buttons": true,
    "assigned_clinician": null
  },
  "error": null
}
```

**Request body**

```json
{
  "reason": "Feeling better"
}
```
**Already accepted** `409`

```json
{
  "success": false,
  "data": null,
  "error": {
    "code": "cannot_cancel",
    "message": "A clinician has already accepted this case, so it can no longer be cancelled. Call the facility instead."
  }
}
```

### GET /cases/{id}/status

Access: **auth** · Permission: `as GET /cases/{id}`

Lightweight poll used every 5 seconds by the tracking screen. It also runs the escalation check (and the 30-second SMS fallback) for this case, so escalation continues if cron is late. Never includes the description.

**Response** `200`

```json
{
  "success": true,
  "data": {
    "id": 1,
    "case_ref": "MSW-20261114-0001",
    "status": "pending",
    "severity": "critical",
    "triage_score": 100,
    "category": {
      "id": 3,
      "key": "chest_pain",
      "name": "Chest Pain"
    },
    "required_service": {
      "key": "general",
      "name": "General"
    },
    "patient_type": "self",
    "lat": -0.6152,
    "lng": 30.6582,
    "location_source": "gps",
    "escalation_round": 1,
    "assigned": false,
    "facility": {
      "id": 1,
      "name": "DEMO - Campus Referral Hospital",
      "type": "hospital",
      "emergency_phone": "+256700000101",
      "address": "Near MUST town campus, Kabale Road, Mbarara",
      "lat": -0.6168,
      "lng": 30.6589,
      "distance_km": 0.19
    },
    "created_at": "2026-11-14 12:59:13",
    "assigned_at": null,
    "closed_at": null,
    "cancelled_at": null,
    "can_cancel": true,
    "emergency_numbers": [
      {
        "label": "Campus emergency line",
        "number": "+256700000999"
      },
      {
        "label": "National emergency number",
        "number": "112"
      }
    ],
    "show_call_buttons": true,
    "assigned_clinician": null,
    "timeline": [
      {
        "event": "created",
        "from": null,
        "to": "pending",
        "facility": null,
        "created_at": "2026-11-14 12:59:13"
      },
      {
        "event": "routed",
        "from": "pending",
        "to": "pending",
        "facility": "DEMO - Campus Referral Hospital",
        "created_at": "2026-11-14 12:59:13"
      }
    ],
    "server_time": "2026-11-14 12:59:13"
  },
  "error": null
}
```


---

## Clinician

### GET /doctor/availability

Access: **auth** · Permission: `availability.update_own + verified`

Own availability, when it expires to `unknown`, and the facility capacity flags. Unverified clinicians get `403 doctor_not_verified` on every `/doctor/...` endpoint.

**Response** `200`

```json
{
  "success": true,
  "data": {
    "status": "available",
    "source": "manual",
    "last_heartbeat_at": "2026-11-14 12:59:12",
    "expires_at": "2026-11-14 16:59:12",
    "timeout_hours": 4,
    "updated_at": "2026-11-14 12:59:12",
    "allowed": [
      "available",
      "on_call",
      "... (1 more)"
    ],
    "facility": {
      "id": 1,
      "name": "DEMO - Campus Referral Hospital",
      "emergency_unit_open": true,
      "beds_available": 12,
      "ambulance_available": true
    }
  },
  "error": null
}
```

**Clinician still pending verification** `403`

```json
{
  "success": false,
  "data": null,
  "error": {
    "code": "doctor_not_verified",
    "message": "Your account is waiting for verification by your facility."
  }
}
```

### PUT /doctor/availability

Access: **auth** · Permission: `availability.update_own + verified`

One-tap status: `available`, `on_call` or `off_duty` (`busy` and `unknown` are set by the system). Refused while the clinician has an active case.

**Request body**

```json
{
  "status": "on_call"
}
```
**Response** `200`

```json
{
  "success": true,
  "data": {
    "status": "on_call",
    "source": "manual",
    "last_heartbeat_at": "2026-11-14 12:59:14",
    "expires_at": "2026-11-14 16:59:14",
    "timeout_hours": 4,
    "updated_at": "2026-11-14 12:59:14",
    "allowed": [
      "available",
      "on_call",
      "... (1 more)"
    ]
  },
  "error": null
}
```

**Request body**

```json
{
  "status": "off_duty"
}
```
**During an active case** `409`

```json
{
  "success": false,
  "data": null,
  "error": {
    "code": "has_active_case",
    "message": "You are handling case MSW-20261114-0001. Close it before changing your availability."
  }
}
```

### GET /doctor/shifts

Access: **auth** · Permission: `availability.update_own + verified`

Weekly schedule (1 = Monday ... 7 = Sunday).

**Response** `200`

```json
{
  "success": true,
  "data": {
    "shifts": [
      {
        "id": 6,
        "weekday": 1,
        "starts_at": "08:00",
        "ends_at": "17:00",
        "is_active": true
      },
      {
        "id": 7,
        "weekday": 5,
        "starts_at": "22:00",
        "ends_at": "06:00",
        "is_active": true
      }
    ]
  },
  "error": null
}
```

### PUT /doctor/shifts

Access: **auth** · Permission: `availability.update_own + verified`

Replace the weekly schedule. An end time earlier than the start time is an overnight shift. Cron sets `available` at shift start and `off_duty` at shift end unless the clinician changed the status manually during that shift.

**Request body**

```json
{
  "shifts": [
    {
      "weekday": 1,
      "starts_at": "08:00",
      "ends_at": "17:00",
      "is_active": true
    },
    {
      "weekday": 5,
      "starts_at": "22:00",
      "ends_at": "06:00",
      "is_active": true
    }
  ]
}
```
**Response** `200`

```json
{
  "success": true,
  "data": {
    "shifts": [
      {
        "id": 6,
        "weekday": 1,
        "starts_at": "08:00",
        "ends_at": "17:00",
        "is_active": true
      },
      {
        "id": 7,
        "weekday": 5,
        "starts_at": "22:00",
        "ends_at": "06:00",
        "is_active": true
      }
    ]
  },
  "error": null
}
```

### GET /doctor/cases

Access: **auth** · Permission: `case.accept + verified`

Without `status`: `incoming` (alerts waiting for this clinician, with `respond_by`), `active` and the first page of `history`. With `?status=incoming|active|history`: one paginated list. No free text or student identity in the lists.

**Response** `200`

```json
{
  "success": true,
  "data": {
    "incoming": [
      {
        "id": 1,
        "case_ref": "MSW-20261114-0001",
        "status": "pending",
        "severity": "critical",
        "category": "Chest Pain",
        "patient_type": "self",
        "lat": -0.6152,
        "lng": 30.6582,
        "distance_km": 0.19,
        "my_response": "pending",
        "respond_by": "2026-11-14 13:00:13",
        "created_at": "2026-11-14 12:59:13",
        "assigned_at": null,
        "closed_at": null
      }
    ],
    "active": [],
    "history": {
      "items": [],
      "pagination": {
        "page": 1,
        "per_page": 20,
        "total": 0,
        "total_pages": 1
      }
    }
  },
  "error": null
}
```

**?status=history** `200`

```json
{
  "success": true,
  "data": {
    "items": [
      {
        "id": 1,
        "case_ref": "MSW-20261114-0001",
        "status": "closed",
        "severity": "critical",
        "category": "Chest Pain",
        "patient_type": "self",
        "lat": -0.6152,
        "lng": 30.6582,
        "distance_km": 0.19,
        "my_response": "accepted",
        "respond_by": null,
        "created_at": "2026-11-14 12:59:13",
        "assigned_at": "2026-11-14 12:59:14",
        "closed_at": "2026-11-14 12:59:14"
      }
    ],
    "pagination": {
      "page": 1,
      "per_page": 20,
      "total": 1,
      "total_pages": 1
    }
  },
  "error": null
}
```

### POST /doctor/cases/{id}/accept

Access: **auth** · Permission: `case.accept + verified`

Accept an alert. Atomic: `UPDATE ... WHERE status = 'pending'` with a row-count check in a transaction, so when two clinicians accept at the same moment exactly one wins and the other gets `409 already_taken`. The winner becomes `busy` and receives the full case.

**Response** `200`

```json
{
  "success": true,
  "data": {
    "id": 1,
    "case_ref": "MSW-20261114-0001",
    "status": "assigned",
    "severity": "critical",
    "triage_score": 100,
    "category": {
      "id": 3,
      "key": "chest_pain",
      "name": "Chest Pain"
    },
    "required_service": {
      "key": "general",
      "name": "General"
    },
    "triage_summary": [
      "Category: Chest Pain (base score 50)",
      "Chest pain spreading to arm, jaw, neck or back (+30, at least critical)",
      "... (2 more)"
    ],
    "patient_type": "self",
    "lat": -0.6152,
    "lng": 30.6582,
    "location_source": "gps",
    "escalation_round": 1,
    "assigned": true,
    "facility": {
      "id": 1,
      "name": "DEMO - Campus Referral Hospital",
      "type": "hospital",
      "emergency_phone": "+256700000101",
      "address": "Near MUST town campus, Kabale Road, Mbarara",
      "lat": -0.6168,
      "lng": 30.6589,
      "distance_km": 0.19
    },
    "created_at": "2026-11-14 12:59:13",
    "assigned_at": "2026-11-14 12:59:14",
    "closed_at": null,
    "cancelled_at": null,
    "can_cancel": false,
    "description": "Sudden chest pain spreading to the left arm",
    "answers": [
      {
        "question": "Is the pain spreading to the arm, jaw, neck or back?",
        "answer": true
      },
      {
        "question": "Are they sweating, feeling sick or short of breath?",
        "answer": true
      },
      "... (3 more)"
    ],
    "cancel_reason": null,
    "student": {
      "full_name": "Jane Student",
      "phone": "+256772100200",
      "emergency_contact_name": "Mary Student",
      "emergency_contact_phone": "+256772100201"
    },
    "closing_notes": null,
    "ai_suggestion": {
      "category_key": "chest_pain",
      "severity": "critical",
      "reason": "Crushing chest pain.",
      "model": "mock-1",
      "latency_ms": 0,
      "suggested_at": "2026-11-14 12:59:13",
      "agrees_with_rules": true
    },
    "triage_explanation": {
      "engine": "rules-v1",
      "category": {
        "id": 3,
        "key": "chest_pain",
        "name": "Chest Pain"
      },
      "base_score": 50,
      "fired": [
        {
          "rule_id": 14,
          "question_id": 11,
          "question": "Is the pain spreading to the arm, jaw, neck or back?",
          "answer": "yes",
          "score": 30,
          "min_severity": "critical",
          "service_override": null,
          "explanation": "Chest pain spreading to arm, jaw, neck or back"
        },
        {
          "rule_id": 15,
          "question_id": 12,
          "question": "Are they sweating, feeling sick or short of breath?",
          "answer": "yes",
          "score": 30,
          "min_severity": "critical",
          "service_override": null,
          "explanation": "Chest pain with sweating, nausea or breathlessness"
        }
      ],
      "total_score": 100,
      "thresholds": {
        "critical": 80,
        "urgent": 50,
        "moderate": 25
      },
      "score_severity": "critical",
      "floor_severity": "critical",
      "severity": "critical",
      "required_service": "general",
      "summary": [
        "Category: Chest Pain (base score 50)",
        "Chest pain spreading to arm, jaw, neck or back (+30, at least critical)",
        "... (2 more)"
      ]
    },
    "my_response": "accepted",
    "awaiting_my_response": false,
    "respond_by": null,
    "is_mine": true,
    "next_statuses": [
      "en_route",
      "patient_arrived",
      "... (2 more)"
    ],
    "timeline": [
      {
        "event": "created",
        "from": null,
        "to": "pending",
        "facility": null,
        "created_at": "2026-11-14 12:59:13"
      },
      {
        "event": "routed",
        "from": "pending",
        "to": "pending",
        "facility": "DEMO - Campus Referral Hospital",
        "created_at": "2026-11-14 12:59:13"
      },
      "... (1 more)"
    ]
  },
  "error": null
}
```

**Another clinician was first** `409`

```json
{
  "success": false,
  "data": null,
  "error": {
    "code": "already_taken",
    "message": "This case is no longer available."
  }
}
```

### POST /doctor/cases/{id}/decline

Access: **auth** · Permission: `case.accept + verified`

Decline with an optional reason. When every clinician alerted at that facility has declined, the case moves to the next facility at once (`escalated: true`).

**Request body**

```json
{
  "reason": "In theatre"
}
```
**Response** `200`

```json
{
  "success": true,
  "data": {
    "declined": true,
    "escalated": false
  },
  "error": null
}
```

### POST /doctor/cases/{id}/status

Access: **auth** · Permission: `case.update_status + verified`

Assigned clinician only. `status`: `en_route`, `patient_arrived`, `in_treatment` or `closed` (forward only). `notes` become the closing notes when closing. Closing returns the clinician to their previous availability. The student is notified of every change.

**Request body**

```json
{
  "status": "en_route"
}
```
**Response** `200`

```json
{
  "success": true,
  "data": {
    "id": 1,
    "case_ref": "MSW-20261114-0001",
    "status": "en_route",
    "severity": "critical",
    "triage_score": 100,
    "category": {
      "id": 3,
      "key": "chest_pain",
      "name": "Chest Pain"
    },
    "required_service": {
      "key": "general",
      "name": "General"
    },
    "triage_summary": [
      "Category: Chest Pain (base score 50)",
      "Chest pain spreading to arm, jaw, neck or back (+30, at least critical)",
      "... (2 more)"
    ],
    "patient_type": "self",
    "lat": -0.6152,
    "lng": 30.6582,
    "location_source": "gps",
    "escalation_round": 1,
    "assigned": true,
    "facility": {
      "id": 1,
      "name": "DEMO - Campus Referral Hospital",
      "type": "hospital",
      "emergency_phone": "+256700000101",
      "address": "Near MUST town campus, Kabale Road, Mbarara",
      "lat": -0.6168,
      "lng": 30.6589,
      "distance_km": 0.19
    },
    "created_at": "2026-11-14 12:59:13",
    "assigned_at": "2026-11-14 12:59:14",
    "closed_at": null,
    "cancelled_at": null,
    "can_cancel": false,
    "description": "Sudden chest pain spreading to the left arm",
    "answers": [
      {
        "question": "Is the pain spreading to the arm, jaw, neck or back?",
        "answer": true
      },
      {
        "question": "Are they sweating, feeling sick or short of breath?",
        "answer": true
      },
      "... (3 more)"
    ],
    "cancel_reason": null,
    "student": {
      "full_name": "Jane Student",
      "phone": "+256772100200",
      "emergency_contact_name": "Mary Student",
      "emergency_contact_phone": "+256772100201"
    },
    "closing_notes": null,
    "ai_suggestion": {
      "category_key": "chest_pain",
      "severity": "critical",
      "reason": "Crushing chest pain.",
      "model": "mock-1",
      "latency_ms": 0,
      "suggested_at": "2026-11-14 12:59:13",
      "agrees_with_rules": true
    },
    "triage_explanation": {
      "engine": "rules-v1",
      "category": {
        "id": 3,
        "key": "chest_pain",
        "name": "Chest Pain"
      },
      "base_score": 50,
      "fired": [
        {
          "rule_id": 14,
          "question_id": 11,
          "question": "Is the pain spreading to the arm, jaw, neck or back?",
          "answer": "yes",
          "score": 30,
          "min_severity": "critical",
          "service_override": null,
          "explanation": "Chest pain spreading to arm, jaw, neck or back"
        },
        {
          "rule_id": 15,
          "question_id": 12,
          "question": "Are they sweating, feeling sick or short of breath?",
          "answer": "yes",
          "score": 30,
          "min_severity": "critical",
          "service_override": null,
          "explanation": "Chest pain with sweating, nausea or breathlessness"
        }
      ],
      "total_score": 100,
      "thresholds": {
        "critical": 80,
        "urgent": 50,
        "moderate": 25
      },
      "score_severity": "critical",
      "floor_severity": "critical",
      "severity": "critical",
      "required_service": "general",
      "summary": [
        "Category: Chest Pain (base score 50)",
        "Chest pain spreading to arm, jaw, neck or back (+30, at least critical)",
        "... (2 more)"
      ]
    },
    "my_response": "accepted",
    "awaiting_my_response": false,
    "respond_by": null,
    "is_mine": true,
    "next_statuses": [
      "patient_arrived",
      "in_treatment",
      "... (1 more)"
    ],
    "timeline": [
      {
        "event": "created",
        "from": null,
        "to": "pending",
        "facility": null,
        "created_at": "2026-11-14 12:59:13"
      },
      {
        "event": "routed",
        "from": "pending",
        "to": "pending",
        "facility": "DEMO - Campus Referral Hospital",
        "created_at": "2026-11-14 12:59:13"
      },
      "... (2 more)"
    ]
  },
  "error": null
}
```

**Request body**

```json
{
  "status": "closed",
  "notes": "ECG normal. Referred for follow-up."
}
```
**Closing** `200`

```json
{
  "success": true,
  "data": {
    "id": 1,
    "case_ref": "MSW-20261114-0001",
    "status": "closed",
    "severity": "critical",
    "triage_score": 100,
    "category": {
      "id": 3,
      "key": "chest_pain",
      "name": "Chest Pain"
    },
    "required_service": {
      "key": "general",
      "name": "General"
    },
    "triage_summary": [
      "Category: Chest Pain (base score 50)",
      "Chest pain spreading to arm, jaw, neck or back (+30, at least critical)",
      "... (2 more)"
    ],
    "patient_type": "self",
    "lat": -0.6152,
    "lng": 30.6582,
    "location_source": "gps",
    "escalation_round": 1,
    "assigned": true,
    "facility": {
      "id": 1,
      "name": "DEMO - Campus Referral Hospital",
      "type": "hospital",
      "emergency_phone": "+256700000101",
      "address": "Near MUST town campus, Kabale Road, Mbarara",
      "lat": -0.6168,
      "lng": 30.6589,
      "distance_km": 0.19
    },
    "created_at": "2026-11-14 12:59:13",
    "assigned_at": "2026-11-14 12:59:14",
    "closed_at": "2026-11-14 12:59:14",
    "cancelled_at": null,
    "can_cancel": false,
    "description": "Sudden chest pain spreading to the left arm",
    "answers": [
      {
        "question": "Is the pain spreading to the arm, jaw, neck or back?",
        "answer": true
      },
      {
        "question": "Are they sweating, feeling sick or short of breath?",
        "answer": true
      },
      "... (3 more)"
    ],
    "cancel_reason": null,
    "student": {
      "full_name": "Jane Student",
      "phone": "+256772100200",
      "emergency_contact_name": "Mary Student",
      "emergency_contact_phone": "+256772100201"
    },
    "closing_notes": "ECG normal. Referred for follow-up.",
    "ai_suggestion": {
      "category_key": "chest_pain",
      "severity": "critical",
      "reason": "Crushing chest pain.",
      "model": "mock-1",
      "latency_ms": 0,
      "suggested_at": "2026-11-14 12:59:13",
      "agrees_with_rules": true
    },
    "triage_explanation": {
      "engine": "rules-v1",
      "category": {
        "id": 3,
        "key": "chest_pain",
        "name": "Chest Pain"
      },
      "base_score": 50,
      "fired": [
        {
          "rule_id": 14,
          "question_id": 11,
          "question": "Is the pain spreading to the arm, jaw, neck or back?",
          "answer": "yes",
          "score": 30,
          "min_severity": "critical",
          "service_override": null,
          "explanation": "Chest pain spreading to arm, jaw, neck or back"
        },
        {
          "rule_id": 15,
          "question_id": 12,
          "question": "Are they sweating, feeling sick or short of breath?",
          "answer": "yes",
          "score": 30,
          "min_severity": "critical",
          "service_override": null,
          "explanation": "Chest pain with sweating, nausea or breathlessness"
        }
      ],
      "total_score": 100,
      "thresholds": {
        "critical": 80,
        "urgent": 50,
        "moderate": 25
      },
      "score_severity": "critical",
      "floor_severity": "critical",
      "severity": "critical",
      "required_service": "general",
      "summary": [
        "Category: Chest Pain (base score 50)",
        "Chest pain spreading to arm, jaw, neck or back (+30, at least critical)",
        "... (2 more)"
      ]
    },
    "my_response": "accepted",
    "awaiting_my_response": false,
    "respond_by": null,
    "is_mine": true,
    "next_statuses": [],
    "timeline": [
      {
        "event": "created",
        "from": null,
        "to": "pending",
        "facility": null,
        "created_at": "2026-11-14 12:59:13"
      },
      {
        "event": "routed",
        "from": "pending",
        "to": "pending",
        "facility": "DEMO - Campus Referral Hospital",
        "created_at": "2026-11-14 12:59:13"
      },
      "... (3 more)"
    ]
  },
  "error": null
}
```

**Request body**

```json
{
  "status": "pending"
}
```
**Invalid status** `422`

```json
{
  "success": false,
  "data": null,
  "error": {
    "code": "validation_failed",
    "message": "Please correct the highlighted fields.",
    "fields": {
      "status": "Status is not a valid choice."
    }
  }
}
```


---

## Notifications

### GET /notifications

Access: **auth** · Permission: `notification.view_own`

The in-app inbox (source of truth for every notification), newest first. `?unread=1` for unread only. Paginated.

**Response** `200`

```json
{
  "success": true,
  "data": {
    "items": [
      {
        "id": 8,
        "type": "case_status_update",
        "title": "Case closed",
        "body": "Case MSW-20261114-0001 has been closed by DEMO - Campus Referral Hospital. We wish you a quick recovery.",
        "data": {
          "case_id": 1,
          "case_ref": "MSW-20261114-0001",
          "severity": "critical",
          "status": "closed",
          "facility_name": "DEMO - Campus Referral Hospital"
        },
        "case_id": 1,
        "read": false,
        "read_at": null,
        "created_at": "2026-11-14 12:59:14"
      },
      {
        "id": 7,
        "type": "case_status_update",
        "title": "Help is on the way",
        "body": "The team at DEMO - Campus Referral Hospital is on the way for case MSW-20261114-0001.",
        "data": {
          "case_id": 1,
          "case_ref": "MSW-20261114-0001",
          "severity": "critical",
          "status": "en_route",
          "facility_name": "DEMO - Campus Referral Hospital"
        },
        "case_id": 1,
        "read": false,
        "read_at": null,
        "created_at": "2026-11-14 12:59:14"
      },
      "... (1 more)"
    ],
    "pagination": {
      "page": 1,
      "per_page": 5,
      "total": 3,
      "total_pages": 1
    }
  },
  "error": null
}
```

### GET /notifications/unread-count

Access: **auth** · Permission: `notification.view_own`

Badge count.

**Response** `200`

```json
{
  "success": true,
  "data": {
    "unread": 3
  },
  "error": null
}
```

### POST /notifications/{id}/read

Access: **auth** · Permission: `notification.view_own`

Mark one notification as read. Reading a `case_new` alert also stops its 30-second SMS fallback.

**Response** `200`

```json
{
  "success": true,
  "data": {
    "read": true,
    "unread": 2
  },
  "error": null
}
```

### POST /notifications/read-all

Access: **auth** · Permission: `notification.view_own`

Mark every notification as read.

**Response** `200`

```json
{
  "success": true,
  "data": {
    "marked": 2,
    "unread": 0
  },
  "error": null
}
```


---

## Push notification payloads (FCM)

Every notification is first written to the inbox, then pushed. `case_new` is sent as a **data-only, high-priority** message
(Android priority `HIGH`, TTL 120 s) so the app builds the full-screen alert with Accept / Decline itself, even in the background.
All other types also carry a `notification` block. The `data` map always contains strings:

```json
{
  "type": "case_new",
  "title": "New urgent emergency: Chest Pain",
  "body": "Case MSW-20261114-0001, patient about 190 m from DEMO - Campus Referral Hospital. Open Musawo to accept or decline within 90 seconds.",
  "case_id": "1", "case_ref": "MSW-20261114-0001", "severity": "urgent", "status": "pending",
  "category": "Chest Pain", "category_key": "chest_pain", "patient_type": "self", "distance_km": "0.19",
  "facility_id": "1", "round": "1", "timeout_seconds": "90", "expires_at": "2026-11-14 06:16:40", "notification_id": "12"
}
```

Types: `case_new`, `case_escalated`, `case_assigned`, `case_status_update`, `case_cancelled`, `doctor_verified`, `doctor_rejected`,
`facility_approved`, `facility_rejected`, `availability_expiry_warning`, `unassigned_alert`.

When a push cannot be delivered (no device, FCM error) an SMS is sent instead, and a `case_new` alert that is not opened within
30 seconds (`sms_fallback_delay_seconds`) is also sent by SMS. Every attempt is logged in `notification_deliveries`; failures are retried
up to 3 times (after 1, 5 and 15 minutes) by `cli/cron_notifications.php`.
