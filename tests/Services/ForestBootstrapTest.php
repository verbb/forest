<?php

declare(strict_types=1);

use verbb\forest\Forest;

it('boots Forest', function() {
    expect(Forest::$plugin)->not->toBeNull();
});
