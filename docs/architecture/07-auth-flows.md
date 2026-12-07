# 07 – Authentication Flows

Phase 0 deliverable 7. How each kind of user proves who they are, and how the system moves them between schools.

Updated 05/12/2026 to match what Phase 1a M3 built and decisions 36–42, 66 and 67. Identity code is in `app/Platform/Identity`; the routes are in `routes/api.php` under `/api/v1/auth`.

## 1. Rules that apply to every flow

| Topic | Rule |
|---|---|
| Identity | One row in `users` per person, found by mobile number or email. Roles come from memberships, not from the user row (decision 44). `users`, `user_devices`, `personal_access_tokens` and `login_events` are read and written only by `app/Platform/Identity/Store`, on the platform connection (decision 37). |
| Passwords | Hashed with Argon2id. At least 10 characters, not on a list of common passwords, and not built from the person's own mobile number, email or name (`StrongPassword`). |
| Lockout | Five wrong passwords, OTPs or authenticator codes lock that login for 15 minutes, counted per login, not per IP address. The person is told by email, or by text message if they have no email. |
| OTP | Six digits, valid 5 minutes, single use, stored hashed (SHA-256) in Redis, at most 5 attempts. Resend after 30 seconds. |
| OTP limits | 5 per hour per number, 20 per hour per IP address, and a daily cap per school (or for the app address) that is reported to the error log when reached (protects against SMS pumping fraud). Indian mobile numbers only. The routes used before sign-in also share a limit of 30 requests a minute per IP address (`throttle:sign-in`). Settings are in `config/identity.php`. |
| No account discovery | The login screen gives the same reply whether or not the number exists, and the OTP limits are applied either way. On a school's site, an OTP is sent only if that number has a membership in that school, so strangers cannot make the school pay for messages. The admin host never sends OTPs. |
| Sign-in messages | OTPs, reset links and lockout notices go out through the channel drivers (email through the mailer, text through the SMS driver), not through the school messaging pipeline, and are not charged to a school's wallet; the platform pays (decision 66). |
| Web sessions | HttpOnly, Secure (in production), SameSite=Lax, host-only, encrypted, in Redis. A session is valid only on the address it was started on and only while its device row is (decision 39). Idle timeout 2 hours for staff, 30 days for parents; making this a school setting waits for school settings (Phase 1b M4). |
| Mobile tokens | Sanctum token per device, stored in the phone's secure storage and in the database only as a hash. Valid 90 days from last use; renewed at most once a day. |
| Devices | Every web sign-in and every app token has a `user_devices` row. Users see their devices and can sign any of them out, or all the others at once. Admin force sign-out is not built yet. |
| 2FA | TOTP with 8 single-use recovery codes (`pragmarx/google2fa`, decision 36); the secret is encrypted at rest. Required for platform roles: the console refuses platform staff until it is set up, and they cannot turn it off. A school role can be marked `requires_two_factor`; its holders must set it up, and cannot turn it off while they hold the role. |
| Sign-in record | Every login, failed login, lockout, OTP request (sent or refused), sign-out, switch, handoff, password change, reset request, 2FA change and device sign-out is written to `login_events` with time, IP address and device, never the password or code; the start of a support session is written there as `impersonated`. Sign-ins are not copied into the audit log (decision 57); the start and end of a support session are, in both the platform and the school log. |

## 2. Staff login with password and 2FA (web)

```mermaid
sequenceDiagram
    actor U as Staff member
    participant B as Browser (school site)
    participant A as API
    participant R as Redis
    participant D as Database

    U->>B: Enter mobile/email and password
    B->>A: GET /sanctum/csrf-cookie
    B->>A: POST /api/v1/auth/login
    A->>A: Resolve school from host
    A->>R: Check lockout and rate limit
    A->>D: Find user, verify password (identity store)
    A->>D: Check active membership in this school
    alt Wrong details or no membership
        A-->>B: 422 "Details do not match" (same message for all cases)
    else 2FA enabled
        A->>R: Store challenge (5 min, bound to this host and IP)
        A-->>B: 200 { two_factor: true, challenge }
        U->>B: Enter code from authenticator app
        B->>A: POST /api/v1/auth/two-factor { challenge, code or recovery_code }
        A->>D: Verify TOTP (each code used once) or recovery code
        A->>D: Create device row
        A-->>B: Session cookie set
    else No 2FA
        A->>D: Create device row
        A-->>B: Session cookie set
    end
    A-->>B: The same picture of the person as GET /me
```

