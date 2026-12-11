/**
 * BreezingForms NG - one confirmation before unsaved changes are discarded,
 * shared by every edit screen (records, integrator, pieces, scripts, forms).
 *
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

// Native Joomla dialog (joomla.dialog, loaded through the import map); resolves to true on Yes.
window.bfngConfirmDiscard = function () {
	return import('joomla.dialog').then(function (module) {
		return module.default.confirm(Joomla.Text._('COM_BREEZINGFORMSNG_CONFIRM_DISCARD_CHANGES'));
	});
};
