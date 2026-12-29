var __bfToggleOpts = Joomla.getOptions('com_breezingformsng.admin-toggle-published') || {};

// Warns on the site preview button that an unpublished form is not shown on the site.
function bfSyncSitePreviewHint(published) {
	const button = document.querySelector('joomla-toolbar-button[task="preview_site"] button');

	if (!button) {
		return;
	}

	if (published) {
		button.removeAttribute('title');
	} else {
		button.title = Joomla.Text._('COM_BREEZINGFORMSNG_SITE_PREVIEW_UNPUBLISHED');
	}
}

// In debug mode, a notice beside the published icon says that the form is not published.
function bfSyncNotPublishedNotice() {
	const notice = document.getElementById('bfFormNotPublishedNotice');
	const published = document.getElementById('bfFormPublishedToggle');
	const debug = document.getElementById('bfFormDebugToggle');

	if (notice && published && debug) {
		notice.hidden = !debug.classList.contains('active') || published.classList.contains('active');
	}
}

function bfSetToggleIcon(link, state, stateType) {
	var span = link.querySelector('span');

	// A button can bring its own icons, as the debug column of the forms list does.
	const ownIcon = state ? link.dataset.iconOn : link.dataset.iconOff;

	span.className = ownIcon || (stateType === 'debug'
		? (state ? 'fa-solid fa-bug' : 'fa-solid fa-bug text-muted')
		: (state ? 'icon-publish' : 'icon-unpublish'));
	link.classList.toggle('active', Boolean(state));

	if (stateType === 'debug') {
		const audit = document.getElementById('bf-form-audit');

		if (audit) {
			audit.hidden = !state;
		}
	}
	link.title = stateType === 'debug'
		? Joomla.Text._(state ? 'COM_BREEZINGFORMSNG_DEBUG_MODE_ENABLED' : 'COM_BREEZINGFORMSNG_DEBUG_MODE_DISABLED')
		: Joomla.Text._(state ? 'JPUBLISHED' : 'JUNPUBLISHED');

	if (stateType === 'published') {
		bfSyncSitePreviewHint(Boolean(state));
	}

	bfSyncNotPublishedNotice();

	if (link.hasAttribute('aria-pressed')) {
		link.setAttribute('aria-pressed', state ? 'true' : 'false');
		link.setAttribute('aria-label', link.title);
	}
}

function bfRequestFormState(id, task, state, stateType, link) {
	link.setAttribute('aria-busy', 'true');

	return fetch('index.php?option=com_breezingformsng&task=' + task + '&format=json', {
		method: 'POST',
		headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
		body: 'id=' + encodeURIComponent(id) + '&state=' + state + '&' + __bfToggleOpts.csrfToken + '=1'
	}).then(function (response) {
		if (!response.ok) {
			throw new Error('HTTP ' + response.status);
		}

		return response.json();
	}).then(function (data) {
		if (data && data.data) {
			data = typeof data.data === 'string' ? JSON.parse(data.data) : data.data;
		}

		if (data.Result !== 'OK') {
			throw new Error(data.Message || 'Invalid response');
		}

		bfSetToggleIcon(link, Number(data.State), stateType);
		if (stateType === 'published') {
			// The editor shows the publication of its form twice and saves it again with the options.
			document.querySelectorAll('.js-bf-form-state[data-state-type="published"][data-item-form-id="' + Number(id) + '"]')
				.forEach(function (other) {
					if (other !== link) {
						bfSetToggleIcon(other, Number(data.State), stateType);
					}
				});

			const field = document.getElementById('jf_published');

			if (field) {
				field.value = String(Number(data.State));
			}

			window.dispatchEvent(new CustomEvent('bfqm:published', { detail: { revision: data.Revision } }));
		}
		if (stateType === 'debug') {
			// The editor shows the numbers of the form and elements in debug mode.
			if (window.BFQMConfig) {
				window.BFQMConfig.debugMode = Number(data.State) === 1;
				window.dispatchEvent(new CustomEvent('bfqm:debug'));
			}

			var badge = document.getElementById('bfFormIdBadge');
			if (badge) {
				badge.hidden = Number(data.State) !== 1;
			}

			var search = document.querySelector('.bfng-form-search');
			if (search) {
				search.hidden = Number(data.State) !== 1;
				if (search.hidden) {
					search.querySelector('#bfFormSearch').value = '';
					search.querySelector('#bfFormSearchResults').replaceChildren();
				}
			}
		}

		return Number(data.State);
	}).catch(function () {
		Joomla.renderMessages({ error: [Joomla.Text._('COM_BREEZINGFORMSNG_AJAX_STATE_ERROR')] });

		return null;
	}).finally(function () {
		link.removeAttribute('aria-busy');
	});
}

window.bfTogglePublished = function (id, view, link) {
	var span = link.querySelector('span');
	var isPublished = span.classList.contains('icon-publish');
	var newState = isPublished ? 0 : 1;
	bfRequestFormState(id, view + '.setPublished', newState, 'published', link);
};

document.addEventListener('click', function (event) {
	var link = event.target.closest('.js-bf-form-state');

	if (!link) {
		return;
	}

	event.preventDefault();

	if (link.hasAttribute('aria-busy')) {
		return;
	}

	var state = link.classList.contains('active') ? 0 : 1;
	bfRequestFormState(
		link.dataset.itemFormId,
		link.dataset.itemTask,
		state,
		link.dataset.stateType,
		link
	);
});

if (__bfToggleOpts.published !== undefined) {
	bfSyncSitePreviewHint(Number(__bfToggleOpts.published) === 1);

	// Tooltip of the toolbar's Preview button (editor screen only).
	const bfPreviewButton = document.querySelector('joomla-toolbar-button[task="preview"] button');

	if (bfPreviewButton) {
		bfPreviewButton.title = Joomla.Text._('COM_BREEZINGFORMSNG_TOOLBAR_QUICKMODE_PREVIEW_DESC');
	}
}
