# Security Notes — UA Facility Management System

This document describes the security boundaries relevant to the current Laravel web application. It does not claim that every security-related dependency in the package manifests is actively used.

## Authentication and authorization

- Staff use Laravel session-based authentication.
- Role middleware restricts admin, college-staff, and organization-staff routes.
- Active-account checks prevent deactivated users from continuing to access protected pages.
- Public routes provide public information and guest workflows. The status lookup does not edit request details, but eligible guest requests can use a separate short-lived signed link to upload a payment receipt.
- College maintenance-ticket access is scoped to members of the requester's college. Organization users do not have maintenance-ticket routes or access.

## Passwords, forms, and sessions

Use Laravel's password hashing and session mechanisms. Do not add client-side password hashing as a substitute for HTTPS or server-side password verification. Keep CSRF protection enabled for state-changing requests, use HTTPS in production, and configure cookies and trusted proxies consistently with the production web server.

Failed sign-ins are rate-limited per normalized email and the client IP observed by Laravel. This avoids one failed account blocking all users who share a reverse-proxy address, while still slowing repeated attempts against the same account from that address.

## Cloudflare Tunnel network layers

When this application is served through Cloudflare Tunnel, the request path can be described approximately using OSI layers:

```text
Visitor browser
    │ HTTPS request (application layer, Layer 7)
    ▼
Cloudflare edge
    │ TLS terminates here; Cloudflare proxies the HTTP request
    │ Encrypted tunnel transport: QUIC over UDP (transport, Layer 4)
    ▼
cloudflared connector on the server
    │ Forwards the request to the configured local service
    ▼
Laravel app at the configured origin (for example, 127.0.0.1:8000)
```

- The connector initiates an outbound connection to Cloudflare, so the web application generally does not need a publicly open inbound web port.
- HTTPS protects the visitor-to-Cloudflare connection. The tunnel encrypts traffic between Cloudflare and `cloudflared`; the connector-to-origin leg uses whatever protocol is configured. A loopback HTTP origin is local to the server and is not end-to-end TLS from the visitor.
- QUIC over UDP is a common tunnel transport; `cloudflared` may use another supported transport depending on configuration and network conditions.
- The tunnel helps conceal the origin from ordinary visitors, but does not guarantee the origin IP can never be discovered. Avoid separately exposing the origin service and review DNS and firewall configuration.
- Cloudflare WAF and caching protections depend on product availability and configuration. Do not cache authenticated pages, private records, or uploaded receipts.

Treat this as a deployment architecture, not a replacement for Laravel authorization, server hardening, firewall rules, or secure production configuration.

## Public tracking and guest uploads

- The tracker lookup is a rate-limited POST, so its submitted tracking code and last name are not placed in the URL. New facility request (FM) tracking numbers are random 8-character codes stored in the request payload and displayed in 4-4 groups (for example, `FM-ABCD-EFGH`). This is easier to enter but has less entropy than a long secret; retain the tracker rate limit and the separate last-name check. Previous signed and legacy FM codes remain accepted so existing confirmations continue to work. Booking (BK) and maintenance (RM) tracking codes use their existing formats.
- Invalid codes and non-matching last names receive the same not-found response. However, a valid code submitted without a last name receives a distinct `needs_last_name` response, so the endpoint can confirm that the code exists. The last name is a weak additional check, not a substitute for a secret credential. Successful tracker responses omit requester identity, but may return request/booking details and short-lived links for eligible guest actions.
- Guest PDF downloads, receipt uploads, and guest receipt downloads use temporary signed links where applicable. Staff receipt downloads use authenticated authorization; supporting attachment downloads also check authorization. Payment receipt uploads validate file type and size (10 MiB maximum), and download responses set private/no-store caching and `nosniff`.
- New receipt and supporting-attachment files use the `payment_receipts` disk, which defaults to `storage/app/private/payment-receipts` with private file permissions. Check that any `PAYMENT_RECEIPTS_PATH` override is also outside the web root and inaccessible through a public alias. The receipt controller supports fallback to legacy paths on Laravel's public disk; if `public/storage` is linked to that disk, legacy files could be directly exposed. Audit and migrate historical uploads rather than assuming all old files are private.
- Keep `APP_KEY` secret and stable: changing it invalidates signed facility tracking numbers and signed links. Legacy sequential FM codes continue to work if the application key changes, but other signed URLs will not.

## Database safety and recovery

- Treat database connection failures and database authentication failures as availability/configuration problems until evidence shows otherwise; a 500 response alone does not establish that records were deleted.
- Keep separate databases and credentials for development, automated tests, and production. Confirm the active environment and database target before running migrations, seeders, imports, or tests. Never point automated tests at a database containing records that must be preserved.
- Before schema changes or bulk data operations, create a protected backup and verify that it can be read. Do not use destructive reset commands on a database with valuable data.
- For recovery, restore a backup to a separate database first and compare its contents before considering any production restore. Do not overwrite the current database as an initial diagnostic step.
- When diagnosing connection errors, compare the application's connection name, host, port, database name, and username with the database server configuration and grants. Keep passwords, full environment files, and unredacted logs private; do not paste them into tickets or chat.
- Avoid printing environment variables or credentials in command output. Prefer narrowly scoped, read-only checks before changing database grants or application configuration.

## Production configuration

1. Set `APP_DEBUG=false` and `APP_ENV=production`.
2. Generate and preserve a unique `APP_KEY`; do not commit `.env`.
3. Use least-privilege database credentials and strong mail credentials.
4. Serve only the `public/` directory over HTTPS.
5. Keep `storage/` and `bootstrap/cache/` writable only by the required service account.
6. Back up the database and private upload directory using protected storage, and periodically verify that backups can be restored to an isolated environment.
7. Keep dependencies updated and review audit findings. Do not run automatic audit-fix commands without reviewing the proposed changes.

## Dependency note

The project manifest contains cryptography, JWT, Hashids, and JavaScript utility packages. Their presence does not establish that the application uses them for authentication, encryption of form data, or protection of records. Rely on the implemented Laravel session, role, validation, signed-route, and private-storage controls described above; review actual call sites before adopting any additional library.

For deployment procedures, see [DEPLOYMENT_GUIDE.md](DEPLOYMENT_GUIDE.md).
