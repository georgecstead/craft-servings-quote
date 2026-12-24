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
     *     services: list of {id, name, pricePerGuest, minGuests?,
     *               tiers?: list of {minGuests, pricePerGuest}},
     *     extras:   list of {id, name, price, perGuest?},
     *     leadTimeDays: int, blackoutDates: list of 'YYYY-MM-DD',
     *     maxGuests: int (0 = no cap), depositPercent: float, taxPercent: float,
     *     freeMiles: float, perMile: float (0 = travel fee off),
     *     maxMiles: float (0 = no travel cap),
     *     quoteValidityDays: int (default 14, 0 = no validity line)
     * }
     * @param array $input {
     *     serviceId: string, guests: int, extraIds: list of string,
     *     eventDate: 'YYYY-MM-DD'|null, vegetarianPercent: float,
     *     veganPercent: float, glutenFreePercent: float, halalPercent: float,
     *     travelMiles: float|null (null/'' = not provided),
     *     today: 'YYYY-MM-DD' (injected for testability)
     * }
     * @return array{ok: bool, errors: list<string>, lines: list<array>, subtotal: float,
     *               tax: float, total: float, deposit: float, balance: float,
     *               vegetarianGuests: int, veganGuests: int, glutenFreeGuests: int,
     *               halalGuests: int, otherGuests: int,
     *               pricePerGuest: float, tierMinGuests: int|null,
     *               travelMiles: float|null, travelFee: float,
     *               referenceCode: string, validUntil: string|null}
     */
    public static function calculate(array $config, array $input): array
    {
        $errors = [];
        $lines = [];
        $symbol = (string)($config['currencySymbol'] ?? '$');
        $today = (string)($input['today'] ?? date('Y-m-d'));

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
            $leadTimeDays = max(0, (int)($config['leadTimeDays'] ?? 0));
            $earliest = date('Y-m-d', strtotime($today . ' +' . $leadTimeDays . ' days'));
            if ($eventDate < $earliest) {
                $errors[] = sprintf('We need at least %d days notice. The earliest available date is %s.', $leadTimeDays, $earliest);
            }
            if (in_array($eventDate, $config['blackoutDates'] ?? [], true)) {
                $errors[] = 'That date is fully booked. Please choose another date.';
            }
        }

        // Tiered per-guest pricing: pick the highest band the guest count
        // reaches. Invalid tier config is an error and falls back to the
        // flat pricePerGuest, so a bad settings edit never shows a wrong
        // (silently tiered) price.
        $pricePerGuest = (float)($service['pricePerGuest'] ?? 0);
        $tierMinGuests = null;
        if ($service !== null && isset($service['tiers'])) {
            $tierError = self::validateTiers($service);
            if ($tierError !== null) {
                $errors[] = $tierError;
            } else {
                foreach ($service['tiers'] as $tier) {
                    if ($guests >= (int)$tier['minGuests']) {
                        $pricePerGuest = (float)$tier['pricePerGuest'];
                        $tierMinGuests = (int)$tier['minGuests'];
                    }
                }
            }
        }

        $subtotal = 0.0;
        if ($service !== null && $guests >= 1) {
            $amount = round($pricePerGuest * $guests, 2);
            $label = sprintf('%s × %d guests', $service['name'] ?? $serviceId, $guests);
            if ($tierMinGuests !== null) {
                $label .= sprintf(' (%d+ guests at %s%s/guest)', $tierMinGuests, $symbol, number_format($pricePerGuest, 2));
            }
            $lines[] = ['label' => $label, 'amount' => $amount];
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

        // Travel/delivery fee: per-mile beyond a free radius, distance
        // entered manually by the visitor (no geocoding, no external calls).
        $travelMiles = null;
        $travelFee = 0.0;
        $perMile = max(0.0, (float)($config['perMile'] ?? 0));
        $rawMiles = $input['travelMiles'] ?? null;
        if ($perMile > 0 && $rawMiles !== null && $rawMiles !== '') {
            if (!is_numeric($rawMiles) || (float)$rawMiles <= 0) {
                $errors[] = 'Travel distance must be more than 0 miles.';
            } else {
                $travelMiles = (float)$rawMiles;
                $freeMiles = max(0.0, (float)($config['freeMiles'] ?? 0));
                $maxMiles = max(0.0, (float)($config['maxMiles'] ?? 0));
                if ($maxMiles > 0 && $travelMiles > $maxMiles) {
                    $errors[] = sprintf(
                        'That is beyond our travel area (up to %s miles). Please contact us and we will see what we can do.',
                        self::trimNumber($maxMiles)
                    );
                }
                $travelFee = round(max(0.0, $travelMiles - $freeMiles) * $perMile, 2);
                $lines[] = [
                    'label' => sprintf('Travel (%s miles)', self::trimNumber($travelMiles)),
                    'amount' => $travelFee,
                ];
                $subtotal += $travelFee;
            }
        }

        $subtotal = round($subtotal, 2);
        $tax = round($subtotal * max(0.0, (float)($config['taxPercent'] ?? 0)) / 100, 2);
        $total = round($subtotal + $tax, 2);
        $depositPercent = min(100.0, max(0.0, (float)($config['depositPercent'] ?? 0)));
        $deposit = round($total * $depositPercent / 100, 2);
        $balance = round($total - $deposit, 2);

        // Dietary split: percentages are portions of the guest count and
        // must not add up past 100%. Headcounts round up so the kitchen
        // never under-caters a dietary requirement.
        $dietaryPercents = [
            'vegetarian' => max(0.0, (float)($input['vegetarianPercent'] ?? 0)),
            'vegan' => max(0.0, (float)($input['veganPercent'] ?? 0)),
            'glutenFree' => max(0.0, (float)($input['glutenFreePercent'] ?? 0)),
            'halal' => max(0.0, (float)($input['halalPercent'] ?? 0)),
        ];
        if (array_sum($dietaryPercents) > 100) {
            $errors[] = 'Dietary percentages add up to more than 100%. Please check the vegetarian, vegan, gluten-free and halal percentages.';
        }
        $dietaryGuests = [];
        foreach ($dietaryPercents as $key => $percent) {
            $dietaryGuests[$key] = (int)ceil(max($guests, 0) * $percent / 100);
        }
        $otherGuests = max(0, max($guests, 0) - array_sum($dietaryGuests));

        // Reference + validity: derived only from the quote inputs, nothing
        // is stored, so the caterer can match an enquiry to this estimate.
        $referenceCode = self::referenceCode($service, $serviceId, $guests, $today);
        $validityDays = array_key_exists('quoteValidityDays', $config)
            ? (int)$config['quoteValidityDays']
            : 14;
        $validUntil = $validityDays > 0
            ? date('Y-m-d', strtotime($today . ' +' . $validityDays . ' days'))
            : null;

        return [
            'ok' => $errors === [],
            'errors' => $errors,
            'lines' => $lines,
            'subtotal' => $subtotal,
            'tax' => $tax,
            'total' => $total,
            'deposit' => $deposit,
            'balance' => $balance,
            'vegetarianGuests' => $dietaryGuests['vegetarian'],
            'veganGuests' => $dietaryGuests['vegan'],
            'glutenFreeGuests' => $dietaryGuests['glutenFree'],
            'halalGuests' => $dietaryGuests['halal'],
            'otherGuests' => $otherGuests,
            'pricePerGuest' => $pricePerGuest,
            'tierMinGuests' => $tierMinGuests,
            'travelMiles' => $travelMiles,
            'travelFee' => $travelFee,
            'referenceCode' => $referenceCode,
            'validUntil' => $validUntil,
        ];
    }

    /**
     * Validate a service's optional tiers list. Returns an error message or
     * null when valid. Also used by the settings model on save.
     */
    public static function validateTiers(array $service): ?string
    {
        if (!isset($service['tiers'])) {
            return null;
        }
        $name = (string)($service['name'] ?? 'Service');
        $tiers = $service['tiers'];
        if (!is_array($tiers) || $tiers === []) {
            return sprintf('%s tiers must be a non-empty list of {minGuests, pricePerGuest}.', $name);
        }
        $serviceMin = (int)($service['minGuests'] ?? 1);
        $previous = 0;
        foreach ($tiers as $tier) {
            if (!is_array($tier) || !isset($tier['minGuests'], $tier['pricePerGuest'])
                || !is_numeric($tier['minGuests']) || !is_numeric($tier['pricePerGuest'])) {
                return sprintf('%s tiers each need numeric minGuests and pricePerGuest.', $name);
            }
            if ((float)$tier['pricePerGuest'] <= 0) {
                return sprintf('%s tier prices must be more than 0.', $name);
            }
            if ((int)$tier['minGuests'] < $serviceMin) {
                return sprintf(
                    '%s has a pricing tier below its minimum of %d guests.',
                    $name,
                    $serviceMin
                );
            }
            if ((int)$tier['minGuests'] <= $previous) {
                return sprintf('%s tier guest thresholds must be in ascending order.', $name);
            }
            $previous = (int)$tier['minGuests'];
        }
        return null;
    }

    /** Stable reference: SQ-<quote date>-<guests>-<service initials>. */
    private static function referenceCode(?array $service, string $serviceId, int $guests, string $today): string
    {
        $name = (string)($service['name'] ?? $serviceId);
        $words = preg_split('/[^A-Za-z]+/', $name, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $initials = '';
        foreach ($words as $word) {
            $initials .= strtoupper($word[0]);
        }
        if ($initials === '') {
            $initials = 'SQ';
        }
        return sprintf('SQ-%s-%d-%s', str_replace('-', '', $today), max($guests, 0), $initials);
    }

    /** 12.50 -> "12.5", 12.00 -> "12" (mirrored in the frontend JS). */
    private static function trimNumber(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');
    }

    /**
     * Plain-text enquiry summary a visitor can send via WhatsApp or email.
     */
    public static function summaryText(array $config, array $input, array $result): string
    {
        $symbol = (string)($config['currencySymbol'] ?? '$');
        $money = static fn(float $value): string => $symbol . number_format($value, 2);

        $parts = ['Hello, I would like a quote please.'];
        $parts[] = 'Quote reference: ' . $result['referenceCode'];
        if (!empty($input['eventDate'])) {
            $parts[] = 'Event date: ' . $input['eventDate'];
        }
        $dietary = [$result['vegetarianGuests'] . ' vegetarian'];
        if (($result['veganGuests'] ?? 0) > 0) {
            $dietary[] = $result['veganGuests'] . ' vegan';
        }
        if (($result['glutenFreeGuests'] ?? 0) > 0) {
            $dietary[] = $result['glutenFreeGuests'] . ' gluten-free';
        }
        if (($result['halalGuests'] ?? 0) > 0) {
            $dietary[] = $result['halalGuests'] . ' halal';
        }
        $dietary[] = $result['otherGuests'] . ' other';
        $parts[] = 'Guests: ' . (int)($input['guests'] ?? 0)
            . ' (' . implode(', ', $dietary) . ')';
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
        if (!empty($result['validUntil'])) {
            $parts[] = 'Estimate valid until: ' . $result['validUntil'];
        }
        $parts[] = 'This is an estimate from your website quote builder.';

        return implode("\n", $parts);
    }
}
