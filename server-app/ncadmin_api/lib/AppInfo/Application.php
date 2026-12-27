<?php

declare(strict_types=1);

namespace OCA\NcAdminApi\AppInfo;

use OCA\NcAdminApi\Middleware\OrbitPolicyMiddleware;
use OCP\AppFramework\App;
use OCP\AppFramework\Bootstrap\IBootContext;
use OCP\AppFramework\Bootstrap\IBootstrap;
use OCP\AppFramework\Bootstrap\IRegistrationContext;

class Application extends App implements IBootstrap {
    public const APP_ID = 'ncadmin_api';
    public const VERSION = '0.3.0';

    public function __construct(array $urlParams = []) {
        parent::__construct(self::APP_ID, $urlParams);
    }

    public function register(IRegistrationContext $context): void {
        // Global: the rules also cover Provisioning API calls made by the Orbit app.
        $context->registerMiddleware(OrbitPolicyMiddleware::class, true);
    }

    public function boot(IBootContext $context): void {
    }
}
