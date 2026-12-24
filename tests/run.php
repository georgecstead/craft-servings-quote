<?php
// Plain-PHP tests for the quote maths: php tests/run.php
require __DIR__ . '/../src/services/QuoteCalculator.php';

use georgecstead\servingsquote\services\QuoteCalculator;

$config = [
    'currencySymbol' => '$',
    'leadTimeDays' => 3,
    'maxGuests' => 300,
    'depositPercent' => 30,
    'taxPercent' => 10,
    'blackoutDates' => ['2026-12-25'],
    'services' => [
        ['id' => 'buffet', 'name' => 'Buffet service', 'pricePerGuest' => 18, 'minGuests' => 20],
    ],
    'extras' => [
        ['id' => 'drinks', 'name' => 'Drinks package', 'price' => 5, 'perGuest' => true],
        ['id' => 'staff', 'name' => 'Serving staff', 'price' => 120, 'perGuest' => false],
    ],
];

$failures = 0;
function check(string $name, bool $condition): void
{
    global $failures;
    echo ($condition ? 'PASS' : 'FAIL') . "  $name\n";
    if (!$condition) {
        $failures++;
    }
}

$input = ['serviceId' => 'buffet', 'guests' => 50, 'extraIds' => ['drinks', 'staff'],
    'eventDate' => '2026-12-31', 'vegetarianPercent' => 20, 'today' => '2026-12-24'];
$r = QuoteCalculator::calculate($config, $input);
// 50×18=900, 50×5=250, staff 120 → subtotal 1270, tax 127, total 1397, deposit 419.10
check('happy path ok', $r['ok'] === true);
check('subtotal', $r['subtotal'] === 1270.0);
check('tax', $r['tax'] === 127.0);
check('total', $r['total'] === 1397.0);
check('deposit', $r['deposit'] === 419.10);
check('balance', $r['balance'] === 977.90);
check('dietary split', $r['vegetarianGuests'] === 10 && $r['otherGuests'] === 40);

$r = QuoteCalculator::calculate($config, array_merge($input, ['guests' => 10]));
check('min guests error', $r['ok'] === false && str_contains(implode(' ', $r['errors']), 'minimum of 20'));

$r = QuoteCalculator::calculate($config, array_merge($input, ['guests' => 400]));
check('capacity error', $r['ok'] === false && str_contains(implode(' ', $r['errors']), 'up to 300'));

$r = QuoteCalculator::calculate($config, array_merge($input, ['eventDate' => '2026-12-26']));
check('lead time error', $r['ok'] === false && str_contains(implode(' ', $r['errors']), '3 days notice'));

$r = QuoteCalculator::calculate($config, array_merge($input, ['eventDate' => '2026-12-25', 'today' => '2026-12-01']));
check('blackout error', $r['ok'] === false && str_contains(implode(' ', $r['errors']), 'fully booked'));

$r = QuoteCalculator::calculate($config, array_merge($input, ['serviceId' => 'nope']));
check('unknown service error', $r['ok'] === false);

$summary = QuoteCalculator::summaryText($config, $input, QuoteCalculator::calculate($config, $input));
check('summary has total', str_contains($summary, 'Estimated total: $1,397.00'));
check('summary has deposit', str_contains($summary, 'Deposit to book: $419.10'));

// --- v1.1: tiered per-guest pricing ---
$tiered = $config;
$tiered['services'][0]['tiers'] = [
    ['minGuests' => 20, 'pricePerGuest' => 18],
    ['minGuests' => 50, 'pricePerGuest' => 16],
    ['minGuests' => 100, 'pricePerGuest' => 14],
];
$tierInput = array_merge($input, ['extraIds' => []]);
$r = QuoteCalculator::calculate($tiered, array_merge($tierInput, ['guests' => 49]));
check('tier boundary 49 guests at $18', $r['pricePerGuest'] === 18.0 && $r['tierMinGuests'] === 20 && $r['subtotal'] === 882.0);
$r = QuoteCalculator::calculate($tiered, array_merge($tierInput, ['guests' => 50]));
check('tier boundary 50 guests at $16', $r['pricePerGuest'] === 16.0 && $r['tierMinGuests'] === 50 && $r['subtotal'] === 800.0);
$r = QuoteCalculator::calculate($tiered, array_merge($tierInput, ['guests' => 99]));
check('tier boundary 99 guests at $16', $r['pricePerGuest'] === 16.0 && $r['subtotal'] === 1584.0);
$r = QuoteCalculator::calculate($tiered, array_merge($tierInput, ['guests' => 100]));
check('tier boundary 100 guests at $14', $r['pricePerGuest'] === 14.0 && $r['tierMinGuests'] === 100 && $r['subtotal'] === 1400.0);
$tierSummary = QuoteCalculator::summaryText($tiered, array_merge($tierInput, ['guests' => 50]),
    QuoteCalculator::calculate($tiered, array_merge($tierInput, ['guests' => 50])));
check('summary names tier band', str_contains($tierSummary, '(50+ guests at $16.00/guest)'));

$badTier = $config;
$badTier['services'][0]['tiers'] = [['minGuests' => 10, 'pricePerGuest' => 18]];
$r = QuoteCalculator::calculate($badTier, $tierInput);
check('tier below min-guests rejected', $r['ok'] === false && str_contains(implode(' ', $r['errors']), 'below its minimum of 20'));

