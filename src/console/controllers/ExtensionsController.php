<?php
namespace verbb\forest\console\controllers;

use verbb\forest\Forest;
use verbb\forest\enums\RegistrationStatus;
use verbb\forest\errors\InvalidArgumentException;
use verbb\forest\helpers\Dates;

use Craft;
use craft\console\Controller;
use craft\web\View;

use yii\console\ExitCode;
use yii\helpers\Console;

/**
 * Shows who owns each Forest name, so a clash with another plugin can be diagnosed without a control panel.
 */
class ExtensionsController extends Controller
{
    // Properties
    // =========================================================================

    public bool $all = false;
    public string $mode = View::TEMPLATE_MODE_SITE;

    public $defaultAction = 'index';


    // Public Methods
    // =========================================================================

    public function options($actionID): array
    {
        return [...parent::options($actionID), 'all', 'mode'];
    }

    /**
     * Lists Forest names that another extension owns. Use --all to include active names too, and
     * --mode=cp for control panel templates, as other extensions can differ between the two.
     */
    public function actionIndex(): int
    {
        $view = Craft::$app->getView();
        $view->setTemplateMode($this->mode);
        $rows = [];

        // Pages check a configured region only when they count business days, so check it fully here.
        try {
            Dates::checkBusinessOptions(Forest::$plugin->getSettings()->businessDays, true);
        } catch (InvalidArgumentException $exception) {
            $this->stderr('Forest businessDays: ' . $exception->getMessage() . PHP_EOL, Console::FG_RED);

            return ExitCode::CONFIG;
        }

        foreach (Forest::$plugin->getExtensions()->getDiagnostics($view->getTwig()) as $entry) {
            $active = $entry['status'] === RegistrationStatus::Active->value;

            if ($entry['status'] === RegistrationStatus::Native->value || ($active && !$this->all)) {
                continue;
            }

            $rows[] = [$entry['type'], $entry['name'], $entry['status'], $entry['owner'], $entry['provider'] ?? '', $entry['qualified'] ? "forest.{$entry['name']}()" : ''];
        }

        if (!$rows) {
            $this->stdout('Forest owns all of its names in this environment.' . PHP_EOL, Console::FG_GREEN);

            return ExitCode::OK;
        }

        $this->table(['Type', 'Name', 'Status', 'Owner', 'Provider', 'Qualified Form'], $rows);

        return ExitCode::OK;
    }
}
