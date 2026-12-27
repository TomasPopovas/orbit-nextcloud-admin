<?php

declare(strict_types=1);

namespace OCA\NcAdminApi\Middleware;

use OCA\NcAdminApi\AppInfo\Application;
use OCA\NcAdminApi\Controller\ApiController;
use OCA\NcAdminApi\Service\PolicyService;
use OCP\AppFramework\Http\Response;
use OCP\AppFramework\Middleware;
use OCP\AppFramework\OCS\OCSForbiddenException;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * Applies the Orbit access rules to write calls that come from the Orbit app.
 *
 * Registered as a global middleware, so it also sees the Provisioning API controllers.
 * Only requests with the Orbit User-Agent are checked: in the Nextcloud web interface
 * (and in other clients) admins keep the rights Nextcloud gives them.
 * Read calls are never blocked. Every write call from Orbit lands in the audit log.
 */
class OrbitPolicyMiddleware extends Middleware {

    private const UA_PREFIX = 'Orbit-Android/';

    /** Namespace of the Provisioning API controllers (/ocs/v2.php/cloud/...). */
    private const PROVISIONING = 'OCA\\Provisioning_API\\Controller\\';

    /** Audit note of a refused call; the web page shows it as "Denied". */
    public const DENIED = 'denied';

    /** @var array{action: string, target: string}|null */
    private ?array $pending = null;

    public function __construct(
        private IRequest $request,
        private IUserSession $userSession,
        private PolicyService $policy,
        private IGroupManager $groupManager,
    ) {
    }

    public function beforeController($controller, $methodName): void {
        $this->pending = null;
        $this->protectOwnConfig($controller, $methodName);
        $action = $this->resolve($controller, $methodName);
        if ($action === null) {
            return;
        }
        $user = $this->userSession->getUser();
        if ($user === null) {
            return;
        }
        [$permission, $label, $target] = $action;
        $uid = $user->getUID();
        foreach ([$permission, ...$this->extraPermissions($label, $uid)] as $needed) {
            if (!$this->policy->allows($uid, $needed)) {
                $this->policy->audit($uid, $label, $target, false, self::DENIED);
                throw new OCSForbiddenException('Not allowed by the Orbit access rules of this server (' . $needed . ')');
            }
        }
        $this->pending = ['action' => $label, 'target' => $target];
    }

    public function afterController($controller, $methodName, Response $response): Response {
        if ($this->pending !== null) {
            $user = $this->userSession->getUser();
            $ok = $response->getStatus() < 400;
            if ($user !== null) {
                $this->policy->audit($user->getUID(), $this->pending['action'], $this->pending['target'], $ok, $ok ? '' : 'HTTP ' . $response->getStatus());
            }
            $this->pending = null;
        }
        return $response;
    }

    public function afterException($controller, $methodName, \Exception $exception): Response {
        if ($this->pending !== null) {
            $user = $this->userSession->getUser();
            if ($user !== null) {
                $this->policy->audit($user->getUID(), $this->pending['action'], $this->pending['target'], false, mb_substr($exception->getMessage(), 0, 160));
            }
            $this->pending = null;
        }
        throw $exception;
    }

