<?php

declare(strict_types=1);

/**
 * OCS routes: /ocs/v2.php/apps/ncadmin_api/api/v1/...
 * OCS handlers live in ApiController. config.php and mail endpoints are admin-only;
 * status, me, confirm and app config are also open to group admins and delegated admins.
 */
return [
    // Web page Administration → Orbit (admins only, changes by the owner only)
    'routes' => [
        ['name' => 'policy#set',   'url' => '/policy', 'verb' => 'POST'],
        ['name' => 'policy#audit', 'url' => '/audit',  'verb' => 'GET'],
    ],
    'ocs' => [
        ['name' => 'api#status',             'url' => '/api/v1/status',            'verb' => 'GET'],
        ['name' => 'api#me',                 'url' => '/api/v1/me',                'verb' => 'GET'],
        ['name' => 'api#confirm',            'url' => '/api/v1/confirm',           'verb' => 'POST'],
        ['name' => 'api#getAppConfig',       'url' => '/api/v1/config/apps/{app}', 'verb' => 'GET'],
        ['name' => 'api#getSystemConfig',    'url' => '/api/v1/system',            'verb' => 'GET'],
        ['name' => 'api#setSystemConfig',    'url' => '/api/v1/system/{key}',      'verb' => 'PUT'],
        ['name' => 'api#deleteSystemConfig', 'url' => '/api/v1/system/{key}',      'verb' => 'DELETE'],
        ['name' => 'api#enableApp',          'url' => '/api/v1/apps/{app}/enable', 'verb' => 'POST'],
        ['name' => 'api#testMail',           'url' => '/api/v1/mail/test',         'verb' => 'POST'],
    ],
];
