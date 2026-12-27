<?php

declare(strict_types=1);

namespace OCA\NcAdminApi\Settings;

use OCA\NcAdminApi\AppInfo\Application;
use OCP\IURLGenerator;
use OCP\Settings\IIconSection;

class AdminSection implements IIconSection {

    public function __construct(private IURLGenerator $url) {
    }

    public function getID(): string {
        return 'orbit';
    }

    public function getName(): string {
        return 'Orbit';
    }

    public function getPriority(): int {
        return 85;
    }

    public function getIcon(): string {
        return $this->url->imagePath(Application::APP_ID, 'app-dark.svg');
    }
}