$badTier['services'][0]['tiers'] = [
    ['minGuests' => 50, 'pricePerGuest' => 16],
    ['minGuests' => 20, 'pricePerGuest' => 18],
];
$r = QuoteCalculator::calculate($badTier, $tierInput);
check('non-ascending tiers rejected', $r['ok'] === false && str_contains(implode(' ', $r['errors']), 'ascending'));

$r = QuoteCalculator::calculate($config, $tierInput);
check('no-tiers service unchanged (back-compat)', $r['ok'] === true && $r['pricePerGuest'] === 18.0
    && $r['tierMinGuests'] === null && $r['subtotal'] === 900.0
    && $r['lines'][0]['label'] === 'Buffet service × 50 guests');

// --- v1.1: travel/delivery fee ---
$travel = array_merge($config, ['freeMiles' => 10, 'perMile' => 2, 'maxMiles' => 60]);
$r = QuoteCalculator::calculate($travel, array_merge($tierInput, ['travelMiles' => 6]));
check('travel inside free radius is $0', $r['ok'] === true && $r['travelFee'] === 0.0 && $r['subtotal'] === 900.0);
$r = QuoteCalculator::calculate($travel, array_merge($tierInput, ['travelMiles' => 10]));
check('travel boundary mile is $0', $r['travelFee'] === 0.0);
$r = QuoteCalculator::calculate($travel, array_merge($tierInput, ['travelMiles' => 11]));
check('travel 1 mile beyond radius', $r['travelFee'] === 2.0 && $r['subtotal'] === 902.0);
$r = QuoteCalculator::calculate($travel, array_merge($tierInput, ['travelMiles' => 25.5]));
check('travel fractional miles', $r['travelFee'] === 31.0
    && str_contains($r['lines'][1]['label'], 'Travel (25.5 miles)'));
$r = QuoteCalculator::calculate($travel, array_merge($tierInput, ['travelMiles' => 61]));
check('travel over max refused', $r['ok'] === false && str_contains(implode(' ', $r['errors']), 'beyond our travel area'));
$r = QuoteCalculator::calculate($travel, array_merge($tierInput, ['travelMiles' => 0]));
check('travel zero miles rejected', $r['ok'] === false && str_contains(implode(' ', $r['errors']), 'more than 0 miles'));
$r = QuoteCalculator::calculate($travel, array_merge($tierInput, ['travelMiles' => -5]));
check('travel negative miles rejected', $r['ok'] === false);
$r = QuoteCalculator::calculate($travel, $tierInput);
check('travel omitted = no line, no error', $r['ok'] === true && $r['travelFee'] === 0.0 && count($r['lines']) === 1);
$r = QuoteCalculator::calculate($config, array_merge($tierInput, ['travelMiles' => 25]));
check('travel unconfigured = ignored (back-compat)', $r['ok'] === true && $r['travelFee'] === 0.0 && count($r['lines']) === 1);

// --- v1.1: quote reference + validity ---
$r = QuoteCalculator::calculate($config, $input);
check('reference code format', $r['referenceCode'] === 'SQ-20261224-50-BS');
check('validity default 14 days across month boundary', $r['validUntil'] === '2027-01-07');
$r2 = QuoteCalculator::calculate($config, $input);
check('reference code stable', $r2['referenceCode'] === $r['referenceCode']);
$r = QuoteCalculator::calculate(array_merge($config, ['quoteValidityDays' => 7]),
    array_merge($input, ['today' => '2027-01-25']));
check('validity custom days across month boundary', $r['validUntil'] === '2027-02-01');
$r = QuoteCalculator::calculate(array_merge($config, ['quoteValidityDays' => 0]), $input);
check('validity 0 hides valid-until', $r['validUntil'] === null);
check('summary has reference', str_contains($summary, 'Quote reference: SQ-20261224-50-BS'));
check('summary has valid until', str_contains($summary, 'Estimate valid until: 2027-01-07'));

// --- v1.1: dietary counts beyond vegetarian ---
$dietInput = array_merge($input, ['vegetarianPercent' => 20, 'veganPercent' => 10,
    'glutenFreePercent' => 6, 'halalPercent' => 16]);
$r = QuoteCalculator::calculate($config, $dietInput);
check('dietary headcounts', $r['vegetarianGuests'] === 10 && $r['veganGuests'] === 5
    && $r['glutenFreeGuests'] === 3 && $r['halalGuests'] === 8 && $r['otherGuests'] === 24);
$dietSummary = QuoteCalculator::summaryText($config, $dietInput, $r);
check('summary lists dietary counts', str_contains($dietSummary,
    'Guests: 50 (10 vegetarian, 5 vegan, 3 gluten-free, 8 halal, 24 other)'));
check('summary omits empty dietary fields', str_contains($summary, 'Guests: 50 (10 vegetarian, 40 other)'));
$r = QuoteCalculator::calculate($config, array_merge($input, ['guests' => 33,
    'vegetarianPercent' => 0, 'veganPercent' => 10]));
check('dietary headcount rounds up (ceil)', $r['veganGuests'] === 4 && $r['otherGuests'] === 29);
$r = QuoteCalculator::calculate($config, array_merge($input,
    ['vegetarianPercent' => 60, 'veganPercent' => 30, 'halalPercent' => 20]));
check('dietary percentages over 100 rejected', $r['ok'] === false
    && str_contains(implode(' ', $r['errors']), 'more than 100%'));

echo $failures === 0 ? "\nAll tests passed.\n" : "\n$failures test(s) failed.\n";
exit($failures === 0 ? 0 : 1);
