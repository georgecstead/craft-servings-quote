// Node tests for the frontend maths mirror: node tests/run.js
'use strict';
const { calculate, summaryText } = require('../src/assets/dist/servings-quote.js');

const config = {
  currencySymbol: '$', leadTimeDays: 3, maxGuests: 300,
  depositPercent: 30, taxPercent: 10, blackoutDates: ['2026-12-25'],
  services: [{ id: 'buffet', name: 'Buffet service', pricePerGuest: 18, minGuests: 20 }],
  extras: [
    { id: 'drinks', name: 'Drinks package', price: 5, perGuest: true },
    { id: 'staff', name: 'Serving staff', price: 120, perGuest: false }
  ]
};
const input = { serviceId: 'buffet', guests: 50, extraIds: ['drinks', 'staff'],
  eventDate: '2026-12-31', vegetarianPercent: 20, today: '2026-12-24' };

let failures = 0;
function check(name, cond) { console.log((cond ? 'PASS' : 'FAIL') + '  ' + name); if (!cond) failures++; }

const r = calculate(config, input);
check('happy path ok', r.ok === true);
check('subtotal 1270', r.subtotal === 1270);
check('total 1397', r.total === 1397);
check('deposit 419.10', r.deposit === 419.10);
check('dietary split', r.vegetarianGuests === 10 && r.otherGuests === 40);
check('lead time error', calculate(config, { ...input, eventDate: '2026-12-26' }).ok === false);
check('blackout error', calculate(config, { ...input, eventDate: '2026-12-25', today: '2026-12-01' }).ok === false);
check('summary total', summaryText(config, input, r).includes('Estimated total: $1397.00'));

// --- v1.1: tiered per-guest pricing ---
const tiered = { ...config, services: [{ ...config.services[0], tiers: [
  { minGuests: 20, pricePerGuest: 18 },
  { minGuests: 50, pricePerGuest: 16 },
  { minGuests: 100, pricePerGuest: 14 }
] }] };
const tierInput = { ...input, extraIds: [] };
check('tier boundary 49 guests at $18', calculate(tiered, { ...tierInput, guests: 49 }).subtotal === 882);
check('tier boundary 50 guests at $16', calculate(tiered, { ...tierInput, guests: 50 }).subtotal === 800);
check('tier boundary 99 guests at $16', calculate(tiered, { ...tierInput, guests: 99 }).subtotal === 1584);
check('tier boundary 100 guests at $14', calculate(tiered, { ...tierInput, guests: 100 }).subtotal === 1400);
check('summary names tier band', summaryText(tiered, { ...tierInput, guests: 50 },
  calculate(tiered, { ...tierInput, guests: 50 })).includes('(50+ guests at $16.00/guest)'));
const badTier = { ...config, services: [{ ...config.services[0],
  tiers: [{ minGuests: 10, pricePerGuest: 18 }] }] };
check('tier below min-guests rejected', calculate(badTier, tierInput).ok === false);
check('no-tiers service unchanged (back-compat)',
  calculate(config, tierInput).subtotal === 900 &&
  calculate(config, tierInput).tierMinGuests === null);

// --- v1.1: travel/delivery fee ---
const travel = { ...config, freeMiles: 10, perMile: 2, maxMiles: 60 };
check('travel inside free radius is $0', calculate(travel, { ...tierInput, travelMiles: 6 }).travelFee === 0);
check('travel boundary mile is $0', calculate(travel, { ...tierInput, travelMiles: 10 }).travelFee === 0);
check('travel 1 mile beyond radius', calculate(travel, { ...tierInput, travelMiles: 11 }).travelFee === 2);
check('travel fractional miles', calculate(travel, { ...tierInput, travelMiles: 25.5 }).travelFee === 31);
check('travel over max refused', calculate(travel, { ...tierInput, travelMiles: 61 }).ok === false);
check('travel zero miles rejected', calculate(travel, { ...tierInput, travelMiles: 0 }).ok === false);
check('travel negative miles rejected', calculate(travel, { ...tierInput, travelMiles: -5 }).ok === false);
check('travel omitted = no error', calculate(travel, tierInput).ok === true);
check('travel unconfigured = ignored (back-compat)',
  calculate(config, { ...tierInput, travelMiles: 25 }).travelFee === 0);

// --- v1.1: quote reference + validity ---
check('reference code format', r.referenceCode === 'SQ-20261224-50-BS');
check('validity default 14 days across month boundary', r.validUntil === '2027-01-07');
check('validity custom days across month boundary',
  calculate({ ...config, quoteValidityDays: 7 }, { ...input, today: '2027-01-25' }).validUntil === '2027-02-01');
check('validity 0 hides valid-until',
  calculate({ ...config, quoteValidityDays: 0 }, input).validUntil === null);
check('summary has reference', summaryText(config, input, r).includes('Quote reference: SQ-20261224-50-BS'));
check('summary has valid until', summaryText(config, input, r).includes('Estimate valid until: 2027-01-07'));

// --- v1.1: dietary counts beyond vegetarian ---
const dietInput = { ...input, vegetarianPercent: 20, veganPercent: 10, glutenFreePercent: 6, halalPercent: 16 };
const diet = calculate(config, dietInput);
check('dietary headcounts', diet.vegetarianGuests === 10 && diet.veganGuests === 5 &&
  diet.glutenFreeGuests === 3 && diet.halalGuests === 8 && diet.otherGuests === 24);
check('summary lists dietary counts', summaryText(config, dietInput, diet)
  .includes('Guests: 50 (10 vegetarian, 5 vegan, 3 gluten-free, 8 halal, 24 other)'));
check('summary omits empty dietary fields',
  summaryText(config, input, r).includes('Guests: 50 (10 vegetarian, 40 other)'));
check('dietary headcount rounds up (ceil)',
  calculate(config, { ...input, guests: 33, vegetarianPercent: 0, veganPercent: 10 }).veganGuests === 4);
check('dietary percentages over 100 rejected',
  calculate(config, { ...input, vegetarianPercent: 60, veganPercent: 30, halalPercent: 20 }).ok === false);

console.log(failures === 0 ? '\nAll tests passed.' : '\n' + failures + ' test(s) failed.');
process.exit(failures === 0 ? 0 : 1);
