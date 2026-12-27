<?php

declare(strict_types=1);

namespace OCA\NcAdminApi\Controller;

use OCA\NcAdminApi\AppInfo\Application;
use OCA\NcAdminApi\Service\PolicyService;
use OC\Installer;
use OCP\App\IAppManager;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\PasswordConfirmationRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\OCSController;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;
use OCP\IConfig;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\ISession;
use OCP\IUser;
use OCP\IUserSession;
use OCP\Mail\IMailer;
use OCP\Settings\IDelegatedSettings;
use OCP\Settings\IManager as ISettingsManager;
use Psr\Log\LoggerInterface;

/**
 * OCS API for the Orbit Android client.
 *
 * config.php and test-mail endpoints are admin-only: they carry no #[NoAdminRequired],
 * so the AppFramework security middleware rejects every non-admin caller.
 * status, me, confirm and getAppConfig are also open to accounts with limited admin
 * rights (group admins, delegated admins, delegated settings sections); each of them
 * checks those rights itself. Everything they allow is still enforced by Nextcloud's
 * own APIs (Provisioning API checks group-admin and delegation rights on every call).
 * CSRF is covered by the standard "OCS-APIRequest: true" header rule.
 */
class ApiController extends OCSController {

    /** Lifetime of a password confirmation in core (30 min + 15 s grace). */
    private const CONFIRM_TTL = 30 * 60;

    /**
     * Allow-listed config.php keys exposed to the client.
     * type: bool | int | string | array | secret (string, masked on read)
     */
    private const SYSTEM_KEYS = [
        // General
        'maintenance'                        => 'bool',
        'maintenance_window_start'           => 'int',
        'loglevel'                           => 'int',
        'log_rotate_size'                    => 'int',
        'trusted_domains'                    => 'array',
        'overwrite.cli.url'                  => 'string',
        'default_language'                   => 'string',
        'default_locale'                     => 'string',
        'default_phone_region'               => 'string',
        'defaultapp'                         => 'string',
        'skeletondirectory'                  => 'string',
        'templatedirectory'                  => 'string',
        'knowledgebaseenabled'               => 'bool',
        'allow_user_to_change_display_name'  => 'bool',
        'lost_password_link'                 => 'string',
        'has_internet_connection'            => 'bool',
        'updatechecker'                      => 'bool',
        'updater.release.channel'            => 'string',
        'upgrade.disable-web'                => 'bool',
        // Security
        'auth.bruteforce.protection.enabled' => 'bool',
        'ratelimit.protection.enabled'       => 'bool',
        'session_lifetime'                   => 'int',
        'remember_login_cookie_lifetime'     => 'int',
        'token_auth_enforced'                => 'bool',
        'auth.webauthn.enabled'              => 'bool',
        // Files
        'trashbin_retention_obligation'      => 'string',
        'versions_retention_obligation'      => 'string',
        'filelocking.enabled'                => 'bool',
        'enable_previews'                    => 'bool',
        'preview_max_x'                      => 'int',
        'preview_max_y'                      => 'int',
        // Mail
        'mail_smtpmode'                      => 'string',
        'mail_sendmailmode'                  => 'string',
        'mail_smtphost'                      => 'string',
        'mail_smtpport'                      => 'int',
        'mail_smtpsecure'                    => 'string',
        'mail_smtpauth'                      => 'bool',
        'mail_smtpname'                      => 'string',
        'mail_smtppassword'                  => 'secret',
        'mail_from_address'                  => 'string',
        'mail_domain'                        => 'string',
        'mail_smtpdebug'                     => 'bool',
        'mail_smtptimeout'                   => 'int',
    ];

    /**
     * Keys whose change can cut the mobile client off the server.
     * They are readable through the API but can only be changed on the server (occ).
     *  - maintenance:     OCS API stops answering, so it cannot be switched back from the phone
     *  - trusted_domains: dropping the domain the phone uses blocks every request
     */
    private const READ_ONLY_KEYS = [
        'maintenance'     => 'occ maintenance:mode --on|--off',
        'trusted_domains' => 'occ config:system:set trusted_domains <N> --value=<domain>',
    ];

