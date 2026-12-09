<?php
namespace verbb\forest\base;

use verbb\forest\Forest;
use verbb\forest\services\Extensions;

use verbb\base\LogTrait;
use verbb\base\helpers\Plugin;

trait PluginTrait
{
    // Static Properties
    // =========================================================================

    public static ?Forest $plugin = null;


    // Traits
    // =========================================================================

    use LogTrait;


    // Static Methods
    // =========================================================================

    public static function config(): array
    {
        Plugin::bootstrapPlugin('forest');

        return [
            'components' => [
                'extensions' => Extensions::class,
            ],
        ];
    }


    // Public Methods
    // =========================================================================

    public function getExtensions(): Extensions
    {
        return $this->get('extensions');
    }
}
