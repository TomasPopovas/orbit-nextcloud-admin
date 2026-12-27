<?php

declare(strict_types=1);

namespace OCA\NcAdminApi\Controller;

use OCA\NcAdminApi\Service\PolicyService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\DataResponse;
use OCP\IRequest;
use OCP\IUserManager;
use OCP\IUserSession;

/**
 * Backend of the web page Administration → Orbit.
 * Admin-only (no #[NoAdminRequired]) and protected by the CSRF check; rules are changed by owners only.
 */
class PolicyController extends Controller {

    public function __construct(
        string $appName,
        IRequest $request,
        private PolicyService $policy,
        private IUserManager $userManager,
        private IUserSession $userSession,
    ) {
        parent::__construct($appName, $request);
    }

    /** POST /policy — set the access mode of one account. */
    public function set(string $uid, string $mode, array $perms = []): DataResponse {
        $me = $this->userSession->getUser()?->getUID() ?? '';
        if (!$this->policy->isOwner($me)) {
            return new DataResponse(['message' => 'Only the owner can change access'], Http::STATUS_FORBIDDEN);
        }
        if (!in_array($mode, [PolicyService::MODE_FULL, PolicyService::MODE_READONLY, PolicyService::MODE_CUSTOM], true)) {
            return new DataResponse(['message' => 'Unknown mode'], Http::STATUS_BAD_REQUEST);
        }
        // Use the stored spelling of the user ID: rules are looked up by it.
        $target = $this->userManager->get($uid)?->getUID();
        if ($target === null) {
            return new DataResponse(['message' => 'User not found'], Http::STATUS_NOT_FOUND);
        }
        if ($this->policy->isOwner($target)) {
            return new DataResponse(['message' => 'An owner always has full access'], Http::STATUS_BAD_REQUEST);
        }
        $this->policy->setPolicy($target, $mode, array_values(array_filter($perms, 'is_string')));
        $saved = $this->policy->policyFor($target);
        $this->policy->audit($me, 'policy.set', $target . ' = ' . $saved['mode'], true, implode(', ', $saved['perms']));
        return new DataResponse(['uid' => $target] + $saved);
    }

    /** GET /audit — latest changes made through Orbit. */
    public function audit(): DataResponse {
        return new DataResponse(['audit' => $this->policy->auditEntries()]);
    }
}
