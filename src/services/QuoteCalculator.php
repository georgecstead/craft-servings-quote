<?php

namespace georgecstead\servingsquote\services;

/**
 * Pure quote maths for Servings Quote.
 *
 * Deliberately free of Craft dependencies so it can be unit-tested with a
 * plain PHP binary (see tests/run.php) and mirrored by the frontend JS.
 */
class QuoteCalculator
{
    /**
     * @param array $config {
     *     services: list of {id, name, pricePerGuest, minGuests?},
     *     extras:   list of {id, name, price, perGuest?},
     *     leadTimeDays: int, blackoutDates: list of 'YYYY-MM-DD',
     *     maxGuests: int (0 = no cap), depositPercent: float, taxPercent: float
     * }
     * @param array $input {
     *     serviceId: string, guests: int, extraIds: list of string,
     *     eventDate: 'YYYY-MM-DD'|null, vegetarianPercent: float,
     *     today: 'YYYY-MM-DD' (injected for testability)
     * }
     * @return array{ok: bool, errors: list<string>, lines: list<array>, subtotal: float,
     *               tax: float, total: float, deposit: float, balance: float,
     *               vegetarianGuests: int, otherGuests: int}
     */
    public static function calculate(array $config, array $input): array
    {
        $errors = [];
        $lines = [];

        $services = [];
        foreach ($config['services'] ?? [] as $service) {
            if (isset($service['id'])) {
                $services[(string)$service['id']] = $service;
            }
        }
        $extras = [];
        foreach ($config['extras'] ?? [] as $extra) {
            if (isset($extra['id'])) {
                $extras[(string)$extra['id']] = $extra;
            }
        }

        $serviceId = (string)($input['serviceId'] ?? '');
        $service = $services[$serviceId] ?? null;
        if ($service === null) {
            $errors[] = 'Please choose a service.';
        }

        $guests = (int)($input['guests'] ?? 0);
        if ($guests < 1) {
            $errors[] = 'Guest count must be at least 1.';
        }
        $minGuests = (int)($service['minGuests'] ?? 1);
        if ($service !== null && $guests >= 1 && $guests < $minGuests) {
            $errors[] = sprintf('%s needs a minimum of %d guests.', $service['name'] ?? 'This service', $minGuests);
        }
        $maxGuests = (int)($config['maxGuests'] ?? 0);
        if ($maxGuests > 0 && $guests > $maxGuests) {
            $errors[] = sprintf('We can serve up to %d guests per event. Please contact us for larger events.', $maxGuests);
        }

        $eventDate = $input['eventDate'] ?? null;
        if ($eventDate) {
            $today = (string)($input['today'] ?? date('Y-m-d'));
            $leadTimeDays = max(0, (int)($config['leadTimeDays'] ?? 0));
            $earliest = date('Y-m-d', strtotime($today . ' +' . $leadTimeDays . ' days'));
            if ($eventDate < $earliest) {
                $errors[] = sprintf('We need at least %d days notice. The earliest available date is %s.', $leadTimeDays, $earliest);
            }
            if (in_array($eventDate, $config['blackoutDates'] ?? [], true)) {
                $errors[] = 'That date is fully booked. Please choose another date.';
            }
        }

        $subtotal = 0.0;
        if ($service !== null && $guests >= 1) {
            $amount = round((float)($service['pricePerGuest'] ?? 0) * $guests, 2);
            $lines[] = [
                'label' => sprintf('%s × %d guests', $service['name'] ?? $serviceId, $guests),
                'amount' => $amount,
            ];
            $subtotal += $amount;
        }

        foreach ($input['extraIds'] ?? [] as $extraId) {
            $extra = $extras[(string)$extraId] ?? null;
            if ($extra === null) {
                continue;
            }
            $perGuest = !empty($extra['perGuest']);
            $amount = round((float)($extra['price'] ?? 0) * ($perGuest ? max($guests, 0) : 1), 2);
            $lines[] = [
                'label' => $perGuest
                    ? sprintf('%s × %d guests', $extra['name'] ?? $extraId, $guests)
                    : (string)($extra['name'] ?? $extraId),
                'amount' => $amount,
            ];
            $subtotal += $amount;
        }

        $subtotal = round($subtotal, 2);
        $tax = round($subtotal * max(0.0, (float)($config['taxPercent'] ?? 0)) / 100, 2);
        $total = round($subtotal + $tax, 2);
        $depositPercent = min(100.0, max(0.0, (float)($config['depositPercent'] ?? 0)));
        $deposit = round($total * $depositPercent / 100, 2);
        $balance = round($total - $deposit, 2);

        $vegetarianPercent = min(100.0, max(0.0, (float)($input['vegetarianPercent'] ?? 0)));
        $vegetarianGuests = (int)round(max($guests, 0) * $vegetarianPercent / 100);
        $otherGuests = max($guests, 0) - $vegetarianGuests;

        return [
            'ok' => $errors === [],
            'errors' => $errors,
            'lines' => $lines,
            'subtotal' => $subtotal,
            'tax' => $tax,
            'total' => $total,
            'deposit' => $deposit,
            'balance' => $balance,
            'vegetarianGuests' => $vegetarianGuests,
            'otherGuests' => $otherGuests,
        ];
    }

    /**
     * Plain-text enquiry summary a visitor can send via WhatsApp or email.
     */
    public static function summaryText(array $config, array $input, array $result): string
    {
        $symbol = (string)($config['currencySymbol'] ?? '$');
        $money = static fn(float $value): string => $symbol . number_format($value, 2);

        $parts = ['Hello, I would like a quote please.'];
        if (!empty($input['eventDate'])) {
            $parts[] = 'Event date: ' . $input['eventDate'];
        }
        $parts[] = 'Guests: ' . (int)($input['guests'] ?? 0)
            . ' (' . $result['vegetarianGuests'] . ' vegetarian, ' . $result['otherGuests'] . ' other)';
        foreach ($result['lines'] as $line) {
            $parts[] = '- ' . $line['label'] . ': ' . $money((float)$line['amount']);
        }
        if ($result['tax'] > 0) {
            $parts[] = 'Tax: ' . $money($result['tax']);
        }
        $parts[] = 'Estimated total: ' . $money($result['total']);
        if ($result['deposit'] > 0) {
            $parts[] = 'Deposit to book: ' . $money($result['deposit'])
                . ' (balance ' . $money($result['balance']) . ')';
        }
        $parts[] = 'This is an estimate from your website quote builder.';

        return implode("\n", $parts);
    }
}
