/**
 * BreezingForms NG - copy the inline code of a script or piece to the clipboard.
 *
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 */
import { JoomlaEditor } from 'editor-api';
import { readEditorValue } from 'com_breezingformsng.editor-value';

// navigator.clipboard only exists on HTTPS and localhost.
const selectAndCopy = (text) => {
	const field = document.createElement('textarea');
	field.value = text;
	document.body.append(field);
	field.select();
	const copied = document.execCommand('copy');
	field.remove();

	if (!copied) {
		throw new Error('copy');
	}
};

const copy = async (text) => {
	try {
		await navigator.clipboard.writeText(text);
	} catch {
		selectAndCopy(text);
	}
};

document.addEventListener('click', async (event) => {
	const button = event.target.closest('[data-bf-copy-code]');

	if (!button) {
		return;
	}

	const id = button.dataset.bfCopyCode;
	const icon = button.firstElementChild;
	const copyLabel = button.getAttribute('aria-label');

	try {
		const code = readEditorValue(JoomlaEditor.get(id), document.getElementById(id));
		await copy(code);
	} catch {
		Joomla.renderMessages({ error: [button.dataset.failed] });

		return;
	}

	button.title = button.dataset.copied;
	button.setAttribute('aria-label', button.dataset.copied);
	icon.className = 'icon-check';
	window.setTimeout(() => {
		button.title = copyLabel;
		button.setAttribute('aria-label', copyLabel);
		icon.className = 'fa-regular fa-clone';
	}, 2000);
});
