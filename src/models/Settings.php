<?php

namespace georgecstead\servingsquote\models;

use craft\base\Model;
use georgecstead\servingsquote\services\QuoteCalculator;

/**
 * Servings Quote settings, edited in Settings → Plugins → Servings Quote.
 *
 * Services/extras are stored as JSON so agencies can version them in project
 * config without a custom element type. They are validated on save.
 */
class Settings extends Model
{
    public string $businessName = '';
    public string $currencySymbol = '$';
    public string $whatsappNumber = '';
    public string $contactEmail = '';
    public int $leadTimeDays = 3;
    public int $maxGuests = 0;
    public float $depositPercent = 30.0;
    public float $taxPercent = 0.0;

    /** Travel fee: miles included free, price per extra mile (0 = off),
     *  and the furthest distance quoted automatically (0 = no cap). */
    public float $freeMiles = 0.0;
    public float $perMile = 0.0;
    public float $maxMiles = 0.0;

    /** Days an estimate stays valid in the enquiry summary (0 = hide). */
    public int $quoteValidityDays = 14;

    /** @var string JSON list of {id, name, pricePerGuest, minGuests, tiers?} */
    public string $servicesJson = '[{"id":"buffet","name":"Buffet service","pricePerGuest":18,"minGuests":20,"tiers":[{"minGuests":20,"pricePerGuest":18},{"minGuests":50,"pricePerGuest":16},{"minGuests":100,"pricePerGuest":14}]},{"id":"plated","name":"Plated dinner","pricePerGuest":32,"minGuests":10},{"id":"cake","name":"Celebration cake","pricePerGuest":6,"minGuests":8}]';

    /** @var string JSON list of {id, name, price, perGuest} */
    public string $extrasJson = '[{"id":"drinks","name":"Drinks package","price":5,"perGuest":true},{"id":"staff","name":"Serving staff","price":120,"perGuest":false},{"id":"delivery","name":"Delivery & setup","price":45,"perGuest":false}]';

    /** @var string One blackout date per line, YYYY-MM-DD */
    public string $blackoutDates = '';

    public function rules(): array
    {
        return [
            [['currencySymbol'], 'required'],
            [['leadTimeDays', 'maxGuests', 'quoteValidityDays'], 'integer', 'min' => 0],
            [['depositPercent', 'taxPercent'], 'number', 'min' => 0, 'max' => 100],
            [['freeMiles', 'perMile', 'maxMiles'], 'number', 'min' => 0],
            [['contactEmail'], 'email', 'skipOnEmpty' => true],
            [['servicesJson'], 'validateServicesJson'],
            [['extrasJson'], 'validateExtrasJson'],
            [['blackoutDates'], 'validateBlackoutDates'],
        ];
    }

    public function validateServicesJson(string $attribute): void
    {
        $decoded = json_decode($this->servicesJson, true);
        if (!is_array($decoded) || $decoded === []) {
            $this->addError($attribute, 'Services must be a non-empty JSON list.');
            return;
        }
        foreach ($decoded as $i => $service) {
            if (!is_array($service) || empty($service['id']) || empty($service['name'])
                || !isset($service['pricePerGuest']) || !is_numeric($service['pricePerGuest'])) {
                $this->addError($attribute, 'Service #' . ($i + 1) . ' needs id, name and numeric pricePerGuest.');
                continue;
            }
            $tierError = QuoteCalculator::validateTiers($service);
            if ($tierError !== null) {
                $this->addError($attribute, $tierError);
            }
        }
    }

    public function validateExtrasJson(string $attribute): void
    {
        if (trim($this->extrasJson) === '') {
            return;
        }
        $decoded = json_decode($this->extrasJson, true);
        if (!is_array($decoded)) {
            $this->addError($attribute, 'Extras must be a JSON list (or empty).');
            return;
        }
        foreach ($decoded as $i => $extra) {
            if (!is_array($extra) || empty($extra['id']) || empty($extra['name'])
                || !isset($extra['price']) || !is_numeric($extra['price'])) {
                $this->addError($attribute, 'Extra #' . ($i + 1) . ' needs id, name and numeric price.');
            }
        }
    }

    public function validateBlackoutDates(string $attribute): void
    {
        foreach ($this->blackoutDateList() as $date) {
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
                $this->addError($attribute, '"' . $date . '" is not a YYYY-MM-DD date.');
            }
        }
    }

    /** @return list<string> */
    public function blackoutDateList(): array
    {
        $lines = preg_split('/\R/', $this->blackoutDates) ?: [];
        return array_values(array_filter(array_map('trim', $lines)));
    }

    /** Config array consumed by QuoteCalculator and the frontend widget. */
    public function toConfig(): array
    {
        return [
            'businessName' => $this->businessName,
            'currencySymbol' => $this->currencySymbol,
            'whatsappNumber' => preg_replace('/[^0-9]/', '', $this->whatsappNumber),
            'contactEmail' => $this->contactEmail,
            'leadTimeDays' => $this->leadTimeDays,
            'maxGuests' => $this->maxGuests,
            'depositPercent' => $this->depositPercent,
            'taxPercent' => $this->taxPercent,
            'freeMiles' => $this->freeMiles,
            'perMile' => $this->perMile,
            'maxMiles' => $this->maxMiles,
            'quoteValidityDays' => $this->quoteValidityDays,
            'services' => json_decode($this->servicesJson, true) ?: [],
            'extras' => json_decode($this->extrasJson, true) ?: [],
            'blackoutDates' => $this->blackoutDateList(),
        ];
    }
}
