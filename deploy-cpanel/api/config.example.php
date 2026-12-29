<?php
// copiar como config.php en /api/ con los datos reales de mysql en cpanel

return [
    'app' => [
        'name' => 'Trace IC',
        'base_url' => 'https://trace.icontinental.edu.pe',
        'default_fallback_url' => 'https://icontinental.edu.pe',
        'timezone' => 'America/Lima',
        'secret_key' => 'CAMBIAR_CLAVE_SECRETA_EN_SERVIDOR',
    ],
    'db' => [
        'host' => 'localhost',
        'port' => 3306,
        'database' => 'icontinental_trace',
        'username' => 'icontinental_user',
        'password' => 'CAMBIAR_PASSWORD_MYSQL',
        'charset' => 'utf8mb4',
    ],
];
