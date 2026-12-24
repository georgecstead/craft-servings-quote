# Servings Quote for Craft CMS

A servings-based quote builder for caterers, bakeries, grazing-board makers and
event services. Visitors pick a service and guest count, see an instant
estimate, and send the enquiry through their own WhatsApp or email app — no
form backend, no spam, no data stored on your server.

## Features

- **Per-guest pricing** for unlimited services, each with its own minimum
  guest count (buffet, plated dinner, celebration cake, …).
- **Extras** priced per guest (drinks package) or flat (serving staff,
  delivery & setup).
- **Lead-time check** — event dates sooner than your notice period are
  rejected with the earliest available date.
- **Blackout dates** — fully-booked days are blocked.
- **Capacity cap** — quotes above your maximum guests ask the visitor to
  contact you directly instead of showing a wrong price.
- **Deposit split** — shows deposit-to-book vs balance, plus optional tax.
- **Dietary split** — vegetarian percentage converted to headcounts in the
  enquiry summary.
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
   email, lead time, capacity, deposit and tax percentages.
3. Edit the **Services** and **Extras** JSON lists to match your menu and
   prices. Add fully-booked dates under **Blackout dates** (one per line,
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

## Custom templates

The same maths is available server-side for fully custom markup:

```twig
{% set quote = craft.servingsQuote.calculate({
    serviceId: 'buffet',
    guests: 50,
    extraIds: ['drinks', 'staff'],
    eventDate: '2026-12-31',
    vegetarianPercent: 20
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
