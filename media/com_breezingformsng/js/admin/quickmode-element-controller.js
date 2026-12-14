/** QuickMode page/section/element creation, type changes and element script commands. */
/* global BFQMConfig */
import { JoomlaEditor } from 'editor-api';

export function installQuickmodeElementController(appScope) {
    JQuery('#bfNewSectionButton').click(
        function () {
            var id = "bfQuickModeSection" + (Math.floor(Math.random() * 100000));
            var obj = {
                attributes: {
                    "class": 'bfQuickModeSectionClass',
                    id: id,
                    mdata: JSON.stringify({ deletable: true, type: 'section' })
                },
                properties: {
                    bfType: 'normal',
                    type: 'section',
                    displayType: 'breaks',
                    title: "untitled section",
                    name: id,
                    description: '',
                    off: false
                }
                ,
                state: "open",
                data: { title: "untitled section", icon: BFQMConfig.iconBase + 'icon_section.png' },
                children: []
            };
            appScope.createTreeItem(obj, function () {
                appScope.selectTreeBranch(id);
            });
        }
    );

    // The method of an anti-robot element is a type of its own behind a single entry of the list.
    JQuery('#bfRobotMethod').change(
        function () {
            JQuery('#bfElementType').val(this.value).trigger('change');
        }
    );

    // A new element of one #bfElementType option, shared with the tree menu.
    function buildElement(selected, id) {
        var obj = null;

        switch (selected) {
            case 'bfElementTypeText':
            case 'bfElementTypePassword':
            case 'bfElementTypeEmail':
            case 'bfElementTypeUrl':
            case 'bfElementTypeRobot':
            case 'bfElementTypePhone':
            case 'bfElementTypeDateTime':
            case 'bfElementTypeCountry':
            case 'bfElementTypeAddress':
                obj = appScope.createTextfield(id);
                appScope.treeModel.applyWidgetPreset(obj.properties, appScope.treeModel.getWidgetFromOption(selected));
                // Password is a Text with its "Password" option on.
                obj.properties.password = selected === 'bfElementTypePassword';
                if (selected === 'bfElementTypeRobot') {
                    // Nothing to keep in the submissions.
                    obj.properties.logging = false;
                    obj.properties.label = BFQMConfig.labels.COM_BREEZINGFORMSNG_ELEMENT_ROBOT || obj.properties.label;
                    obj.data.title = obj.properties.label;
                }
                break;
            case 'bfElementTypeRadioGroup':
                obj = appScope.createRadioGroup(id);
                break;
            case 'bfElementTypeCheckboxGroup':
                obj = appScope.createCheckboxGroup(id);
                break;
            case 'bfElementTypeCheckbox':
                obj = appScope.createCheckbox(id);
                break;
            case 'bfElementTypeConsent': {
                // A required, unchecked box with the library check of a checked box.
                obj = appScope.createCheckbox(id);
                var checks = (appScope.elementScripts.validation || []).filter(function (script) {
                    return script.name === 'ff_checked';
                });
                // Copies of it come with other packages: the standard one first.
                var check = checks.find(function (script) {
                    return script.package === 'FF';
                }) || checks[0];
                Object.assign(obj.properties, {
                    widget: 'consent',
                    consentUrl: '',
                    value: 'yes',
                    required: true,
                    label: BFQMConfig.labels.COM_BREEZINGFORMSNG_ELEMENT_CONSENT || obj.properties.label,
                    consentText: BFQMConfig.labels.COM_BREEZINGFORMSNG_CONSENT_DEFAULT_LABEL || ''
                });
                // The tree shows the short label.
                obj.data.title = obj.properties.label;
                if (check) {
                    Object.assign(obj.properties, {
                        validationCondition: 1,
                        validationId: check.id,
                        validationFunctionName: check.name,
                        validationMessage: BFQMConfig.labels.COM_BREEZINGFORMSNG_CONSENT_DEFAULT_ERROR || ''
                    });
                }
                break;
            }
            case 'bfElementTypeSelect':
                obj = appScope.createSelect(id);
                break;
            case 'bfElementTypeTextarea':
                obj = appScope.createTextarea(id);
                break;
            case 'bfElementTypeFile':
                obj = appScope.createFile(id);
                break;
            case 'bfElementTypeSubmitButton':
                obj = appScope.createSubmitButton(id);
                break;
            case 'bfElementTypeNumberInput':
                obj = appScope.createNumberInput(id);
                break;
            case 'bfElementTypeSlider':
                obj = appScope.createNumberInput(id);
                obj.properties.range = true;
                break;
            case 'bfElementTypeHidden':
                obj = appScope.createHidden(id);
                break;
            case 'bfElementTypeSeparator':
                obj = appScope.createSeparator(id);
                break;
            case 'bfElementTypeSummarize':
                obj = appScope.createSummarize(id);
                break;
            case 'bfElementTypeCaptcha':
                obj = appScope.createCaptcha(id);
                break;
            case 'bfElementTypeReCaptcha':
                obj = appScope.createReCaptcha(id);
                break;
            case 'bfElementTypeCalendar':
                obj = appScope.createCalendar(id);
                break;
            case 'bfElementTypeCalendarResponsive':
                obj = appScope.createCalendarResponsive(id);
                break;
            case 'bfElementTypeStripe':
                obj = appScope.createStripe(id);
                break;
            case 'bfElementTypeSignature':
                obj = appScope.createSignature(id);
                break;
            case 'bfElementTypePayPal':
                obj = appScope.createPayPal(id);
                break;
        }

        return obj;
    }

    appScope.buildElement = buildElement;

    JQuery('#bfElementType').change(
        function () {
            var id = "bfQuickMode" + (Math.floor(Math.random() * 10000000));
            var selected = JQuery('#bfElementType').val();
            var currentNode = appScope.selectedTreeElement
                ? appScope.findDataObjectItem(appScope.selectedTreeElement.attributes.id)
                : null;

            if ((selected === 'bfElementTypeText' || selected === 'bfElementTypePassword'
                || appScope.treeModel.getWidgetFromOption(selected) !== '')
                && currentNode && currentNode.properties && currentNode.properties.bfType === 'bfTextfield') {
                // Text and its presets are one element: keep it and its properties.
                appScope.treeModel.applyWidgetPreset(currentNode.properties, appScope.treeModel.getWidgetFromOption(selected));
                currentNode.properties.password = selected === 'bfElementTypePassword';
                appScope.refreshTree(function () {
                    appScope.selectTreeBranch(currentNode.attributes.id);
                });
                return;
            }

            var obj = buildElement(selected, id);

            if (obj) {
                var former = appScope.findDataObjectItem(appScope.selectedTreeElement.attributes.id);
                var formerOption = former ? appScope.treeModel.getElementTypeOption(former) : null;

                if (appScope.treeModel.isRobotOption(selected) && appScope.treeModel.isRobotOption(formerOption)) {
                    appScope.treeModel.carryRobotSettings(former.properties, obj.properties);
                    obj.data.title = obj.properties.label;
                }

                appScope.replaceDataObjectItem(appScope.selectedTreeElement.attributes.id, obj, appScope.dataObject);
                appScope.refreshTree(function () {
                    appScope.selectTreeBranch(id);
                });
            }
        }
    );

    appScope.formatScriptDescription = function (description) {
        if (typeof description !== 'string') {
            return '';
        }

        return description
            .replace(/\r\n/g, '\n')
            .split('\n')
            .filter(function (line) {
                return !/^\s*\/\//.test(line);
            })
            .join('\n')
            .replace(/^\n+|\n+$/g, '');
    };

    appScope.setActionScriptDescription = function () {
        for (var i = 0; i < appScope.elementScripts.action.length; i++) {
            if (JQuery('#bfActionsScriptSelection').val() == appScope.elementScripts.action[i].id) {
                JQuery('#bfActionsScriptSelectionDescription').text(appScope.formatScriptDescription(appScope.elementScripts.action[i].description));
            }
        }
    };

    JQuery('#bfActionsScriptSelection').change(
        function () {
            appScope.setActionScriptDescription();
        }
    );

    appScope.setInitScriptDescription = function () {
        for (var i = 0; i < appScope.elementScripts.init.length; i++) {
            if (JQuery('#bfInitScriptSelection').val() == appScope.elementScripts.init[i].id) {
                JQuery('#bfInitSelectionDescription').text(appScope.formatScriptDescription(appScope.elementScripts.init[i].description));
            }
        }
    };

    JQuery('#bfInitScriptSelection').change(
        function () {
            appScope.setInitScriptDescription();
        }
    );

    appScope.setValidationScriptDescription = function () {
        for (var i = 0; i < appScope.elementScripts.validation.length; i++) {
            if (JQuery('#bfValidationScriptSelection').val() == appScope.elementScripts.validation[i].id) {
                JQuery('#bfValidationScriptSelectionDescription').text(appScope.formatScriptDescription(appScope.elementScripts.validation[i].description));
            }
        }
    };

    JQuery('#bfValidationScriptSelection').change(
        function () {
            appScope.setValidationScriptDescription();
        }
    );

    JQuery('#bfNewElementButton').click(
        function () {
            var id = "bfQuickMode" + (Math.floor(Math.random() * 10000000));
            var obj = appScope.createTextfield(id);
            appScope.createTreeItem(obj, function () {
                appScope.selectTreeBranch(id);
            });
        }
    );

    JQuery('#bfNewPageButton').click(
        function () {
            var pageNumber = JQuery('#bfQuickModeRoot').children("ul").children("li").length == 0 ? 1 : JQuery('#bfQuickModeRoot').children("ul").children("li").length + 1;
            var id = "bfQuickModePage" + pageNumber;
            var pageNameNumber = pageNumber;
            var pageNames = (appScope.dataObject.children || [])
                .map(function (page) { return String(page.properties?.name || '').toLowerCase(); });
            while (pageNames.includes(('Page' + pageNameNumber).toLowerCase())) {
                pageNameNumber++;
            }
            var pageTitle = BFQMConfig.labels['COM_BREEZINGFORMSNG_PAGE'].trim() + ' ' + pageNumber;

            var obj = {
                attributes: {
                    "class": 'bfQuickModePageClass',
                    id: id,
                    mdata: JSON.stringify({ deletable: true, type: 'page' })
                },
                properties: {
                    type: 'page',
                    pageNumber: pageNumber,
                    title: pageTitle,
                    name: 'Page' + pageNameNumber,
                    pageIntro: ''
                },
                state: "open",
                data: {
                    title: pageTitle,
                    icon: BFQMConfig.iconBase + 'icon_page.png'
                },
                children: []
            };
            appScope.createTreeItem(obj, function () {
                appScope.selectTreeBranch(id);
            });
        }
    );
}

