# Project Rules

## 1. Never touch the backend

Do not change, add, delete, or refactor anything on the backend. This includes:

- `app/` (controllers, models, services, middleware, requests, policies, rules, mail, events, observers, helpers)
- `routes/`
- `database/` (migrations, seeders, factories)
- `config/`, `bootstrap/`, `.env`
- `composer.json` and other PHP dependencies
- Database schema and data

## 2. Focus only on UI/UX design

Work is limited to the frontend:

- Blade templates in `resources/views/`
- Stylesheets (CSS) and frontend JavaScript in `resources/` and `public/`
- Images, icons, and other static assets

## 3. Keep the frontend wired to the backend as it is

When editing Blade templates, do not break what the backend depends on:

- Keep form `action`, `method`, `@csrf`, `@method`, and input `name` attributes unchanged.
- Keep `route()`, `url()`, and variable names passed from controllers unchanged.
- Keep `@if`, `@foreach`, `@can`, and other Blade logic working the same way.
- Change how things look and feel, not what they do.

## 4. If a UI change needs backend work

Stop and ask first. Do not make the backend change yourself.
