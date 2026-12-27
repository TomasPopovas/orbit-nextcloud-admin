<?php

declare(strict_types=1);

namespace OCA\NcAdminApi\Service;

use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;

/** Accounts that can sign in to Orbit: admins, delegated admins and group admins. */
class AccountsService {

    private const USERS_SETTINGS = 'OCA\\Settings\\Settings\\Admin\\Users';

    public function __construct(
        private IGroupManager $groupManager,
        private IUserManager $userManager,
        private IDBConnection $db,
        private PolicyService $policy,
    ) {
    }

    /**
     * @return list<array{uid: string, name: string, roles: list<string>, groups: list<string>, owner: bool, mode: string, perms: list<string>}>
     */
    public function all(): array {
        $out = [];
        $add = function (IUser $user, string $role) use (&$out): void {
            $uid = $user->getUID();
            $out[$uid] ??= ['uid' => $uid, 'name' => $user->getDisplayName(), 'roles' => [], 'groups' => []];
            if (!in_array($role, $out[$uid]['roles'], true)) {
                $out[$uid]['roles'][] = $role;
            }
        };

        foreach ($this->groupManager->get('admin')?->getUsers() ?? [] as $user) {
            $add($user, 'admin');
        }
        foreach ($this->delegatedGroups() as [$gid, $class]) {
            foreach ($this->groupManager->get($gid)?->getUsers() ?? [] as $user) {
                $add($user, $class === self::USERS_SETTINGS ? 'delegated' : 'settings');
            }
        }
        foreach ($this->groupManager->getSubAdmin()->getAllSubAdmins() as $row) {
            if (($row['user'] ?? null) instanceof IUser) {
                $add($row['user'], 'groupadmin');
                $out[$row['user']->getUID()]['groups'][] = $row['group']->getDisplayName();
            }
        }
        // Accounts that lost their role but still have a rule, so that the owner can see and clear it.
        foreach (array_keys($this->policy->policies()) as $uid) {
            $user = $this->userManager->get((string)$uid);
            if ($user !== null && !isset($out[$user->getUID()])) {
                $out[$user->getUID()] = ['uid' => $user->getUID(), 'name' => $user->getDisplayName(), 'roles' => [], 'groups' => []];
            }
        }

        $rows = [];
        foreach ($out as $row) {
            $uid = (string)$row['uid'];
            $rows[] = $row + ['owner' => $this->policy->isOwner($uid)] + $this->policy->policyFor($uid);
        }
        usort($rows, fn ($a, $b) => [!$a['owner'], mb_strtolower($a['name'])] <=> [!$b['owner'], mb_strtolower($b['name'])]);
        return $rows;
    }

    /** @return list<array{0: string, 1: string}> group id and delegated settings class */
    private function delegatedGroups(): array {
        $qb = $this->db->getQueryBuilder();
        $result = $qb->select('group_id', 'class')->from('authorized_groups')->executeQuery();
        $rows = [];
        while (($row = $result->fetch()) !== false) {
            $rows[] = [(string)$row['group_id'], (string)$row['class']];
        }
        $result->closeCursor();
        return $rows;
    }
}
