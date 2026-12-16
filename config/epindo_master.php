<?php

return [
    'enabled' => (bool) env('EPINDO_MASTER_ENABLED', false),
    'host' => env('EPINDO_MASTER_HOST', '192.168.1.121'),
    'port' => env('EPINDO_MASTER_PORT', '3306'),
    'database' => env('EPINDO_MASTER_DATABASE', 'project_epindo'),
    'username' => env('EPINDO_MASTER_USERNAME', ''),
    'password' => env('EPINDO_MASTER_PASSWORD', ''),
];
