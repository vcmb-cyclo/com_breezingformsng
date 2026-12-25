// QuickMode editor initialization and application commands.
// Requires: BFQMConfig (inline), BFQMElements (quickmode-elements.js)
/* global BFQMConfig, BFQMElements, JQuery, Joomla, bootstrap */
import { JoomlaEditor } from 'editor-api';
// Through the import map, which carries the version: a relative import has none,
// and a browser would keep an old copy of the module after an update.
import { QuickmodeTreeModel } from 'com_breezingformsng.quickmode-tree-model';
import { createQuickmodeHistory } from 'com_breezingformsng.quickmode-history';
import { installQuickmodeModificationIndicators } from 'com_breezingformsng.quickmode-modification-indicators';
import { createQuickmodeSave } from 'com_breezingformsng.quickmode-save';
import { installQuickmodeTreeMethods, initializeQuickmodeTreeController } from 'com_breezingformsng.quickmode-tree-controller';
import { installQuickmodeElementController, registerQuickmodeElementCode } from 'com_breezingformsng.quickmode-element-controller';

(function () {
    'use strict';

    var jQuery = window.JQuery;

    function initFormPermissions() {
        const panel = document.querySelector('#pane-permissions [data-bf-policy]');
        if (!panel) return;
        const {categories, groups, labels} = JSON.parse(panel.dataset.bfPolicy);
        const category = document.getElementById('jf_catid');
        const fields = new Map();
        for (const select of panel.querySelectorAll('select[name]')) {
            const match = select.name.match(/\[([^\]]+)\]\[(\d+)\]$/);
            if (!match) continue;
            const [, action, id] = match;
            fields.set(action + ':' + id, {action, id, select});
            const cell = select.closest('tr').cells[0];
            const tip = cell.querySelector('[role="tooltip"]');
            if (tip) cell.querySelector('label').title = tip.textContent.trim();
        }

        function refresh() {
            const inherited = categories[category.value];
            for (const {action, id, select} of fields.values()) {
                const group = groups[id];
                let allowed = false;
                let locked = !inherited;
                for (const ancestor of group.path) {
                    const base = inherited?.[action]?.[ancestor];
                    const local = fields.get(action + ':' + ancestor)?.select.value;
                    if (base === false || base === 0 || (String(ancestor) !== id && local === '0')) locked = true;
                    if (base === true || base === 1 || local === '1') allowed = true;
                }
                const granted = group.super || (!locked && allowed && select.value !== '0');
                let state = granted ? 'inheritAllow' : 'inheritDeny';
                if (select.value !== '') state = granted ? 'allow' : 'deny';
                if (locked) state = 'locked';
                if (group.super) state = 'admin';
                const badge = select.closest('tr').querySelector('output > span');
                badge.className = granted ? 'badge bg-success' : 'badge bg-danger';
                badge.textContent = labels[state];
                if (group.super || locked) {
                    const icon = document.createElement('span');
                    icon.className = 'icon-lock icon-white';
                    icon.setAttribute('aria-hidden', 'true');
                    badge.prepend(icon, ' ');
                }
            }
        }

        panel.addEventListener('change', refresh);
        category.addEventListener('change', refresh);
        document.getElementById('tab-general').addEventListener('shown.bs.tab', refresh);
        document.getElementById('bfAclFilter').addEventListener('input', event => {
            const term = event.target.value.trim().toLocaleLowerCase();
            panel.querySelectorAll('[role="tablist"] button[aria-controls]').forEach(button => {
                button.hidden = !button.textContent.toLocaleLowerCase().includes(term);
            });
        });
        refresh();
    }

    function initTreeToggle(nav) {
        const button = document.getElementById('bfToggleTree');
        const tree = document.getElementById('bfQuickModeLeft');
        if (!button || !tree) return;
        let outsidePermissions = tree.hidden;
        function collapse(hidden) {
            tree.hidden = hidden;
            button.setAttribute('aria-expanded', String(!hidden));
            button.title = hidden ? button.dataset.show : button.dataset.hide;
            button.setAttribute('aria-label', button.title);
            button.querySelector('.tbody-icon > span').className = hidden ? 'fa-solid fa-chevron-right fa-sm text-muted' : 'fa-solid fa-chevron-left fa-sm text-muted';
        }
        collapse(tree.hidden);
        button.addEventListener('click', () => collapse(!tree.hidden));
        nav?.addEventListener('shown.bs.tab', event => {
            if (event.target.id === 'tab-general') {
                outsidePermissions = tree.hidden;
                collapse(true);
            } else if (event.relatedTarget?.id === 'tab-general') {
                collapse(outsidePermissions);
            }
        });
    }

            var app = null;

            function BF_QuickModeApp() {

                JQuery("link").each(function () {
                    // jquery easy workaround
                    var _xj = 'j';
                    var _xq = 'q';
                    var _xu = 'u';
                    var _xe = 'e';
                    var _xr = 'r';
                    var _xy = 'y';
                    if (JQuery(this).attr('href').bfendsWith(_xj + _xq + _xu + _xe + _xr + _xy + '-ui.css')) {
                        JQuery(this).attr('disabled', 'disabled');
                        JQuery(this).remove();
                    }
                });

                var selectedTreeElement = null;
                var appScope = this;

                // Editor errors go through Joomla's message area (joomla-alert,
                // role="alert") instead of blocking native alert() boxes. The
                // first faulty field, when given, receives the focus.
                var editorErrorsShown = false;
                this.showEditorErrors = function (messages, focusSelector) {
                    var list = (Array.isArray(messages) ? messages : [messages]).filter(Boolean);

                    if (!list.length) {
                        return;
                    }

                    editorErrorsShown = true;
                    Joomla.removeMessages();
                    Joomla.renderMessages({ error: list });

                    var container = document.getElementById('system-message-container');

                    if (container && typeof container.scrollIntoView === 'function') {
                        container.scrollIntoView({ block: 'nearest' });
                    }

                    if (focusSelector) {
                        var field = document.querySelector(focusSelector);

                        if (field && typeof field.focus === 'function') {
                            field.focus();
                        }
                    }
                };

                this.elementScripts = BFQMConfig.elementScripts;
                this.dataObject = BFQMConfig.dataObject;

                // Legacy theme settings are dropped when the form properties panel is
                // committed and again on save. Drop them here so that merely leaving
                // the form panel does not count as an unsaved change.
                ['themebootstrapUse3', 'themebootstrap3builtin', 'themebootstrap3classpfx', 'themeusebootstraplegacy']
                    .forEach(function (key) {
                        delete this.dataObject?.properties?.[key];
                    }, this);

                // Sofort was discontinued by Klarna and removed: drop the elements
                // still stored in the form; saving the form removes them for good.
                var removedSofortElements = 0;
                (function dropSofortElements(node) {
                    if (!node || !Array.isArray(node.children)) {
                        return;
                    }
                    node.children = node.children.filter(function (child) {
                        if (child && child.properties && child.properties.bfType === 'bfSofortueberweisung') {
                            removedSofortElements++;
                            return false;
                        }
                        return true;
                    });
                    node.children.forEach(dropSofortElements);
                })(this.dataObject);
                this.containsPayment = function containsPayment(node) {
                    return !!node && Array.isArray(node.children) && node.children.some(function (child) {
                        var type = child && child.properties ? child.properties.bfType : '';
                        return type === 'bfPayPal' || type === 'bfStripe' || containsPayment(child);
                    });
                };
                // Without its only payment the form would become free: saving it
                // without a new payment unpublishes it (QuickmodeModel, Options tab).
                this.lostSofortOnlyPayment = removedSofortElements > 0 && !this.containsPayment(this.dataObject);
                if (this.lostSofortOnlyPayment) {
                    Joomla.renderMessages({ warning: [Joomla.Text._('COM_BREEZINGFORMSNG_QM_SOFORT_ONLY_UNPUBLISHED')] });
                } else if (removedSofortElements > 0) {
                    Joomla.renderMessages({ warning: [Joomla.Text._('COM_BREEZINGFORMSNG_QM_SOFORT_REMOVED')] });
                }
                this.quickModeIconBase = BFQMConfig.iconBase;
                this.treeModel = new QuickmodeTreeModel(this.dataObject);

                // The editor keeps its changes in one JSON tree until the form is
                // submitted.  Snapshotting that tree makes undo/redo deterministic
                // for property, insertion, deletion and move operations alike.
                var history = createQuickmodeHistory(appScope);
                this.history = history;
                installQuickmodeModificationIndicators(appScope, history);

                Object.assign(this, BFQMElements);

                installQuickmodeTreeMethods(appScope);

                /**
                 Element properties
                 */

                // TEXTFIELD
                window.BFQM.installPropertyHandlers(this);


                /**
                 Main application
                 */
                // On a saved form the option tabs stand in the bar of the editor, in
                // place of the "Options" tab; their panes stay in its pane (#fragment-3).
                // A form not saved yet keeps that tab, which asks to save first.
                var editorNav = document.querySelector('#menutab > ul.nav');
                var optionsPane = document.getElementById('fragment-3');
                var optionTabs = Array.from(document.querySelectorAll('#bfOptionsFormTabs [data-bs-toggle="tab"]'));

                optionTabs.forEach(function (button) {
                    // An instance made before the move would keep looking at the former bar.
                    bootstrap.Tab.getInstance(button)?.dispose();
                    button.classList.remove('active');
                    button.setAttribute('aria-selected', 'false');
                    // Its pane too, or it would stay open below the first tab picked.
                    document.querySelector(button.dataset.bsTarget)?.classList.remove('active', 'show');
                    button.dataset.bfngOptionTab = '';
                    editorNav.appendChild(button.parentElement);
                });
                // Keep General last in the main editor bar.
                if (optionTabs.length) {
                    editorNav.appendChild(optionTabs[0].parentElement);
                }
                document.getElementById('bfOptionsFormTabs')?.remove();
                initTreeToggle(editorNav);
                initFormPermissions();
                editorNav?.addEventListener('show.bs.tab', function (event) {
                    var inOptions = event.target.id === 'fragment-3-tab' || 'bfngOptionTab' in event.target.dataset;
                    optionsPane.classList.toggle('active', inOptions);
                    optionsPane.classList.toggle('show', inOptions);
                });

                this.showOptionsTab = function (button) {
                    var tab = button || optionTabs[0] || document.getElementById('fragment-3-tab');

                    if (tab) {
                        bootstrap.Tab.getOrCreateInstance(tab).show();
                    }
                };

                // The options are form-level settings: only the form root shows them.
                // Their fields stay in the DOM, so saving from another node still posts them.
                this.toggleOptionsTab = function (visible) {
                    var optionsTab = document.getElementById('fragment-3-tab');

                    if (!optionsTab) {
                        return;
                    }

                    var tabs = optionTabs.length ? optionTabs : [optionsTab];

                    if (!visible && tabs.some(function (tab) { return tab.classList.contains('active'); })) {
                        bootstrap.Tab.getOrCreateInstance(document.getElementById('fragment-1-tab')).show();
                    }

                    optionsTab.parentElement.classList.toggle('d-none', !visible || optionTabs.length > 0);
                    optionTabs.forEach(function (tab) {
                        tab.parentElement.classList.toggle('d-none', !visible);
                    });
                };

                this.toggleProperties = function (property) {
                    JQuery('.bfProperties').css('display', 'none');
                    JQuery('#' + property).css('display', '');
                };

                // The form root shows its validity period, a field its validation
                // rules; a page, a section or a field without rules has no such tab.
                this.toggleValidation = function (property) {
                    JQuery('.bfValidation').css('display', 'none');

                    var tab = document.getElementById('fragment-4-tab');

                    if (!tab) {
                        return;
                    }

                    // The label only: the tab also holds the count of the field's rules.
                    document.getElementById('bfValidationTabLabel').textContent = Joomla.Text._(property === 'bfFormValidation'
                        ? 'COM_BREEZINGFORMSNG_AVAILABILITY'
                        : 'COM_BREEZINGFORMSNG_ELEMENT_VALIDATION');

                    var visible = property === 'bfFormValidation'
                        || (property === 'bfElementValidationPanel'
                            && document.getElementById('bfValidationScript').style.display !== 'none');

                    if (visible) {
                        JQuery('#' + property).css('display', '');
                    } else if (tab.classList.contains('active')) {
                        bootstrap.Tab.getOrCreateInstance(document.getElementById('fragment-1-tab')).show();
                    }

                    tab.parentElement.classList.toggle('d-none', !visible);
                };

                this.toggleAdvanced = function (property) {
                    JQuery('.bfAdvanced').css('display', 'none');
                    JQuery('#' + property).css('display', '');

                    var tab = document.getElementById('fragment-2-tab');
                    var panel = document.getElementById(property);

                    if (!tab || !panel) {
                        return;
                    }

                    var visible = panel.querySelector('input, select, textarea, button') !== null;

                    if (!visible && tab.classList.contains('active')) {
                        bootstrap.Tab.getOrCreateInstance(document.getElementById('fragment-1-tab')).show();
                    }

                    tab.parentElement.classList.toggle('d-none', !visible);
                };

                // Only a field has initialisation and action scripts; any other
                // node has no Scripts tab.
                this.toggleScripts = function (isElement) {
                    var tab = document.getElementById('fragment-5-tab');

                    if (!tab) {
                        return;
                    }

                    var visible = isElement === true
                        && ['bfInitScript', 'bfActionScript'].some(function (id) {
                            return document.getElementById(id).style.display !== 'none';
                        });

                    if (!visible && tab.classList.contains('active')) {
                        bootstrap.Tab.getOrCreateInstance(document.getElementById('fragment-1-tab')).show();
                    }

                    tab.parentElement.classList.toggle('d-none', !visible);
                };

                initializeQuickmodeTreeController(appScope);

                // A Stripe amount from a field must name a field of the form, or
                // every payment would be refused on the site.
                this.stripeAmountFieldsAreSet = function () {
                    var items = [];
                    appScope.getItemsFlattened(appScope.dataObject, items);
                    var names = items.map(function (item) { return item.properties.bfName; });
                    var missing = items.find(function (item) {
                        var properties = item.properties;
                        return properties.bfType === 'bfStripe'
                            && properties.amountSource === 'field'
                            && names.indexOf(properties.amountField) === -1;
                    });

                    if (missing) {
                        appScope.showEditorErrors(BFQMConfig.labels['COM_BREEZINGFORMSNG_QM_STRIPE_AMOUNT_FIELD_MISSING'].replace('%s', missing.properties.bfName));
                    }

                    return !missing;
                };

                // Leaving a field writes its name unchecked: the whole tree is checked before a save.
                this.fieldNamesAreUnique = function () {
                    var duplicate = appScope.treeModel.findDuplicateName();

                    if (duplicate) {
                        appScope.showEditorErrors(BFQMConfig.labels['COM_BREEZINGFORMSNG_ERROR_NAME_EXISTS'] + ' ' + duplicate.properties.bfName + ' (' + duplicate.properties.label + ')');
                    }

                    return !duplicate;
                };

                this.saveButton = function () {
                    var error = false;
                    var errors = [];
                    var firstField = null;
                    var nameCharacters = /^([a-zA-Z0-9_]+)$/;

                    function fail(message, selector) {
                        errors.push(message);
                        error = true;
                        if (!firstField) {
                            firstField = selector;
                        }
                    }

                    if (appScope.selectedTreeElement) {

                        switch (appScope.getNodeClass(appScope.selectedTreeElement)) {
                            case 'bfQuickModeRootClass':
                                var formTitle = JQuery.trim(JQuery('#bfFormTitle').val());
                                if (formTitle == '') {
                                    fail(BFQMConfig.labels['COM_BREEZINGFORMSNG_ERROR_ENTER_TITLE'], '#bfFormTitle');
                                }
                                if (JQuery.trim(JQuery('#bfFormName').val()) == '' && formTitle != '') {
                                    JQuery('#bfFormName').val(formTitle.replace(/[^a-zA-Z0-9]+/g, '_').replace(/^_+|_+$/g, '').toLowerCase());
                                }
                                if (JQuery.trim(JQuery('#bfFormName').val()) == '') {
                                    fail(BFQMConfig.labels['COM_BREEZINGFORMSNG_ERROR_ENTER_NAME'], '#bfFormName');
                                }
                                if (!nameCharacters.test(JQuery('#bfFormName').val())) {
                                    fail(BFQMConfig.labels['COM_BREEZINGFORMSNG_ERROR_ENTER_NAME_CHARACTERS'], '#bfFormName');
                                }
                                if (!error) {
                                    appScope.saveFormProperties();
                                }
                                break;
                            case 'bfQuickModeSectionClass':
                                if (JQuery.trim(JQuery('#bfSectionName').val()) == '') {
                                    fail(BFQMConfig.labels['COM_BREEZINGFORMSNG_ERROR_ENTER_NAME'], '#bfSectionName');
                                }
                                if (!error) {
                                    appScope.saveSectionProperties();
                                }
                                break;
                            case 'bfQuickModeElementClass':
                                if (JQuery.trim(JQuery('#bfElementLabel').val()) == '') {
                                    fail(BFQMConfig.labels['COM_BREEZINGFORMSNG_ERROR_ENTER_LABEL'], '#bfElementLabel');
                                }
                                if (JQuery.trim(JQuery('#bfElementName').val()) == '') {
                                    fail(BFQMConfig.labels['COM_BREEZINGFORMSNG_ERROR_ENTER_NAME'], '#bfElementName');
                                }
                                if (!nameCharacters.test(JQuery('#bfElementName').val())) {
                                    fail(BFQMConfig.labels['COM_BREEZINGFORMSNG_ERROR_ENTER_NAME_CHARACTERS'], '#bfElementName');
                                }

                                if (appScope.treeModel.findDuplicateName(JQuery('#bfElementName').val(), appScope.selectedTreeElement.attributes.id)) {
                                    fail(BFQMConfig.labels['COM_BREEZINGFORMSNG_ERROR_NAME_EXISTS'] + " " + JQuery.trim(JQuery('#bfElementName').val()) + " (" + JQuery.trim(JQuery('#bfElementLabel').val()) + ")", '#bfElementName');
                                }


                                if (!error) {
                                    appScope.saveSelectedElementProperties();
                                }
                                break;
                            case 'bfQuickModePageClass':
                                appScope.savePageProperties();
                                break;
                        }
                        if (error) {
                            appScope.showEditorErrors(errors, firstField);
                        } else if (editorErrorsShown) {
                            editorErrorsShown = false;
                            Joomla.removeMessages();
                        }
                        if (!error) {
                            // TODO: remove the 2nd refresh if found out why this works only on the 2nd
                            appScope.refreshTree();
                            appScope.refreshTree();

                            JQuery(".bfFadingMessage").html(BFQMConfig.labels['COM_BREEZINGFORMSNG_SETTINGS_UPDATED']);
                            JQuery(".bfFadingMessage").fadeIn(1000);
                            setTimeout('JQuery(".bfFadingMessage").fadeOut(1000);', 1500);
                        }
                    }
                    return !error;
                };

                installQuickmodeElementController(appScope);

                // #menutab is now a native Bootstrap 5 nav-tabs/tab-content
                // pair (see QuickmodeHtml::render()) - no JS init call
                // needed, data-bs-toggle="tab" wires it up on its own.
            }

            window.addEventListener('load', function () {

                app = new BF_QuickModeApp();
                // Exposed read-only for quickmode-form-dirty.js's "unsaved changes"
                // badge, which needs to detect tree structure edits (create/move/
                // delete) alongside bfForm's own field changes - those mutate
                // app.dataObject directly (see onmove/create/remove above),
                // outside of any form this script's own listeners can see.
                window.BFQMApp = app;
                // Reads the root node's own properties directly rather than going
                // through getProperties(app.selectedTreeElement): the initial root
                // selection now happens in the tree's ready.jstree handler (jsTree 3
                // parses its data asynchronously via core.worker), which fires after
                // this load handler returns - selectedTreeElement would still be null
                // here, silently skipping this sync entirely.
                var item = app.findDataObjectItem('bfQuickModeRoot', app.dataObject);
                if (item && item.properties) {
                    item.properties.title = BFQMConfig.formTitle;
                    item.properties.name = BFQMConfig.formName;
                    item.properties.description = BFQMConfig.formDesc;
                    item.properties.mailRecipient = BFQMConfig.formEmailadr;
                    item.properties.mailNotification = BFQMConfig.formEmailntf;
                    loadedSubmittedScript = {
                        condition: item.properties.submittedScriptCondidtion,
                        code: item.properties.submittedScriptCode
                    };
                    // data.title is the tree's own display label - a separate
                    // field from properties.title, only ever kept in sync by
                    // saveFormProperties() (itself only triggered by switching
                    // tree selection away from root, or saveButton()'s root
                    // branch). Without this, a freshly created form's root node
                    // keeps showing its raw internal id in the tree until the
                    // user happens to select another node at least once.
                    if (item.data) {
                        item.data.title = BFQMConfig.formTitle;
                    }
                }
                app.history.initialize();
                // Options can only be restored after the application exists.
                // DOM ready may precede window.load while mail editors load.
                if (location.hash === '#fragment-3') {
                    app.showOptionsTab();
                }
                window.dispatchEvent(new CustomEvent('bfqm:ready'));
            });

            registerQuickmodeElementCode(function () { return app; });

            var loadedSubmittedScript = {};
            var quickmodeSave = createQuickmodeSave({
                getApp: function () { return app; },
                getLoadedSubmittedScript: function () { return loadedSubmittedScript; },
                config: BFQMConfig,
                editor: JoomlaEditor
            });

            function makeModalDraggable(modalId) {
                var modal = document.getElementById(modalId);

                if (!modal) {
                    return;
                }

                var dialog = modal.querySelector('.modal-dialog');
                var header = modal.querySelector('.modal-header');
                var drag = null;

                if (!dialog || !header) {
                    return;
                }

                header.addEventListener('pointerdown', function (event) {
                    if (event.button !== 0 || event.target.closest('[data-bs-dismiss="modal"]')) {
                        return;
                    }

                    var bounds = dialog.getBoundingClientRect();

                    dialog.style.position = 'fixed';
                    dialog.style.margin = '0';
                    dialog.style.width = bounds.width + 'px';
                    dialog.style.left = bounds.left + 'px';
                    dialog.style.top = bounds.top + 'px';
                    drag = {
                        pointerId: event.pointerId,
                        offsetX: event.clientX - bounds.left,
                        offsetY: event.clientY - bounds.top
                    };
                    header.setPointerCapture(event.pointerId);
                    event.preventDefault();
                });

                header.addEventListener('pointermove', function (event) {
                    if (!drag || drag.pointerId !== event.pointerId) {
                        return;
                    }

                    var bounds = dialog.getBoundingClientRect();
                    var left = Math.max(0, Math.min(event.clientX - drag.offsetX, window.innerWidth - bounds.width));
                    var top = Math.max(0, Math.min(event.clientY - drag.offsetY, window.innerHeight - bounds.height));

                    dialog.style.left = left + 'px';
                    dialog.style.top = top + 'px';
                });

                function stopDragging(event) {
                    if (!drag || drag.pointerId !== event.pointerId) {
                        return;
                    }

                    drag = null;
                    header.releasePointerCapture(event.pointerId);
                }

                header.addEventListener('pointerup', stopDragging);
                header.addEventListener('pointercancel', stopDragging);
            }

            JQuery(document).ready(function () {

                makeModalDraggable('bfPreviewModal');
                makeModalDraggable('bfPreviewModal2');

                JQuery('#adminForm').get(0).onsubmit = function () {
                    return false;
                };

                JQuery('joomla-toolbar-button').each(function () {
                    // Own these actions before Joomla's child button submits adminForm.
                    // Cancelling a bubbling click is too late: form.submit() already ran.
                    this.addEventListener('click', function (e) {

                    let pressbutton = JQuery(this).attr('task');

                    // Other toolbar actions keep their native behaviour.
                    if (!['save', 'close', 'preview', 'preview_site'].includes(pressbutton)) {
                        return;
                    }

                    e.preventDefault();
                    e.stopImmediatePropagation();

                    if (this.disabled) {
                        return;
                    }

                    // A keyboard shortcut still reaches the toolbar of a locked editor.
                    if (document.getElementById('bfQuickModeWrapper').inert) {
                        return;
                    }

                    var form = document.adminForm;

                    switch (pressbutton) {

                        case 'close':
                            JQuery('#adminForm').get(0).onsubmit = function () {
                                return false;
                            };
                            // quickmode.close checks the form in before going back to the list.
                            var closeUrl = "index.php?option=com_breezingformsng&task=quickmode.close&form="
                                + encodeURIComponent(form.form.value) + "&" + Joomla.getOptions('csrf.token') + "=1";
                            // Same confirmation as the other edit screens, instead of the browser's leave prompt.
                            if (window.bfngQuickModeUnsaved && window.bfngQuickModeUnsaved.isDirty()) {
                                window.bfngConfirmDiscard().then(function (confirmed) {
                                    if (confirmed) {
                                        window.bfngQuickModeUnsaved.discard();
                                        location.href = closeUrl;
                                    }
                                });
                                break;
                            }
                            location.href = closeUrl;
                            break;
                        case 'save':

                            JQuery('#adminForm').get(0).onsubmit = function () {
                                return false;
                            };

                            if (!app.saveButton() || !app.fieldNamesAreUnique() || !app.stripeAmountFieldsAreSet()) {
                                quickmodeSave.reset();
                                return;
                            }

                            if (quickmodeSave.isSaving()) {
                                return;
                            }

                            // Said before anything is sent: the tree and the options are saved apart.
                            if (window.bfngValidity.limitWithoutRecords(app.dataObject)) {
                                Joomla.renderMessages({
                                    error: [Joomla.Text._('COM_BREEZINGFORMSNG_VALIDITY_LIMIT_NEEDS_RECORDS')]
                                });
                                return;
                            }

                            quickmodeSave.start(form, function () {
                                if (app.lostSofortOnlyPayment && !app.containsPayment(app.dataObject)) {
                                    JQuery('#jf_published').val('0');
                                }
                            });

                            break;
                        case 'preview':

                            jQuery('#adminForm').get(0).onsubmit = function () {
                                return false;
                            };
                            bootstrap.Modal.getOrCreateInstance(document.getElementById('bfPreviewModal')).show();

                            break;
                        case 'preview_site':

                            jQuery('#adminForm').get(0).onsubmit = function () {
                                return false;
                            };
                            bootstrap.Modal.getOrCreateInstance(document.getElementById('bfPreviewModal2')).show();

                            break;
                    }

                    return false;
                    }, true);
                });

            });

            function addslashes(str) {
                return (str + '').replace(/([\\"'])/g, "\\$1").replace(/\0/g, "\\0");
            }

}());
