<?php

// Web smoke fixtures run in a child CLI process; initialise Craft as a web request.
return [
    'components' => [
        'request' => function() {
            $config = \craft\helpers\App::webRequestConfig();
            $config['isConsoleRequest'] = false;
            return Craft::createObject($config);
        },
    ],
];
