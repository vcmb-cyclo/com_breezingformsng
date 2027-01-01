/**
 * Listbox over a select whose options carry a "bfng-type-icon--*" class: native options cannot show an
 * icon. It serves #bfElementType of the editor and every select marked data-bfng-icon-menu (the
 * integrator). The hidden select keeps the value, the change event and the form submission; the editor
 * dispatches "bfng:type-sync" after setting its value from a script.
 *
 * A select marked data-bfng-type-panel opens a panel instead of a list: a search (names and
 * data-keywords of the options), the last choices and one column for each family. "bfng:type-pick"
 * opens that panel next to detail.anchor and hands the choice to detail.choose instead of the select.
 */
(function () {
	'use strict';

	Array.prototype.forEach.call(document.querySelectorAll('#bfElementType, select[data-bfng-type-panel], select[data-bfng-icon-menu]'), function (select) {
		if (select.hasAttribute('data-bfng-type-panel')) {
			enhancePanel(select);
		} else {
			enhance(select);
		}
	});

// Case and accents do not count in a search.
function fold(text) {
	return text.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLocaleLowerCase().trim();
}

// The button and the wrapper show the chosen option with its icon.
function showChoice(select, wrapper, text) {
	var selected = Array.prototype.find.call(select.options, function (option) {
		return option.value === select.value;
	});

	text.textContent = selected ? selected.textContent.trim() : '';
	// Only the icon class changes: the wrapper may carry others (bfng, bfng-type-select--form).
	Array.prototype.slice.call(wrapper.classList).forEach(function (name) {
		if (name.indexOf('bfng-type-icon--') === 0) {
			wrapper.classList.remove(name);
		}
	});

	if (selected) {
		Array.prototype.forEach.call(selected.classList, function (name) {
			if (name.indexOf('bfng-type-icon--') === 0) {
				wrapper.classList.add(name);
			}
		});
	}
}

function enhancePanel(select) {
	var wrapper = select.closest('.bfng-type-select');
	var prefix = select.id || 'bfTypePanel' + Math.random().toString(36).slice(2, 8);

	if (!wrapper) {
		return;
	}

	var label = select.id ? document.querySelector('label[for="' + select.id + '"]') : null;
	var button = document.createElement('button');
	var buttonText = document.createElement('span');
	var panel = document.createElement('div');
	var header = document.createElement('div');
	var search = document.createElement('input');
	var closeButton = document.createElement('button');
	var list = document.createElement('div');
	var empty = document.createElement('p');
	var items = [];
	var active = -1;
	var currentUserValueKey = '';
	// null means no pending change. The empty string clears the default.
	var pendingValue = null;
	var confirmButton;
	var pick = null;
	var storageKey = select.dataset.storageKey || 'bfng-type-recent';
	var userValues = select.hasAttribute('data-bfng-type-user-values');
	var source = select.dataset.bfngUserValueTarget ? document.querySelector(select.dataset.bfngUserValueTarget) : null;
	var custom = source && wrapper.parentElement.querySelector('[data-bfng-value-custom]');

	if (source && custom) {
		label = document.querySelector('label[for="' + source.id + '"]');
		button.setAttribute('aria-description', select.title);
		source.setAttribute('aria-label', select.getAttribute('aria-label') + ' — ' + custom.parentElement.textContent.trim());
		source.title = custom.parentElement.title;
		custom.parentElement.hidden = false;
		// Only clearing the value should create a history entry.
		custom.addEventListener('input', function (event) { event.stopPropagation(); });
		custom.addEventListener('change', function (event) {
			event.stopPropagation();
			source.hidden = !custom.checked;
			if (custom.checked) {
				source.focus();
			} else if (source.value !== '') {
				choose('');
			} else {
				syncChoice(true);
			}
		});
		source.addEventListener('input', function () { syncChoice(false); });
	}

	function scrollbarPressed(event) {
		var target = event.target;
		if (target === document.documentElement) {
			return event.clientX >= target.clientWidth || event.clientY >= target.clientHeight;
		}
		if (!(target instanceof HTMLElement)) {
			return false;
		}
		var rect = target.getBoundingClientRect();
		return (target.scrollHeight > target.clientHeight
			&& target.offsetWidth > target.clientWidth + 2 * target.clientLeft
			&& event.clientX >= rect.left + target.clientLeft + target.clientWidth)
			|| (target.scrollWidth > target.clientWidth
				&& target.offsetHeight > target.clientHeight + 2 * target.clientTop
				&& event.clientY >= rect.top + target.clientTop + target.clientHeight);
	}

	button.type = 'button';
	button.id = prefix + 'Button';
	button.className = 'bfng-type-menu__button';
	button.setAttribute('aria-haspopup', 'dialog');
	button.setAttribute('aria-expanded', 'false');
	button.setAttribute('aria-controls', prefix + 'Panel');
	buttonText.className = 'bfng-type-menu__text';
	button.appendChild(buttonText);

	panel.id = prefix + 'Panel';
	panel.className = 'bfng bfng-type-panel';
	panel.setAttribute('role', 'dialog');
	panel.hidden = true;

	header.className = 'bfng-type-panel__header';
	closeButton.type = 'button';
	if (userValues) {
		header.classList.add('bfng-type-panel__header--values');
		closeButton.className = 'btn btn-outline-secondary';
		closeButton.textContent = select.dataset.cancelLabel;
		confirmButton = document.createElement('button');
		confirmButton.type = 'button';
		confirmButton.className = 'btn btn-primary';
		confirmButton.textContent = select.dataset.confirmLabel;
		confirmButton.addEventListener('click', applyValue);
	} else {
		closeButton.className = 'bfng-type-panel__close';
		closeButton.textContent = '\u00d7';
		closeButton.setAttribute('aria-label', select.dataset.closeLabel || 'Close');
		closeButton.title = select.dataset.closeLabel || 'Close';
	}

	search.type = 'text';
	search.className = 'bfng-type-panel__search';
	search.autocomplete = 'off';
	search.placeholder = select.dataset.searchLabel || '';
	search.setAttribute('role', 'combobox');
	search.setAttribute('aria-label', search.placeholder);
	search.setAttribute('aria-autocomplete', 'list');
	search.setAttribute('aria-expanded', 'true');
	search.setAttribute('aria-controls', prefix + 'List');

	list.id = prefix + 'List';
	list.className = 'bfng-type-panel__list';
	list.setAttribute('role', 'listbox');

	empty.className = 'bfng-type-panel__empty';
	empty.setAttribute('role', 'status');

	if (label) {
		label.id = label.id || prefix + 'Label';
		label.htmlFor = button.id;
		button.setAttribute('aria-labelledby', label.id + ' ' + button.id);
		panel.setAttribute('aria-labelledby', label.id);
		list.setAttribute('aria-labelledby', label.id);
	}

	// The choices are a convenience of this browser: without storage the panel only lacks them.
	function recent() {
		try {
			var stored = JSON.parse(window.localStorage.getItem(storageKey));

			return Array.isArray(stored) ? stored : [];
		} catch {
			return [];
		}
	}

	function remember(value) {
		try {
			window.localStorage.setItem(storageKey, JSON.stringify([value].concat(recent().filter(function (other) {
				return other !== value;
			})).slice(0, 3)));
		} catch {
			// No storage: nothing to keep.
		}
	}

	function customFieldGroups(options) {
		var blocks = [];
		var collator = new Intl.Collator(document.documentElement.lang || undefined, { sensitivity: 'base', numeric: true });
		options = options.slice().sort(function (a, b) {
			return collator.compare(a.dataset.bfngSubgroup || '', b.dataset.bfngSubgroup || '')
				|| collator.compare(a.textContent, b.textContent);
		});

		options.forEach(function (option) {
			var own = option.dataset.bfngSubgroup || '';
			var last = blocks[blocks.length - 1];

			if (!last || last.own !== own) {
				last = { own: own, options: [] };
				blocks.push(last);
			}
			last.options.push(option);
		});

		return blocks;
	}

	// Measure the rendered rows, including wrapped labels, against the space below
	// the custom-fields heading. Fill downward before starting the next column.
	function packCustomFields() {
		Array.prototype.forEach.call(list.querySelectorAll('.bfng-type-panel__cols'), function (grid) {
			var fields = Array.prototype.slice.call(grid.querySelectorAll('[role="option"]'));
			var gap = parseFloat(window.getComputedStyle(grid).columnGap) || 0;
			var minWidth = 11 * parseFloat(window.getComputedStyle(document.documentElement).fontSize);
			var count = Math.max(1, Math.floor((grid.getBoundingClientRect().width + gap) / (minWidth + gap)));
			var panelStyle = window.getComputedStyle(panel);
			var available = Math.max(40, window.innerHeight - 8 - grid.getBoundingClientRect().top
				- parseFloat(panelStyle.paddingBottom) - parseFloat(panelStyle.borderBottomWidth));
			var column;
			var holder;
			var subgroup;
			var used = 0;
			var headingIndex = 0;

			grid.textContent = '';
			grid.style.gridTemplateColumns = 'repeat(' + count + ', minmax(0, 1fr))';

			function addColumn() {
				column = document.createElement('div');
				column.className = 'bfng-type-panel__col';
				grid.appendChild(column);
				holder = null;
				used = 0;
			}

			function addBlock(own) {
				holder = document.createElement('div');
				holder.className = 'bfng-type-panel__block';
				subgroup = own;
				if (own !== '') {
					var heading = document.createElement('div');
					heading.id = grid.id + 'Sub' + headingIndex++;
					heading.className = 'bfng-type-panel__subgroup';
					heading.setAttribute('role', 'presentation');
					heading.textContent = own;
					holder.appendChild(heading);
				}
				column.appendChild(holder);
			}

			addColumn();
			fields.forEach(function (field) {
				var own = field.dataset.bfngSubgroup || '';

				if (!holder || subgroup !== own) {
					addBlock(own);
				}
				holder.appendChild(field);
				if (used > 0 && grid.children.length < count && column.getBoundingClientRect().height > available) {
					holder.removeChild(field);
					if (!holder.querySelector('[role="option"]')) {
						holder.remove();
					}
					addColumn();
					addBlock(own);
					holder.appendChild(field);
				}
				if (own !== '') {
					field.setAttribute('aria-describedby', holder.firstElementChild.id);
				}
				used++;
			});
		});
	}

	function addGroup(title, options, className, parent, columns) {
		var group = document.createElement('div');
		var heading = document.createElement('div');

		heading.id = prefix + 'Group' + list.querySelectorAll('[role="group"]').length;
		heading.className = 'bfng-type-menu__group';
		heading.textContent = title;
		group.className = className;
		group.setAttribute('role', 'group');
		group.setAttribute('aria-labelledby', heading.id);
		group.appendChild(heading);

		function addOption(option, own, subheading, target) {
			var item = document.createElement('div');

			// A recent choice is also rendered in its family: keep DOM ids unique while
			// giving the family entry a stable id for the editor and its tests.
			item.id = prefix + (className === 'bfng-type-panel__recent' ? 'RecentOption-' : 'Option-')
				+ (option.value || items.length);
			item.className = 'bfng-type-menu__option ' + option.className;
			if (own !== '') {
				item.classList.add('bfng-type-menu__option--grouped');
				item.setAttribute('aria-describedby', subheading.id);
			}
			item.setAttribute('role', 'option');
			item.setAttribute('aria-selected', !pick && option.value === select.value ? 'true' : 'false');
			item.textContent = option.textContent.trim();
			item.dataset.value = option.value;
			item.dataset.bfngSubgroup = own;

			if (option.disabled) {
				item.setAttribute('aria-disabled', 'true');
			}

			target.appendChild(item);
			items.push(item);
		}

		function addSubheading(own, target) {
			var subheading = document.createElement('div');

			subheading.id = heading.id + 'Sub' + items.length;
			subheading.className = 'bfng-type-panel__subgroup';
			subheading.setAttribute('role', 'presentation');
			subheading.textContent = own;
			target.appendChild(subheading);

			return subheading;
		}

		if (columns) {
			var grid = document.createElement('div');

			grid.className = 'bfng-type-panel__cols';
			grid.id = heading.id + 'Columns';
			group.appendChild(grid);
			var column = document.createElement('div');

			column.className = 'bfng-type-panel__col';
			grid.appendChild(column);
			customFieldGroups(options).forEach(function (block) {
				var holder = document.createElement('div');
				var subheading = block.own === '' ? null : addSubheading(block.own, holder);

				holder.className = 'bfng-type-panel__block';
				column.appendChild(holder);
				block.options.forEach(function (option) {
					addOption(option, block.own, subheading, holder);
				});
			});
		} else {
			var subgroup = '';
			var subheading = null;

			options.forEach(function (option) {
				// The recent choices are listed as picked, without their subgroups.
				var own = className === 'bfng-type-panel__recent' ? '' : option.dataset.bfngSubgroup || '';

				if (own !== subgroup) {
					subgroup = own;
					subheading = addSubheading(own, group);
				}
				addOption(option, own, subheading, group);
			});
		}
		(parent || list).appendChild(group);
		return group;
	}

	function getCurrentUserValue() {
		if (!select.hasAttribute('data-bfng-type-user-values')) {
			return '';
		}

		// Only collapse a complete generated call. Embedded calls are custom PHP.
		var value = source ? source.value : '';
		var match = value.match(/^<\?php\s+return\s+(?:\\Vcmb\\Component\\BreezingformsNG\\Site\\Service\\User\\)?UserValueResolver::current\s*\(\s*(['"])([^'"]+)\1\s*(,\s*true\s*)?\)\s*;\s*\?>$/);
		if (!match || Boolean(match[3]) !== select.hasAttribute('data-bfng-user-value-raw')) {
			return '';
		}
		var key = match[2];

		return key && Array.prototype.some.call(select.options, function (option) {
			return option.value === key;
		}) ? key : '';
	}

	function syncChoice(resetEditor) {
		showChoice(select, wrapper, buttonText);
		if (!source || !custom) {
			return;
		}
		var key = getCurrentUserValue();
		if (key) {
			var caption = Array.from(select.options).find(function (option) { return option.value === key; }).textContent.trim();
			var name = key.startsWith('piece.') ? key.slice(6) : '';
			buttonText.textContent = name && name !== caption ? name + ' — ' + caption : caption;
		} else if (source.value !== '') {
			buttonText.textContent = select.dataset.promptLabel;
		}
		button.title = (key ? buttonText.textContent + '\n' : '') + select.title;
		if (resetEditor) {
			custom.checked = !key && source.value !== '';
			source.hidden = !custom.checked;
		}
	}

	// A row click previews a choice. Only confirmation writes the expression and history.
	function previewValue(value) {
		pendingValue = value;
		var selected = pendingValue ?? currentUserValueKey;
		confirmButton.disabled = pendingValue === null;
		items.forEach(function (item) {
			var marked = item.dataset.value === selected;
			item.classList.toggle('bfng-type-menu__option--current-user-value', marked);
			item.setAttribute('aria-selected', String(marked));
			if (marked && selected === currentUserValueKey && select.dataset.currentValueLabel) {
				item.title = select.dataset.currentValueLabel;
				item.setAttribute('aria-label', item.textContent + ' — ' + item.title);
			} else {
				item.removeAttribute('title');
				item.removeAttribute('aria-label');
			}
		});
	}

	function applyValue() {
		if (pendingValue === null) {
			return;
		}
		if (pendingValue !== currentUserValueKey) {
			choose(pendingValue);
		} else {
			syncChoice(true);
		}
		close();
		anchor().focus();
	}

	// Built again at each opening and search: the editor may change the select meanwhile.
	function render() {
		var term = fold(search.value);
		currentUserValueKey = source && source.value !== '' ? getCurrentUserValue() || null : select.value;
		// A hidden option is a choice made elsewhere: it shows on the button but not in the panel.
		var all = Array.prototype.slice.call(select.querySelectorAll('optgroup > option:not([hidden])'));

		list.textContent = '';
		items = [];
		active = -1;

		if (term === '') {
			var last = recent().map(function (value) {
				return all.find(function (option) {
					return option.value === value;
				});
			}).filter(Boolean);

			if (last.length > 0) {
				addGroup(select.dataset.recentLabel || '', last, 'bfng-type-panel__recent');
			}
		}

		var families = Array.prototype.slice.call(select.querySelectorAll('optgroup'));
		var userValuesLayout = select.hasAttribute('data-bfng-type-user-values');
		var compact = !userValuesLayout && term === '' && families.length === 4;
		list.classList.toggle('bfng-type-panel__list--user-values', userValuesLayout);
		list.classList.toggle('bfng-type-panel__list--compact', compact);
		var lastColumn = compact ? document.createElement('div') : null;
		var leftColumn = userValuesLayout ? document.createElement('div') : null;
		if (lastColumn) {
			lastColumn.className = 'bfng-type-panel__stack';
			list.appendChild(lastColumn);
		}
		if (leftColumn) {
			leftColumn.className = 'bfng-type-panel__column';
			list.appendChild(leftColumn);
			if (select.dataset.clearLabel && fold(select.dataset.clearLabel).includes(term)) {
				addGroup(select.getAttribute('aria-label'), [new Option(select.dataset.clearLabel, '')],
					'bfng-type-panel__family', leftColumn);
			}
		}

		var functionsColumn = null;

		families.forEach(function (family, index) {
			var found = Array.prototype.filter.call(family.children, function (option) {
				var keywords = (option.dataset.keywords || '') + (userValues ? ' ' + option.value : '');
				return !option.hidden && fold(option.textContent + ' ' + keywords).indexOf(term) >= 0;
			});

			if (found.length > 0) {
				// The library functions get a column of their own, next to the user values.
				if (userValuesLayout && family.hasAttribute('data-bfng-user-functions') && !functionsColumn) {
					functionsColumn = document.createElement('div');
					functionsColumn.className = 'bfng-type-panel__column';
					list.appendChild(functionsColumn);
				}
				var parent = userValuesLayout
					? (family.hasAttribute('data-bfng-user-custom-fields') ? null
						: (family.hasAttribute('data-bfng-user-functions') ? functionsColumn : leftColumn))
					: (compact && index > 1 ? lastColumn : null);
				var group = addGroup(family.label, found, 'bfng-type-panel__family', parent, userValuesLayout && parent === null);
				if (compact && index === 0) {
					group.dataset.bfngInputFamily = '';
				}
			}
		});
		list.classList.toggle('bfng-type-panel__list--with-functions', functionsColumn !== null);
		if (lastColumn) {
			list.appendChild(lastColumn);
		}

		if (userValues) {
			previewValue(null);
			search.removeAttribute('aria-activedescendant');
		}
		empty.textContent = items.length === 0 ? select.dataset.emptyLabel || '' : '';
		if (!panel.hidden) {
			place();
		}
	}

	function isEnabled(item) {
		return item.getAttribute('aria-disabled') !== 'true';
	}

	function setActive(index, preview = false) {
		if (items[active]) {
			items[active].classList.remove('is-active');
		}

		active = index;

		if (items[active]) {
			if (preview && userValues) {
				previewValue(items[active].dataset.value);
			}
			items[active].classList.add('is-active');
			items[active].scrollIntoView({ block: 'nearest' });
			search.setAttribute('aria-activedescendant', items[active].id);
		} else {
			search.removeAttribute('aria-activedescendant');
		}
	}

	function firstActive() {
		// Enter alone must not replace a custom expression with the first choice (Empty).
		if (userValues && currentUserValueKey === null && search.value === '') {
			return -1;
		}
		var current = items.findIndex(function (item) {
			return item.closest('.bfng-type-panel__family') && item.dataset.value === (userValues ? currentUserValueKey : select.value)
				&& isEnabled(item);
		});

		if (!pick && current >= 0 && search.value === '') {
			return current;
		}

		// The first column rather than the last choices.
		var family = items.findIndex(function (item) {
			return item.parentElement.className === 'bfng-type-panel__family' && isEnabled(item);
		});

		return family >= 0 ? family : items.findIndex(isEnabled);
	}

	function move(step) {
		var index = active + step;

		while (items[index] && !isEnabled(items[index])) {
			index += step;
		}

		if (items[index]) {
			setActive(index, true);
		}
	}

	// Left and right keep the row and change the column.
	function moveColumn(step) {
		var item = items[active];

		if (!item) {
			return;
		}

		var groups = Array.prototype.slice.call(list.querySelectorAll('.bfng-type-panel__family'));
		var own = item.closest('.bfng-type-panel__family');
		var group = groups[groups.indexOf(own) + step];

		if (!own || !group) {
			return;
		}

		var row = Array.prototype.indexOf.call(own.querySelectorAll('[role="option"]'), item);
		var targets = group.querySelectorAll('[role="option"]');
		var target = targets[Math.min(row, targets.length - 1)];

		if (isEnabled(target)) {
			setActive(items.indexOf(target), true);
		}
	}

	// What the panel hangs from, and what gets the focus back.
	function anchor() {
		return pick ? pick.anchor : button;
	}

	// Fixed to the viewport, wider than the button, never outside the window.
	function place() {
		var rect = anchor().getBoundingClientRect();
		var width = Math.min(select.hasAttribute('data-bfng-type-user-values') ? 1120 : 760, window.innerWidth - 16);
		var below = window.innerHeight - rect.bottom;
		var above = below < 320 && rect.top > below;

		panel.style.width = width + 'px';
		panel.style.left = Math.max(8, Math.min(rect.left, window.innerWidth - width - 8)) + 'px';
		panel.style.maxHeight = window.innerHeight - 16 + 'px';
		panel.style.top = '8px';
		panel.style.bottom = 'auto';
		panel.scrollTop = 0;
		packCustomFields();
		if (panel.scrollHeight > (above ? rect.top : below) - 8) {
			panel.style.bottom = 'auto';
			panel.style.top = Math.max(8, Math.min(rect.top - panel.scrollHeight, window.innerHeight - panel.scrollHeight - 8)) + 'px';
			return;
		}
		panel.style.top = above ? 'auto' : rect.bottom + 'px';
		panel.style.bottom = above ? window.innerHeight - rect.top + 'px' : 'auto';
		panel.style.maxHeight = (above ? rect.top : below) - 8 + 'px';
	}

	function open() {
		search.value = '';
		render();
		panel.hidden = false;
		place();
		button.setAttribute('aria-expanded', pick ? 'false' : 'true');
		search.focus();
		setActive(firstActive());
	}

	function close() {
		panel.hidden = true;
		button.setAttribute('aria-expanded', 'false');
		setActive(-1);
	}

	function choose(value) {
		if (!userValues) {
			close();
			anchor().focus();
		}
		if (value !== '') {
			remember(value);
		}

		if (pick) {
			pick.choose(value);
			return;
		}

		if (!userValues && value === select.value) {
			return;
		}

		select.value = value;
		showChoice(select, wrapper, buttonText);
		select.dispatchEvent(new Event(userValues && value === '' ? 'bfng:clear-value' : 'change', { bubbles: true }));
	}

	function selectItem(item, keyboard) {
		if (!userValues) {
			choose(item.dataset.value);
			return;
		}
		previewValue(item.dataset.value);
		if (keyboard) {
			applyValue();
		} else {
			setActive(items.indexOf(item));
			search.focus({ preventScroll: true });
		}
	}

	button.addEventListener('click', function () {
		if (panel.hidden) {
			pick = null;
			open();
		} else if (!userValues) {
			close();
		}
	});

	button.addEventListener('keydown', function (event) {
		if (panel.hidden && (event.key === 'ArrowDown' || event.key === 'ArrowUp')) {
			event.preventDefault();
			pick = null;
			open();
		}
	});

	search.addEventListener('input', function () {
		render();
		setActive(firstActive());
	});

	search.addEventListener('keydown', function (event) {
		var key = event.key;

		if (key === 'Tab' && !userValues) {
			// Back to the button first, so that Tab goes on from there.
			close();
			anchor().focus();
		} else if (key === 'Escape') {
			event.preventDefault();
			event.stopPropagation();
			close();
			anchor().focus();
		} else if (key === 'ArrowDown' || key === 'ArrowUp') {
			event.preventDefault();
			move(key === 'ArrowDown' ? 1 : -1);
		} else if ((key === 'ArrowRight' || key === 'ArrowLeft') && search.value === '') {
			event.preventDefault();
			moveColumn(key === 'ArrowRight' ? 1 : -1);
		} else if (key === 'Enter') {
			event.preventDefault();

			if (items[active] && isEnabled(items[active])) {
				selectItem(items[active], true);
			}
		}
	});

	closeButton.addEventListener('click', function () {
		close();
		anchor().focus();
	});

	panel.addEventListener('mousedown', function (event) {
		// Keeps the focus on the search, which owns the keyboard.
		if (!header.contains(event.target) && !(userValues && scrollbarPressed(event))) {
			event.preventDefault();
		}
	});

	list.addEventListener('click', function (event) {
		var item = event.target.closest('[role="option"]');

		if (item && isEnabled(item)) {
			selectItem(item, false);
		}
	});

	document.addEventListener('mousedown', function (event) {
		if (userValues && scrollbarPressed(event)) {
			return;
		}
		if (!panel.hidden && !wrapper.contains(event.target) && !panel.contains(event.target)) {
			close();
		}
	});

	window.addEventListener('scroll', function (event) {
		if (!userValues && !panel.hidden && !panel.contains(event.target)) {
			close();
		}
	}, true);

	document.addEventListener('keydown', function (event) {
		if (userValues && !panel.hidden && event.key === 'Escape') {
			event.preventDefault();
			close();
			anchor().focus();
		}
	});

	// A phone keyboard resizes the window: the panel follows instead of closing.
	window.addEventListener('resize', function () {
		if (!panel.hidden) {
			place();
		}
	});

	select.addEventListener('bfng:type-sync', function () {
		syncChoice(true);
	});

	select.addEventListener('bfng:type-pick', function (event) {
		pick = event.detail;
		open();
	});

	header.appendChild(search);
	if (userValues && select.dataset.resetLabel) {
		var reset = document.createElement('button');
		reset.type = 'button';
		reset.className = 'btn btn-outline-danger';
		reset.textContent = select.dataset.resetLabel;
		reset.title = select.dataset.clearLabel;
		reset.addEventListener('click', function () {
			previewValue('');
			applyValue();
		});
		header.appendChild(reset);
	}
	header.appendChild(closeButton);
	if (userValues) {
		header.appendChild(confirmButton);
	}
	panel.appendChild(header);
	panel.appendChild(list);
	panel.appendChild(empty);
	select.hidden = true;
	wrapper.appendChild(button);
	document.body.appendChild(panel);
	syncChoice(true);
}

function enhance(select) {
	var wrapper = select.closest('.bfng-type-select');
	var prefix = select.id || 'bfIconMenu' + Math.random().toString(36).slice(2, 8);

	if (!wrapper) {
		return;
	}

	var label = select.id ? document.querySelector('label[for="' + select.id + '"]') : null;
	var button = document.createElement('button');
	var list = document.createElement('div');
	var buttonText = document.createElement('span');
	var options = [];
	var active = -1;
	var typed = '';
	var typedAt = 0;

	button.type = 'button';
	button.id = prefix + 'Button';
	button.className = 'bfng-type-menu__button';
	button.setAttribute('role', 'combobox');
	button.setAttribute('aria-haspopup', 'listbox');
	button.setAttribute('aria-expanded', 'false');
	button.setAttribute('aria-controls', prefix + 'List');
	buttonText.className = 'bfng-type-menu__text';
	button.appendChild(buttonText);

	list.id = prefix + 'List';
	list.className = 'bfng-type-menu__list';
	list.setAttribute('role', 'listbox');
	list.hidden = true;

	if (label) {
		label.id = label.id || prefix + 'Label';
		label.htmlFor = button.id;
		button.setAttribute('aria-labelledby', label.id + ' ' + button.id);
		list.setAttribute('aria-labelledby', label.id);
	}

	function addOption(option, parent) {
		var item = document.createElement('div');

		// The value names the option: the position of an entry changes when a type is added.
		item.id = prefix + 'Option' + (option.value ? '-' + option.value : options.length);
		item.className = 'bfng-type-menu__option' + (option.className ? ' ' + option.className : '');
		item.setAttribute('role', 'option');
		item.textContent = option.textContent.trim();
		item.dataset.value = option.value;

		if (option.disabled) {
			item.setAttribute('aria-disabled', 'true');
		}

		parent.appendChild(item);
		options.push(item);
	}

	Array.prototype.forEach.call(select.children, function (child, index) {
		if (child.tagName !== 'OPTGROUP') {
			addOption(child, list);

			return;
		}

		var group = document.createElement('div');
		var heading = document.createElement('div');

		heading.id = prefix + 'Group' + index;
		heading.className = 'bfng-type-menu__group';
		heading.textContent = child.label;
		group.setAttribute('role', 'group');
		group.setAttribute('aria-labelledby', heading.id);
		group.appendChild(heading);
		Array.prototype.forEach.call(child.children, function (option) {
			addOption(option, group);
		});
		list.appendChild(group);
	});

	function isOpen() {
		return !list.hidden;
	}

	function isEnabled(item) {
		return item.getAttribute('aria-disabled') !== 'true';
	}

	function setActive(index) {
		if (options[active]) {
			options[active].classList.remove('is-active');
		}

		active = index;

		if (options[active]) {
			options[active].classList.add('is-active');
			options[active].scrollIntoView({ block: 'nearest' });
			button.setAttribute('aria-activedescendant', options[active].id);
		} else {
			button.removeAttribute('aria-activedescendant');
		}
	}

	function selectedIndex() {
		return options.findIndex(function (item) {
			return item.dataset.value === select.value;
		});
	}

	function sync() {
		var selected = options[selectedIndex()];

		options.forEach(function (item) {
			item.setAttribute('aria-selected', item === selected ? 'true' : 'false');
		});
		buttonText.textContent = selected ? selected.textContent : '';
		// Only the icon class changes: the wrapper may carry others (bfng, bfng-type-select--form).
		Array.prototype.slice.call(wrapper.classList).forEach(function (name) {
			if (name.indexOf('bfng-type-icon--') === 0) {
				wrapper.classList.remove(name);
			}
		});

		if (selected && selected.className.indexOf('bfng-type-icon--') >= 0) {
			wrapper.classList.add(selected.className.split(/\s+/).filter(function (name) {
				return name.indexOf('bfng-type-icon--') === 0;
			})[0]);
		}
	}

	// Fixed to the viewport: the editor's containers would clip it on a short form.
	function place() {
		var rect = button.getBoundingClientRect();
		var below = window.innerHeight - rect.bottom;
		// Open on the side with the most room: the list shows as many types as the window allows.
		var above = below < 480 && rect.top > below;

		list.style.left = rect.left + 'px';
		list.style.width = rect.width + 'px';
		list.style.top = above ? 'auto' : rect.bottom + 'px';
		list.style.bottom = above ? window.innerHeight - rect.top + 'px' : 'auto';
		list.style.maxHeight = Math.min(Math.max(360, window.innerHeight * 0.85), (above ? rect.top : below) - 8) + 'px';
	}

	function open() {
		var current = selectedIndex();

		list.hidden = false;
		place();
		button.setAttribute('aria-expanded', 'true');
		setActive(current >= 0 && isEnabled(options[current]) ? current : move(-1, 1));
	}

	function close() {
		list.hidden = true;
		button.setAttribute('aria-expanded', 'false');
		setActive(-1);
	}

	function move(from, step) {
		var index = from + step;

		while (options[index] && !isEnabled(options[index])) {
			index += step;
		}

		return options[index] ? index : from;
	}

	function choose(item) {
		close();
		button.focus();

		if (item.dataset.value === select.value) {
			return;
		}

		select.value = item.dataset.value;
		sync();
		select.dispatchEvent(new Event('change', { bubbles: true }));
	}

	function typeAhead(character) {
		var now = Date.now();

		typed = now - typedAt > 700 ? character : typed + character;
		typedAt = now;

		var match = options.findIndex(function (item) {
			return isEnabled(item) && item.textContent.toLocaleLowerCase().indexOf(typed) === 0;
		});

		if (match >= 0) {
			setActive(match);
		}
	}

	button.addEventListener('click', function () {
		if (isOpen()) {
			close();
		} else {
			open();
		}
	});

	button.addEventListener('keydown', function (event) {
		var key = event.key;

		if (!isOpen()) {
			if (key === 'ArrowDown' || key === 'ArrowUp' || key === 'Enter' || key === ' ') {
				event.preventDefault();
				open();
			}

			return;
		}

		if (key === 'Tab') {
			close();

			return;
		}

		if (key === 'Escape') {
			event.preventDefault();
			close();
		} else if (key === 'ArrowDown') {
			event.preventDefault();
			setActive(move(active, 1));
		} else if (key === 'ArrowUp') {
			event.preventDefault();
			setActive(move(active, -1));
		} else if (key === 'Home') {
			event.preventDefault();
			setActive(move(-1, 1));
		} else if (key === 'End') {
			event.preventDefault();
			setActive(move(options.length, -1));
		} else if (key === 'Enter' || key === ' ') {
			event.preventDefault();

			if (options[active]) {
				choose(options[active]);
			}
		} else if (key.length === 1 && !event.ctrlKey && !event.metaKey && !event.altKey) {
			typeAhead(key.toLocaleLowerCase());
		}
	});

	list.addEventListener('mousedown', function (event) {
		// Keeps the focus on the button, which owns the keyboard.
		event.preventDefault();
	});

	list.addEventListener('click', function (event) {
		var item = event.target.closest('[role="option"]');

		if (item && isEnabled(item)) {
			choose(item);
		}
	});

	document.addEventListener('mousedown', function (event) {
		if (isOpen() && !wrapper.contains(event.target)) {
			close();
		}
	});

	window.addEventListener('scroll', function (event) {
		if (isOpen() && !list.contains(event.target)) {
			close();
		}
	}, true);

	window.addEventListener('resize', function () {
		if (isOpen()) {
			close();
		}
	});

	select.addEventListener('bfng:type-sync', sync);

	select.hidden = true;
	wrapper.appendChild(button);
	wrapper.appendChild(list);
	sync();
}
}());
