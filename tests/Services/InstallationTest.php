<?php

use verbb\forest\Forest;
use verbb\forest\models\Settings;

it('installs and enables the canonical Forest source', function() {
    $plugins = Craft::$app->getPlugins();
    expect(Craft::$app->getIsInstalled())->toBeTrue();
    expect($plugins->isPluginInstalled('forest'))->toBeTrue();
    expect($plugins->isPluginEnabled('forest'))->toBeTrue();
    expect($plugins->isPluginUpdatePending(Forest::$plugin))->toBeFalse();
    expect(realpath((new ReflectionClass(Forest::class))->getFileName()))->toBe(realpath(__DIR__ . '/../../src/Forest.php'));
});

it('loads the settings model and service', function() {
    expect(Forest::$plugin->getSettings())->toBeInstanceOf(Settings::class);
    expect(Forest::$plugin->getSettings()->collisionPolicy)->toBe('skip');
    expect(Forest::$plugin->getExtensions())->toBeInstanceOf(\verbb\forest\services\Extensions::class);
});