    public function __construct(
        string $appName,
        IRequest $request,
        private ISession $session,
        private IConfig $config,
        private IAppConfig $appConfig,
        private ITimeFactory $timeFactory,
        private IUserSession $userSession,
        private IMailer $mailer,
        private IGroupManager $groupManager,
        private ISettingsManager $settingsManager,
        private PolicyService $policy,
        private IAppManager $appManager,
        private Installer $installer,
        private LoggerInterface $logger,
    ) {
        parent::__construct($appName, $request);
    }

    /**
     * GET /api/v1/status — companion version and confirmation state.
     * Open to every signed-in account; config.php keys are listed for admins only.
     */
    #[NoAdminRequired]
    public function status(): DataResponse {
        $isAdmin = $this->isAdmin();
        $last = (int)$this->session->get('last-password-confirm');
        $now = $this->timeFactory->getTime();
        return new DataResponse([
            'app'            => Application::APP_ID,
            'version'        => Application::VERSION,
            'nextcloud'      => $this->config->getSystemValueString('version', ''),
            'user'           => $this->userSession->getUser()?->getUID(),
            'confirmed'      => $last > 0 && ($now - $last) < self::CONFIRM_TTL,
            'confirmedUntil' => $last > 0 ? $last + self::CONFIRM_TTL : 0,
            'systemKeys'     => $isAdmin ? array_keys(self::SYSTEM_KEYS) : [],
            'readOnlyKeys'   => $isAdmin ? array_keys(self::READ_ONLY_KEYS) : [],
        ]);
    }

    /**
     * GET /api/v1/me — administration rights of the calling account.
     *
     * isDelegatedAdmin: user management is delegated (Administration privileges → Users);
     * subadminGroups:   groups the account administers;
     * authorizedAppConfig: app config keys (exact names or /regex/) of delegated settings
     *                      sections — the same rules the Provisioning API uses on write;
     * policy: Orbit access rules of the account (mode, granted permissions, owners).
     *         They are enforced by OrbitPolicyMiddleware; the app uses them to hide actions.
     */
    #[NoAdminRequired]
    public function me(): DataResponse {
        $user = $this->userSession->getUser();
        if ($user === null) {
            return new DataResponse([], Http::STATUS_UNAUTHORIZED);
        }
        $isAdmin = $this->groupManager->isAdmin($user->getUID());
        return new DataResponse([
            'user'                => $user->getUID(),
            'isAdmin'             => $isAdmin,
            'isDelegatedAdmin'    => !$isAdmin && $this->groupManager->isDelegatedAdmin($user->getUID()),
            'subadminGroups'      => $this->subadminGroups($user),
            'authorizedAppConfig' => $isAdmin ? new \stdClass() : (object)$this->authorizedAppConfig($user),
            'policy'              => $this->policy->effectiveFor($user->getUID()),
        ]);
    }

    /**
     * POST /api/v1/confirm — mark the current session as password-confirmed.
     *
     * Core's PasswordConfirmationMiddleware only looks at the
     * `last-password-confirm` session value; an app-password login never sets it.
     * The caller is already authenticated and must hold admin rights: admin, delegated
     * admin, group admin or a delegated settings section. Granting the confirmation to
     * this very session is equivalent to what the same person gets in the browser after
     * typing the password again; what they may change is still checked by Nextcloud.
     */
    #[NoAdminRequired]
    public function confirm(): DataResponse {
        $user = $this->userSession->getUser();
        if ($user === null || !$this->hasAdminRights($user)) {
            return new DataResponse(['message' => 'No administration rights'], Http::STATUS_FORBIDDEN);
        }
        $now = $this->timeFactory->getTime();
        $this->session->set('last-password-confirm', $now);
        return new DataResponse([
            'confirmed'      => true,
            'confirmedUntil' => $now + self::CONFIRM_TTL,
        ]);
    }

