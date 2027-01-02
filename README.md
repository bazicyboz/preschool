# Preschool Management System & CRM (UAE)

A multi-tenant platform for UAE nurseries and preschool groups: admissions CRM, students and families, classes, attendance, fees with VAT, transport, parent and teacher portals.

| Folder | What it is |
| --- | --- |
| `api/` | Laravel REST API, MySQL 8 schema, tests |
| `web/` | Next.js web app (English and Arabic, right-to-left) |

The design follows *Preschool Management System & CRM: architecture and database design*: PHP 8.3, Laravel, MySQL 8, one shared database with every school group isolated by `tenant_id`.

## What works today

| Phase | Status | What is in it |
| --- | --- | --- |
| 1. Architecture | Done (no Figma designs) | API module layout, `/api/v1` with request ids and en/ar responses, health check, Next.js app shell with RTL, CI for both apps |
| 2. Database | Done | 83-table schema as migrations, 82 Eloquent models, tenant isolation, audit log, permission catalogue, 9 role templates, demo seeder, factories |
| 3. Auth and users | Done | Staff login, parent OTP login, JWT access tokens with rotating refresh tokens, password reset, invites, users, roles, permissions, schools, academic years, terms, settings, audit log viewer |
| 4. CRM and admissions | Done (API and web) | Leads, pipeline, timeline, follow-ups and reminders, duplicates and merge, website enquiry form, applications, assessments, offers, enrol-from-application. Web: sign-in, dashboard counts, lead list with search and stage filter, new lead, lead page with stage changes and timeline |
| 5. Students, staff and academics | Done (API and web) | Programs, class sections with teachers and rosters, families, guardians, students, emergency contacts, medical and allergies (own permission, every read logged), encrypted ID numbers, class transfer, withdrawal, staff records, leave requests and approval, lesson plans with approval, activities, daily care logs, development observations, documents |
| 6. Finance and attendance | Done (API and web) | Class attendance with absence emails to parents, check-in, check-out only by an authorised person, late arrivals, staff attendance; VAT rates, fee heads, fee structures, instalment plans, discounts with approval, invoice runs, one-off invoices, bilingual tax invoice and receipt pages, offline payments with allocation, refunds with a second approver, overdue marking, a signed payment webhook |
| 7. Portals, transport and messaging | Done (API and web) | Parent portal (children, attendance, published daily logs, shared observations, emergency contacts, family invoices, online checkout through the payment gateway), teacher today screen, transport routes with stops and capacity, driver trips with boarded and dropped notices to parents, parent-teacher messaging, announcements now or scheduled, in-app inbox |
| Users and roles | Done (API and web) | Users page: search and filter every staff and parent login by role and status, add a user with roles and branch and email them an invite, edit details and roles, resend an invite, email a password link, suspend, turn back on or disable a login, and see which children a parent login is linked to. Roles tab: what each role can see, add and edit, approve and export, and custom roles copied from a built-in one with their own permissions |
| Staff application form | Done (API and web) | Admissions › New application, and Edit on an application, carry every field of the registration form in its sections: child data (names, class, start date, birth date and age, gender, nationality, Emirates ID, passport, languages, religion, position in family, allergies, health declaration, photo), family data (father and mother, home address), emergency contacts and days needed. Staff and the public form share the same fields (`RegistrationAnswers`); a blank Emirates ID, passport or photo on edit keeps the saved one |
| Service fees and exemptions | Done (API and web) | Fees › Service fees takes a monthly and/or yearly fee per class (school fee), daycare package and bus route for each school year. Each student has services (school fee, daycare, transport) with what they pay, monthly or yearly, and an optional exemption: full, a percent or a fixed amount, with a reason and dates (needs finance.discount.create). Fees › Service fees › Bill a month previews and issues each child's invoice for the month, with the exemption as a discount; fully exempt fees raise no bill, yearly ones bill once a school year, and daycare billed through a daycare place is left to the daycare run. Applications show each service's monthly or yearly fee with a plan choice, and class enrolment starts the school fee |
| Books and ledger | Done (API and web) | Accounts › Chart of accounts: a default chart (fees owed, VAT, suppliers owed, salaries, income and cost accounts) made the first time. Issued invoices, payments (by method to the bank account set for it), processed refunds, expenses and their payment, approved and paid salary runs and bank opening balances post to the journal by themselves; only changed documents are rewritten. Ledger per account with running balance, manual journal entries that must balance (JV- numbers, audited), and a lock date that stops changes up to it (finance.ledger.*) |
| Expenses and suppliers | Done (API and web) | Accounts › Expenses: bills with supplier, category (each with its own expense account), VAT from a tax rate or typed, tax invoice and reverse charge flags, due date from the supplier's terms, paid now or later from a bank or cash account, receipt upload (PDF or picture), and cancel with a reason (finance.expense.*, finance.supplier.*) |
| Cash and bank book | Done (API and web) | Accounts › Cash and bank: bank, cash and card machine accounts with balances and opening balances, money moved between them, transactions per account, bank statement upload (Excel or CSV; heading row found by itself) that skips lines seen before and matches by amount within five days, then match by hand, leave out, or book a line to an account. Cheques received for fees with received, deposited, cleared and bounced status (finance.bank.*) |
| VAT return | Done (API and web) | Accounts › VAT return: UAE VAT 201 boxes for a quarter or any period from issued invoices (by each fee item's VAT code and the branch's emirate), refunds and expenses, with the documents behind each box and a CSV download. The return is filed by the school on the FTA site (finance.vat.read) |
| Profit and loss, balance sheet | Done (API and web) | Accounts › Profit and loss: income and costs by account and month for up to 13 months, and a balance sheet on any date with profit so far, printable (finance.ledger.read) |
| Salaries | Done (API and web) | Accounts › Salaries: basic and allowances per staff member with IBAN, routing code and MOHRE number, end-of-service estimate, monthly runs (day rate is monthly total / 30, part months for joiners and leavers, approved unpaid leave taken off, advances, other deductions and additions), approve, record as paid, printable payslips and the WPS SIF file for the bank. The app never sends money (finance.payroll.*) |
| Bulk upload of applications | Done (API and web) | Admissions › Bulk upload takes the registration export (CSV, XLSX or XLS, up to 2,000 rows) with its own column names, checks every row without saving, lets staff match the admission_to names to classes, then adds complete rows as SUBMITTED and incomplete ones as DRAFT. Rows without the child's name, birth date, gender or class, children already in Admissions (same name and birth date, or the same export id) and repeats in the file are skipped with the reason. Values that do not pass checks (for example a short Emirates ID) are left out and listed. Logged in the audit log; needs admissions.application.create |
| Application form print and PDF | Done (API and web) | Each online registration has View form and Download PDF on its Admissions page, laid out as the school's registration form (child, family, emergency contacts, days needed, signature lines) in English or Arabic with the logo from Settings. Emirates ID and passport show in full only to staff who may read identity data (logged as a sensitive view); each PDF download is logged as an export |
| Daycare enrolment | Done (API and web) | Daycare › New daycare enrolment: start from an offered or accepted application, a current student or a new child; pick a package (monthly full or part week, per day, per hour) and days; pick a room with places left on each chosen day, never over capacity (the room's class all week plus daycare children on their days). The registration fee, refundable deposit (no VAT) and first month, shared by the booked weekdays from the start date, are invoiced at once and can be paid there by card, cash, transfer or cheque. On the 1st (`daycare:bill-month`, or the Bill this month button) each child gets the month's package fee plus the previous month's late pick-ups (from sign-out times, per started block after a grace) and extra days. Drop-in and hourly visits are invoiced when booked. VAT follows the Daycare fee head in Fees |
| Student import from Excel | Done (API and web) | Students › Import from Excel: download a template for a school year (with a Help sheet listing that year's classes), upload it, and every row is checked before anything is saved: ready, joins a family (same father or mother mobile as another row or an existing family), already a student (same first name and date of birth), or needs fixing with the reason. Importing creates families, both parents, students, class enrolments, emergency contacts, allergies and medical notes; skipped rows can be downloaded to fix. Each import is in the audit log |
| Settings, audit log and Instagram | Done (API and web) | Settings page: the nursery profile (names in English and Arabic, logo, legal name, VAT and trade licence numbers, contacts, defaults), branches (add, edit, set as not in use), school years and terms (make a year current), each user's own profile and password, and the audit log (filter by action, person and dates, open an entry to see before and after, export to Excel; the export is logged too). Instagram: a registration link tagged Instagram for the bio and stories, and Meta lead ads: a signed webhook takes each Instagram or Facebook lead ad lead into the CRM, tagged Instagram or Facebook, once the nursery connects its own Meta app and page |
| Instagram enquiry link | Done (API and web) | Settings › Instagram makes a short enquiry link (`/en/enquire/?form=KEY&source=instagram`, English and Arabic) with a QR code (`source=qr`). Parents leave their name, mobile, child's name and date of birth, classes of interest and when they'd start; each enquiry becomes a lead under the Instagram source (or WhatsApp, Facebook, TikTok, QR code, website by `source=`), possible duplicates by mobile are flagged, and consent is recorded |
| Preschool plus daycare | Done (API and web) | A child keeps one class and can have a daycare place on top (package, days, room, times). Students shows a Daycare column and filters for preschool + daycare, preschool only and daycare only; the child's page has a Daycare card. Daycare › Give places turns a daycare fee from the Fees tab into a place without a new invoice (the child's own fee is billed, not the package price, and class days are not counted as extra daycare days). Daycare › Today is the daycare register, with check-in and check-out to an authorised person |
| Approve into Students | Done (API and web) | Approving an application from any open stage adds the child to Students with family, guardians and class in one step (class filled in from the program, start date from the preferred date). No separate enrolment step |
| Class limit | Done (API and web) | New classes take 30 children unless set otherwise. A full class stops approval, moving a child, daycare places and the Excel import (the import check flags the rows that would overfill a class) |
| Vacations | Done (API and web) | On a child's page, add a vacation with the first day away and the return date. The child shows as on vacation in Students (with a filter) and on the class register, which starts them as on leave, and is back by themselves on the return date. Fees carry on as usual |
| Attendance view and export | Done (API and web) | Attendance › View and export shows every mark between two dates by program, class, status or vacation, with sign-in and sign-out times and totals, and exports the same view to Excel or PDF (also in Reports as Attendance by day) |
| Online registration form | Done (API and web) | A public page parents open from a link (no sign-in), in English and Arabic: child details with class and start date, both parents, emergency contacts, health declaration and confirmation, with an optional photo. Each form arrives in Admissions as a submitted application marked Online form, with every answer on the application page; Emirates ID and passport are stored encrypted. Enrolling it creates the family with both parents and the child's emergency contacts. Admissions has a drawer to make a form for a branch and year, copy its link, and close or reopen it |
| Daycare facility | Done (API and web) | Rooms with the staff-to-child ratio each school sets, who is in each room now and a warning when a room is short of staff; a care log for nappies, toilet, sleep and breathing checks beside each child's allergies; accident, incident and illness reports with first aid, witness, when the parent was told, the parent's read receipt in the portal and the principal's review; the daily opening checklist, fire and other drills, cleaning; repair requests by urgency; equipment with service dates |
| Dashboards for each login | Done (API and web) | Every role opens on its own dashboard. School Admin: attendance, staff, fees, enquiries, follow-ups, applications, plus what waits on your OK and 14-day charts. Principal: attendance, staff, applications, lesson plans and leave to approve, observations. Admissions: enquiries, follow-ups, conversion, tours, offers, waitlist, with today's follow-ups. Accountant: collections today and this month, overdue, due this week, refunds to pay, discounts, drafts. Teacher: their own class's attendance, daily logs to write, messages, allergies, activities. Reception: check-ins, pickups, late arrivals, tours. Driver: trips, children on board, next stop and the stops still to do. Parent: each child's day, fees due, daily logs, attendance this term. Customize per user, saved separately for each dashboard |
| 8. Reports and exports | Done (API and web) | Seven reports (enquiries by source, admissions by program, enrolment and capacity, student attendance, aged receivables, collections, staff leave), each on screen and as Excel, CSV or PDF in English or Arabic; small files download at once, large ones are made in the background; files expire after 7 days and every export is in the audit log |
| Still to do | Not started | SMS, WhatsApp and payment gateway go-live (need provider accounts), message templates, hardening and pilot |

## Requirements

- PHP 8.3+ with `pdo_mysql`, `mbstring`, `intl`, `sodium`
- Composer 2
- MySQL 8.0 (the schema uses CHECK constraints and stored generated columns)

## Setup

```bash
cd api
composer install
cp .env.example .env
php artisan key:generate

# JWT signing secret (at least 32 characters)
php -r "echo 'JWT_SECRET='.base64_encode(random_bytes(48)).PHP_EOL;" >> .env
```

Create the database with the accent- and case-insensitive collation, then set `DB_*` in `.env`:

```sql
CREATE DATABASE preschool CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;
CREATE DATABASE preschool_test CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci; -- for the tests
```

```bash
php artisan migrate --seed   # schema, permissions, role templates and a demo school
php artisan serve            # http://localhost:8000/api/v1/health
php artisan schedule:work    # follow-up reminders (use cron + schedule:run in production)
php artisan queue:work       # emails are queued
```

### Demo logins (local only)

`php artisan migrate --seed` creates the tenant `demo` (Little Stars Nursery Group, JLT branch) with one user per staff role. The password for all of them is `Preschool#2026`. The demo seeder does not run when `APP_ENV=production`.

| Email | Role |
| --- | --- |
| admin@demo.test | School Admin |
| principal@demo.test | Principal |
| admissions@demo.test | Admission Officer |
| accounts@demo.test | Accountant |
| teacher@demo.test | Teacher |
| reception@demo.test | Receptionist |

The demo website enquiry form key is `demo-website`. The demo also has VAT rates, fee heads, fee structures per program, a three-term instalment plan, a sibling discount, leave types, development areas, and the demo teacher assigned to FS1 A.

```bash
curl -s localhost:8000/api/v1/auth/login -H 'Content-Type: application/json' \
  -d '{"email":"admissions@demo.test","password":"Preschool#2026"}'
```

## Tests

The suite runs against MySQL (not SQLite), because the schema relies on MySQL features.

```bash
cd api
vendor/bin/pest         # migrates preschool_test itself (DB name set in phpunit.xml)
vendor/bin/pint --test  # code style
```

154 tests cover login, lockout, OTP, refresh-token rotation and reuse detection, password reset and invites, user and role administration, branch scoping, settings, audit redaction, the CRM, the enquiry form, the admission flow, students, class rosters, teacher class scoping, medical and identity access, staff leave, lesson plans, daily logs, documents, attendance and pickup checks, invoice runs with VAT and discounts, payments, refunds and the payment webhook, transport and driver trips, parent portal access and checkout, messaging and announcements, each role's dashboard and its saved layouts, reports and exports, the install command, and a cross-tenant suite. GitHub Actions runs the same suite on MySQL 8 for every push (`.github/workflows/api.yml`).

## Web app

```bash
cd web
cp .env.example .env.local   # NEXT_PUBLIC_API_URL=http://localhost:8000/api/v1
npm install
npm run dev                  # http://localhost:3000 → /en or /ar by browser language
```

Sign in with a demo login. The API must allow the web app's origin: `FRONTEND_URL=http://localhost:3000` in `api/.env` (the default). The access token is kept in memory and the refresh token in an httpOnly cookie, so a page reload restores the session without storing tokens in the browser.

Screens (light design: lavender page, white panel, icon rail, purple accent), each in English and Arabic (`/ar/...` renders right-to-left with Arabic labels and Arabic names where the record has them), and each shown only to logins with the matching permission:

- Sign-in, set password from an invite or reset link, each role's dashboard with Customize, reports with Excel, CSV and PDF downloads, users and roles.
- Leads: list, new lead with duplicate warning, lead page with stages, lost reason and timeline.
- Admissions: applications by status, an application page to move it on, book and score assessments, and enrol the child.
- Students and families: lists, add, a student page with parents, emergency contacts, medical and allergies, documents, transfer and withdrawal; families with guardians and portal invites; classes with rosters.
- Attendance: class register, check-in and pickup by allowed collectors only, staff attendance.
- Fees: invoices (one-off, or a whole term with a preview), invoice page (issue, print, record a payment, cancel), payments with receipts, refunds with a second person's approval, fee setup (yearly fees, fee items, instalments, discounts, VAT).
- Staff: records with visa and licence expiry flags, leave requests and leave types.
- Classroom: weekly lesson plans with approval, daily logs sent to parents, development observations shared with parents by choice, and the teacher's "My class today".
- Transport: routes, stops, riders and vehicles, and the driver's phone screen for today's trips.
- Messages and announcements.
- Facility: rooms and ratios with staff in and out, the care log, incident reports, safety checks and drills, cleaning, repairs and equipment.
- Parent portal: each child's day, care log and incident reports to read and confirm, daily notes, attendance, progress notes, allergies and emergency contacts, and invoices with online payment (once a payment provider is set up).

Screenshots for review: pushing a `design/**` branch runs `.github/workflows/design-preview.yml`, which builds the site against sample data (`web/scripts/preview/`) and pushes screenshots to `previews/<name>`.

`npm run lint` and `npm run build` run in CI (`.github/workflows/web.yml`). There are no browser tests yet; Playwright end-to-end tests are planned for phase 9.

## API overview

Everything is under `/api/v1`. Send `Authorization: Bearer <access token>` and `Accept-Language: en` or `ar`. List endpoints accept `?filter[field]=value`, `?search=`, `?sort=field` or `?sort=-field`, `?page=` and `?per_page=` (max 100). Run `php artisan route:list --path=api` for the full list.

| Area | Endpoints |
| --- | --- |
| Platform | `GET /health` |
| Auth | `POST /auth/login`, `/auth/refresh`, `/auth/logout`, `/auth/otp/request`, `/auth/otp/verify`, `/auth/password/forgot`, `/auth/password/reset`, `/auth/password/change`, `/auth/invite/accept`, `GET/PATCH /me` |
| Users and roles | `/users` (+ `/roles`, `/invite`), `/roles` (+ `/permissions`), `GET /permissions`, `GET /audit-logs` |
| Setup | `/schools`, `/academic-years` (+ `/make-current`), `/terms`, `GET/PUT /settings` |
| CRM | `/leads` (+ `/assign`, `/merge`, `/activities`, `/follow-ups`), `GET /leads/duplicates`, `/follow-ups`, `/pipeline-stages`, `/lead-sources`, `GET/POST /public/enquiries/{formKey}` |
| Admissions | `/applications` (+ `/status`, `/assessments`, `/enroll`), `PATCH /assessments/{id}` |
| Classes | `/programs`, `/class-sections` (+ `/roster`, `/teachers`) |
| Students | `/families` (+ `/guardians`), `PATCH /guardians/{id}`, `/students` (+ `/guardians/{id}`, `/emergency-contacts`, `/medical`, `/allergies`, `/identity`, `/transfer`, `/withdraw`) |
| Staff | `/staff`, `/departments`, `/leave-types`, `/leave-requests` (+ `/decision`, `/cancel`) |
| Classroom | `/learning-areas`, `/lesson-plans` (+ `/approve`), `/activities`, `GET/PUT /daily-logs`, `/daily-logs/publish`, `/development-domains`, `/observations` |
| Documents | `/documents` (multipart upload), `/documents/{id}/download` |
| Attendance | `GET/PUT /attendance/students`, `/attendance/check-in`, `/attendance/check-out`, `GET/PUT /attendance/staff` |
| Fees | `/tax-rates`, `/fee-heads`, `/fee-structures`, `/installment-plans`, `/discounts`, `PUT /students/{id}/fee-plan`, `/student-discounts` (+ `/approve`) |
| Billing | `/invoice-runs`, `/invoices` (+ `/issue`, `/void`, `/print`), `/payments` (+ `/receipt`), `/refunds` (+ `/approve`, `/process`), `POST /webhooks/payments/{gateway}` |
| Dashboard | `GET /dashboard?school_id=`, `GET/PUT/DELETE /dashboard/layout` |
| Reports | `GET /reports`, `GET /reports/{key}?from=&to=&school_id=`, `POST /reports/{key}/exports` (`format`: xlsx, csv, pdf), `GET /exports`, `GET /exports/{id}/download` |
| Transport | `/vehicles`, `/routes` (+ `/students`), `PUT /students/{id}/transport`, `GET /driver/trips/today`, `/trips/{id}/start`, `/trips/{id}/events`, `/trips/{id}/end` |
| Teacher | `GET /teacher/today` |
| Daycare | `GET /daycare/summary`, `GET/POST /daycare/packages`, `PATCH /daycare/packages/{id}`, `GET/PATCH /daycare/settings`, `GET /daycare/rooms`, `GET /daycare/applications`, `POST /daycare/quote`, `GET/POST /daycare/enrolments`, `GET/PATCH /daycare/enrolments/{id}`, `POST /daycare/enrolments/{id}/visits`, `POST /daycare/billing-run` |
| Student import | `GET /students/import/template?academic_year_id=`, `POST /students/import/check` (file), `POST /students/import/run` (token) |
| Settings | `GET/PATCH /organisation`, `POST /organisation/logo`, `PATCH /me`, `GET /audit-logs` (+ `/export`), `/meta-connections`, `GET/POST /webhooks/meta-leads` (Meta, signed) |
| Registration form | `GET/POST /public/registration/{key}` (no sign-in), `/registration-forms`, `GET /applications/{id}/photo` |
| Facility | `GET /facility/summary`, `/facility/rooms` (+ `/staff`, `/children`), `/care-entries`, `/incidents` (+ `/review`), `/safety-checks`, `/maintenance-requests`, `/equipment` |
| Parent portal | `POST /guardians/{id}/portal-access`, `/parent/children` (+ `/attendance`, `/daily-logs`, `/observations`, `/emergency-contacts`, `/care`, `/incidents`), `POST /parent/incidents/{id}/acknowledge`, `GET /parent/invoices`, `POST /parent/checkout` |
| Messaging | `/conversations` (+ `/messages`), `/announcements`, `GET /notifications`, `/notifications/{id}/read`, `/notifications/read-all` |

### Sign-in model

- **Staff**: email and password (Argon2id). Five wrong passwords lock the account for 15 minutes. If one email exists at two school groups, the API answers `tenant_required` and the client resends with `tenant` (the group's slug).
- **Parents**: a 6-digit code by SMS or WhatsApp (`/auth/otp/request`, then `/auth/otp/verify`), valid 5 minutes, 5 attempts. The request endpoint answers the same whether or not the number is registered.
- **Tokens**: a 15-minute HS256 access token carries the user, tenant and allowed school ids. The 30-day refresh token is returned in an httpOnly cookie scoped to `/api/v1/auth` (and in the body for native apps). Each refresh rotates it; replaying an old one revokes the whole family.

## How the code is organised

```
api/
  app/Modules/<Module>/        Models, Http/Controllers, Services, Notifications, Console
    Tenancy, Iam, Auth, Crm, Admissions, Students, Academics, Attendance,
    Staff, Finance, Transport, Communication, Documents, Platform
  app/Support/
    Tenancy/   TenantContext, BelongsToTenant trait, TenantScope
    Audit/     Auditable trait and AuditLogger
    Auth/      JWT service and guard, refresh tokens, permission middleware
    Http/      base list controller (filter, search, sort, paginate), request context
    Numbering/ gap-free per-tenant numbers (LD-, ADM-, STU-, INV-...)
    Phone/     E.164 normalisation for UAE numbers
  config/permissions.php       permission catalogue and the nine role templates
  database/migrations/         the 83-table schema
  database/seeders/            PermissionSeeder (safe on every deploy), DemoSeeder
```

### Tenant isolation

- Every tenant-owned model uses `BelongsToTenant`: all queries get `tenant_id = ?`, `tenant_id` is filled on create, and it can never change.
- With no tenant in context the scope matches **nothing** (fails closed). Console commands and jobs use `TenantContext::current()->run($tenantId, fn () => ...)`; reviewed platform code uses `withoutTenancy()`.
- Writing a row for another tenant throws `TenantViolation`.
- Users limited to some branches only see those branches' leads, applications, classes, students and schools (`forAllowedSchools()`).
- Teachers (class-scoped roles) see only children enrolled in classes they teach (`StudentAccess`).
- Resolve the context with `TenantContext::current()` at the point of use. Never inject it into a constructor: route controllers outlive a request.

### Permissions

Keys follow `module.resource.action` (for example `crm.lead.update`, `students.medical.read`). Routes declare them with the `permission:` middleware. `config/permissions.php` is the single source; `PermissionSeeder` syncs it on every deploy. System roles are templates a school can clone and adjust through `/roles`.

Offers, rejections and enrolment need `admissions.application.approve`, which the Principal and School Admin templates have. The Admission Officer template does not; a school can grant it in the role editor.

## Deploying

- **Hostinger web hosting** (PHP only): see [DEPLOY-HOSTINGER.md](DEPLOY-HOSTINGER.md). GitHub builds a ready-to-run copy on the `hostinger` branch (API with its packages, web app as static files, one `.htaccess`), Hostinger pulls it, and `post-deploy.sh` migrates and caches on the server. `php artisan preschool:install` creates the school group, first branch and School Admin login.
- **A VPS or any server with Node.js**: run the API behind Nginx or Apache with `php artisan schedule:run` in cron and a queue worker, and the web app with `npm run build && npm start`, or serve `npm run build:static` output.

## Decisions taken by default

The design doc left some choices open. Where the code needed one, it uses the doc's suggestion:

- **Laravel 13** instead of 11: Laravel 11 no longer receives security fixes and `composer audit` reported 36 open advisories against 11.x. Laravel 13 keeps the same structure, so the design is unchanged.
- **Frontend**: a separate Next.js app (`web/`, Next.js 16, the current release) calling the API. CORS and the refresh cookie are set up for it through `FRONTEND_URL`.
- **Arabic**: API messages for sign-in, permissions and the CRM are translated; Laravel's generic validation messages are still English only.
- **Payment gateway**: the webhook endpoint, idempotent event store and `PaymentGateway` interface are built, with a signed test gateway for development. The N-Genius adapter (the doc's suggestion) is planned for go-live in phase 8 and needs merchant credentials.
- **Report files**: Excel with PhpSpreadsheet and PDF with mPDF, both plain PHP, so they work on shared hosting; mPDF shapes Arabic and lays it out right to left. CSV files start with a byte-order mark so Excel shows Arabic correctly, and cells that start with `=`, `+`, `-` or `@` are escaped. On-screen reports show up to 500 rows; exports up to 3,000 rows are made during the request (`EXPORT_SYNC_LIMIT`), larger ones by the queue.
- **Invoice PDFs**: invoices and receipts render as bilingual HTML pages (`/print`, `/receipt`), ready to print. Server-side PDF files (spatie/laravel-pdf needs a headless Chrome) come with exports in phase 8.
- **Document uploads**: files go through the API to a private disk (`DOCUMENTS_DISK`, S3 in production). Direct browser-to-S3 signed uploads are a later optimisation.
- **Approvals**: accountants prepare invoices, payments and refund requests; voids, discount approvals and refund approvals need `approve` rights (Principal, School Admin), and nobody can approve their own refund.
- **Database**: MySQL 8 is the target, and CI runs every test on MariaDB 10.11 too, because Hostinger web hosting uses MariaDB. Set `DB_COLLATION=utf8mb4_unicode_ci` on MariaDB.
- **Static web build**: `npm run build:static` exports the web app as plain files for PHP-only hosting, served from the same domain as the API (`NEXT_PUBLIC_API_URL=/api/v1`), so no CORS is needed. Lead pages use `/leads/view?id=` so they work without a Node server.
- **Dashboard layout**: show, hide and reorder only, no free-form grid. The dashboard a user opens on comes from their role (`DashboardService::ROLE_VIEWS`, first match wins; a custom role gets the School Admin view, showing only the tiles it has permission for). On the School Admin view six tiles show by default; collected today and staff on leave start hidden. Layouts are saved per user and per dashboard in `user_preferences` and new tiles join the end of a saved layout. Teachers count only their own classes, drivers their own routes and parents their own children.
- **Online checkout**: the parent portal creates a pending payment and asks the configured gateway for a checkout page. Invoices change only when the signed webhook confirms payment. With no gateway set up (the case today outside development), checkout answers 503 and asks parents to pay at the office.
- **Notifications**: transport, messaging and announcement notices are stored in-app and sent by email where chosen. SMS and WhatsApp wait for a provider adapter.
- **SMS / WhatsApp**: codes go through an `OtpSender` interface. Only the development `log` driver exists, and it refuses to run in production, so a provider adapter (Unifonic, Twilio or Meta WhatsApp Cloud API) has to be added before parents can sign in for real.

## Roadmap

1. Web app: lead kanban, follow-up calendar, applications and enrolment, users and roles, students and classes.
2. Web screens for phase 7: parent portal, teacher today, driver trip screen, messaging.
3. Provider go-live once accounts exist: SMS or WhatsApp codes, N-Genius payments; editable message templates.
4. Phase 9: Playwright end-to-end tests, load test, penetration test, backup drill, pilot school.

## Security notes

- `.env` is never committed. `.env.example` has no secrets.
- Passwords use Argon2id; refresh tokens, reset links and OTP codes are stored only as hashes.
- Emirates ID and passport columns use Laravel's `encrypted` cast and are hidden from API output by default.
- The audit log records before and after values with password hashes and encrypted fields redacted.
- In production, give the app's MySQL user only `INSERT` and `SELECT` on `audit_logs`, as the design requires.
