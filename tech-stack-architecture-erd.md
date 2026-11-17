# UA Facility Management System — Current Architecture

This document describes the maintained Laravel web application based on its routes, middleware, models, configuration, and database migrations. Values such as hostnames, database drivers, and public URLs are deployment-specific; the examples below follow the checked-in defaults.

## Technology

| Layer | Current technology | Responsibility |
|---|---|---|
| Server runtime | PHP 8.2+ | Runs the Laravel application and console commands |
| Web framework | Laravel 12, Eloquent, Blade | Routing, session authentication, authorization, business logic, and server-rendered pages |
| Database | MySQL (configured through `DB_*`) | Application records and, by default in `.env.example`, sessions, cache, and queued jobs |
| Browser assets | Tailwind CSS 4, Vite 7, Axios | Styles and bundles the JavaScript/CSS used by Blade pages |
| Live updates | Laravel Reverb, Laravel Echo, `pusher-js` | WebSocket notifications for repair-ticket conversations; HTTP polling remains the fallback |
| File storage | Laravel filesystem | Public facility assets and private payment receipts/attachments |
| Email | Laravel mailer | Guest request and status email, using the configured mail transport |
| Document output | PHPWord and Dompdf | Generates application forms and PDF documents |
| Background operations | Laravel scheduler and database queue | Scheduled booking normalization; database-backed queue when queued work is used |

## System architecture

### Web application and services

```mermaid
flowchart LR
    subgraph Clients["Browser clients"]
        Public["Public visitor / guest<br/>Calendar · request · tracking"]
        GSU["GSU staff<br/>Admin · facility · maintenance"]
        College["College staff portal"]
        Org["Organization staff portal"]
    end

    Edge["HTTPS web entry<br/>Nginx / Apache in deployment"]
    subgraph App["Laravel 12 application · PHP 8.2+"]
        Web["Web routes and JSON endpoints"]
        Middleware["Session auth · role checks<br/>active-account check · CSRF"]
        Controllers["Public, admin, college,<br/>organization controllers"]
        Services["Application services<br/>calendar · requests · reservations<br/>maintenance · notifications"]
        Views["Blade templates"]
        Assets["Vite-built CSS and JavaScript<br/>Tailwind · Axios · Echo"]
        Web --> Middleware --> Controllers
        Controllers --> Services
        Controllers --> Views
        Views --> Assets
    end

    DB[("MySQL<br/>business data · sessions · cache · jobs")]
    Files[("Filesystem<br/>public assets · private receipts")]
    Mail["Configured mail transport"]
    Scheduler["Laravel scheduler / queue worker"]

    Public --> Edge
    GSU --> Edge
    College --> Edge
    Org --> Edge
    Edge --> Web
    Services <--> DB
    Services --> Files
    Services --> Mail
    Scheduler --> App

    BrowserEcho["Browser Echo client"]
    Reverb["Laravel Reverb"]
    Assets --> BrowserEcho
    BrowserEcho <-->|"WSS: ticket conversation"| Reverb
    Services -->|"broadcast message-created event"| Reverb
    BrowserEcho -. "HTTP polling fallback" .-> Web

```

In the default `.env.example`, `SESSION_DRIVER`, `CACHE_STORE`, and `QUEUE_CONNECTION` use the database. Production may use other supported drivers. Payment receipts and supporting files use a private local disk by default; their download endpoints perform application authorization. Facility images use the public disk.

### Local ngrok/Reverb testing

The single-tunnel proxy is a local testing path, not a production component. Start the Laravel/Reverb/proxy processes with `composer run dev:ngrok`, then point the ngrok HTTP tunnel at port `8000`.

```mermaid
flowchart LR
    Browser["Browser"]
    Tunnel["ngrok HTTPS / WSS tunnel"]
    Proxy["Node combined proxy<br/>127.0.0.1:8000"]
    Laravel["Laravel dev server<br/>127.0.0.1:8011"]
    Reverb["Reverb<br/>127.0.0.1:8080"]

    Browser --> Tunnel --> Proxy
    Proxy -->|"normal HTTP requests"| Laravel
    Proxy -->|"/app WebSocket upgrades"| Reverb
    Proxy -->|"/apps broadcast requests"| Reverb
    Laravel -->|"broadcast publishing over HTTP"| Reverb
    Browser <-->|"WSS through tunnel and proxy"| Reverb
```