The sign-in reply and `GET /me` give the user, memberships, active membership, permissions and feature flags (from `config/features.php` until the plan and feature engine, decision 52). `/me` is the single source for what the screen shows: the permission list drives the menu, route guards, and `v-can`. The school's logo and accent colour come from `GET /workspace`, which answers before sign-in so the sign-in page can show them too (decision 78).

## 3. Parent login with OTP

```mermaid
sequenceDiagram
    actor P as Parent
    participant C as App or browser
    participant A as API
    participant R as Redis
    participant M as SMS channel driver

    P->>C: Enter mobile number
    C->>A: POST /api/v1/auth/otp/request
    A->>R: Check limits (resend wait, number, IP)
    A->>A: Does this number have a membership here?
    opt Number is known
        A->>R: Check the school's daily cap
        A->>R: Store hashed OTP (5 min, 5 attempts)
        A->>M: Send OTP (platform pays, decision 66)
    end
    A-->>C: 200 "If this number is registered, a code has been sent" { resend_after }
    P->>C: Enter the code (Android reads it automatically)
    C->>A: POST /api/v1/auth/otp/verify
    A->>R: Verify and delete OTP
    alt 2FA enabled
        A-->>C: 200 { two_factor: true, challenge }  (as in Section 2)
    else
        A-->>C: Session cookie (web) or token (app)
    end
    C->>A: GET /api/v1/me
    A-->>C: Person, memberships, permissions
```

The re-verification step for dormant or flagged numbers (Section 8) is not built yet; it comes with student records in Phase 2 (decision 41). Guardian profiles and linked children also arrive in Phase 2.

A parent whose number is shared with a spouse sees all children linked to that number. A parent with no smartphone never logs in at all: alerts arrive by SMS or voice, and payments use a signed link.

## 4. Mobile app login and school selection

The first mobile app is one Vidyamesh app for all schools (decision 27), so there is no school host. The app talks to `app.{base domain}` (decision 38); tokens are issued only there, never on a school's web address.

```mermaid
sequenceDiagram
    actor U as User
    participant App as Mobile app
    participant A as API (app.vidyamesh.in)

    U->>App: Enter mobile number
    App->>A: POST /auth/otp/request (no school)
    A-->>App: Code sent if the number has any membership
    U->>App: Enter code
    App->>A: POST /auth/otp/verify { device_name, platform, push_token, app_version }
    A-->>App: API token + list of memberships (school, role)
    alt One membership
        App->>App: Select it
    else Several
        U->>App: Choose school and role
    end
    App->>A: GET /me with header X-School: {school id}
    A->>A: Check membership in that school
    A-->>App: Permissions, children or classes
    Note over App,A: Every later call carries the token and X-School
```

The token identifies the *person*, not a school. The `X-School` header carries the school's public ID and only selects among that person's own memberships (document 03, Section 3); an organization admin may name any school of the organization. Without the header only personal routes work (`member:personal`: `/me`, sign-out, devices, password, 2FA, locale). A school's own address ignores `X-School`. Staff may also sign in to the app with a password. The app sends a new push token with `PUT /auth/devices/current/push-token` (decision 67); tokens are set and cleared only through `DeviceRegistry`.

## 5. Switching school or role

**Same host** (for example two roles in one school): the switcher calls `POST /auth/switch` with the membership's public ID. The server checks it belongs to the user at this address, changes the active membership in the session, and returns the new `/me` picture. In the app, the app simply changes its `X-School` header.

