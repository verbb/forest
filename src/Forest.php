<?php
namespace verbb\forest;

use verbb\forest\base\PluginTrait;
use verbb\forest\models\Settings;
use verbb\forest\web\twig\Extension;
use verbb\forest\variables\ForestVariable;

use Craft;
use craft\base\Plugin;
use craft\events\CreateTwigEvent;
use craft\web\View;
use craft\web\twig\variables\CraftVariable;

use yii\base\Event;
use yii\web\NotFoundHttpException;

class Forest extends Plugin
{
    // Properties
    // =========================================================================

    public bool $hasCpSection = false;
    public bool $hasCpSettings = false;
    public string $schemaVersion = '1.0.0';


    // Traits
    // =========================================================================

    use PluginTrait;


    // Public Methods
    // =========================================================================

    public function init(): void
    {
        parent::init();

        self::$plugin = $this;

        $this->_registerVariables();
        $this->_registerTwigExtension();
    }

    public function getSettingsResponse(): mixed
    {
        // Craft's generic settings route can be requested even when hasCpSettings is false.
        throw new NotFoundHttpException('Forest has no control panel settings.');
    }


    // Protected Methods
    // =========================================================================

    protected function createSettingsModel(): Settings
    {
        return new Settings();
    }


    // Private Methods
    // =========================================================================

    private function _registerVariables(): void
    {
        Event::on(CraftVariable::class, CraftVariable::EVENT_INIT, function(Event $event) {
            if (Craft::$app->getPlugins()->getPlugin($this->handle) === $this) {
                $event->sender->set('forest', ForestVariable::class);
            }
        });
    }

    private function _registerTwigExtension(): void
    {
        // Each environment gets its own extension: ownership differs between CP and site templates.
        Event::on(View::class, View::EVENT_AFTER_CREATE_TWIG, function(CreateTwigEvent $event) {
            if (Craft::$app->getPlugins()->getPlugin($this->handle) === $this && !$event->twig->hasExtension(Extension::class)) {
                $event->twig->addExtension(new Extension($event->twig));
            }
        });
    }
}
