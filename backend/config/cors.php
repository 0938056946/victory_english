<?php

return [
    'paths' => ['api/*', 'sanctum/csrf-cookie', 'login', 'register'], // Thêm login/register nếu bị lỗi
    'allowed_methods' => ['*'],
    'allowed_origins' => ['http://localhost:3000', 'http://127.0.0.1:3000'], // Đúng domain FE
    'allowed_headers' => ['*'],
    'exposed_headers' => [],
    'max_age' => 0,
    'supports_credentials' => true,
];