**Different host** (another school of the organization, or a custom domain):

```mermaid
sequenceDiagram
    actor U as User
    participant S1 as Browser on school A's site
    participant A as API
    participant S2 as Browser on school B's site

    U->>S1: Choose school B in the switcher
    S1->>A: POST /auth/handoff { membership }
    A->>A: Verify membership in school B
    A->>A: Create single-use ticket in Redis (30 s, bound to user, membership, host B, IP)
    A-->>S1: URL on school B's host (/auth/handoff?token=…)
    S1->>S2: Browser follows the URL
    S2->>A: POST /auth/handoff/redeem { token }
    A->>A: Verify host, IP and membership; destroy the ticket
    A-->>S2: New device row and session cookie for school B's host
```

A person with 2FA turned on always passes it when signing in, so the session at school A has already passed it and school B does not ask again. If school B requires 2FA for the person's role and they have not set it up, school B refuses every request except setting it up until they do.

## 6. Impersonation by platform support

Built in part E of the Super Admin console (decision 76).

```mermaid
sequenceDiagram
    actor S as Super Admin
    participant AD as admin.vidyamesh.in
    participant A as API
    participant T as School site
    participant L as Audit log

    S->>AD: On an organization's page, "Sign in as" next to a school
    AD->>A: POST /platform/impersonations { school, membership, reason, minutes }
    A->>A: Check permission, 2FA passed, reason of 10+ characters, minutes 15, 30 or 60
    A->>L: Record start in the platform log and the school's log
    A-->>AD: Single-use link for the school's host, 60 seconds, bound to the IP
    AD->>T: Open in a new tab
    T->>A: POST /auth/impersonation/redeem
    A-->>T: Session as the person in that membership, device "Vidyamesh support: name"
    Note over T: A banner shows "Support session: signed in as … for …", the reason, minutes left and End session
    T->>A: Any request
    A->>A: Session still running? Otherwise close it and sign out
    A->>L: Actions recorded with both the user and the impersonator
    S->>T: End session, sign out, End in the console, or the time runs out
    A->>L: Record end in both logs
```

During a session these are refused on the server: changing the password or 2FA, signing out devices, switching membership or school (the session stays in its one membership), approving or rejecting anything, seeing sensitive custom fields, and seeing a student's full Aadhaar number (decision 96). A permission declared with `'impersonation' => false` in a module's `permissions.php` is not held during a session; modules that collect or refund money, export personal data or show unmasked identifiers declare theirs that way when they are built. The account page hides the person's sign-in settings during a session.

Sessions are rows in `impersonations` (a school-level table the application role can only read), written only by `app/Platform/Identity/Store/Impersonations`. School Admin and Principal (`access.impersonation.view`) see **Support sessions**: who, as whom, why, when and how it ended. The console's **Support sessions** page lists the latest 50 across all schools, with **End now** for running ones. Web only: the mobile app cannot be impersonated.

## 7. Password reset and first login

