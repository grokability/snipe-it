# Snipe-IT Stack & Tooling

## Frontend Uses Vite

- Assets are built with **Vite** via `vite.config.mjs`. Node.js **22.12+** is required.
- Generated assets and `public/build/manifest.json` are committed, so source installs and Docker builds can serve assets without running Node.
- Commands:
    - `npm run dev` — Vite development server with HMR
    - `npm run build` (or `npm run prod`) — production build
    - `npm run development` — unminified build
    - `npm run watch` — rebuild compiled assets on change
    - `npm run test:browser` — browser checks (requires Playwright Chromium)
- Inline page scripts remain classic scripts. Shared layouts activate script stacks through `partials.deferred-scripts` after DOM readiness, preserving globals and external script ordering.
- The table/export plugins and Chart.js remain classic scripts, emitted and served by `resources/assets/vite-legacy-assets.mjs` and referenced through `Vite::asset()`.

## UI Layer

- **AdminLTE 2 / Bootstrap 3** Blade views. There is no Inertia.
- **Livewire v4 is installed** and used for discrete widgets in `app/Livewire` (e.g. `Importer`, `CustomFieldEditor`, `LdapSettings`). It is not the primary UI layer.
- Default to a Blade view plus a standard controller. Only reach for Livewire when extending an existing Livewire component or when the user asks for it.

## Charts

- **Chart.js v2.9.4**, emitted as the `resources/assets/js/chart-legacy.js` Vite asset.
- Use the **v2 API**, not v3. For example, the chart type is `horizontalBar` (v3 removed it in favor of `indexAxis`).
- Use `Helper::defaultChartColors()` for the 10-color palette.

## Commands

```bash
# Clear caches after config/route changes
php artisan optimize:clear

# Coverage reports (served by Laravel Herd)
herd coverage
```
