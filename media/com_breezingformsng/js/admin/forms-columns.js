// Default of the Columns menu of the lists: Package of the forms, scripts,
// pieces and menus, Description of scripts and pieces, and the audit columns
// Created, Created by and Modified by hidden, until
// the user makes a choice, which table-columns.js then stores. A forms choice
// stored before these columns existed is moved once: Modified went from 9 to 11.
// A scripts or pieces choice stored while Package was shown hides it once.
// Storage can be unavailable (blocked site data, private mode): the lists then
// keep working.
try {
	const keyOf = (table) => `joomla-tablecolumns-bfng-${table}`;
	const defaults = {
		forms: ['4', '9', '10', '12'],
		scripts: ['5', '7', '8', '9', '11'],
		pieces: ['5', '7', '8', '9', '11'],
		integrator: ['7', '8', '10'],
		menus: ['5'],
	};
	const marker = `${keyOf('forms')}-audit`;
	const layout = '2';
	const stored = window.localStorage.getItem(keyOf('forms'));

	if (stored !== null && window.localStorage.getItem(marker) !== layout) {
		const kept = stored.split(',')
			.filter((index) => index !== '' && Number(index) < 10)
			.map((index) => (index === '9' ? '11' : index));
		window.localStorage.setItem(keyOf('forms'), [...kept, '9', '10', '12'].join(','));
	}

	['scripts', 'pieces'].forEach((table) => {
		const done = `${keyOf(table)}-package`;
		const choice = window.localStorage.getItem(keyOf(table));

		if (choice !== null && window.localStorage.getItem(done) === null) {
			const hidden = choice.split(',').filter((index) => index !== '' && index !== '5');
			window.localStorage.setItem(keyOf(table), [...hidden, '5'].join(','));
		}

		window.localStorage.setItem(done, '1');
	});

	Object.entries(defaults).forEach(([table, hidden]) => {
		if (window.localStorage.getItem(keyOf(table)) === null) {
			window.localStorage.setItem(keyOf(table), hidden.join(','));
		}
	});

	window.localStorage.setItem(marker, layout);
} catch {
	// No storage: nothing to preset.
}