- **Reset:** the user enters a mobile number or email on a school, organization or admin address (not the app's); if it matches a membership on that site, a single-use link is sent (by email, or by text message if there is no email), valid 30 minutes, at most 3 an hour per login. After a reset all sessions and tokens for that user are ended, and any lockout is cleared. Changing a password while signed in needs the current one and signs out every other device.
- **First login for staff:** the school gives a member of staff a sign-in from their staff record, with roles; they receive an invitation by email (or SMS without one) with a link to choose their own password, valid 72 hours and used once. Nobody at the school sees or sets the password. Someone who already has a Vidyamesh sign-in (for example as a parent) is the same person with one more membership, and is sent the sign-in address. Ending the sign-in, or relieving the member of staff, ends the membership (decision 103).
- **First login for parents:** no setup. The school enters the guardian's mobile number; the parent logs in with an OTP.
- **Bulk invitation** after an import is sent in batches so it does not look like spam to the providers.

## 8. Re-verification for dormant or changed numbers

Mobile numbers are reassigned by operators, so a correct OTP does not always mean the right person. Not built yet: it needs student records and comes with them in Phase 2 (decision 41).

Triggers:
- No successful login from this number for a configurable period (default 180 days), **or**
- The school has marked the number as changed, **or**
- Messages to the number have been failing as invalid.

```mermaid
sequenceDiagram
    actor P as Person with the number
    participant C as App or browser
    participant A as API
    participant SA as School admin

    P->>C: Passes OTP
    A-->>C: Re-verification needed
    P->>C: Enter a child's admission number and date of birth
    C->>A: POST /auth/reverify
    alt Matches a linked child
        A-->>C: Access restored
    else Three failed attempts
        A->>SA: Notify "number may have changed hands"
        A-->>C: "Please contact the school office"
        Note over A: The link between this number and the children is suspended until the school confirms it
    end
```

When the school changes a guardian's number, the old number loses access at once and the old and new numbers are both written to the audit log.

## 9. Public pages without login

| Page | How access is controlled |
|---|---|
| Pay-by-link | Signed URL for one demand, expiring; asks for the child's date of birth before showing the amount; shows only the first name and class |
| Receipt or report card link | Signed URL for one document, expiring; same date-of-birth check |
| QR verification of a certificate | Built: `GET /api/v1/verify/{code}` on the school's own address, 20 requests a minute per IP address. Shows only whether the document is genuine or cancelled, its type, number, date and holder's name; nothing else (decision 71) |
| Online admission form | Open; protected by rate limits and a CAPTCHA; the applicant tracks status with an OTP to the number they applied with |

## 10. API endpoints

All under `/api/v1`, behind `tenant`. Built in Phase 1a M3 unless marked otherwise.

| Endpoint | Purpose |
|---|---|
| `POST /auth/login` | Password login |
| `POST /auth/two-factor` | Complete login with TOTP or recovery code |
| `POST /auth/otp/request`, `POST /auth/otp/verify` | OTP login |
| `POST /auth/logout` | End this session or token (revokes its device) |
| `GET /workspace` | Before sign-in: which school or organization this address is, its status, and the school's logo address and accent colour (decision 78) |
| `GET /me` | User, memberships, permissions, flags |
| `POST /auth/switch` | Change active membership on the same host |
| `POST /auth/handoff`, `POST /auth/handoff/redeem` | Move to another host |
| `POST /auth/password/forgot`, `POST /auth/password/reset` | Reset |
| `PUT /auth/password` | Change password with the current one |
| `PUT /auth/locale` | Save the person's language |
| `GET /auth/devices`, `DELETE /auth/devices/{id}`, `DELETE /auth/devices/others` | Sessions and devices |
| `PUT /auth/devices/current/push-token` | The app's push token (Phase 1b M2, decision 67) |
| `POST /auth/2fa/enable`, `confirm`, `disable`, `recovery-codes` | 2FA management; enable, disable and new recovery codes need the password |
| `POST /auth/reverify` | Re-verification. Not built (Phase 2, decision 41) |
| `POST /auth/password/reset` with an invitation's token | Staff first login: the invitation is a password link valid 72 hours (decision 103) |
| `GET /platform/schools/{school}/people`, `GET`/`POST /platform/impersonations`, `DELETE /platform/impersonations/{id}` | Impersonation from the console (decision 76); starting is limited to 20 an hour per staff member |
| `POST /auth/impersonation/redeem`, `POST /auth/impersonation/exit` | Opening and ending a support session on the school's address |
| `GET /access/support-sessions` | The school's own list of support sessions |

The routes that come before sign-in (login, OTP, two-factor, handoff and support-session redeem, forgot and reset) are behind `throttle:sign-in`. Signed-in routes use `auth:sanctum` then `member`; the personal ones use `member:personal,setup`, so they work on the app address before a school is chosen and on the console before 2FA is set up. Password, 2FA, device sign-out, handoff and switch are also behind `not-impersonating`, which refuses them during a support session.
