<?php

declare(strict_types=1);

namespace OCA\NcAdminApi\Service;

use OCA\NcAdminApi\AppInfo\Application;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;

/**
 * Orbit access rules: who may do what through the Orbit app.
 *
 * - owners   (set with occ): only they edit the rules; while there is no owner nothing is enforced.
 * - policies: uid => {mode: full|readonly|custom, perms: [permission ids]}; no entry = full access.
 * - audit:    the latest changes made through Orbit.
 *
 * The rules apply to requests coming from the Orbit app only. In the Nextcloud web
 * interface every admin keeps the rights Nextcloud gives them.
 */
class PolicyService {

    public const MODE_FULL = 'full';
    public const MODE_READONLY = 'readonly';
    public const MODE_CUSTOM = 'custom';

    /** Permissions that can be granted in custom mode. */
    public const PERMISSIONS = [
        'users.create',
        'users.edit',
        'users.password',
        'users.quota',
        'users.disable',
        'users.delete',
        'users.groups',
        'users.subadmin',
        'groups.manage',
        'apps',
        'settings.basic',
        'settings.sharing',
        'settings.federation',
        'settings.security',
        'settings.theming',
        'config',
        'mail',
    ];

    private const KEY_OWNERS = 'orbit_owners';
    private const KEY_POLICIES = 'orbit_policies';
    private const KEY_AUDIT = 'orbit_audit';
    private const AUDIT_SIZE = 300;

    public function __construct(
        private IAppConfig $appConfig,
        private ITimeFactory $timeFactory,
    ) {
    }

    /** @return list<string> */
    public function owners(): array {
        return $this->readList(self::KEY_OWNERS, false);
    }

    public function isOwner(string $uid): bool {
        return in_array($uid, $this->owners(), true);
    }

    /** Rules are enforced only when at least one owner is set. */
    public function isEnforced(): bool {
        return $this->owners() !== [];
    }

    public function addOwner(string $uid): void {
        $owners = $this->owners();
        if (!in_array($uid, $owners, true)) {
            $owners[] = $uid;
        }
        $this->appConfig->setValueString(Application::APP_ID, self::KEY_OWNERS, json_encode(array_values($owners)));
    }

    public function removeOwner(string $uid): void {
        $owners = array_values(array_filter($this->owners(), fn ($o) => $o !== $uid));
        $this->appConfig->setValueString(Application::APP_ID, self::KEY_OWNERS, json_encode($owners));
    }

    /** @return array<string, array{mode: string, perms: list<string>}> */
    public function policies(): array {
        $raw = json_decode($this->appConfig->getValueString(Application::APP_ID, self::KEY_POLICIES, '{}', true), true);
        return is_array($raw) ? $raw : [];
    }

    /** @return array{mode: string, perms: list<string>} */
    public function policyFor(string $uid): array {
        $p = $this->policies()[$uid] ?? null;
        if (!is_array($p) || !in_array($p['mode'] ?? '', [self::MODE_READONLY, self::MODE_CUSTOM], true)) {
            return ['mode' => self::MODE_FULL, 'perms' => []];
        }
        return ['mode' => $p['mode'], 'perms' => array_values(array_intersect(self::PERMISSIONS, (array)($p['perms'] ?? [])))];
    }

    /** @param list<string> $perms */
    public function setPolicy(string $uid, string $mode, array $perms): void {
        $all = $this->policies();
        if ($mode === self::MODE_FULL) {
            unset($all[$uid]);
        } else {
            $all[$uid] = [
                'mode' => $mode === self::MODE_CUSTOM ? self::MODE_CUSTOM : self::MODE_READONLY,
                'perms' => $mode === self::MODE_CUSTOM ? array_values(array_intersect(self::PERMISSIONS, $perms)) : [],
            ];
        }
        $this->appConfig->setValueString(Application::APP_ID, self::KEY_POLICIES, json_encode((object)$all), true);
    }

    /** May this account do $permission through Orbit? */
    public function allows(string $uid, string $permission): bool {
        if (!$this->isEnforced() || $this->isOwner($uid)) {
            return true;
        }
        $p = $this->policyFor($uid);
        return match ($p['mode']) {
            self::MODE_FULL => true,
            self::MODE_CUSTOM => in_array($permission, $p['perms'], true),
            default => false,
        };
    }

    /** Effective rules for one account, as the app needs them. */
    public function effectiveFor(string $uid): array {
        $enforced = $this->isEnforced();
        $owner = $this->isOwner($uid);
        $p = ($enforced && !$owner) ? $this->policyFor($uid) : ['mode' => self::MODE_FULL, 'perms' => []];
        return [
            'enforced' => $enforced,
            'owner' => $owner,
            'owners' => $this->owners(),
            'mode' => $p['mode'],
            'perms' => $p['perms'],
        ];
    }

    /** Settings section of an app config key, matching the sections of the Orbit app. */
    public function settingsPermission(string $app, string $key): ?string {
        return match (true) {
            $app === 'core' && str_starts_with($key, 'shareapi_') => 'settings.sharing',
            $app === 'files_sharing' => 'settings.federation',
            $app === 'password_policy',
            $app === 'core' && str_starts_with($key, 'twofactor_enforced') => 'settings.security',
            $app === 'theming' => 'settings.theming',
            in_array("$app/$key", [
                'files/default_quota', 'files/allow_unlimited_quota', 'core/backgroundjobs_mode',
                'settings/profile_enabled_by_default', 'core/lostpassword_link',
            ], true) => 'settings.basic',
            default => null,
        };
    }

    public function audit(string $uid, string $action, string $target, bool $ok, string $note = ''): void {
        $entries = $this->auditEntries(self::AUDIT_SIZE - 1);
        array_unshift($entries, [
            't' => $this->timeFactory->getTime(),
            'user' => $uid,
            'action' => $action,
            'target' => $target,
            'ok' => $ok,
            'note' => $note,
        ]);
        $this->appConfig->setValueString(Application::APP_ID, self::KEY_AUDIT, json_encode($entries), true);
    }

    /** @return list<array{t: int, user: string, action: string, target: string, ok: bool, note: string}> */
    public function auditEntries(int $limit = 100): array {
        $raw = json_decode($this->appConfig->getValueString(Application::APP_ID, self::KEY_AUDIT, '[]', true), true);
        return is_array($raw) ? array_slice($raw, 0, max(0, $limit)) : [];
    }

    /** @return list<string> */
    private function readList(string $key, bool $lazy): array {
        $raw = json_decode($this->appConfig->getValueString(Application::APP_ID, $key, '[]', $lazy), true);
        return is_array($raw) ? array_values(array_filter($raw, 'is_string')) : [];
    }
}