export function registerQuickmodeElementCode(getApp) {
    function createInitCode() {
        var app = getApp();
        var mdata = app.getProperties(app.selectedTreeElement);
        if (mdata) {
            var form = document.bfForm;
            var name = mdata.bfName;
            if (name == '') {
                app.showEditorErrors(BFQMConfig.labels['COM_BREEZINGFORMSNG_ERROR_ENTER_NAME'], '#bfElementName');
                return;
            } // if
            if (!confirm(BFQMConfig.labels['COM_BREEZINGFORMSNG_ELEMENTS_CREAINIT'] + "\n" + BFQMConfig.labels['COM_BREEZINGFORMSNG_ELEMENTS_EXISTAPP']))
                return;
            var code =
                "function ff_" + name + "_init(element, condition)\n" +
                "{\n" +
                "    switch (condition) {\n";
            if (form.bfInitFormEntry.checked)
                code +=
                    "        case 'formentry':\n" +
                    "            break;\n";
            if (form.bfInitPageEntry.checked)
                code +=
                    "        case 'pageentry':\n" +
                    "            break;\n";
            code +=
                "        default:;\n" +
                "    } // switch\n" +
                "} // ff_" + name + "_init\n";
            var oldcode = JoomlaEditor.get('bfInitCode').getValue();
            if (oldcode != '')
                JoomlaEditor.get('bfInitCode').setValue(
                    code +
                    "\n// -------------- " + BFQMConfig.labels['COM_BREEZINGFORMSNG_ELEMENTS_OLDBELOW'] + " --------------\n\n" +
                    oldcode);
            else
                JoomlaEditor.get('bfInitCode').setValue(code);
        }
    } // createInitCode

    function createValidationCode() {
        var app = getApp();
        var mdata = app.getProperties(app.selectedTreeElement);
        if (mdata) {
            var form = document.bfForm;
            var name = mdata.bfName;
            if (name == '') {
                app.showEditorErrors(BFQMConfig.labels['COM_BREEZINGFORMSNG_ERROR_ENTER_NAME'], '#bfElementName');
                return;
            } // if
            if (!confirm(BFQMConfig.labels['COM_BREEZINGFORMSNG_ELEMENTS_CREAVALID'] + "\n" + BFQMConfig.labels['COM_BREEZINGFORMSNG_ELEMENTS_EXISTAPP']))
                return;
            var code =
                "function ff_" + name + "_validation(element, message)\n" +
                "{\n" +
                "    if (element_fails_my_test) {\n" +
                "        if (message=='') message = element.name+\" faild in my test.\\n\"\n" +
                "        ff_validationFocus(element.name);\n" +
                "        return message;\n" +
                "    } // if\n" +
                "    return '';\n" +
                "} // ff_" + name + "_validation\n";
            var oldcode = JoomlaEditor.get('bfValidationCode').getValue();
            if (oldcode != '')
                JoomlaEditor.get('bfValidationCode').setValue(
                    code +
                    "\n// -------------- " + BFQMConfig.labels['COM_BREEZINGFORMSNG_ELEMENTS_OLDBELOW'] + " --------------\n\n" +
                    oldcode);
            else
                JoomlaEditor.get('bfValidationCode').setValue(code);
        }
    } // createValidationCode

    function createActionCode(element) {
        var app = getApp();
        var mdata = app.getProperties(app.selectedTreeElement);
        if (mdata) {
            var form = document.bfForm;
            var name = mdata.bfName;
            if (name == '') {
                app.showEditorErrors(BFQMConfig.labels['COM_BREEZINGFORMSNG_ERROR_ENTER_NAME'], '#bfElementName');
                return;
            } // if
            if (!confirm(BFQMConfig.labels['COM_BREEZINGFORMSNG_ELEMENTS_CREAACTION'] + "\n" + BFQMConfig.labels['COM_BREEZINGFORMSNG_ELEMENTS_EXISTAPP']))
                return;
            var code =
                "function ff_" + name + "_action(element, action)\n" +
                "{\n" +
                "    switch (action) {\n";
            if (form.bfActionClick)
                if (form.bfActionClick.checked)
                    code +=
                        "        case 'click':\n" +
                        "            break;\n";
            if (form.bfActionBlur)
                if (form.bfActionBlur.checked)
                    code +=
                        "        case 'blur':\n" +
                        "            break;\n";
            if (form.bfActionChange)
                if (form.bfActionChange.checked)
                    code +=
                        "        case 'change':\n" +
                        "            break;\n";
            if (form.bfActionFocus)
                if (form.bfActionFocus.checked)
                    code +=
                        "        case 'focus':\n" +
                        "            break;\n";
            if (form.bfActionSelect)
                if (form.bfActionSelect.checked)
                    code +=
                        "        case 'select':\n" +
                        "            break;\n";
            code +=
                "        default:;\n" +
                "    } // switch\n" +
                "} // ff_" + name + "_action\n";

            var oldcode = JoomlaEditor.get('bfActionCode').getValue();
            if (oldcode != '')
                JoomlaEditor.get('bfActionCode').setValue(
                    code +
                    "\n// -------------- " + BFQMConfig.labels['COM_BREEZINGFORMSNG_ELEMENTS_OLDBELOW'] + " --------------\n\n" +
                    oldcode);
            else
                JoomlaEditor.get('bfActionCode').setValue(code);
        }
    } // createActionCode

    // Called from the onclick of the "code framework" buttons of the
    // element layouts: a module keeps its functions out of window.
    window.createInitCode = createInitCode;
    window.createValidationCode = createValidationCode;
    window.createActionCode = createActionCode;
}
