/**
 * Administration → Orbit. Plain JS, no build step.
 */
(function () {
	'use strict'

	const APP = 'ncadmin_api'
	const MODES = ['full', 'readonly', 'custom']

	function start() {
		const input = document.getElementById('initial-state-' + APP + '-state')
		const root = document.getElementById('orbit-admin')
		if (!input || !root) {
			return
		}
		const state = JSON.parse(new TextDecoder().decode(Uint8Array.from(atob(input.value), (c) => c.charCodeAt(0))))
		const text = state.text
		const status = document.getElementById('orbit-status')

		/** Small DOM helper: text always goes through textContent. */
		function el(tag, props = {}, ...children) {
			const node = document.createElement(tag)
			for (const [key, value] of Object.entries(props)) {
				if (key === 'class') {
					node.className = value
				} else if (key === 'text') {
					node.textContent = value
				} else if (key in node) {
					node[key] = value
				} else {
					node.setAttribute(key, value)
				}
			}
			node.append(...children)
			return node
		}

		async function request(method, path, body) {
			const response = await fetch(OC.generateUrl('/apps/' + APP + path), {
				method,
				headers: {
					requesttoken: OC.requestToken,
					Accept: 'application/json',
					'Content-Type': 'application/json',
				},
				body: body === undefined ? undefined : JSON.stringify(body),
			})
			const data = await response.json().catch(() => ({}))
			if (!response.ok) {
				throw new Error(data.message || 'HTTP ' + response.status)
			}
			return data
		}

		function say(message, isError = false) {
			status.textContent = message
			status.classList.toggle('orbit-status--error', isError)
		}

		// ---- Accounts ----

		function accountCard(account, index) {
			const id = 'orbit-account-' + index
			let saved = { mode: account.mode, perms: [...account.perms] }
			let queue = Promise.resolve()

			const roles = account.roles.map((r) => r === 'groupadmin' && account.groups.length
				? text['role.groupadmin'] + ': ' + account.groups.join(', ')
				: text['role.' + r])
			const name = el('div', { class: 'orbit-account__name', text: account.name || account.uid })
			if (account.uid === state.me) {
				name.append(el('span', { class: 'orbit-account__you', text: ' (' + text.you + ')' }))
			}
			const head = el('div', { class: 'orbit-account__head' },
				el('img', { class: 'orbit-account__avatar', src: OC.generateUrl('/avatar/{user}/64', { user: account.uid }), alt: '' }),
				el('div', { class: 'orbit-account__who' },
					name,
					el('div', { class: 'orbit-account__roles', text: [account.uid, ...(roles.length ? roles : [text['role.none']])].join(' · ') }),
				),
			)
			const card = el('div', { class: 'orbit-account' }, head)

			if (account.owner) {
				head.append(el('span', { class: 'orbit-badge', text: text.owner, title: text.ownerHint }))
				return card
			}

			const radios = {}
			const boxes = {}
			const switcher = el('div', { class: 'orbit-modes', role: 'radiogroup', 'aria-label': text.access + ': ' + (account.name || account.uid) })
			for (const mode of MODES) {
				const radio = el('input', { type: 'radio', name: id, id: id + '-' + mode, value: mode, disabled: !state.canEdit })
				radio.addEventListener('change', save)
				radios[mode] = radio
				switcher.append(radio, el('label', { htmlFor: id + '-' + mode, text: text[mode] }))
			}
			head.append(switcher)

			const perms = el('div', { class: 'orbit-perms' })
			for (const group of state.groups) {
				const set = el('fieldset', { class: 'orbit-perms__group' }, el('legend', { text: group.title }))
				for (const [perm, label] of Object.entries(group.items)) {
					const box = el('input', { type: 'checkbox', class: 'orbit-check', id: id + '-' + perm, disabled: !state.canEdit })
					box.addEventListener('change', save)
					boxes[perm] = box
					set.append(el('label', { class: 'orbit-perm', htmlFor: id + '-' + perm }, box, el('span', { text: label })))
				}
				perms.append(set)
			}
			card.append(perms)

			function show(policy) {
				for (const mode of MODES) {
					radios[mode].checked = policy.mode === mode
				}
				for (const [perm, box] of Object.entries(boxes)) {
					box.checked = policy.perms.includes(perm)
				}
				perms.hidden = policy.mode !== 'custom'
			}

			function current() {
				return {
					mode: MODES.find((m) => radios[m].checked) || 'full',
					perms: Object.keys(boxes).filter((p) => boxes[p].checked),
				}
			}

			function save() {
				const next = current()
				perms.hidden = next.mode !== 'custom'
				say(text.saving)
				// One request after another, so the last click always wins.
				queue = queue.then(async () => {
					try {
						await request('POST', '/policy', { uid: account.uid, mode: next.mode, perms: next.perms })
						saved = next
						say(text.saved + ': ' + (account.name || account.uid))
						loadAudit()
					} catch (e) {
						show(saved)
						say(text.failed + ': ' + e.message, true)
					}
				})
			}

			show(saved)
			return card
		}

		// ---- Log ----

		function renderAudit(entries) {
			const body = document.getElementById('orbit-audit-body')
			body.replaceChildren()
			if (!entries.length) {
				body.append(el('tr', {}, el('td', { colSpan: 5, class: 'orbit-table__empty', text: text.auditEmpty })))
				return
			}
			const names = Object.fromEntries(state.accounts.map((a) => [a.uid, a.name]))
			const time = new Intl.DateTimeFormat(document.documentElement.lang || undefined, { dateStyle: 'medium', timeStyle: 'short' })
			for (const e of entries) {
				const denied = !e.ok && e.note === 'denied'
				const result = e.ok ? text.done : (denied ? text.denied : text.error)
				const details = policyDetails(e)
				body.append(el('tr', {},
					el('td', { class: 'orbit-table__time', text: time.format(new Date(e.t * 1000)) }),
					el('td', { text: e.user === 'occ' ? text.server : (names[e.user] || e.user), title: e.user }),
					el('td', { text: text[e.action] || e.action }),
					el('td', { class: 'orbit-table__target', text: details.text, title: details.title }),
					el('td', {}, el('span', {
						class: 'orbit-result orbit-result--' + (e.ok ? 'ok' : 'bad'),
						text: result,
						title: !e.ok && !denied ? e.note : '',
					})),
				))
			}
		}

		/** "anna = readonly" becomes "anna: Read-only"; granted rights go to the tooltip. */
		function policyDetails(entry) {
			if (entry.action !== 'policy.set') {
				return { text: entry.target, title: '' }
			}
			const at = entry.target.lastIndexOf(' = ')
			const mode = entry.target.slice(at + 3)
			const labels = Object.assign({}, ...state.groups.map((g) => g.items))
			const perms = entry.note ? entry.note.split(', ').map((p) => labels[p] || p).join(', ') : ''
			return { text: entry.target.slice(0, at) + ': ' + (text[mode] || mode), title: perms }
		}

		async function loadAudit() {
			try {
				renderAudit((await request('GET', '/audit')).audit)
			} catch (e) {
				say(text.auditFailed + ': ' + e.message, true)
			}
		}

		// ---- Page ----

		if (!state.owners.length) {
			document.getElementById('orbit-no-owner').hidden = false
			document.getElementById('orbit-no-owner-uid').textContent = /^[\w.@-]+$/.test(state.me)
				? state.me
				: "'" + state.me.replace(/'/g, "'\\''") + "'"
		} else if (!state.canEdit) {
			document.getElementById('orbit-readonly').hidden = false
			document.getElementById('orbit-owner-names').textContent = state.owners.join(', ')
		}
		document.getElementById('orbit-accounts').append(...state.accounts.map(accountCard))
		document.getElementById('orbit-audit-refresh').addEventListener('click', loadAudit)
		renderAudit(state.audit)
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', start)
	} else {
		start()
	}
})()
