<?php

require dirname(__DIR__).'/vendor/autoload.php';

foreach (['APP_ENV', 'DB_CONNECTION', 'DB_DATABASE', 'DB_URL', 'CACHE_STORE', 'QUEUE_CONNECTION', 'SESSION_DRIVER', 'MAIL_MAILER', 'MAIL_FROM_ADDRESS', 'SMS_ENABLED'] as $variable) {
    $_SERVER[$variable] = $_ENV[$variable];
}

foreach (['APP_CONFIG_CACHE', 'APP_ROUTES_CACHE', 'APP_EVENTS_CACHE'] as $variable) {
    $path = sys_get_temp_dir().'/nextgen-tests-'.getmypid().'-'.bin2hex(random_bytes(12)).'.php';
    putenv($variable.'='.$path);
    $_ENV[$variable] = $_SERVER[$variable] = $path;
}
