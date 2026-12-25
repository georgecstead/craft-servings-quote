# Release Notes for Servings Quote

## 1.1.1 - 2026-12-26

### Fixed
- Widget now renders on the front end: registered the site template root
  (Craft only auto-registers the CP template root for plugins). Found by
  live-install testing on Craft CMS 5; settings page was unaffected.

## 1.1.0 - 2026-12-25

### Added
- Tiered per-guest pricing: a service can define guest-count price bands
  (`tiers` in the services JSON, e.g. 20+ guests $18, 50+ $16, 100+ $14).
  The enquiry summary names the band applied. Existing flat pricing is
  unchanged when no tiers are set.
- Travel/delivery fee: free miles, price per extra mile and an optional
  maximum travel distance. Visitors enter their distance in miles — no
  address lookup and no external requests. Beyond the maximum, visitors are
  asked to contact you instead of seeing an automatic quote.
- Quote reference code and estimate validity date in the enquiry summary
  (e.g. `SQ-20261225-50-BS`, "Estimate valid until: 2027-01-08"), so
  WhatsApp/email enquiries can be matched to the estimate. Validity days
  are configurable (default 14).
- Vegan, gluten-free and halal dietary percentages alongside vegetarian,
  converted to headcounts that round up; percentages must total 100% or
  less, and empty dietary fields are omitted from the summary.
- README worked examples (bakery + caterer settings you can copy-paste)
  and an FAQ.

### Changed
- Dietary headcounts now always round up (never under-cater), including
  vegetarian.
- Frontend rounding now matches the server-side PHP maths to the cent in
  all cases.

## 1.0.0 - 2026-12-24

### Added
- Servings-based quote widget (`craft.servingsQuote.render()`) with per-guest
  service pricing, per-guest/flat extras, minimum-guest and capacity checks.
- Lead-time and blackout-date validation with clear visitor-facing errors.
- Deposit/balance split, optional tax line, vegetarian headcount split.
- WhatsApp, email and print enquiry summary; no visitor data stored and no
  external requests.
- Control-panel settings with validated services/extras JSON.
- Server-side `craft.servingsQuote.calculate()` using the same tested maths.
