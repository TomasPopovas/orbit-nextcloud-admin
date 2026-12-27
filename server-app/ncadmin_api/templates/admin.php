<?php

declare(strict_types=1);

/** @var \OCP\IL10N $l */
/** @var array $_ */
?>
<div id="orbit-admin" class="section">
	<h2 class="orbit-title"><?php p($l->t('Access in Orbit')); ?></h2>
	<p class="settings-hint">
		<?php p($l->t('Choose what each administrator can do in the Orbit mobile app. These rules apply to Orbit only: in the Nextcloud web interface everyone keeps the rights they have.')); ?>
	</p>

	<div id="orbit-no-owner" class="orbit-note orbit-note--warning" hidden>
		<strong><?php p($l->t('No owner yet, so the rules are not applied')); ?></strong>
		<p><?php p($l->t('The owner decides who can do what. Set the owner on the server, from the Nextcloud folder:')); ?></p>
		<code>sudo -u www-data php occ orbit:owner add <span id="orbit-no-owner-uid"></span></code>
	</div>
	<div id="orbit-readonly" class="orbit-note" hidden>
		<?php p($l->t('Only the owner can change access:')); ?> <strong id="orbit-owner-names"></strong>
	</div>

	<div id="orbit-accounts" class="orbit-accounts"></div>
	<p id="orbit-status" class="orbit-status" role="status" aria-live="polite"></p>
</div>

<div id="orbit-audit" class="section">
	<div class="orbit-audit__head">
		<h2><?php p($l->t('Changes made through Orbit')); ?></h2>
		<button type="button" id="orbit-audit-refresh"><?php p($l->t('Refresh')); ?></button>
	</div>
	<p class="settings-hint"><?php p($l->t('The latest 100 entries. Refused attempts are listed too.')); ?></p>
	<div class="orbit-table-wrap">
		<table class="orbit-table">
			<thead>
				<tr>
					<th scope="col"><?php p($l->t('Time')); ?></th>
					<th scope="col"><?php p($l->t('Who')); ?></th>
					<th scope="col"><?php p($l->t('Action')); ?></th>
					<th scope="col"><?php p($l->t('Details')); ?></th>
					<th scope="col"><?php p($l->t('Result')); ?></th>
				</tr>
			</thead>
			<tbody id="orbit-audit-body"></tbody>
		</table>
	</div>
	<p class="orbit-version">ncadmin_api <?php p($_['version']); ?></p>
</div>