    /**
     * Permission, audit label and target of a write call; null for calls that are not checked.
     *
     * @return array{0: string, 1: string, 2: string}|null
     */
    private function resolve(object $controller, string $method): ?array {
        $class = get_class($controller);
        $p = fn (string $name) => (string)$this->request->getParam($name, '');

        if ($controller instanceof ApiController) {
            // The companion API is used by Orbit only, so it is checked whatever the User-Agent.
            return match ($method) {
                'setSystemConfig' => ['config', 'config.set', $p('key')],
                'deleteSystemConfig' => ['config', 'config.delete', $p('key')],
                'enableApp' => ['apps', 'app.enable', $p('app')],
                'testMail' => ['mail', 'mail.test', ''],
                default => null,
            };
        }

        if (!str_starts_with($class, self::PROVISIONING) || !$this->isOrbit()) {
            return null;
        }
        $short = substr($class, strlen(self::PROVISIONING));
        $user = $p('userId');
        $group = $p('groupid');

        return match ($short . '::' . $method) {
            'UsersController::addUser' => ['users.create', 'user.create', $p('userid')],
            'UsersController::editUser' => match ($p('key')) {
                'password' => ['users.password', 'user.password', $user],
                'quota' => ['users.quota', 'user.quota', $user . ' = ' . $p('value')],
                default => ['users.edit', 'user.edit', $user . ' · ' . $p('key')],
            },
            'UsersController::editUserMultiValue' => ['users.edit', 'user.edit', $user . ' · ' . $p('collectionName')],
            'UsersController::resendWelcomeMessage' => ['users.edit', 'user.welcome', $user],
            'UsersController::enableUser' => ['users.disable', 'user.enable', $user],
            'UsersController::disableUser' => ['users.disable', 'user.disable', $user],
            'UsersController::deleteUser' => ['users.delete', 'user.delete', $user],
            'UsersController::wipeUserDevices' => ['users.delete', 'user.wipe', $user],
            'UsersController::addToGroup' => ['users.groups', 'user.group.add', $user . ' → ' . $group],
            'UsersController::removeFromGroup' => ['users.groups', 'user.group.remove', $user . ' ← ' . $group],
            'UsersController::addSubAdmin' => ['users.subadmin', 'user.subadmin.add', $user . ' → ' . $group],
            'UsersController::removeSubAdmin' => ['users.subadmin', 'user.subadmin.remove', $user . ' ← ' . $group],
            'GroupsController::addGroup' => ['groups.manage', 'group.create', $group],
            'GroupsController::updateGroup' => ['groups.manage', 'group.edit', $p('groupId')],
            'GroupsController::deleteGroup' => ['groups.manage', 'group.delete', $p('groupId')],
            'AppsController::enable' => ['apps', 'app.enable', $p('app')],
            'AppsController::disable' => ['apps', 'app.disable', $p('app')],
            'AppConfigController::setValue' => [
                $this->policy->settingsPermission($p('app'), $p('key')) ?? 'config',
                'setting.set', $p('app') . '/' . $p('key') . ' = ' . mb_substr($p('value'), 0, 60),
            ],
            'AppConfigController::deleteKey' => [
                $this->policy->settingsPermission($p('app'), $p('key')) ?? 'config',
                'setting.reset', $p('app') . '/' . $p('key'),
            ],
            default => null,
        };
    }

    /**
     * Rights a call needs on top of its main one: a new user can be created together with
     * a quota, groups and group admin rights, and switching the companion off would switch
     * the rules off as well.
     *
     * @return list<string>
     */
    private function extraPermissions(string $label, string $uid): array {
        if ($label === 'user.create') {
            $extra = [];
            if ((string)$this->request->getParam('quota', '') !== '') {
                $extra[] = 'users.quota';
            }
            if (!empty($this->request->getParam('subadmin', []))) {
                $extra[] = 'users.subadmin';
            }
            // Group admins have to pick one of their own groups, Nextcloud checks that itself.
            $allGroups = $this->groupManager->isAdmin($uid) || $this->groupManager->isDelegatedAdmin($uid);
            if ($allGroups && !empty($this->request->getParam('groups', []))) {
                $extra[] = 'users.groups';
            }
            return $extra;
        }
        if ($label === 'app.disable' && $this->request->getParam('app') === Application::APP_ID) {
            return ['companion.disable']; // not grantable: owners and full-access admins only
        }
        return [];
    }

    /**
     * Owners, rules and the log live in the app config of the companion. The generic app
     * config API must not change them for anybody, whatever client is used.
     */
    private function protectOwnConfig(object $controller, string $method): void {
        if (get_class($controller) === self::PROVISIONING . 'AppConfigController'
            && in_array($method, ['setValue', 'deleteKey'], true)
            && $this->request->getParam('app') === Application::APP_ID
            && str_starts_with((string)$this->request->getParam('key', ''), 'orbit_')) {
            throw new OCSForbiddenException('Orbit access rules are changed in Administration → Orbit or with occ orbit:owner');
        }
    }

    private function isOrbit(): bool {
        return str_starts_with((string)$this->request->getHeader('User-Agent'), self::UA_PREFIX);
    }
}
