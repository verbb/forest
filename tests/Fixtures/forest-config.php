<?php
return [
    '*' => [
        'functions' => [
            'project_greeting' => fn($name = 'guest') => 'Hello ' . $name,
            'project_context' => ['callable' => fn(array $context) => $context['current'], 'options' => ['needs_context' => true]],
        ],
        'filters' => ['project_shout' => 'strtoupper'],
        'tests' => ['project_positive' => fn($value) => is_int($value) && $value > 0],
        'globals' => [
            'project_label' => 'base',
            'project_object' => (object)['label' => 'literal'],
            'project_callback' => fn() => throw new RuntimeException('Global factory must not run.'),
        ],
        'reservedNames' => ['function' => ['get']],
    ],
    'testing' => [
        'globals' => ['project_label' => 'testing'],
    ],
];
