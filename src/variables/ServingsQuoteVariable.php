<?php

namespace georgecstead\servingsquote\variables;

use Craft;
use georgecstead\servingsquote\assets\ServingsQuoteAsset;
use georgecstead\servingsquote\Plugin;
use georgecstead\servingsquote\services\QuoteCalculator;
use Twig\Markup;

class ServingsQuoteVariable
{
    /** Full plugin config (services, extras, rules) for custom templates. */
    public function config(): array
    {
        return Plugin::getInstance()->getSettings()->toConfig();
    }

    /**
     * Server-side quote calculation, same maths as the frontend widget.
     *
     * {{ craft.servingsQuote.calculate({serviceId: 'buffet', guests: 50,
     *    extraIds: ['drinks'], eventDate: '2026-12-31',
     *    vegetarianPercent: 20, veganPercent: 5, travelMiles: 12}) }}
     * Result includes referenceCode, validUntil, tierMinGuests, travelFee
     * and per-diet headcounts alongside the totals.
     */
    public function calculate(array $input): array
    {
        $input += ['today' => date('Y-m-d')];
        return QuoteCalculator::calculate($this->config(), $input);
    }

    /**
     * Render the quote builder widget. Options: heading, intro.
     *
     * {{ craft.servingsQuote.render() }}
     */
    public function render(array $options = []): Markup
    {
        $view = Craft::$app->getView();
        $view->registerAssetBundle(ServingsQuoteAsset::class);

        $html = $view->renderTemplate('servings-quote/widget', [
            'config' => $this->config(),
            'heading' => $options['heading'] ?? 'Get an instant estimate',
            'intro' => $options['intro'] ?? 'Choose a service and guest count. We will confirm availability and the final price before you book.',
            'today' => date('Y-m-d'),
        ]);

        return new Markup($html, Craft::$app->charset);
    }
}
