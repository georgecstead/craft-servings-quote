# Servings Quote for Craft CMS

A servings-based quote builder for caterers, bakeries, grazing-board makers and
event services. Visitors pick a service and guest count, see an instant
estimate, and send the enquiry through their own WhatsApp or email app — no
form backend, no spam, no data stored on your server.

## Features

- **Per-guest pricing** for unlimited services, each with its own minimum
  guest count (buffet, plated dinner, celebration cake, …).
- **Tiered pricing** — optional guest-count price bands per service, the way
  caterers actually quote (20–49 guests $18/guest, 50–99 $16, 100+ $14).
  The enquiry names the band applied.
- **Extras** priced per guest (drinks package) or flat (serving staff,
  delivery & setup).
- **Travel fee** — free miles, then a per-mile charge, with an optional
  maximum distance beyond which visitors are asked to contact you. Visitors
  type their distance; no address lookup, no external requests.
- **Lead-time check** — event dates sooner than your notice period are
  rejected with the earliest available date.
- **Blackout dates** — fully-booked days are blocked.
- **Capacity cap** — quotes above your maximum guests ask the visitor to
  contact you directly instead of showing a wrong price.
- **Deposit split** — shows deposit-to-book vs balance, plus optional tax.
- **Dietary split** — vegetarian, vegan, gluten-free and halal percentages
  converted to headcounts (rounded up, never under-catered) in the enquiry
  summary.
- **Quote reference + validity** — every estimate carries a short reference
  code and a "valid until" date, so enquiries are easy to match and prices
  are not held forever.
- **WhatsApp / email / print** — one tap sends a complete, itemised enquiry
  summary; the estimate is clearly labelled as an estimate.
- **Accessible, dependency-free frontend** — labelled fields, live region
  updates, inherits your site's fonts and colours, no external requests, no
  tracking.

## Installation

Install from the Craft Plugin Store, or with Composer:

```bash
composer require georgecstead/craft-servings-quote
./craft plugin/install servings-quote
```

Requires Craft CMS 5 and PHP 8.2+.

## Setup

1. Go to **Settings → Plugins → Servings Quote**.
2. Set your business name, currency symbol, WhatsApp number and/or contact
   email, lead time, capacity, deposit and tax percentages. Optionally set
   the travel fee (free miles / price per mile / maximum miles) and how many
   days an estimate stays valid (default 14).
3. Edit the **Services** and **Extras** JSON lists to match your menu and
   prices. A service can add tiered pricing with a `tiers` list (thresholds
   ascending, none below the service minimum):

   ```json
   {"id": "buffet", "name": "Buffet service", "pricePerGuest": 18, "minGuests": 20,
    "tiers": [{"minGuests": 20, "pricePerGuest": 18},
              {"minGuests": 50, "pricePerGuest": 16},
              {"minGuests": 100, "pricePerGuest": 14}]}
   ```

   Add fully-booked dates under **Blackout dates** (one per line,
   `YYYY-MM-DD`).
4. Add the widget to any template:

```twig
{{ craft.servingsQuote.render() }}
```

Optional heading/intro:

```twig
{{ craft.servingsQuote.render({
    heading: 'Price your event',
    intro: 'Instant estimate — we confirm availability before you book.'
}) }}
```

## Worked examples

Copy-paste starting points — paste into the Services/Extras JSON fields,
then change the names and prices.

### Bakery (celebration cakes + grazing boards)

Settings: lead time 4 days, maximum guests 200, deposit 50%, tax 0%,
travel: 5 free miles, $1.50 per extra mile, maximum 40 miles, quote
validity 10 days.

Services:

