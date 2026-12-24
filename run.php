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

echo $failures === 0 ? "\nAll tests passed.\n" : "\n$failures test(s) failed.\n";
exit($failures === 0 ? 0 : 1);
