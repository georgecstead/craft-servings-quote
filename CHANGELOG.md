# Release Notes for Servings Quote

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
