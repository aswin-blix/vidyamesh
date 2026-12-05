# 07 – Authentication Flows

Phase 0 deliverable 7. How each kind of user proves who they are, and how the system moves them between schools.

## 1. Rules that apply to every flow

| Topic | Rule |
|---|---|
| Identity | One row in `users` per person, found by mobile number or email. Roles come from memberships, not from the user row. |
| Passwords | Hashed with Argon2id. At least 10 characters, checked against a list of common passwords. |
| Lockout | Five wrong passwords or OTPs lock that login for 15 minutes; the user is told by message. |
| OTP | Six digits, valid 5 minutes, single use, stored hashed in Redis, at most 5 attempts. Resend after 30 seconds. |
| OTP limits | 5 per hour per number, 20 per hour per IP address, and a daily cap per tenant with an alert to the platform team (protects against SMS pumping fraud). |
| No account discovery | The login screen gives the same reply whether or not the number exists. On a school's site, an OTP is sent only if that number has a membership in that school, so strangers cannot make the school pay for messages. |
| Web sessions | HttpOnly, Secure, SameSite=Lax, host-only cookie. Idle timeout 2 hours for staff, 30 days for parents (configurable per school). |
| Mobile tokens | Sanctum token per device, stored in the phone's secure storage, valid 90 days and renewed on use. |
| Devices | Users see their devices and sessions and can sign any of them out. Admins can force sign-out. |
| 2FA | TOTP with recovery codes. Required for platform roles. Schools may require it for chosen roles. |
| Audit | Every login, failed login, OTP request, password change, 2FA change, switch, and impersonation is recorded with time, IP address, and device. |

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
    A->>D: Find user, verify password
    A->>D: Check active membership in this school
    alt Wrong details or no membership
        A-->>B: 422 "Details do not match" (same message for all cases)
    else 2FA enabled
        A->>R: Store pending login (5 min)
        A-->>B: 200 { two_factor: true }
        U->>B: Enter code from authenticator app
        B->>A: POST /api/v1/auth/two-factor
        A->>D: Verify TOTP or recovery code
        A-->>B: Session cookie set
    else No 2FA
        A-->>B: Session cookie set
    end
    B->>A: GET /api/v1/me
    A-->>B: User, memberships, permissions, school branding, feature flags
```

`/me` is the single source for what the screen shows: the permission list drives the menu, route guards, and `v-can`.

## 3. Parent login with OTP

```mermaid
sequenceDiagram
    actor P as Parent
    participant C as App or browser
    participant A as API
    participant R as Redis
    participant M as Messaging (WhatsApp, then SMS)

    P->>C: Enter mobile number
    C->>A: POST /api/v1/auth/otp/request
    A->>R: Check limits (number, IP, tenant)
    A->>A: Does this number have a membership here?
    opt Number is known
        A->>R: Store hashed OTP (5 min, 5 attempts)
        A->>M: Send OTP on the critical queue
    end
    A-->>C: 200 "If this number is registered, a code has been sent"
    P->>C: Enter the code (Android reads it automatically)
    C->>A: POST /api/v1/auth/otp/verify
    A->>R: Verify and delete OTP
    alt Dormant or flagged number
        A-->>C: 200 { reverify: true }  (see Section 8)
    else
        A-->>C: Session cookie (web) or token (app)
    end
    C->>A: GET /api/v1/me
    A-->>C: Guardian profile and linked children
```

A parent whose number is shared with a spouse sees all children linked to that number. A parent with no smartphone never logs in at all: alerts arrive by SMS or voice, and payments use a signed link.

## 4. Mobile app login and school selection

The first mobile app is one Vidyamesh app for all schools, so there is no school host.

```mermaid
sequenceDiagram
    actor U as User
    participant App as Mobile app
    participant A as API (app.vidyamesh.in)

    U->>App: Enter mobile number
    App->>A: POST /auth/otp/request (no school)
    A-->>App: Code sent if the number has any membership
    U->>App: Enter code
    App->>A: POST /auth/otp/verify { device name, push token }
    A-->>App: API token + list of memberships (school, role)
    alt One membership
        App->>App: Select it
    else Several
        U->>App: Choose school and role
    end
    App->>A: GET /me with header X-School: {school id}
    A->>A: Check membership in that school
    A-->>App: Permissions, branding, children or classes
    Note over App,A: Every later call carries the token and X-School