The browser-facing `VITE_REVERB_*` values must identify the public WebSocket endpoint, while Laravel's broadcast connection must reach the local Reverb listener. Rebuild Vite assets after changing browser-facing values.

## Request and access flow

### Portals

| Audience / role | Main capabilities |
|---|---|
| Public visitor / guest | Public calendar, guest facility request, tracking, and approved-request documents |
| `admin` | System administration, users, facilities, reservations, request review, audit records, and maintenance |
| `facility_staff` | Facility and reservation operations |
| `maintenance_staff` | Maintenance tickets and repair records |
| `college_staff` | College dashboard, facilities, utilization requests, and maintenance conversations |
| `org_staff` | Organization dashboard, utilization requests, and own maintenance requests |

The public routes do not require a staff session. Staff sign in through Laravel's web session. Protected routes use the `auth` middleware, the `role` middleware where needed, and `EnsureActiveUser` on the web middleware group. The public tracker is rate-limited and matches the record code with the submitter's last name.

### Facility request and reservation

```mermaid
sequenceDiagram
    actor Requester as College / organization staff or guest
    participant Browser
    participant Laravel
    participant DB as MySQL
    actor Reviewer as GSU facility staff

    Requester->>Browser: Submit facility request
    Browser->>Laravel: Web form request
    Laravel->>DB: Save FormSubmission and request payload
    Laravel-->>Browser: Confirmation and tracking details
    Reviewer->>Laravel: Review submission
    Laravel->>DB: Check facility availability and overlapping reservations
    Laravel->>DB: Update request and create/update Booking
    Laravel-->>Requester: In-app / email notification as configured
```

Facility request details are stored in `form_submissions`; reservation schedules are stored in `bookings` and facility associations in `booking_facility`. Payment state is maintained separately from the request status.

### Repair-ticket conversation

```mermaid
sequenceDiagram
    actor User
    participant Browser
    participant Laravel
    participant DB as MySQL
    participant Reverb
    User->>Browser: Send ticket message
    Browser->>Laravel: Authenticated POST
    Laravel->>DB: Save message
    Laravel->>Reverb: Broadcast private-channel event
    Reverb-->>Browser: Ticket/message IDs
    Browser->>Laravel: Fetch newer messages
    Laravel->>DB: Read messages after last ID
    Laravel-->>Browser: Message data
    Note over Browser,Laravel: Periodic HTTP polling remains available when WebSocket is unavailable
```

The event is broadcast immediately and contains identifiers, not the message body. Private-channel authorization checks GSU roles and the ticket's college team. Conversation endpoints also enforce ticket access in the application.

## Runtime and operations

- **Production request path:** TLS-terminating Nginx/Apache serves the Laravel `public/` directory and forwards PHP requests to the configured PHP runtime.
- **Proxy trust:** Restrict `TRUSTED_PROXIES` to the addresses/CIDRs of the reverse proxies that connect directly to Laravel.
- **Database:** MySQL/MariaDB stores application records. The migration history defines the schema.
- **Realtime:** Run Reverb as a supervised service and proxy its public WebSocket endpoint with upgrade support. The local ngrok proxy above is for development/testing only.
- **Scheduled work:** Laravel's scheduler runs `bookings:normalize-and-complete` hourly. Configure the host scheduler to invoke `php artisan schedule:run`.
- **Queue:** `.env.example` selects the database queue. Run a queue worker when queued jobs are expected by the deployment.
- **Files:** Keep receipts and supporting documents on private storage and serve them only through authorized routes. Configure a persistent path for production if the release directory is ephemeral.
- **Email and PDF:** Configure the mail transport for guest email. Install LibreOffice headless only if the deployment uses DOCX-to-PDF conversion.

## Data model