    /**
     * GET /api/v1/config/apps/{app} — app config values of one app in a single call.
     * Admins get every value; other accounts only the keys of their delegated settings sections.
     */
    #[NoAdminRequired]
    public function getAppConfig(string $app): DataResponse {
        if (!preg_match('/^[a-z0-9_]+$/', $app)) {
            return new DataResponse(['message' => 'Invalid app id'], Http::STATUS_BAD_REQUEST);
        }
        $user = $this->userSession->getUser();
        if ($user === null) {
            return new DataResponse([], Http::STATUS_UNAUTHORIZED);
        }
        $values = $this->appConfig->getAllValues($app);
        if (!$this->groupManager->isAdmin($user->getUID())) {
            $rules = $this->authorizedAppConfig($user)[$app] ?? [];
            if ($rules === []) {
                return new DataResponse(['message' => 'No access to this app config'], Http::STATUS_FORBIDDEN);
            }
            $values = array_filter(
                $values,
                fn ($key) => $this->keyMatches((string)$key, $rules),
                ARRAY_FILTER_USE_KEY,
            );
        }
        return new DataResponse(['app' => $app, 'values' => (object)$values]);
    }

    /**
     * GET /api/v1/system — allow-listed config.php values with their types.
     */
    public function getSystemConfig(): DataResponse {
        $out = [];
        foreach (self::SYSTEM_KEYS as $key => $type) {
            $raw = $this->config->getSystemValue($key, null);
            $out[$key] = [
                'type'     => $type,
                'set'      => $raw !== null,
                'readOnly' => isset(self::READ_ONLY_KEYS[$key]),
                'value' => $type === 'secret' ? ($raw ? '********' : '') : $raw,
            ];
        }
        return new DataResponse(['keys' => $out]);
    }

