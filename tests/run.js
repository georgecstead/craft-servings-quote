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

console.log(failures === 0 ? '\nAll tests passed.' : '\n' + failures + ' test(s) failed.');
process.exit(failures === 0 ? 0 : 1);