This ERD summarizes current application relationships represented by the Eloquent models and migrations. Framework infrastructure tables (sessions, cache, jobs) are omitted.

```mermaid
erDiagram
    COLLEGE o|--o{ USER : groups
    COLLEGE o|--o{ FACILITY : owns
    COLLEGE o|--o{ SIGNATORY : configures

    USER ||--o{ FORM_SUBMISSION : submits
    USER ||--o{ BOOKING : requests
    USER ||--o{ MAINTENANCE_TICKET : requests
    USER ||--o{ STAFF_ASSIGNMENT : receives
    USER ||--o{ MAINTENANCE_LOG : records
    USER o|--o{ MAINTENANCE_TICKET_MESSAGE : writes
    USER ||--o{ NOTIFICATION : receives
    USER o|--o{ AUDIT_LOG : performs

    BOOKING ||--o{ BOOKING_FACILITY : includes
    FACILITY ||--o{ BOOKING_FACILITY : reserved_in
    FACILITY o|--o{ MAINTENANCE_TICKET : concerns
    BOOKING o|--o{ MAINTENANCE_TICKET : relates_to

    MAINTENANCE_TICKET ||--o{ STAFF_ASSIGNMENT : assigned
    MAINTENANCE_TICKET ||--o{ MAINTENANCE_LOG : documents
    MAINTENANCE_TICKET ||--o{ MAINTENANCE_TICKET_MESSAGE : has

    COLLEGE {
        bigint id PK
        string name
        string short_name
    }
    USER {
        bigint id PK
        bigint college_id FK
        string role
        string email
        boolean is_active
    }
    FACILITY {
        bigint id PK
        bigint college_id FK
        string name
        string owner_type
        boolean is_active
    }
    SIGNATORY {
        bigint id PK
        bigint college_id FK
        string type
        string name
    }
    FORM_SUBMISSION {
        bigint id PK
        bigint requester_id FK
        string type
        string status
        string payment_status
        json payload
    }
    BOOKING {
        bigint id PK
        bigint requester_id FK
        datetime start_time
        datetime end_time
        string status
        string booking_code
    }
    BOOKING_FACILITY {
        bigint booking_id FK
        bigint facility_id FK
    }
    MAINTENANCE_TICKET {
        bigint id PK
        bigint facility_id FK
        bigint requester_id FK
        bigint booking_id FK
        string status
        text issue_description
    }
    STAFF_ASSIGNMENT {
        bigint id PK
        bigint maintenance_ticket_id FK
        bigint staff_id FK
    }
    MAINTENANCE_LOG {
        bigint id PK
        bigint maintenance_ticket_id FK
        bigint staff_id FK
        text work_done
    }
    MAINTENANCE_TICKET_MESSAGE {
        bigint id PK
        bigint maintenance_ticket_id FK
        bigint user_id FK
        text body
    }
    NOTIFICATION {
        bigint id PK
        bigint user_id FK
        string type
        boolean is_read
    }
    AUDIT_LOG {
        bigint id PK
        bigint actor_id FK
        string action
        string subject_type
        bigint subject_id
    }
    EQUIPMENT {
        bigint id PK
        string name
        string category
        integer total_quantity
    }
    FORM_CONTROL {
        bigint id PK
        string control_number
        string form_type
    }
```

`EQUIPMENT` and `FORM_CONTROL` are not joined to the entities above by Eloquent relationships. Equipment selections are recorded with request data; form controls track form numbering. College associations on users, facilities, and signatories are nullable. A maintenance ticket may have no facility or booking association. `AUDIT_LOG.actor_id` and `MAINTENANCE_TICKET_MESSAGE.user_id` may be null when the associated account is deleted.

## Source files

- [Routes](routes/web.php) define public, authenticated, and role-protected web endpoints.
- [Broadcast channels](routes/channels.php) define private-channel authorization.
- [Middleware configuration](bootstrap/app.php) wires web middleware and role checks.
- [Composer dependencies and runtime commands](composer.json) define the PHP stack and development entry points.
- [Frontend dependencies and build commands](package.json) define Vite assets.
- [Database migrations](database/migrations) define the persistent schema.
