# MO Booking Dashboard

![MO Booking Dashboard social preview](docs/social-preview.png)

A production-style WordPress booking platform for salons, clinics and restaurants, built by **Mohamed Eleiwa** as a portfolio project that proves WordPress development beyond page builders.

It includes a custom plugin, a polished block theme, REST availability checks, capacity-safe booking logic, an admin dashboard workflow, email/webhook integrations, Docker local development, unit tests and CI.

> **Live demo:** [Open in WordPress Playground](https://playground.wordpress.net/?blueprint-url=https%3A%2F%2Fraw.githubusercontent.com%2Fmohamedeleiwa%2Fwordpress-booking-dashboard%2Fmain%2Fblueprint.json) — boots a real, ephemeral WordPress in your browser with this plugin + theme installed, demo services seeded and the booking page open. Sample data only; the demo resets and sends no real email. You are logged in as admin, so wp-admin (Bookings, Services, Settings) is explorable too.
>
> **Honest status:** this is a concept/demo product with fictional demo services. GitHub Pages cannot run WordPress, so the live demo runs on WordPress Playground (WebAssembly + SQLite) instead of a hosted server. For a persistent install, run it locally with Docker or deploy it to staging. The images below are labelled static preview mockups, not live screenshots.

## Screenshots / static previews

| Booking form | Admin dashboard |
| --- | --- |
| ![Static booking form preview](docs/images/booking-form-preview.png) | ![Static admin dashboard preview](docs/images/admin-dashboard-preview.png) |

Static preview page: [`docs/static-preview.html`](docs/static-preview.html)

## What it proves

- Custom WordPress plugin architecture with namespaced PHP classes
- Custom Post Types, taxonomy, registered meta and admin meta boxes
- Gutenberg block plus shortcode sharing one server-rendered form
- Availability calculation using business hours, closed weekdays, service duration, slot duration, existing bookings and capacity
- Double-booking prevention at the capacity level
- Booking reference codes such as `MO-20261224-8F3K2`
- Admin list columns, date/status/service filters, dashboard widget and CSV export
- Settings page for business hours, closed days, slot duration, capacity, email and webhook toggles
- REST API for public services and availability
- Security hardening: nonces, capability checks, sanitization, escaping, honeypot and transient rate limiting
- Accessibility: labels, `aria-describedby`, `aria-live` availability feedback, error summary and visible focus states
- Performance: no jQuery dependency, small CSS/JS, conditional asset loading only when the form renders
- Block theme with `theme.json` design tokens, templates and patterns
- PHPUnit tests for pure booking logic and GitHub Actions quality checks

## Architecture

```mermaid
flowchart LR
  Visitor[Visitor] --> Theme[MO Booking Theme]
  Theme --> Block[Gutenberg Block / Shortcode]
  Block --> Form[Booking Form]
  Form -->|REST availability| API[mo-booking/v1]
  Form -->|admin-post + nonce| Handler[Submission Handler]
  Handler --> Logic[Booking Logic]
  Logic --> DB[(WordPress DB)]
  DB --> Services[mo_service CPT]
  DB --> Bookings[mo_booking CPT - private]
  Handler --> Mail[wp_mail notifications]
  Handler --> Webhook[Optional webhook]
  Admin[Staff] --> Dashboard[WP Admin Dashboard]
  Dashboard --> Bookings
  Dashboard --> Export[CSV Export]
  Dashboard --> Settings[Booking Settings]
```

## Features

### Plugin: `mo-booking-dashboard`

- **Services** Custom Post Type with category taxonomy, duration, price and capacity meta
- **Bookings** private Custom Post Type, visible only in wp-admin
- **Settings page**: business name, opening/closing time, slot duration, default capacity, closed weekdays, email toggle, admin email, webhook URL, uninstall cleanup option
- **Booking form**: Gutenberg block `mo-booking/booking-form` and shortcode `[mo_booking_form]`
- **Validation**: required fields, email, past dates, closed days, business hours, guests and remaining capacity
- **Availability engine**: generates slots from opening hours and checks overlapping pending/confirmed bookings
- **Status workflow**: pending → confirmed / cancelled; cancelled bookings release capacity
- **Admin tools**: list columns, filters by date/status/service, sortable date/status, dashboard widget, CSV export
- **Emails**: customer confirmation and admin notification templates via `wp_mail`, disabled by default
- **Webhook**: optional JSON `booking.created` event, no stored secrets
- **REST API**:
  - `GET /wp-json/mo-booking/v1/services`
  - `GET /wp-json/mo-booking/v1/availability?service_id=123&date=2026-12-24&time=10:00&guests=2`
- **i18n**: text domain `mo-booking-dashboard`, translation-ready strings
- **Uninstall**: deletes data only when the admin enables the cleanup option

### Theme: `mo-booking-theme`

- Block theme with `theme.json` color, typography and spacing tokens
- Header/footer template parts
- Front page, service archive, single service and booking page templates
- Patterns: hero, services, testimonials, FAQ and CTA
- Responsive layout, accessible focus states and reduced-motion support

## Quick start with Docker

Requirements: Docker and Docker Compose.

```bash
cp .env.example .env
docker compose up -d
```

Open:

- WordPress: <http://localhost:8080>
- phpMyAdmin, optional profile: <http://localhost:8081>

Complete the normal WordPress installer, then activate:

1. **Plugins → MO Booking Dashboard**
2. **Appearance → Themes → MO Booking Theme**
3. Create a page called **Booking**, choose the **Booking Page** template, or insert the **MO Booking Form** block.

Optional WP-CLI seed after installation:

```bash
docker compose --profile tools run --rm wpcli plugin activate mo-booking-dashboard
docker compose --profile tools run --rm wpcli theme activate mo-booking-theme
docker compose --profile tools run --rm wpcli rewrite structure '/%postname%/' --hard
```

On a host with WP-CLI already configured for the site:

```bash
sh scripts/seed.sh
```

The plugin seeds three demo services on activation if no services exist yet: Signature Haircut, Skin Consultation and Chef Table Experience. Disable seeding with:

```php
add_filter( 'mo_booking_seed_demo', '__return_false' );
```

## Manual installation

Copy:

```text
plugin/mo-booking-dashboard  → wp-content/plugins/mo-booking-dashboard
theme/mo-booking-theme       → wp-content/themes/mo-booking-theme
```

Then activate the plugin and theme in wp-admin.

## Admin guide

1. Go to **Bookings → Settings** and set business hours, closed weekdays, slot duration and default capacity.
2. Go to **Services → Add New** and set duration, price and capacity per slot.
3. Add the booking block or shortcode to a page.
4. Manage requests under **Bookings**. Filter by date, status or service.
5. Open a booking to confirm or cancel it.
6. Use **Export bookings as CSV** on the booking list screen.
7. Enable email notifications only after configuring a reliable mail transport/SMTP plugin on staging/production.

## Developer guide

Pure booking rules live in:

```text
plugin/mo-booking-dashboard/includes/class-booking-logic.php
```

That class has no WordPress dependency, so availability, validation and reference codes are unit tested without bootstrapping WordPress.

Useful hooks:

```php
add_filter( 'mo_booking_seed_demo', '__return_false' );
add_filter( 'mo_booking_send_emails', '__return_false' );
add_filter( 'mo_booking_webhook_payload', function ( array $payload, int $booking_id ): array {
    $payload['source'] = 'website';
    return $payload;
}, 10, 2 );
add_action( 'mo_booking_created', function ( int $booking_id, string $reference ): void {
    // CRM, calendar or automation integration.
}, 10, 2 );
add_action( 'mo_booking_status_changed', function ( int $booking_id, string $status ): void {
    // Notify customer or sync external calendar.
}, 10, 2 );
```

## Tests and quality checks

```bash
composer install
composer lint
composer test
composer phpcs
npm test
```

GitHub Actions runs PHP syntax checks, PHPUnit, PHPCS with WordPress Coding Standards and the Node static check script.

## Security notes

- Booking submissions require a WordPress nonce.
- A honeypot field and transient-based rate limit reduce automated spam.
- Admin settings require `manage_options`.
- CSV export requires `edit_posts` and a nonce.
- Booking records are private post type entries and are not exposed in REST.
- Public REST endpoints expose only service and availability data, never customer data.
- Inputs are sanitized and outputs escaped.
- Webhook URL is admin-configured; no secrets are stored in this repository.

## Limitations

- This is a portfolio/demo platform, not a complete commercial booking SaaS.
- No payment gateway, deposits, refunds or invoicing yet.
- No customer account area or self-service cancellation link yet.
- Availability is capacity-based per service; staff/resource calendars are a roadmap item.
- Email deliverability depends on the host mail setup.
- A real production launch still needs staging tests, backups, privacy policy, GDPR review and load testing.

## Roadmap

- Staff/resource calendars and per-staff availability
- Customer cancellation/reschedule links with signed tokens
- WooCommerce deposits and payment status sync
- Google Calendar / iCal export
- Reminder emails and SMS/WhatsApp provider integrations
- Multilingual booking flow and `.pot` generation in CI
- Playwright end-to-end tests against Docker WordPress

## Portfolio context

Built by Mohamed Eleiwa, Frontend Developer & Web Designer based near Stuttgart, Germany.

- Portfolio: <https://mohamedeleiwa.github.io/portfolio/>
- GitHub: <https://github.com/mohamedeleiwa>
- LinkedIn: <https://www.linkedin.com/in/mohamed-eleiwa/>

## License

MIT. See [LICENSE](LICENSE).
