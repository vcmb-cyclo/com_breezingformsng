import { JoomlaEditor } from 'editor-api';

var __bfOpts = Joomla.getOptions('com_breezingformsng.quickmode-editor') || {};
var bfLangSuffix = __bfOpts.langSuffix || '';
var bfEditorLoaded = false;
var bfOriginalHtml = null;
var bfInitialEditorHtml = null;
var bfJceSource = '';
var bfJceVisual = null;

function bfKeepJceSource(editor, instance, header) {
	var tabChange;
	// Read the outgoing tab before JCE normalizes its content on a tab switch.
	header.addEventListener('click', function (event) {
		var tab = event.target.closest('.wf-editor-tabs > button');
		var active = header.querySelector('.wf-editor-tabs > .active');
		tabChange = null;
		if (!tab || !active || tab === active) {
			return;
		}
		if (active.getAttribute('aria-controls') === 'wf-editor-source') {
			tabChange = { source: editor.getValue() };
		} else if (tab.getAttribute('aria-controls') === 'wf-editor-source'
			&& instance.getContent() === bfJceVisual) {
			tabChange = { restore: true };
		}
	}, true);
	header.addEventListener('click', function () {
		if (tabChange?.restore) {
			instance.plugins.source.setContent(bfJceSource);
		} else if (tabChange) {
			bfJceSource = tabChange.source;
			bfJceVisual = instance.getContent();
		}
		tabChange = null;
	});
}

function bfEditorGet() {
	var editor = bfEditorInstance();
	if (!editor) {
		return null;
	}
	if (editor.getType() === 'jce') {
		var instance = editor.getRawInstance();
		var textarea = instance.getElement();
		if (textarea.classList.contains('wf-no-editor')) {
			return textarea.value;
		}
		var container = textarea.parentNode;
		if (!container.querySelector('[aria-controls="wf-editor-source"].active')) {
			var visual = instance.getContent();
			if (visual === bfJceVisual) {
				return bfJceSource;
			}
			// JCE's decorator returns an empty value while its Preview tab is active.
			if (container.querySelector('[aria-controls="wf-editor-preview"].active')) {
				return visual;
			}
		}
	}
	return editor.getValue();
}

function bfEditorSet(value) {
	var editor = bfEditorInstance();
	if (editor) {
		editor.setValue(value);
		if (editor.getType() === 'jce') {
			var instance = editor.getRawInstance();
			var container = instance.getElement().parentNode;
			var header = container.querySelector('.wf-editor-header');
			var actions = document.querySelector('.bfng-html-editor > .bfng-html-editor__actions');
			if (header && actions) {
				header.prepend(actions);
				bfKeepJceSource(editor, instance, header);
			}
			if (container.querySelector('[aria-controls="wf-editor-preview"].active')) {
				instance.setContent(value);
				instance.plugins.preview.toggle();
			}
			bfJceSource = value;
			bfJceVisual = instance.getElement().classList.contains('wf-no-editor') ? null : instance.getContent();
		}
		bfOriginalHtml = value;
		bfInitialEditorHtml = bfEditorGet();
		bfEditorLoaded = true;
		document.querySelectorAll('.bfng-html-editor input[type="submit"]').forEach(function (button) {
			button.disabled = false;
		});
	}
}

function bfEditorInstance() {
	var editor = JoomlaEditor.get('bfEditor');
	if (editor && editor.getType() === 'tinymce' && !editor.getRawInstance().initialized) {
		return false;
	}
	return editor;
}

function bfLoadText(attempt) {
	attempt = attempt || 0;

	var editor = bfEditorInstance();
	var item = parent.BFQMApp && parent.BFQMApp.selectedTreeElement;

	if (!editor || !item) {
		setTimeout(function () {
			bfLoadText(attempt + 1);
		}, 250);

		return;
	}

	var keyPageIntro = 'pageIntro' + bfLangSuffix;
	var keyDescription = 'description' + bfLangSuffix;

	// workaround for quote bug with jce
	var testEditor = editor.getValue();

	if (testEditor == 'item.properties[keyPageIntro]' || testEditor == 'item.properties[keyDescription]') {
		if (item && item.properties.type == 'page') {
			setTimeout(setIntro, 100);
		} else if (item && item.properties.type == 'section') {
			setTimeout(setDescription, 250);
		}
	} else {
		if (item && item.properties.type == 'page') {
			setTimeout(setIntro0, 100);
		} else if (item && item.properties.type == 'section') {
			setTimeout(setDescription0, 250);
		}
	}
}

