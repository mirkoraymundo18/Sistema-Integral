<?php

return [
    'enabled' => (bool) env('HOSTED_DEMO', false),
    'admin_password' => env('DEMO_ADMIN_PASSWORD'),
    'worker_password' => env('DEMO_WORKER_PASSWORD'),
];
