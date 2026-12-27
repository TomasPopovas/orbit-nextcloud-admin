<?php

declare(strict_types=1);

namespace OCA\NcAdminApi\Settings;

use OCA\NcAdminApi\AppInfo\Application;
use OCA\NcAdminApi\Service\AccountsService;
use OCA\NcAdminApi\Service\PolicyService;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\AppFramework\Services\IInitialState;
use OCP\IL10N;
use OCP\IUserSession;
use OCP\Settings\ISettings;
use OCP\Util;

/** Administration → Orbit. Not delegatable on purpose: only real admins see the page. */
class Admin implements ISettings {

    public function __construct(
        private PolicyService $policy,
        private AccountsService $accounts,
        private IInitialState $initialState,
        private IUserSession $userSession,
        private IL10N $l,
    ) {
    }

    public function getForm(): TemplateResponse {
        $uid = $this->userSession->getUser()?->getUID() ?? '';
        $this->initialState->provideInitialState('state', [
            'me' => $uid,
            'canEdit' => $this->policy->isOwner($uid),
            'owners' => $this->policy->owners(),
            'accounts' => $this->accounts->all(),
            'audit' => $this->policy->auditEntries(),
            'groups' => $this->permissionGroups(),
            'text' => $this->texts(),
        ]);
        Util::addScript(Application::APP_ID, 'admin');
        Util::addStyle(Application::APP_ID, 'admin');
        return new TemplateResponse(Application::APP_ID, 'admin', ['version' => Application::VERSION], '');
    }

    public function getSection(): string {
        return 'orbit';
    }

    public function getPriority(): int {
        return 10;
    }

    /** Checkboxes of the custom mode, grouped as on the page. */
    private function permissionGroups(): array {
        $l = $this->l;
        return [
            ['title' => $l->t('Users'), 'items' => [
                'users.create' => $l->t('Create users'),
                'users.edit' => $l->t('Edit profile, send welcome e-mail'),
                'users.password' => $l->t('Set a new password'),
                'users.quota' => $l->t('Change quota'),
                'users.disable' => $l->t('Enable and disable'),
                'users.delete' => $l->t('Delete users'),
                'users.groups' => $l->t('Change group membership'),
                'users.subadmin' => $l->t('Appoint group admins'),
            ]],
            ['title' => $l->t('Groups and apps'), 'items' => [
                'groups.manage' => $l->t('Create, rename and delete groups'),
                'apps' => $l->t('Enable and disable apps'),
            ]],
            ['title' => $l->t('Settings'), 'items' => [
                'settings.basic' => $l->t('Basic settings'),
                'settings.sharing' => $l->t('Sharing'),
                'settings.federation' => $l->t('Federation'),
                'settings.security' => $l->t('Security'),
                'settings.theming' => $l->t('Theming'),
            ]],
            ['title' => $l->t('Server'), 'items' => [
                'config' => $l->t('config.php values'),
                'mail' => $l->t('Send a test e-mail'),
            ]],
        ];
    }

    /** Strings used by js/admin.js. */
    private function texts(): array {
        $l = $this->l;
        return [
            'full' => $l->t('Full access'),
            'readonly' => $l->t('Read-only'),
            'custom' => $l->t('Custom'),
            'owner' => $l->t('Owner'),
            'you' => $l->t('you'),
            'ownerHint' => $l->t('Always has full access'),
            'role.admin' => $l->t('Administrator'),
            'role.delegated' => $l->t('Delegated admin'),
            'role.settings' => $l->t('Delegated settings'),
            'role.groupadmin' => $l->t('Group admin'),
            'role.none' => $l->t('No admin rights any more'),
            'access' => $l->t('Access in Orbit'),
            'saved' => $l->t('Saved'),
            'saving' => $l->t('Saving …'),
            'failed' => $l->t('Could not save the change'),
            'auditEmpty' => $l->t('Nothing has been changed through Orbit yet'),
            'auditFailed' => $l->t('Could not load the log'),
            'denied' => $l->t('Denied'),
            'error' => $l->t('Error'),
            'done' => $l->t('Done'),
            'server' => $l->t('Server console'),
            'user.create' => $l->t('Create user'),
            'user.edit' => $l->t('Edit profile'),
            'user.password' => $l->t('Set password'),
            'user.quota' => $l->t('Set quota'),
            'user.welcome' => $l->t('Send welcome e-mail'),
            'user.enable' => $l->t('Enable user'),
            'user.disable' => $l->t('Disable user'),
            'user.delete' => $l->t('Delete user'),
            'user.wipe' => $l->t('Wipe devices'),
            'user.group.add' => $l->t('Add to group'),
            'user.group.remove' => $l->t('Remove from group'),
            'user.subadmin.add' => $l->t('Appoint group admin'),
            'user.subadmin.remove' => $l->t('Remove group admin'),
            'group.create' => $l->t('Create group'),
            'group.edit' => $l->t('Rename group'),
            'group.delete' => $l->t('Delete group'),
            'app.enable' => $l->t('Enable app'),
            'app.disable' => $l->t('Disable app'),
            'setting.set' => $l->t('Change setting'),
            'setting.reset' => $l->t('Reset setting'),
            'config.set' => $l->t('Change config.php value'),
            'config.delete' => $l->t('Remove config.php value'),
            'mail.test' => $l->t('Test e-mail'),
            'policy.set' => $l->t('Change access'),
            'owner.add' => $l->t('Add owner'),
            'owner.remove' => $l->t('Remove owner'),
        ];
    }
}