    /**
     * PUT /api/v1/system/{key} — set one allow-listed config.php value.
     * The value is always sent as a string and converted according to the key type;
     * arrays are JSON-encoded strings.
     */
    public function setSystemConfig(string $key, string $value): DataResponse {
        if (!isset(self::SYSTEM_KEYS[$key])) {
            return new DataResponse(['message' => 'Key is not allowed'], Http::STATUS_FORBIDDEN);
        }
        if ($denied = $this->readOnlyResponse($key)) {
            return $denied;
        }
        $type = self::SYSTEM_KEYS[$key];
        try {
            $typed = $this->convert($type, $value);
        } catch (\InvalidArgumentException $e) {
            return new DataResponse(['message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
        }
        $this->config->setSystemValue($key, $typed);
        return new DataResponse(['key' => $key, 'value' => $type === 'secret' ? '********' : $typed]);
    }

    /**
     * DELETE /api/v1/system/{key} — remove the key so the built-in default applies again.
     */
    public function deleteSystemConfig(string $key): DataResponse {
        if (!isset(self::SYSTEM_KEYS[$key])) {
            return new DataResponse(['message' => 'Key is not allowed'], Http::STATUS_FORBIDDEN);
        }
        if ($denied = $this->readOnlyResponse($key)) {
            return $denied;
        }
        $this->config->deleteSystemValue($key);
        return new DataResponse(['key' => $key, 'deleted' => true]);
    }

    /**
     * POST /api/v1/apps/{app}/enable — enable an app that is already on the server.
     *
     * The Provisioning API accepts only the account password for this call (strict password
     * confirmation, Nextcloud 33+), so it always fails with an app password, while disabling
     * works. The steps are the same as in Apps in the web interface: compatibility check,
     * database migrations, enable. Nothing is downloaded: a missing app is refused.
     */
    #[PasswordConfirmationRequired]
    public function enableApp(string $app): DataResponse {
        if ($app === '' || $this->appManager->cleanAppId($app) !== $app || !$this->installer->isDownloaded($app)) {
            return new DataResponse(['message' => 'The app is not on the server'], Http::STATUS_BAD_REQUEST);
        }
        try {
            $this->installer->installApp($app);
            $this->appManager->enableApp($app);
        } catch (\Throwable $e) {
            $this->logger->error('Could not enable app ' . $app, ['app' => Application::APP_ID, 'exception' => $e]);
            return new DataResponse(['message' => $e->getMessage()], Http::STATUS_INTERNAL_SERVER_ERROR);
        }
        return new DataResponse(['app' => $app, 'enabled' => true]);
    }

    /**
     * POST /api/v1/mail/test — send a test message to the calling admin's e-mail address.
     */
    public function testMail(): DataResponse {
        $user = $this->userSession->getUser();
        $email = $user?->getEMailAddress();
        if ($user === null || empty($email)) {
            return new DataResponse(['message' => 'Set an e-mail address for your account first'], Http::STATUS_BAD_REQUEST);
        }
        if (!$this->mailer->validateMailAddress($email)) {
            return new DataResponse(['message' => 'Invalid e-mail address on the admin account'], Http::STATUS_BAD_REQUEST);
        }
        try {
            $template = $this->mailer->createEMailTemplate('ncadmin_api.TestEmail', []);
            $template->setSubject('Nextcloud test e-mail (Orbit)');
            $template->addHeader();
            $template->addHeading('Test e-mail');
            $template->addBodyText('If you received this e-mail, the mail server settings of your Nextcloud instance are correct.');
            $template->addFooter();

            $message = $this->mailer->createMessage();
            $message->setTo([$email => $user->getDisplayName()]);
            $message->useTemplate($template);
            $errors = $this->mailer->send($message);
            if (!empty($errors)) {
                return new DataResponse(['message' => 'Mailer reported failures for: ' . implode(', ', $errors)], Http::STATUS_INTERNAL_SERVER_ERROR);
            }
        } catch (\Throwable $e) {
            return new DataResponse(['message' => $e->getMessage()], Http::STATUS_INTERNAL_SERVER_ERROR);
        }
        return new DataResponse(['sent' => true, 'to' => $email]);
    }

    private function isAdmin(): bool {
        $user = $this->userSession->getUser();
        return $user !== null && $this->groupManager->isAdmin($user->getUID());
    }

    /** Admin, delegated admin, group admin or at least one delegated settings section. */
    private function hasAdminRights(IUser $user): bool {
        $uid = $user->getUID();
        return $this->groupManager->isAdmin($uid)
            || $this->groupManager->isDelegatedAdmin($uid)
            || $this->groupManager->getSubAdmin()->isSubAdmin($user)
            || $this->authorizedAppConfig($user) !== [];
    }

    /** @return list<string> */
    private function subadminGroups(IUser $user): array {
        return array_values(array_map(
            fn ($group) => $group->getGID(),
            $this->groupManager->getSubAdmin()->getSubAdminsGroups($user),
        ));
    }

    /**
     * App config keys the account may change through delegated settings sections,
     * as app => list of exact key names or /regex/ — the rules of
     * IDelegatedSettings::getAuthorizedAppConfig().
     *
     * @return array<string, list<string>>
     */
    private function authorizedAppConfig(IUser $user): array {
        $out = [];
        foreach ($this->settingsManager->getAllAllowedAdminSettings($user) as $setting) {
            if (!($setting instanceof IDelegatedSettings)) {
                continue;
            }
            foreach ($setting->getAuthorizedAppConfig() as $app => $rules) {
                $out[$app] = array_values(array_unique(array_merge($out[$app] ?? [], (array)$rules)));
            }
        }
        return $out;
    }

    /** Same matching as the Provisioning API: exact name or a /regex/. */
    private function keyMatches(string $key, array $rules): bool {
        foreach ($rules as $rule) {
            if ($rule === $key || (str_starts_with($rule, '/') && @preg_match($rule, $key) === 1)) {
                return true;
            }
        }
        return false;
    }

    /** 403 for keys that may only be changed on the server, null otherwise. */
    private function readOnlyResponse(string $key): ?DataResponse {
        if (!isset(self::READ_ONLY_KEYS[$key])) {
            return null;
        }
        return new DataResponse([
            'message'  => "'$key' can only be changed on the server: " . self::READ_ONLY_KEYS[$key],
            'readOnly' => true,
        ], Http::STATUS_FORBIDDEN);
    }

    /** @return bool|int|string|array */
    private function convert(string $type, string $value): mixed {
        return match ($type) {
            'bool' => in_array(strtolower(trim($value)), ['1', 'true', 'yes', 'on'], true),
            'int' => (function () use ($value) {
                if (!is_numeric($value)) {
                    throw new \InvalidArgumentException('Integer expected');
                }
                return (int)$value;
            })(),
            'array' => (function () use ($value) {
                $decoded = json_decode($value, true);
                if (!is_array($decoded)) {
                    throw new \InvalidArgumentException('JSON array expected');
                }
                return $decoded;
            })(),
            default => $value,
        };
    }
}