function saveText() {
	if (!bfEditorLoaded) {
		return false;
	}
	var value = bfEditorGet();
	if (value === null) {
		return false;
	}
	if (value === bfInitialEditorHtml) {
		value = bfOriginalHtml;
	}
	var keyPageIntro = 'pageIntro' + bfLangSuffix;
	var keyDescription = 'description' + bfLangSuffix;
	var item = parent.BFQMApp.selectedTreeElement;
	var htmlChanged = false;
	if (item && item.properties.type == 'page') {
		parent.BFQMApp.savePageProperties();
		htmlChanged = String(item.properties[keyPageIntro] || '') !== value;
		item.properties[keyPageIntro] = value;
	} else if (item && item.properties.type == 'section') {
		parent.BFQMApp.saveSectionProperties();
		htmlChanged = String(item.properties[keyDescription] || '') !== value;
		item.properties[keyDescription] = value;
	}
	if (htmlChanged) {
		parent.BFQMApp.history.setPanelEdited(true);
		parent.BFQMApp.history.capture();
	}
	if (item && item.properties.type == 'page' && typeof parent.BFQMApp.populatePageProperties == 'function') {
		parent.BFQMApp.populatePageProperties();
	} else if (item && item.properties.type == 'section' && typeof parent.BFQMApp.populateSectionProperties == 'function') {
		parent.BFQMApp.populateSectionProperties();
	}
	parent.BFQMApp.refreshModificationIndicators();
	return true;
}

function setIntro0() {
	var key = 'pageIntro' + bfLangSuffix;
	var item = parent.BFQMApp.selectedTreeElement;
	if (typeof item.properties[key] == 'undefined') {
		item.properties[key] = '';
	}
	bfEditorSet('' + item.properties[key] + '');
	var testEditor = bfEditorGet();

	if (testEditor == '+item.properties[key]+'
		|| testEditor == '<div>"+item.properties[key]+"</div>'
		|| testEditor == '<p>"+item.properties[key]+"</p>'
		|| testEditor == '"+item.properties[key]+"'
		|| testEditor == 'item.properties[key]'
		|| testEditor == '<p>item.properties[key]</p>'
		|| testEditor == "<div>item.properties['pageIntro" + bfLangSuffix + "']</div>") {
		setTimeout(setIntro00, 250);
	}
}

function setIntro00() {
	var key = 'pageIntro' + bfLangSuffix;
	var item = parent.BFQMApp.selectedTreeElement;
	if (typeof item.properties[key] == 'undefined') {
		item.properties[key] = '';
	}
	var testEditor = bfEditorGet();
	if (testEditor == '+item.properties[key]+') {
		bfEditorSet('item.properties[key]');
	} else {
		bfEditorSet('' + item.properties[key] + '');
	}
}

function setDescription0() {
	var key = 'description' + bfLangSuffix;
	var item = parent.BFQMApp.selectedTreeElement;
	if (typeof item.properties[key] == 'undefined') {
		item.properties[key] = '';
	}
	bfEditorSet('' + item.properties[key] + '');
	var testEditor = bfEditorGet();

	if (testEditor == '+item.properties[key]+'
		|| testEditor == '<div>"+item.properties[key]+"</div>'
		|| testEditor == '<p>"+item.properties[key]+"</p>'
		|| testEditor == '"+item.properties[key]+"'
		|| testEditor == 'item.properties[key]'
		|| testEditor == '<p>item.properties[key]</p>'
		|| testEditor == '<div>item.properties[key]</div>') {
		setTimeout(setDescription00, 250);
	}
}

function setDescription00() {
	var key = 'description' + bfLangSuffix;
	var item = parent.BFQMApp.selectedTreeElement;
	if (typeof item.properties[key] == 'undefined') {
		item.properties[key] = '';
	}
	var testEditor = bfEditorGet();
	if (testEditor == '+item.properties[key]+') {
		bfEditorSet('item.properties[key]');
	} else {
		bfEditorSet('' + item.properties[key] + '');
	}
}

function setIntro() {
	var key = 'pageIntro' + bfLangSuffix;
	var item = parent.BFQMApp.selectedTreeElement;
	bfEditorSet('' + item.properties[key] + '');
}

function setDescription() {
	var key = 'description' + bfLangSuffix;
	var item = parent.BFQMApp.selectedTreeElement;
	if (typeof item.properties[key] == 'undefined') {
		item.properties[key] = '';
	}
	bfEditorSet('' + item.properties[key] + '');
}

window.saveText = saveText;
bfLoadText(0);
