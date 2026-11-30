# Directionality & Internationalization Architecture

NovaTech Store defaults to **English LTR** (`en-US`, USD) while preserving bidirectional layout discipline via CSS Logical Properties.

## Document

- `lang="fa"`
- `dir="ltr"` and `lang="en"` on the root layout (`index.html`), paired with CSS logical utilities (`ms-*`, `pe-*`, `start-*`, `end-*`) so directional switching stays trivial

## UI

- Tailwind logical properties (`start`/`end`, `ps`/`pe`)
- Self-hosted variable typography (`@fontsource-variable/inter`) bundled directly with no external font CDN
- Layouts default to LTR while forbidding physical `ml-*`/`mr-*`/`pl-*`/`pr-*`/`left-*`/`right-*` utilities (`npm run check:rtl`)

## Numbers and money

- API and DB: integer USD cents (`*_cents`), Western digits in JSON
- UI formats currency values cleanly via `Intl.NumberFormat('en-US', { style: 'currency', currency: 'USD' })`
- Display formatting is **UI only** and never persisted in the database

## Dates

- Database: Gregorian/UTC timestamps
- UI: Gregorian (`en-US`) date formatting via `Intl.DateTimeFormat`
- Conversion belongs in `shared/lib`, not in MySQL generated columns

## Copy

User-facing strings, code identifiers, routes, and DB columns are consistently English (`en`), while input normalizers cleanly handle Unicode/international text.
