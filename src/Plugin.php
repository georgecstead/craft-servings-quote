<?php

namespace georgecstead\servingsquote;

use Craft;
use craft\base\Model;
use craft\base\Plugin as BasePlugin;
use craft\events\RegisterTemplateRootsEvent;
use craft\web\twig\variables\CraftVariable;
use craft\web\View;
use georgecstead\servingsquote\models\Settings;
use georgecstead\servingsquote\variables\ServingsQuoteVariable;
use yii\base\Event;

/**
 * Servings Quote — servings-based quote builder for caterers, bakeries and
 * event services. Renders an accessible quote form from Twig, checks lead
 * time / blackout dates / capacity, splits deposit vs balance, and hands the
 * visitor a WhatsApp/email-ready enquiry summary. No data leaves the site:
 * the enquiry is sent by the visitor through their own WhatsApp/email app.
 */
class Plugin extends BasePlugin
{
    public string $schemaVersion = '1.0.0';
    public bool $hasCpSettings = true;
    public bool $hasCpSection = false;

    public static function config(): array
    {
        return ['components' => []];
    }

    public function init(): void
    {
        parent::init();

        // Site template root so the widget renders on the front end
        // (Craft only auto-registers the CP template root for plugins).
        Event::on(
            View::class,
            View::EVENT_REGISTER_SITE_TEMPLATE_ROOTS,
            function (RegisterTemplateRootsEvent $event): void {
                $event->roots['servings-quote'] = $this->getBasePath() . DIRECTORY_SEPARATOR . 'templates';
            }
        );

        Event::on(
            CraftVariable::class,
            CraftVariable::EVENT_INIT,
            static function (Event $event): void {
                /** @var CraftVariable $variable */
                $variable = $event->sender;
                $variable->set('servingsQuote', ServingsQuoteVariable::class);
            }
        );
    }

    protected function createSettingsModel(): ?Model
    {
        return new Settings();
    }

    protected function settingsHtml(): ?string
    {
        return Craft::$app->getView()->renderTemplate(
            'servings-quote/settings',
            ['settings' => $this->getSettings()]
        );
    }
}