```

The token identifies the *person*, not a school. The `X-School` header only selects among that person's own memberships (document 03, Section 3). Staff may log in to the app with a password instead of an OTP if the school requires it.

## 5. Switching school or role

**Same host** (for example two roles in one school, or the app): the switcher calls `POST /auth/switch` with the membership. The server checks it belongs to the user, changes the active membership in the session (or the app changes its `X-School` header), and the screen reloads `/me`.

**Different host** (another school of the organization, or a custom domain):

```mermaid
sequenceDiagram
    actor U as User
    participant S1 as Browser on school A's site
    participant A as API
    participant S2 as Browser on school B's site

    U->>S1: Choose school B in the switcher
    S1->>A: POST /auth/handoff { target membership }
    A->>A: Verify membership in school B
    A->>A: Create single-use token (30 s, bound to user, school B, IP)
    A-->>S1: Redirect URL on school B's host
    S1->>S2: Browser follows the redirect
    S2->>A: POST /auth/handoff/redeem { token }
    A->>A: Verify and destroy the token
    A-->>S2: Session cookie for school B's host
```

If 2FA is required in school B and the session at school A did not pass it, school B asks for the code before creating the session.

## 6. Impersonation by platform support

```mermaid
sequenceDiagram
    actor S as Super Admin
    participant AD as admin.vidyamesh.in
    participant A as API
    participant T as School site
    participant L as Audit log

    S->>AD: Open a school user, choose "Sign in as"
    AD->>A: POST /platform/impersonations { user, reason, minutes }
    A->>A: Check permission, 2FA passed in this session, reason given, minutes ≤ 60
    A->>L: Record start (who, as whom, why, until when)
    A-->>AD: Handoff URL for the school's host
    AD->>T: Redirect
    T->>A: Redeem handoff
    A-->>T: Session marked as impersonation, with expiry
    Note over T: A fixed banner shows "Signed in as … by Vidyamesh support" and an Exit button
    T->>A: Any request
    A->>L: Actions recorded with both the user and the impersonator
    S->>T: Exit, or the time runs out
    A->>L: Record end
```

During impersonation these actions are blocked: collecting or refunding money, approving anything, changing passwords or 2FA, viewing unmasked Aadhaar, and exporting personal data. School admins can see a list of all impersonation sessions in their school.

## 7. Password reset and first login

- **Reset:** the user enters a mobile number or email; if it matches a membership on that site, a single-use link or OTP is sent (valid 30 minutes). After a reset all other sessions and tokens for that user are ended.
- **First login for staff:** the school creates the staff member; they receive an invitation link (valid 7 days) and set their own password. Nobody at the school ever knows a staff password.
- **First login for parents:** no setup. The school enters the guardian's mobile number; the parent logs in with an OTP.
- **Bulk invitation** after an import is sent in batches so it does not look like spam to the providers.

## 8. Re-verification for dormant or changed numbers

Mobile numbers are reassigned by operators, so a correct OTP does not always mean the right person.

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
| QR verification of a certificate | Shows only whether the document is genuine, its number, date, and the student's name; nothing else |
| Online admission form | Open; protected by rate limits and a CAPTCHA; the applicant tracks status with an OTP to the number they applied with |

## 10. API endpoints (summary for Phase 1a)

| Endpoint | Purpose |
|---|---|
| `POST /auth/login` | Password login |
| `POST /auth/two-factor` | Complete login with TOTP or recovery code |
| `POST /auth/otp/request`, `POST /auth/otp/verify` | OTP login |
| `POST /auth/reverify` | Re-verification |
| `POST /auth/logout` | End this session or token |
| `GET /me` | User, memberships, permissions, branding, flags |
| `POST /auth/switch` | Change active membership on the same host |
| `POST /auth/handoff`, `POST /auth/handoff/redeem` | Move to another host |
| `POST /auth/password/forgot`, `POST /auth/password/reset` | Reset |
| `POST /auth/invitations/accept` | Staff first login |
| `GET /auth/devices`, `DELETE /auth/devices/{id}` | Sessions and devices |
| `POST /auth/2fa/enable`, `confirm`, `disable`, `recovery-codes` | 2FA management |
| `POST /platform/impersonations`, `DELETE /platform/impersonations/{id}` | Impersonation |

## 11. Changes during Phase 1a M3

- Pending sign-ins, OTPs and tickets are stored hashed in Redis as designed. Identity rows are written through the identity store on the platform connection (decision 37), not `SECURITY DEFINER` functions.
- Every web sign-in creates a device row; the session lives only while that row does (decision 39).
- `POST /auth/reverify`, `POST /auth/invitations/accept` and the impersonation endpoints are not built yet (decision 41).
- A school requiring two-step sign-in for chosen roles waits for roles in M4; the platform team is required now.
- Added: `DELETE /auth/devices/others`, `PUT /auth/locale`, `PUT /auth/password`.