```json
[
  {"id": "cake", "name": "Celebration cake", "pricePerGuest": 6, "minGuests": 8},
  {"id": "grazing", "name": "Grazing board", "pricePerGuest": 14, "minGuests": 10,
   "tiers": [{"minGuests": 10, "pricePerGuest": 14},
             {"minGuests": 30, "pricePerGuest": 12},
             {"minGuests": 60, "pricePerGuest": 10}]},
  {"id": "cupcakes", "name": "Cupcake tower", "pricePerGuest": 4.5, "minGuests": 24}
]
```

Extras:

```json
[
  {"id": "stand", "name": "Cake stand hire", "price": 15, "perGuest": false},
  {"id": "setup", "name": "Delivery & setup", "price": 35, "perGuest": false},
  {"id": "toppers", "name": "Custom toppers", "price": 1, "perGuest": true}
]
```

### Caterer (buffet + plated, staffed events)

Settings: lead time 7 days, maximum guests 300, deposit 30%, tax 10%,
travel: 10 free miles, $2 per extra mile, maximum 60 miles, quote
validity 14 days.

Services:

```json
[
  {"id": "buffet", "name": "Buffet service", "pricePerGuest": 18, "minGuests": 20,
   "tiers": [{"minGuests": 20, "pricePerGuest": 18},
             {"minGuests": 50, "pricePerGuest": 16},
             {"minGuests": 100, "pricePerGuest": 14}]},
  {"id": "plated", "name": "Plated dinner", "pricePerGuest": 32, "minGuests": 10},
  {"id": "canapes", "name": "Canapés & drinks reception", "pricePerGuest": 12, "minGuests": 30}
]
```

Extras:

```json
[
  {"id": "drinks", "name": "Drinks package", "price": 5, "perGuest": true},
  {"id": "staff", "name": "Serving staff", "price": 120, "perGuest": false},
  {"id": "linen", "name": "Linen & tableware", "price": 2.5, "perGuest": true}
]
```

## FAQ

**Does it take payment or confirm bookings?**
No. The visitor sends you an itemised enquiry (WhatsApp, email or print)
with a quote reference and validity date; you confirm availability and the
final price, and take the deposit however you normally do.

**Is any visitor data stored?**
No. There is no database table, no form submission to your server, no
cookies and no external requests. The estimate is calculated in the
visitor's browser (or server-side in your template, if you use
`calculate()`), and the enquiry leaves through the visitor's own
WhatsApp/email app.

**Can I try it before buying?**
Yes — Craft plugins can be trialled free in development/staging
environments through the Plugin Store; you only need a licence for the
production site.

**Do I need Craft Commerce?**
No. Servings Quote is standalone and works on Craft Solo, Team and Pro.

**Why do visitors type their travel distance instead of an address?**
So the plugin never sends addresses to a geocoding service. A manual miles
field keeps the "no external requests, no data stored" promise, and you
confirm the real distance when you reply to the enquiry.

## Custom templates

The same maths is available server-side for fully custom markup:

```twig
{% set quote = craft.servingsQuote.calculate({
    serviceId: 'buffet',
    guests: 50,
    extraIds: ['drinks', 'staff'],
    eventDate: '2026-12-31',
    vegetarianPercent: 20,
    veganPercent: 10,
    glutenFreePercent: 6,
    halalPercent: 16,
    travelMiles: 25
}) %}
{% if quote.ok %}Estimated total: {{ quote.total }}{% endif %}
```

`craft.servingsQuote.config()` returns the full settings array.

## What it deliberately does not do

- It does not take payment or confirm bookings — the business confirms
  availability and the final price from the enquiry, which is how most
  caterers and bakeries already work.
- It stores no visitor data and makes no external requests.

## Support

Questions and bug reports: https://github.com/georgecstead/craft-servings-quote/issues

## Disclosure

This plugin was developed with AI assistance, then reviewed and tested by the
developer (quote maths covered by automated PHP and JavaScript tests in
`tests/`). Support is provided by the developer, George C Stead.

## License

Commercial plugin under the Craft License — see `LICENSE.md`. One licence per
production site; trial free in development/staging via the Plugin Store.
