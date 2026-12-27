<?php

declare(strict_types=1);

namespace OCA\NcAdminApi\Command;

use OCA\NcAdminApi\Service\PolicyService;
use OCP\IUserManager;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * occ orbit:owner list|add|remove [uid]
 *
 * The owner edits the Orbit access rules (Administration → Orbit).
 * While no owner is set the rules are not enforced.
 */
class Owner extends Command {

    public function __construct(
        private PolicyService $policy,
        private IUserManager $userManager,
    ) {
        parent::__construct();
    }

    protected function configure(): void {
        $this->setName('orbit:owner')
            ->setDescription('List, add or remove owners of the Orbit access rules')
            ->addArgument('action', InputArgument::OPTIONAL, 'list, add or remove', 'list')
            ->addArgument('uid', InputArgument::OPTIONAL, 'User ID for add / remove');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int {
        $action = (string)$input->getArgument('action');
        $uid = (string)$input->getArgument('uid');

        if ($action === 'list') {
            $owners = $this->policy->owners();
            if ($owners === []) {
                $output->writeln('No owner set: Orbit access rules are not enforced.');
            } else {
                foreach ($owners as $o) {
                    $output->writeln($o);
                }
            }
            return 0;
        }
        if (!in_array($action, ['add', 'remove'], true) || $uid === '') {
            $output->writeln('<error>Usage: occ orbit:owner list|add|remove [uid]</error>');
            return 1;
        }
        if ($action === 'add') {
            if ($this->userManager->get($uid) === null) {
                $output->writeln("<error>User '$uid' does not exist</error>");
                return 1;
            }
            $this->policy->addOwner($uid);
            $this->policy->audit('occ', 'owner.add', $uid, true);
            $output->writeln("'$uid' is an owner of the Orbit access rules now.");
            return 0;
        }
        $this->policy->removeOwner($uid);
        $this->policy->audit('occ', 'owner.remove', $uid, true);
        $output->writeln("'$uid' is not an owner any more." . ($this->policy->owners() === [] ? ' No owners left: rules are not enforced.' : ''));
        return 0;
    }
}
