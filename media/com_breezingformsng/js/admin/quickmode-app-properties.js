/* Extracted from quickmode-app.js — QuickMode element property save/populate handlers. */
import { JoomlaEditor } from 'editor-api';

/* global BFQMConfig, JQuery, jQuery, Joomla */
(function () {
    'use strict';

    window.BFQM = window.BFQM || {};

    // Validation choices are task-oriented rather than alphabetic: the common
    // "required field" check leads, followed by format checks and then choices.
    const validationScriptPriority = {
        ff_valuenotempty: 0,
        ff_anychecked: 1,
        ff_checked: 2,
        ff_unchecked: 3,
        ff_htmlvaluenotempty: 10,
        ff_validemail: 20,
        ff_validemail_repeat: 30,
        ff_url_validation: 40,
        ff_validate_date_DDMMYYYY: 50,
        ff_validate_date: 60,
        ff_integer: 70,
        ff_integer_or_empty: 80,
        ff_integeramount: 90,
        ff_real: 100,
        ff_realamount: 110,
        ff_dollaramount2dp: 120,
        ff_securitycode_entered: 130,
        ff_securitycode_ok: 140,
        ff_MaxCheckedInGroups: 180,
        ff_flashupload_not_empty: 190,
        ff_showvalidation: 200
    };

    // Without the extended mode, the list holds only the four first choices.
    const basicValidationScripts = ['ff_valuenotempty', 'ff_anychecked', 'ff_checked', 'ff_unchecked'];

    const orderedValidationScripts = (scripts) => scripts.slice().sort((left, right) => {
        const leftPriority = validationScriptPriority[left.name] ?? 1000;
        const rightPriority = validationScriptPriority[right.name] ?? 1000;

        if (leftPriority !== rightPriority) {
            return leftPriority - rightPriority;
        }

        return String(left.title || left.name).localeCompare(String(right.title || right.name));
    });

    window.BFQM.installPropertyHandlers = function (appScope) {
        function populateElementValue(id, value) {
            JQuery('#' + id).val(value);
            document.getElementById('bfUserValue-' + id)?.dispatchEvent(new Event('bfng:type-sync'));
        }

        JQuery(document).on('change bfng:clear-value', '[data-bfng-user-value-target]', function (event) {
            const clear = event.type === 'bfng:clear-value';
            const key = JQuery(this).val();
            const target = JQuery(JQuery(this).attr('data-bfng-user-value-target'));

            if ((!clear && !key) || target.length === 0) {
                return;
            }

            const raw = this.hasAttribute('data-bfng-user-value-raw') ? ', true' : '';
            target.val(clear ? '' : '<?php return UserValueResolver::current(' + JSON.stringify(key) + raw + '); ?>').trigger('change');
            // Picker changes are deliberate edits. The form's native event
            // handlers ignore synthetic change events used during population.
            if (appScope.history) {
                appScope.history.setPanelEdited(true);
                appScope.rememberModifiedPropertyField(target[0]);
                appScope.history.commitCurrent();
                appScope.refreshModificationIndicators();
            }
            JQuery(this).val('');
            this.dispatchEvent(new Event('bfng:type-sync'));
        });

        appScope.saveTextProperties = function (mdata, item) {
            mdata.value = JQuery('#bfElementTypeTextValue').val();
            mdata['value_translation'+BFQMConfig.lang] = JQuery('#bfElementTypeTextValueTrans').val();
            mdata.placeholder = JQuery('#bfElementTypeTextPlaceholder').val();
            mdata['placeholder_translation'+BFQMConfig.lang] = JQuery('#bfElementTypeTextPlaceholderTrans').val();
            mdata.bfName = JQuery('#bfElementName').val();
            mdata.logging = JQuery('#bfElementAdvancedLogging').prop('checked');
            mdata.label = JQuery('#bfElementLabel').val();
            mdata['label_translation'+BFQMConfig.lang] = JQuery('#bfElementLabelTrans').val();
            mdata.maxLength = JQuery('#bfElementTypeTextMaxLength').val();
            mdata.icon = JQuery('#bfElementTypeTextIcon').val();

            mdata.hint = JQuery('#bfElementTypeTextHint').val();
            mdata['hint_translation'+BFQMConfig.lang] = JQuery('#bfElementTypeTextHintTrans').val();

            mdata.password = JQuery('#bfElementAdvancedPassword').prop('checked');
            mdata.readonly = JQuery('#bfElementAdvancedReadOnly').prop('checked');
            mdata.mailback = JQuery('#bfElementAdvancedMailback').prop('checked');
            mdata.mailbackAsSender = JQuery('#bfElementAdvancedMailbackAsSender').prop('checked');
            mdata.mailbackfile = JQuery('#bfElementAdvancedMailbackfile').val();
            mdata.labelPosition = JQuery('#bfElementAdvancedLabelPosition').val();
            mdata.tabIndex = JQuery('#bfElementAdvancedTabIndex').val();
            mdata.off = JQuery('#bfElementAdvancedTurnOff').prop('checked');
            mdata.hideInMailback = JQuery('#bfElementAdvancedHideInMailback').prop('checked');
            mdata.hideLabel = JQuery('#bfElementAdvancedHideLabel').prop('checked');
            mdata.size = JQuery('#bfElementTypeTextSize').val();
            mdata.orderNumber = JQuery('#bfElementOrderNumber').val();
            mdata.required = JQuery('#bfElementValidationRequired').prop('checked');
            appScope.saveWidgetProperties(mdata);
            item.properties = mdata;
        };

        // Widget presets of the Textfield (phone, datetime, country, address).
        appScope.saveWidgetProperties = function (mdata) {
            var widget = appScope.treeModel.getWidgetFromOption(JQuery('#bfElementType').val());

            appScope.treeModel.applyWidgetPreset(mdata, widget);

            if (!widget) {
                return;
            }

            mdata.widgetDefaultCountry = JQuery('#bfElementTypeTextWidgetDefaultCountry').val().trim();
            mdata.widgetCountries = JQuery('#bfElementTypeTextWidgetCountries').val().trim();
            mdata.widgetShowFlags = JQuery('#bfElementTypeTextWidgetShowFlags').prop('checked');
            mdata.widgetShowDialCode = JQuery('#bfElementTypeTextWidgetShowDialCode').prop('checked');
            mdata.widgetValidate = JQuery('#bfElementTypeTextWidgetValidate').prop('checked');
            mdata.widgetMode = JQuery('#bfElementTypeTextWidgetMode').val();
            mdata.widgetMin = JQuery('#bfElementTypeTextWidgetMin').val().trim();
            mdata.widgetMax = JQuery('#bfElementTypeTextWidgetMax').val().trim();
            mdata.widgetStep = Math.max(0, parseInt(JQuery('#bfElementTypeTextWidgetStep').val(), 10) || 0);
            mdata.widgetProvider = JQuery('#bfElementTypeTextWidgetProvider').val();
            mdata.widgetMinChars = Math.max(1, parseInt(JQuery('#bfElementTypeTextWidgetMinChars').val(), 10) || 3);
            mdata.widgetFill = JQuery('#bfElementTypeTextWidgetFill').val();

            // The puzzle has its own panel: its sentence replaces the one of the hidden text panel.
            if (widget === 'robot') {
                mdata.hint = JQuery('#bfElementTypeRobotHint').val();
                mdata['hint_translation' + BFQMConfig.lang] = JQuery('#bfElementTypeRobotHintTrans').val();
            }
        };

        appScope.populateWidgetProperties = function (mdata) {
            var defaults = appScope.treeModel.applyWidgetPreset({}, 'phone');
            var read = function (key) {
                return typeof mdata[key] === 'undefined' ? defaults[key] : mdata[key];
            };

            JQuery('#bfElementTypeTextWidgetDefaultCountry').val(read('widgetDefaultCountry'));
            JQuery('#bfElementTypeTextWidgetCountries').val(read('widgetCountries'));
            JQuery('#bfElementTypeTextWidgetShowFlags').prop('checked', !!read('widgetShowFlags'));
            JQuery('#bfElementTypeTextWidgetShowDialCode').prop('checked', !!read('widgetShowDialCode'));
            JQuery('#bfElementTypeTextWidgetValidate').prop('checked', !!read('widgetValidate'));
            JQuery('#bfElementTypeTextWidgetMode').val(read('widgetMode'));
            JQuery('#bfElementTypeTextWidgetMin').val(read('widgetMin'));
            JQuery('#bfElementTypeTextWidgetMax').val(read('widgetMax'));
            JQuery('#bfElementTypeTextWidgetStep').val(read('widgetStep'));
            JQuery('#bfElementTypeTextWidgetProvider').val(read('widgetProvider'));
            JQuery('#bfElementTypeTextWidgetMinChars').val(read('widgetMinChars'));
            JQuery('#bfElementTypeTextWidgetFill').val(read('widgetFill'));
            JQuery('#bfElementTypeRobotHint').val(mdata.hint || '');
            JQuery('#bfElementTypeRobotHintTrans').val(mdata['hint_translation' + BFQMConfig.lang] || '');
            appScope.refreshWidgetRows();
        };

        // Shows the widget options of the selected preset only.
        appScope.refreshWidgetRows = function () {
            var widget = appScope.treeModel.getWidgetFromOption(JQuery('#bfElementType').val());

            JQuery('#bfElementTypeTextWidgetOptions').css('display', widget ? '' : 'none');
            JQuery('#bfElementTypeTextWidgetOptions .bfngWidgetRow').each(function () {
                var widgets = (JQuery(this).attr('data-widgets') || '').split(' ');

                JQuery(this).css('display', widgets.indexOf(widget) !== -1 ? '' : 'none');
            });
        };

        appScope.populateTextProperties = function (mdata) {

            populateElementValue('bfElementTypeTextValue', mdata.value);
            JQuery('#bfElementTypeTextValueTrans').val(typeof mdata['value_translation'+BFQMConfig.lang] != "undefined" ? mdata['value_translation'+BFQMConfig.lang] : "");

            if (typeof mdata.placeholder == "undefined") {
                mdata['placeholder'] = '';
            }
            JQuery('#bfElementTypeTextPlaceholder').val(mdata.placeholder);
            JQuery('#bfElementTypeTextPlaceholderTrans').val(typeof mdata['placeholder_translation'+BFQMConfig.lang] != "undefined" ? mdata['placeholder_translation'+BFQMConfig.lang] : "");

            JQuery('#bfElementName').val(mdata.bfName);
            JQuery('#bfElementLabel').val(mdata.label);
            JQuery('#bfElementLabelTrans').val(typeof mdata['label_translation'+BFQMConfig.lang] != "undefined" ? mdata['label_translation'+BFQMConfig.lang] : "");
            JQuery('#bfElementAdvancedLogging').prop('checked', !!mdata.logging);
            JQuery('#bfElementTypeTextMaxLength').val(mdata.maxLength);

            JQuery('#bfElementTypeTextHint').val(mdata.hint);
            JQuery('#bfElementTypeTextHintTrans').val(typeof mdata['hint_translation'+BFQMConfig.lang] != "undefined" ? mdata['hint_translation'+BFQMConfig.lang] : "");

            JQuery('#bfElementAdvancedPassword').prop('checked', !!mdata.password);
            JQuery('#bfElementAdvancedReadOnly').prop('checked', !!mdata.readonly);
            JQuery('#bfElementAdvancedMailback').prop('checked', !!mdata.mailback);
            JQuery('#bfElementAdvancedMailbackAsSender').prop('checked', !!mdata.mailbackAsSender);
            JQuery('#bfElementAdvancedMailbackfile').val(mdata.mailbackfile);
            JQuery('#bfElementAdvancedLabelPosition').val(mdata.labelPosition);
            JQuery('#bfElementAdvancedTabIndex').val(mdata.tabIndex);
            JQuery('#bfElementAdvancedHideInMailback').prop('checked', !!mdata.hideInMailback);
            JQuery('#bfElementAdvancedTurnOff').prop('checked', !!mdata.off);
            JQuery('#bfElementAdvancedHideLabel').prop('checked', !!mdata.hideLabel);
            JQuery('#bfElementTypeTextSize').val(mdata.size);
            JQuery('#bfElementOrderNumber').val(mdata.orderNumber);
            JQuery('#bfElementValidationRequired').prop('checked', !!mdata.required);

            JQuery('#bfElementTypeTextIcon').val(mdata.icon);
            appScope.populateWidgetProperties(mdata);
        };

        // TEXTAREA
        appScope.saveTextareaProperties = function (mdata, item) {
            mdata.value = JQuery('#bfElementTypeTextareaValue').val();
            mdata['value_translation'+BFQMConfig.lang] = JQuery('#bfElementTypeTextareaValueTrans').val();

            mdata.placeholder = JQuery('#bfElementTypeTextareaPlaceholder').val();
            mdata['placeholder_translation'+BFQMConfig.lang] = JQuery('#bfElementTypeTextareaPlaceholderTrans').val();

            mdata.is_html = JQuery('#bfElementTypeTextareaIsHtml').prop('checked');
            mdata.bfName = JQuery('#bfElementName').val();
            mdata.logging = JQuery('#bfElementTextareaAdvancedLogging').prop('checked');

            mdata.label = JQuery('#bfElementLabel').val();
            mdata['label_translation'+BFQMConfig.lang] = JQuery('#bfElementLabelTrans').val();

            mdata.hint = JQuery('#bfElementTypeTextareaHint').val();
            mdata['hint_translation'+BFQMConfig.lang] = JQuery('#bfElementTypeTextareaHintTrans').val();
            mdata.icon = JQuery('#bfElementTypeTextareaIcon').val();


            mdata.width = JQuery('#bfElementTypeTextareaWidth').val();
            mdata.height = JQuery('#bfElementTypeTextareaHeight').val();
            mdata.maxlength = JQuery('#bfElementTypeTextareaMaxLength').val();
            mdata.showMaxlengthCounter = JQuery('#bfElementTypeTextareaMaxLengthShow').prop('checked');
            mdata.labelPosition = JQuery('#bfElementAdvancedLabelPosition').val();
            mdata.tabIndex = JQuery('#bfElementAdvancedTabIndex').val();
            mdata.hideInMailback = JQuery('#bfElementAdvancedHideInMailback').prop('checked');
            mdata.off = JQuery('#bfElementAdvancedTurnOff').prop('checked');
            mdata.hideLabel = JQuery('#bfElementTextareaAdvancedHideLabel').prop('checked');
            mdata.orderNumber = JQuery('#bfElementTextareaAdvancedOrderNumber').val();
            mdata.required = JQuery('#bfElementValidationRequired').prop('checked');
            item.properties = mdata;
        };

        appScope.populateTextareaProperties = function (mdata) {
            populateElementValue('bfElementTypeTextareaValue', mdata.value);
            JQuery('#bfElementTypeTextareaValueTrans').val(typeof mdata['value_translation'+BFQMConfig.lang] != "undefined" ? mdata['value_translation'+BFQMConfig.lang] : "");

            if (typeof mdata.placeholder == "undefined") {
                mdata['placeholder'] = '';
            }
            JQuery('#bfElementTypeTextareaPlaceholder').val(mdata.placeholder);
            JQuery('#bfElementTypeTextareaPlaceholderTrans').val(typeof mdata['placeholder_translation'+BFQMConfig.lang] != "undefined" ? mdata['placeholder_translation'+BFQMConfig.lang] : "");

            JQuery('#bfElementTypeTextareaIsHtml').prop('checked', !!mdata.is_html);
            JQuery('#bfElementName').val(mdata.bfName);

            JQuery('#bfElementLabel').val(mdata.label);
            JQuery('#bfElementLabelTrans').val(typeof mdata['label_translation'+BFQMConfig.lang] != "undefined" ? mdata['label_translation'+BFQMConfig.lang] : "");

            JQuery('#bfElementTextareaAdvancedLogging').prop('checked', !!mdata.logging);

            JQuery('#bfElementTypeTextareaHint').val(mdata.hint);
            JQuery('#bfElementTypeTextareaHintTrans').val(typeof mdata['hint_translation'+BFQMConfig.lang] != "undefined" ? mdata['hint_translation'+BFQMConfig.lang] : "");

            JQuery('#bfElementAdvancedLabelPosition').val(mdata.labelPosition);
            JQuery('#bfElementAdvancedTabIndex').val(mdata.tabIndex);
            JQuery('#bfElementAdvancedHideInMailback').prop('checked', !!mdata.hideInMailback);
            JQuery('#bfElementAdvancedTurnOff').prop('checked', !!mdata.off);
            JQuery('#bfElementTextareaAdvancedHideLabel').prop('checked', !!mdata.hideLabel);
            JQuery('#bfElementTypeTextareaWidth').val(mdata.width);
            JQuery('#bfElementTypeTextareaHeight').val(mdata.height);
            JQuery('#bfElementTypeTextareaIsHtml').val(mdata.is_html);
            // compat 723
            if (typeof mdata.maxlength == "undefined") {
                mdata["maxlength"] = 0;
            }
            if (typeof mdata.showMaxlengthCounter == "undefined") {
                mdata["showMaxlengthCounter"] = true;
            }
            // end compat 723
            JQuery('#bfElementTypeTextareaMaxLength').val(!isNaN(mdata.maxlength) ? mdata.maxlength : 0);
            JQuery('#bfElementTypeTextareaMaxLengthShow').prop('checked', !!mdata.showMaxlengthCounter);
            JQuery('#bfElementTextareaAdvancedOrderNumber').val(mdata.orderNumber);
            JQuery('#bfElementValidationRequired').prop('checked', !!mdata.required);

            JQuery('#bfElementTypeTextareaIcon').val(mdata.icon);
        };

        // NUMBER ELEMENT
        appScope.saveNumberInputProperties = function (mdata, item) {
            mdata.value = JQuery('#bfElementTypeNumberInputValue').val();
            mdata['value_translation'+BFQMConfig.lang] = JQuery('#bfElementTypeNumberInputValueTrans').val();
            mdata.placeholder = JQuery('#bfElementTypeNumberInputPlaceholder').val();
            mdata['placeholder_translation'+BFQMConfig.lang] = JQuery('#bfElementTypeNumberInputPlaceholderTrans').val();
            mdata.bfName = JQuery('#bfElementName').val();
            mdata.logging = JQuery('#bfElementNumberInputAdvancedLogging').prop('checked');
            mdata.range = JQuery('#bfElementNumberInputAdvancedRange').prop('checked');
            // A rating replaces the number input or the slider; its bounds are the minimum and maximum.
            mdata.ratingStyle = JQuery('#bfElementTypeNumberInputRatingStyle').val() || '';
            mdata.widget = mdata.ratingStyle ? 'rating' : '';
            mdata.ratingLow = JQuery('#bfElementTypeNumberInputRatingLow').val();
            mdata.ratingHigh = JQuery('#bfElementTypeNumberInputRatingHigh').val();
            mdata.ratingLarge = JQuery('#bfElementTypeNumberInputRatingLarge').prop('checked');
            mdata.ratingColor = JQuery('#bfElementTypeNumberInputRatingColor').val().trim();
            mdata.label = JQuery('#bfElementLabel').val();
            mdata['label_translation'+BFQMConfig.lang] = JQuery('#bfElementLabelTrans').val();
            mdata.maxLength = JQuery('#bfElementTypeNumberInputMaxLength').val();
            mdata.icon = JQuery('#bfElementTypeNumberInputIcon').val();

            mdata.hint = JQuery('#bfElementTypeNumberInputHint').val();
            mdata['hint_translation'+BFQMConfig.lang] = JQuery('#bfElementTypeNumberInputHintTrans').val();

            mdata.labelPosition = JQuery('#bfElementAdvancedLabelPosition').val();
            mdata.tabIndex = JQuery('#bfElementAdvancedTabIndex').val();
            mdata.off = JQuery('#bfElementAdvancedTurnOff').prop('checked');
            mdata.hideInMailback = JQuery('#bfElementAdvancedHideInMailback').prop('checked');
            mdata.hideLabel = JQuery('#bfElementNumberInputAdvancedHideLabel').prop('checked');
            mdata.size = JQuery('#bfElementTypeNumberInputSize').val();
            mdata.orderNumber = JQuery('#bfElementNumberInputOrderNumber').val();
            mdata.required = JQuery('#bfElementValidationRequired').prop('checked');

            mdata.step = JQuery('#bfElementNumberInputAdvancedStep').val();
            mdata.decimals = JQuery('#bfElementNumberInputAdvancedDecimals').val();
            mdata.percent = JQuery('#bfElementNumberInputAdvancedPercent').prop('checked');
            mdata.min = JQuery('#bfElementNumberInputAdvancedMin').val();
            mdata.max = JQuery('#bfElementNumberInputAdvancedMax').val();

            item.properties = mdata;
        };

        appScope.populateNumberInputProperties = function (mdata) {

            JQuery('#bfElementTypeNumberInputValue').val(mdata.value);
            JQuery('#bfElementTypeNumberInputValueTrans').val(typeof mdata['value_translation'+BFQMConfig.lang] != "undefined" ? mdata['value_translation'+BFQMConfig.lang] : "");

            if (typeof mdata.placeholder == "undefined") {
                mdata['placeholder'] = '';
            }
            JQuery('#bfElementTypeNumberInputPlaceholder').val(mdata.placeholder);
            JQuery('#bfElementTypeNumberInputPlaceholderTrans').val(typeof mdata['placeholder_translation'+BFQMConfig.lang] != "undefined" ? mdata['placeholder_translation'+BFQMConfig.lang] : "");

            JQuery('#bfElementName').val(mdata.bfName);
            JQuery('#bfElementLabel').val(mdata.label);
            JQuery('#bfElementLabelTrans').val(typeof mdata['label_translation'+BFQMConfig.lang] != "undefined" ? mdata['label_translation'+BFQMConfig.lang] : "");
            JQuery('#bfElementNumberInputAdvancedLogging').prop('checked', !!mdata.logging);
            JQuery('#bfElementNumberInputAdvancedRange').prop('checked', !!mdata.range);
            JQuery('#bfElementTypeNumberInputRatingStyle').val(mdata.ratingStyle || '')
                .off('change.bfngRating').on('change.bfngRating', function () {
                    JQuery('.bfngRatingRow').toggle(this.value !== '');
                });
            JQuery('.bfngRatingRow').toggle(!!mdata.ratingStyle);
            JQuery('#bfElementTypeNumberInputRatingLow').val(mdata.ratingLow || '');
            JQuery('#bfElementTypeNumberInputRatingHigh').val(mdata.ratingHigh || '');
            JQuery('#bfElementTypeNumberInputRatingLarge').prop('checked', !!mdata.ratingLarge);
            JQuery('#bfElementTypeNumberInputRatingColor').val(mdata.ratingColor || '');
            JQuery('#bfElementTypeNumberInputMaxLength').val(mdata.maxLength);

            JQuery('#bfElementTypeNumberInputHint').val(mdata.hint);
            JQuery('#bfElementTypeNumberInputHintTrans').val(typeof mdata['hint_translation'+BFQMConfig.lang] != "undefined" ? mdata['hint_translation'+BFQMConfig.lang] : "");
        
            JQuery('#bfElementAdvancedLabelPosition').val(mdata.labelPosition);
            JQuery('#bfElementAdvancedTabIndex').val(mdata.tabIndex);
            JQuery('#bfElementAdvancedHideInMailback').prop('checked', !!mdata.hideInMailback);
            JQuery('#bfElementAdvancedTurnOff').prop('checked', !!mdata.off);
            JQuery('#bfElementNumberInputAdvancedHideLabel').prop('checked', !!mdata.hideLabel);
            JQuery('#bfElementTypeNumberInputSize').val(mdata.size);
            JQuery('#bfElementNumberInputOrderNumber').val(mdata.orderNumber);
            JQuery('#bfElementValidationRequired').prop('checked', !!mdata.required);

            JQuery('#bfElementTypeNumberInputIcon').val(mdata.icon);

            JQuery('#bfElementNumberInputAdvancedStep').val(mdata.step);
            JQuery('#bfElementNumberInputAdvancedDecimals').val(mdata.decimals);
            JQuery('#bfElementNumberInputAdvancedPercent').prop('checked', Boolean(mdata.percent));
            JQuery('#bfElementNumberInputAdvancedMin').val(mdata.min);
            JQuery('#bfElementNumberInputAdvancedMax').val(mdata.max);
        };

        // RADIOS
        appScope.saveRadioGroupProperties = function (mdata, item) {
            // dynamic properties
            mdata.group = JQuery('#bfElementTypeRadioGroupGroups').val();
            mdata.choiceDefaultValue = JQuery('#bfElementTypeRadioGroupDefaultValue').val();
            mdata['group_translation'+BFQMConfig.lang] = JQuery('#bfElementTypeRadioGroupGroupsTrans').val();

            mdata.readonly = JQuery('#bfElementTypeRadioGroupReadonly').prop('checked');
            mdata.wrap = JQuery('#bfElementTypeRadioGroupWrap').prop('checked');

            mdata.hint = JQuery('#bfElementTypeRadioGroupHint').val();
            mdata['hint_translation'+BFQMConfig.lang] = JQuery('#bfElementTypeRadioGroupHintTrans').val();

            mdata.hideLabel = JQuery('#bfElementRadioGroupAdvancedHideLabel').prop('checked');
            mdata.logging = JQuery('#bfElementRadioGroupAdvancedLogging').prop('checked');
            mdata.orderNumber = JQuery('#bfElementRadioGroupAdvancedOrderNumber').val();
            // static properties
            mdata.bfName = JQuery('#bfElementName').val();

            mdata.label = JQuery('#bfElementLabel').val();
            mdata['label_translation'+BFQMConfig.lang] = JQuery('#bfElementLabelTrans').val();

            mdata.labelPosition = JQuery('#bfElementAdvancedLabelPosition').val();
            mdata.tabIndex = JQuery('#bfElementAdvancedTabIndex').val();
            mdata.hideInMailback = JQuery('#bfElementAdvancedHideInMailback').prop('checked');
            mdata.off = JQuery('#bfElementAdvancedTurnOff').prop('checked');
            mdata.required = JQuery('#bfElementValidationRequired').prop('checked');

            item.properties = mdata;
        };

        appScope.populateRadioGroupProperties = function (mdata) {
            // dynamic properties
            JQuery('#bfElementTypeRadioGroupGroups').val(mdata.group);
            populateElementValue('bfElementTypeRadioGroupDefaultValue', mdata.choiceDefaultValue || '');
            JQuery('#bfElementTypeRadioGroupGroupsTrans').val(typeof mdata['group_translation'+BFQMConfig.lang] != "undefined" ? mdata['group_translation'+BFQMConfig.lang] : "");

            JQuery('#bfElementTypeRadioGroupReadonly').prop('checked', !!mdata.readonly);
            JQuery('#bfElementTypeRadioGroupWrap').prop('checked', !!mdata.wrap);

            JQuery('#bfElementTypeRadioGroupHint').val(mdata.hint);
            JQuery('#bfElementTypeRadioGroupHintTrans').val(typeof mdata['hint_translation'+BFQMConfig.lang] != "undefined" ? mdata['hint_translation'+BFQMConfig.lang] : "");

            JQuery('#bfElementRadioGroupAdvancedHideLabel').prop('checked', !!mdata.hideLabel);
            JQuery('#bfElementRadioGroupAdvancedLogging').prop('checked', !!mdata.logging);
            JQuery('#bfElementRadioGroupAdvancedOrderNumber').val(mdata.orderNumber);
            // static properties
            JQuery('#bfElementName').val(mdata.bfName);

            JQuery('#bfElementLabel').val(mdata.label);
            JQuery('#bfElementLabelTrans').val(typeof mdata['label_translation'+BFQMConfig.lang] != "undefined" ? mdata['label_translation'+BFQMConfig.lang] : "");

            JQuery('#bfElementAdvancedTabIndex').val(mdata.tabIndex);
            JQuery('#bfElementAdvancedHideInMailback').prop('checked', !!mdata.hideInMailback);
            JQuery('#bfElementAdvancedTurnOff').prop('checked', !!mdata.off);
            JQuery('#bfElementAdvancedLabelPosition').val(mdata.labelPosition);
            JQuery('#bfElementValidationRequired').prop('checked', !!mdata.required);
        };

        // Checkboxgroup
        appScope.saveCheckboxGroupProperties = function (mdata, item) {
            // dynamic properties
            mdata.group = JQuery('#bfElementTypeCheckboxGroupGroups').val();
            mdata.choiceDefaultValue = JQuery('#bfElementTypeCheckboxGroupDefaultValue').val();
            mdata['group_translation'+BFQMConfig.lang] = JQuery('#bfElementTypeCheckboxGroupGroupsTrans').val();

            mdata.readonly = JQuery('#bfElementTypeCheckboxGroupReadonly').prop('checked');
            mdata.wrap = JQuery('#bfElementTypeCheckboxGroupWrap').prop('checked');

            mdata.hint = JQuery('#bfElementTypeCheckboxGroupHint').val();
            mdata['hint_translation'+BFQMConfig.lang] = JQuery('#bfElementTypeCheckboxGroupHintTrans').val();

            mdata.hideLabel = JQuery('#bfElementCheckboxGroupAdvancedHideLabel').prop('checked');
            mdata.logging = JQuery('#bfElementCheckboxGroupAdvancedLogging').prop('checked');
            mdata.orderNumber = JQuery('#bfElementCheckboxGroupAdvancedOrderNumber').val();
            // static properties
            mdata.bfName = JQuery('#bfElementName').val();

            mdata.label = JQuery('#bfElementLabel').val();
            mdata['label_translation'+BFQMConfig.lang] = JQuery('#bfElementLabelTrans').val();

            mdata.labelPosition = JQuery('#bfElementAdvancedLabelPosition').val();
            mdata.tabIndex = JQuery('#bfElementAdvancedTabIndex').val();
            mdata.hideInMailback = JQuery('#bfElementAdvancedHideInMailback').prop('checked');
            mdata.off = JQuery('#bfElementAdvancedTurnOff').prop('checked');
            mdata.required = JQuery('#bfElementValidationRequired').prop('checked');

            item.properties = mdata;
        };

        appScope.populateCheckboxGroupProperties = function (mdata) {
            // dynamic properties
            JQuery('#bfElementTypeCheckboxGroupGroups').val(mdata.group);
            populateElementValue('bfElementTypeCheckboxGroupDefaultValue', mdata.choiceDefaultValue || '');
            JQuery('#bfElementTypeCheckboxGroupGroupsTrans').val(typeof mdata['group_translation'+BFQMConfig.lang] != "undefined" ? mdata['group_translation'+BFQMConfig.lang] : "");

            JQuery('#bfElementTypeCheckboxGroupReadonly').prop('checked', !!mdata.readonly);
            JQuery('#bfElementTypeCheckboxGroupWrap').prop('checked', !!mdata.wrap);

            JQuery('#bfElementTypeCheckboxGroupHint').val(mdata.hint);
            JQuery('#bfElementTypeCheckboxGroupHintTrans').val(typeof mdata['hint_translation'+BFQMConfig.lang] != "undefined" ? mdata['hint_translation'+BFQMConfig.lang] : "");

            JQuery('#bfElementCheckboxGroupAdvancedHideLabel').prop('checked', !!mdata.hideLabel);
            JQuery('#bfElementCheckboxGroupAdvancedLogging').prop('checked', !!mdata.logging);
            JQuery('#bfElementCheckboxGroupAdvancedOrderNumber').val(mdata.orderNumber);
            // static properties
            JQuery('#bfElementName').val(mdata.bfName);

            JQuery('#bfElementLabel').val(mdata.label);
            JQuery('#bfElementLabelTrans').val(typeof mdata['label_translation'+BFQMConfig.lang] != "undefined" ? mdata['label_translation'+BFQMConfig.lang] : "");

            JQuery('#bfElementAdvancedTabIndex').val(mdata.tabIndex);
            JQuery('#bfElementAdvancedHideInMailback').prop('checked', !!mdata.hideInMailback);
            JQuery('#bfElementAdvancedTurnOff').prop('checked', !!mdata.off);
            JQuery('#bfElementAdvancedLabelPosition').val(mdata.labelPosition);
            JQuery('#bfElementValidationRequired').prop('checked', !!mdata.required);
        };

        // Signature
        appScope.saveSignatureProperties = function (mdata, item) {
            // dynamic properties

            mdata.hint = JQuery('#bfElementTypeSignatureHint').val();
            mdata['hint_translation'+BFQMConfig.lang] = JQuery('#bfElementTypeSignatureHintTrans').val();

            mdata.hideLabel = JQuery('#bfElementSignatureAdvancedHideLabel').prop('checked');
            mdata.logging = JQuery('#bfElementSignatureAdvancedLogging').prop('checked');
            mdata.orderNumber = JQuery('#bfElementSignatureAdvancedOrderNumber').val();
            // static properties
            mdata.bfName = JQuery('#bfElementName').val();

            mdata.label = JQuery('#bfElementLabel').val();
            mdata['label_translation'+BFQMConfig.lang] = JQuery('#bfElementLabelTrans').val();

            mdata.labelPosition = JQuery('#bfElementAdvancedLabelPosition').val();
            mdata.tabIndex = JQuery('#bfElementAdvancedTabIndex').val();
            mdata.hideInMailback = JQuery('#bfElementAdvancedHideInMailback').prop('checked');
            mdata.off = JQuery('#bfElementAdvancedTurnOff').prop('checked');
            mdata.required = JQuery('#bfElementValidationRequired').prop('checked');

            item.properties = mdata;
        };

        appScope.populateSignatureProperties = function (mdata) {
            // dynamic properties

            JQuery('#bfElementTypeSignatureHint').val(mdata.hint);
            JQuery('#bfElementTypeSignatureHintTrans').val(typeof mdata['hint_translation'+BFQMConfig.lang] != "undefined" ? mdata['hint_translation'+BFQMConfig.lang] : "");

            JQuery('#bfElementSignatureAdvancedHideLabel').prop('checked', !!mdata.hideLabel);
            JQuery('#bfElementSignatureAdvancedLogging').prop('checked', !!mdata.logging);
            JQuery('#bfElementSignatureAdvancedOrderNumber').val(mdata.orderNumber);
            // static properties
            JQuery('#bfElementName').val(mdata.bfName);

            JQuery('#bfElementLabel').val(mdata.label);
            JQuery('#bfElementLabelTrans').val(typeof mdata['label_translation'+BFQMConfig.lang] != "undefined" ? mdata['label_translation'+BFQMConfig.lang] : "");

            JQuery('#bfElementAdvancedTabIndex').val(mdata.tabIndex);
            JQuery('#bfElementAdvancedHideInMailback').prop('checked', !!mdata.hideInMailback);
            JQuery('#bfElementAdvancedTurnOff').prop('checked', !!mdata.off);
            JQuery('#bfElementAdvancedLabelPosition').val(mdata.labelPosition);
            JQuery('#bfElementValidationRequired').prop('checked', !!mdata.required);
        };

        // Checkbox
        appScope.saveCheckboxProperties = function (mdata, item) {
            // dynamic properties
            mdata.value = JQuery('#bfElementTypeCheckboxValue').val() == '' ? 'checked' : JQuery('#bfElementTypeCheckboxValue').val();
            // A consent box is never checked beforehand.
            mdata.checked = mdata.widget !== 'consent' && JQuery('#bfElementTypeCheckboxChecked').prop('checked');
            mdata.consentUrl = JQuery('#bfElementTypeCheckboxConsentUrl').val().trim();
            mdata.consentText = JQuery('#bfElementTypeCheckboxConsentText').val().trim();
            mdata['consentText_translation' + BFQMConfig.lang] = JQuery('#bfElementTypeCheckboxConsentTextTrans').val();
            mdata.readonly = JQuery('#bfElementTypeCheckboxReadonly').prop('checked');
            mdata.mailbackAccept = JQuery('#bfElementCheckboxAdvancedMailbackAccept').prop('checked');
            mdata.mailbackConnectWith = JQuery('#bfElementCheckboxAdvancedMailbackConnectWith').val();

            mdata.hint = JQuery('#bfElementTypeCheckboxHint').val();
            mdata['hint_translation'+BFQMConfig.lang] = JQuery('#bfElementTypeCheckboxHintTrans').val();

            mdata.hideLabel = JQuery('#bfElementCheckboxAdvancedHideLabel').prop('checked');
            mdata.logging = JQuery('#bfElementCheckboxAdvancedLogging').prop('checked');
            mdata.orderNumber = JQuery('#bfElementCheckboxAdvancedOrderNumber').val();
            // static properties
            mdata.bfName = JQuery('#bfElementName').val();

            mdata.label = JQuery('#bfElementLabel').val();
            mdata['label_translation'+BFQMConfig.lang] = JQuery('#bfElementLabelTrans').val();

            mdata.labelPosition = JQuery('#bfElementAdvancedLabelPosition').val();
            mdata.tabIndex = JQuery('#bfElementAdvancedTabIndex').val();
            mdata.hideInMailback = JQuery('#bfElementAdvancedHideInMailback').prop('checked');
            mdata.off = JQuery('#bfElementAdvancedTurnOff').prop('checked');
            mdata.required = JQuery('#bfElementValidationRequired').prop('checked');

            item.properties = mdata;
        };

        appScope.populateCheckboxProperties = function (mdata) {
            // dynamic properties
            JQuery('#bfElementTypeCheckboxValue').val(mdata.value);
            JQuery('#bfElementTypeCheckboxChecked').prop('checked', !!mdata.checked)
                .prop('disabled', mdata.widget === 'consent');
            // Translation rows keep their own visibility, set for the language being edited.
            JQuery('.bfngConsentRow').toggleClass('d-none', mdata.widget !== 'consent');
            JQuery('#bfElementTypeCheckboxConsentText').val(mdata.consentText || '');
            JQuery('#bfElementTypeCheckboxConsentTextTrans').val(mdata['consentText_translation' + BFQMConfig.lang] || '');
            JQuery('#bfElementTypeCheckboxConsentUrl').val(mdata.consentUrl || '');
            JQuery('#bfElementCheckboxAdvancedMailbackAccept').prop('checked', !!mdata.mailbackAccept);
            JQuery('#bfElementCheckboxAdvancedMailbackConnectWith').val(mdata.mailbackConnectWith);
            JQuery('#bfElementTypeCheckboxReadonly').prop('checked', !!mdata.readonly);

            JQuery('#bfElementTypeCheckboxHint').val(mdata.hint);
            JQuery('#bfElementTypeCheckboxHintTrans').val(typeof mdata['hint_translation'+BFQMConfig.lang] != "undefined" ? mdata['hint_translation'+BFQMConfig.lang] : "");

            JQuery('#bfElementCheckboxAdvancedHideLabel').prop('checked', !!mdata.hideLabel);
            JQuery('#bfElementCheckboxAdvancedLogging').prop('checked', !!mdata.logging);
            JQuery('#bfElementCheckboxAdvancedOrderNumber').val(mdata.orderNumber);
            // static properties
            JQuery('#bfElementName').val(mdata.bfName);

            JQuery('#bfElementLabel').val(mdata.label);
            JQuery('#bfElementLabelTrans').val(typeof mdata['label_translation'+BFQMConfig.lang] != "undefined" ? mdata['label_translation'+BFQMConfig.lang] : "");

            JQuery('#bfElementAdvancedTabIndex').val(mdata.tabIndex);
            JQuery('#bfElementAdvancedHideInMailback').prop('checked', !!mdata.hideInMailback);
            JQuery('#bfElementAdvancedTurnOff').prop('checked', !!mdata.off);
            JQuery('#bfElementAdvancedLabelPosition').val(mdata.labelPosition);
            JQuery('#bfElementValidationRequired').prop('checked', !!mdata.required);
        };

        // Select
        appScope.saveSelectProperties = function (mdata, item) {
            // dynamic properties
            mdata.list = JQuery('#bfElementTypeSelectList').val();
            mdata.choiceDefaultValue = JQuery('#bfElementTypeSelectDefaultValue').val();
            mdata['list_translation'+BFQMConfig.lang] = JQuery('#bfElementTypeSelectListTrans').val();

            mdata.width = JQuery('#bfElementTypeSelectListWidth').val();
            mdata.height = JQuery('#bfElementTypeSelectListHeight').val();
            mdata.readonly = JQuery('#bfElementTypeSelectReadonly').prop('checked');
            mdata.multiple = JQuery('#bfElementTypeSelectMultiple').prop('checked');
            mdata.mailback = JQuery('#bfElementSelectAdvancedMailback').prop('checked');

            mdata.hint = JQuery('#bfElementTypeSelectHint').val();
            mdata['hint_translation'+BFQMConfig.lang] = JQuery('#bfElementTypeSelectHintTrans').val();

            mdata.hideLabel = JQuery('#bfElementSelectAdvancedHideLabel').prop('checked');
            mdata.logging = JQuery('#bfElementSelectAdvancedLogging').prop('checked');
            mdata.orderNumber = JQuery('#bfElementSelectAdvancedOrderNumber').val();
            // static properties
            mdata.bfName = JQuery('#bfElementName').val();

            mdata.label = JQuery('#bfElementLabel').val();
            mdata['label_translation'+BFQMConfig.lang] = JQuery('#bfElementLabelTrans').val();

            mdata.labelPosition = JQuery('#bfElementAdvancedLabelPosition').val();
            mdata.tabIndex = JQuery('#bfElementAdvancedTabIndex').val();
            mdata.hideInMailback = JQuery('#bfElementAdvancedHideInMailback').prop('checked');
            mdata.off = JQuery('#bfElementAdvancedTurnOff').prop('checked');
            mdata.required = JQuery('#bfElementValidationRequired').prop('checked');

            item.properties = mdata;
        };

        appScope.populateSelectProperties = function (mdata) {
            // dynamic properties
            JQuery('#bfElementTypeSelectList').val(mdata.list);
            populateElementValue('bfElementTypeSelectDefaultValue', mdata.choiceDefaultValue || '');
            JQuery('#bfElementTypeSelectListTrans').val(typeof mdata['list_translation'+BFQMConfig.lang] != "undefined" ? mdata['list_translation'+BFQMConfig.lang] : "");

            // compat 723
            if (typeof mdata.width == "undefined") {
                mdata['width'] = '';
            }
            if (typeof mdata.height == "undefined") {
                mdata['height'] = '';
            }
            // compat 723 end
            JQuery('#bfElementTypeSelectListWidth').val(mdata.width);
            JQuery('#bfElementTypeSelectListHeight').val(mdata.height);
            JQuery('#bfElementTypeSelectReadonly').prop('checked', !!mdata.readonly);
            JQuery('#bfElementTypeSelectMultiple').prop('checked', !!mdata.multiple);
            JQuery('#bfElementSelectAdvancedMailback').prop('checked', !!mdata.mailback);

            JQuery('#bfElementTypeSelectHint').val(mdata.hint);
            JQuery('#bfElementTypeSelectHintTrans').val(typeof mdata['hint_translation'+BFQMConfig.lang] != "undefined" ? mdata['hint_translation'+BFQMConfig.lang] : "");

            JQuery('#bfElementSelectAdvancedHideLabel').prop('checked', !!mdata.hideLabel);
            JQuery('#bfElementSelectAdvancedLogging').prop('checked', !!mdata.logging);
            JQuery('#bfElementSelectAdvancedOrderNumber').val(mdata.orderNumber);
            // static properties
            JQuery('#bfElementName').val(mdata.bfName);

            JQuery('#bfElementLabel').val(mdata.label);
            JQuery('#bfElementLabelTrans').val(typeof mdata['label_translation'+BFQMConfig.lang] != "undefined" ? mdata['label_translation'+BFQMConfig.lang] : "");

            JQuery('#bfElementAdvancedTabIndex').val(mdata.tabIndex);
            JQuery('#bfElementAdvancedHideInMailback').prop('checked', !!mdata.hideInMailback);
            JQuery('#bfElementAdvancedTurnOff').prop('checked', !!mdata.off);
            JQuery('#bfElementAdvancedLabelPosition').val(mdata.labelPosition);
            JQuery('#bfElementValidationRequired').prop('checked', !!mdata.required);
        };

        // File
        appScope.saveFileProperties = function (mdata, item) {
            // dynamic properties
            mdata.uploadDirectory = JQuery('#bfElementFileAdvancedUploadDirectory').val();
            mdata.timestamp = JQuery('#bfElementFileAdvancedTimestamp').prop('checked');
            mdata.allowedFileExtensions = JQuery('#bfElementFileAdvancedAllowedFileExtensions').val();
            mdata.attachToUserMail = JQuery('#bfElementFileAdvancedAttachToUserMail').prop('checked');
            mdata.attachToAdminMail = JQuery('#bfElementFileAdvancedAttachToAdminMail').prop('checked');

            mdata.html5 = JQuery('#bfElementFileAdvancedHtml5Uploader').prop('checked');

            mdata.readonly = JQuery('#bfElementTypeFileReadonly').prop('checked');
            mdata.dropZone = JQuery('#bfElementTypeFileDropZone').prop('checked');

            mdata.hint = JQuery('#bfElementTypeFileHint').val();
            mdata['hint_translation'+BFQMConfig.lang] = JQuery('#bfElementTypeFileHintTrans').val();

            mdata.useUrl = JQuery('#bfElementFileAdvancedUseUrl').prop('checked');
            mdata.useUrlDownloadDirectory = JQuery('#bfElementFileAdvancedUseUrlDownloadDirectory').val();

            mdata.resize_target_width = JQuery('#bfElementFileAdvancedResizeTargetWidth').val();
            mdata.resize_target_height = JQuery('#bfElementFileAdvancedResizeTargetHeight').val();
            mdata.resize_type = JQuery('#bfElementFileAdvancedResizeType').val();
            mdata.resize_bgcolor = JQuery('#bfElementFileAdvancedResizeBgcolor').val();

            mdata.hideLabel = JQuery('#bfElementFileAdvancedHideLabel').prop('checked');
            mdata.logging = JQuery('#bfElementFileAdvancedLogging').prop('checked');
            mdata.orderNumber = JQuery('#bfElementFileAdvancedOrderNumber').val();
            mdata.flashUploader = JQuery('#bfElementFileAdvancedFlashUploader').prop('checked');
            mdata.flashUploaderMulti = JQuery('#bfElementFileAdvancedFlashUploaderMulti').prop('checked');
            mdata.flashUploaderBytes = JQuery('#bfElementFileAdvancedFlashUploaderBytes').val();
            mdata.flashUploaderWidth = JQuery('#bfElementFileAdvancedFlashUploaderWidth').val();
            mdata.flashUploaderHeight = JQuery('#bfElementFileAdvancedFlashUploaderHeight').val();
            mdata.flashUploaderTransparent = JQuery('#bfElementFileAdvancedFlashUploaderTransparent').prop('checked');
            // static properties
            mdata.bfName = JQuery('#bfElementName').val();

            mdata.label = JQuery('#bfElementLabel').val();
            mdata['label_translation'+BFQMConfig.lang] = JQuery('#bfElementLabelTrans').val();

            mdata.labelPosition = JQuery('#bfElementAdvancedLabelPosition').val();
            mdata.tabIndex = JQuery('#bfElementAdvancedTabIndex').val();
            mdata.hideInMailback = JQuery('#bfElementAdvancedHideInMailback').prop('checked');
            mdata.off = JQuery('#bfElementAdvancedTurnOff').prop('checked');
            mdata.required = JQuery('#bfElementValidationRequired').prop('checked');

            item.properties = mdata;
        };

        appScope.populateFileProperties = function (mdata) {
            // dynamic properties
            JQuery('#bfElementFileAdvancedUploadDirectory').val(mdata.uploadDirectory);
            JQuery('#bfElementFileAdvancedTimestamp').prop('checked', !!mdata.timestamp);
            JQuery('#bfElementFileAdvancedAllowedFileExtensions').val(mdata.allowedFileExtensions);
            JQuery('#bfElementFileAdvancedAttachToUserMail').prop('checked', !!mdata.attachToUserMail);
            JQuery('#bfElementFileAdvancedAttachToAdminMail').prop('checked', !!mdata.attachToAdminMail);

            JQuery('#bfElementFileAdvancedHtml5Uploader').prop('checked', !!mdata.html5);

            JQuery('#bfElementTypeFileReadonly').prop('checked', !!mdata.readonly);
            JQuery('#bfElementTypeFileDropZone').prop('checked', !!mdata.dropZone);

            JQuery('#bfElementTypeFileHint').val(mdata.hint);
            JQuery('#bfElementTypeFileHintTrans').val(typeof mdata['hint_translation'+BFQMConfig.lang] != "undefined" ? mdata['hint_translation'+BFQMConfig.lang] : "");

            JQuery('#bfElementFileAdvancedHideLabel').prop('checked', !!mdata.hideLabel);
            if (mdata.useUrl && mdata.useUrlDownloadDirectory == '') {
                mdata.useUrlDownloadDirectory = BFQMConfig.siteRoot + 'media/breezingforms/uploads';
            }

            JQuery('#bfElementFileAdvancedResizeTargetWidth').val(mdata.resize_target_width);
            JQuery('#bfElementFileAdvancedResizeTargetHeight').val(mdata.resize_target_height);
            JQuery('#bfElementFileAdvancedResizeType').val(mdata.resize_type);
            JQuery('#bfElementFileAdvancedResizeBgcolor').val(mdata.resize_bgcolor);

            JQuery('#bfElementFileAdvancedUseUrl').prop('checked', !!mdata.useUrl);
            JQuery('#bfElementFileAdvancedUseUrlDownloadDirectory').val(mdata.useUrlDownloadDirectory);
            JQuery('#bfElementFileAdvancedLogging').prop('checked', !!mdata.logging);
            JQuery('#bfElementFileAdvancedOrderNumber').val(mdata.orderNumber);
            JQuery('#bfElementFileAdvancedFlashUploader').prop('checked', !!mdata.flashUploader);
            JQuery('#bfElementFileAdvancedFlashUploaderMulti').prop('checked', !!mdata.flashUploaderMulti);
            JQuery('#bfElementFileAdvancedFlashUploaderBytes').val(mdata.flashUploaderBytes);
            JQuery('#bfElementFileAdvancedFlashUploaderWidth').val(mdata.flashUploaderWidth);
            JQuery('#bfElementFileAdvancedFlashUploaderHeight').val(mdata.flashUploaderHeight);
            JQuery('#bfElementFileAdvancedFlashUploaderTransparent').prop('checked', !!mdata.flashUploaderTransparent);
            // static properties
            JQuery('#bfElementName').val(mdata.bfName);

            JQuery('#bfElementLabel').val(mdata.label);
            JQuery('#bfElementLabelTrans').val(typeof mdata['label_translation'+BFQMConfig.lang] != "undefined" ? mdata['label_translation'+BFQMConfig.lang] : "");

            JQuery('#bfElementAdvancedTabIndex').val(mdata.tabIndex);
            JQuery('#bfElementAdvancedHideInMailback').prop('checked', !!mdata.hideInMailback);
            JQuery('#bfElementAdvancedTurnOff').prop('checked', !!mdata.off);
            JQuery('#bfElementAdvancedLabelPosition').val(mdata.labelPosition);
            JQuery('#bfElementValidationRequired').prop('checked', !!mdata.required);
        };

        // SUBMIT BUTTON
        appScope.saveSubmitButtonProperties = function (mdata, item) {
            // dynamic properties
            mdata.src = JQuery('#bfElementSubmitButtonAdvancedSrc').val();
            mdata['src_translation'+BFQMConfig.lang] = JQuery('#bfElementSubmitButtonAdvancedSrcTrans').val();

            mdata.value = JQuery('#bfElementTypeSubmitButtonValue').val();
            mdata['value_translation'+BFQMConfig.lang] = JQuery('#bfElementTypeSubmitButtonValueTrans').val();

            mdata.hint = JQuery('#bfElementTypeSubmitButtonHint').val();
            mdata['hint_translation'+BFQMConfig.lang] = JQuery('#bfElementTypeSubmitButtonHintTrans').val();

            mdata.hideLabel = JQuery('#bfElementSubmitButtonAdvancedHideLabel').prop('checked');
            // static properties
            mdata.bfName = JQuery('#bfElementName').val();

            mdata.label = JQuery('#bfElementLabel').val();
            mdata['label_translation'+BFQMConfig.lang] = JQuery('#bfElementLabelTrans').val();

            mdata.labelPosition = JQuery('#bfElementAdvancedLabelPosition').val();
            mdata.tabIndex = JQuery('#bfElementAdvancedTabIndex').val();
            mdata.hideInMailback = JQuery('#bfElementAdvancedHideInMailback').prop('checked');
            mdata.off = JQuery('#bfElementAdvancedTurnOff').prop('checked');

            item.properties = mdata;
        };

        appScope.populateSubmitButtonProperties = function (mdata) {
            // dynamic properties
            JQuery('#bfElementSubmitButtonAdvancedSrc').val(mdata.src);
            JQuery('#bfElementSubmitButtonAdvancedSrcTrans').val(typeof mdata['src_translation'+BFQMConfig.lang] != "undefined" ? mdata['src_translation'+BFQMConfig.lang] : "");

            JQuery('#bfElementTypeSubmitButtonValue').val(mdata.value);
            JQuery('#bfElementTypeSubmitButtonValueTrans').val(typeof mdata['value_translation'+BFQMConfig.lang] != "undefined" ? mdata['value_translation'+BFQMConfig.lang] : "");

            JQuery('#bfElementTypeSubmitButtonHint').val(mdata.hint);
            JQuery('#bfElementTypeSubmitButtonHintTrans').val(typeof mdata['hint_translation'+BFQMConfig.lang] != "undefined" ? mdata['hint_translation'+BFQMConfig.lang] : "");

            JQuery('#bfElementSubmitButtonAdvancedHideLabel').prop('checked', !!mdata.hideLabel);
            // static properties
            JQuery('#bfElementName').val(mdata.bfName);

            JQuery('#bfElementLabel').val(mdata.label);
            JQuery('#bfElementLabelTrans').val(typeof mdata['label_translation'+BFQMConfig.lang] != "undefined" ? mdata['label_translation'+BFQMConfig.lang] : "");

            JQuery('#bfElementAdvancedTabIndex').val(mdata.tabIndex);
            JQuery('#bfElementAdvancedHideInMailback').prop('checked', !!mdata.hideInMailback);
            JQuery('#bfElementAdvancedTurnOff').prop('checked', !!mdata.off);
            JQuery('#bfElementAdvancedLabelPosition').val(mdata.labelPosition);
        };

        // CAPTCHA
        appScope.saveCaptchaProperties = function (mdata, item) {
            // dynamic properties
            mdata.hint = JQuery('#bfElementTypeCaptchaHint').val();
            mdata['hint_translation'+BFQMConfig.lang] = JQuery('#bfElementTypeCaptchaHintTrans').val();

            mdata.width = JQuery('#bfElementTypeCaptchaWidth').val();
            mdata.hideLabel = JQuery('#bfElementCaptchaAdvancedHideLabel').prop('checked');
            // static properties
            mdata.bfName = JQuery('#bfElementName').val();

            mdata.label = JQuery('#bfElementLabel').val();
            mdata['label_translation'+BFQMConfig.lang] = JQuery('#bfElementLabelTrans').val();

            mdata.labelPosition = JQuery('#bfElementAdvancedLabelPosition').val();
            mdata.tabIndex = JQuery('#bfElementAdvancedTabIndex').val();
            mdata.off = JQuery('#bfElementAdvancedTurnOff').prop('checked');
            mdata.hideInMailback = JQuery('#bfElementAdvancedHideInMailback').prop('checked');
            item.properties = mdata;
        };

        // RECAPTCHA
        appScope.saveReCaptchaProperties = function (mdata, item) {
            // dynamic properties
            mdata.hint = JQuery('#bfElementTypeReCaptchaHint').val();
            mdata['hint_translation'+BFQMConfig.lang] = JQuery('#bfElementTypeReCaptchaHintTrans').val();

            mdata.hideLabel = JQuery('#bfElementReCaptchaAdvancedHideLabel').prop('checked');

            mdata.pubkey = JQuery('#bfElementTypeReCaptchaPubkey').val();
            mdata.privkey = JQuery('#bfElementTypeReCaptchaPrivkey').val();
            mdata.theme = JQuery('#bfElementTypeReCaptchaTheme').val();
            mdata.size = JQuery('#bfElementTypeReCaptchaSize').val();

            mdata.newCaptcha = JQuery('#bfElementTypeReCaptchaNew').prop('checked');
            mdata.invisibleCaptcha = JQuery('#bfElementTypeReCaptchaInvisible').prop('checked');

            // static properties
            mdata.bfName = JQuery('#bfElementName').val();

            mdata.label = JQuery('#bfElementLabel').val();
            mdata['label_translation'+BFQMConfig.lang] = JQuery('#bfElementLabelTrans').val();

            mdata.labelPosition = JQuery('#bfElementAdvancedLabelPosition').val();
            mdata.tabIndex = JQuery('#bfElementAdvancedTabIndex').val();

            mdata.off = JQuery('#bfElementAdvancedTurnOff').prop('checked');
            mdata.hideInMailback = JQuery('#bfElementAdvancedHideInMailback').prop('checked');

            item.properties = mdata;
        };

        appScope.populateReCaptchaProperties = function (mdata) {
            // dynamic properties
            JQuery('#bfElementTypeReCaptchaHint').val(mdata.hint);
            JQuery('#bfElementTypeReCaptchaHintTrans').val(typeof mdata['hint_translation'+BFQMConfig.lang] != "undefined" ? mdata['hint_translation'+BFQMConfig.lang] : "");

            JQuery('#bfElementReCaptchaAdvancedHideLabel').prop('checked', !!mdata.hideLabel);

            JQuery('#bfElementTypeReCaptchaPubkey').val(mdata.pubkey);
            JQuery('#bfElementTypeReCaptchaPrivkey').val(mdata.privkey);
            JQuery('#bfElementTypeReCaptchaTheme').val(mdata.theme);
            JQuery('#bfElementTypeReCaptchaSize').val(mdata.size);

            JQuery('#bfElementTypeReCaptchaNew').prop('checked', !!mdata.newCaptcha);
            JQuery('#bfElementTypeReCaptchaInvisible').prop('checked', !!mdata.invisibleCaptcha);

            // static properties
            JQuery('#bfElementName').val(mdata.bfName);

            JQuery('#bfElementLabel').val(mdata.label);
            JQuery('#bfElementLabelTrans').val(typeof mdata['label_translation'+BFQMConfig.lang] != "undefined" ? mdata['label_translation'+BFQMConfig.lang] : "");

            JQuery('#bfElementAdvancedTabIndex').val(mdata.tabIndex);
            JQuery('#bfElementAdvancedTurnOff').prop('checked', !!mdata.off);
            JQuery('#bfElementAdvancedLabelPosition').val(mdata.labelPosition);
            JQuery('#bfElementAdvancedHideInMailback').prop('checked', !!mdata.hideInMailback);
        };

        appScope.populateCaptchaProperties = function (mdata) {
            // dynamic properties
            JQuery('#bfElementTypeCaptchaHint').val(mdata.hint);
            JQuery('#bfElementTypeCaptchaHintTrans').val(typeof mdata['hint_translation'+BFQMConfig.lang] != "undefined" ? mdata['hint_translation'+BFQMConfig.lang] : "");

            JQuery('#bfElementTypeCaptchaWidth').val(mdata.width);
            JQuery('#bfElementCaptchaAdvancedHideLabel').prop('checked', !!mdata.hideLabel);
            // static properties
            JQuery('#bfElementName').val(mdata.bfName);

            JQuery('#bfElementLabel').val(mdata.label);
            JQuery('#bfElementLabelTrans').val(typeof mdata['label_translation'+BFQMConfig.lang] != "undefined" ? mdata['label_translation'+BFQMConfig.lang] : "");

            JQuery('#bfElementAdvancedTabIndex').val(mdata.tabIndex);
            JQuery('#bfElementAdvancedTurnOff').prop('checked', !!mdata.off);
            JQuery('#bfElementAdvancedLabelPosition').val(mdata.labelPosition);
            JQuery('#bfElementAdvancedHideInMailback').prop('checked', !!mdata.hideInMailback);
        };

        // CALENDAR RESPONSIVE
        appScope.saveCalendarResponsiveProperties = function (mdata, item) {
            // dynamic properties
            mdata.format = JQuery('#bfElementTypeCalendarResponsiveFormat').val();
            mdata['format_translation'+BFQMConfig.lang] = JQuery('#bfElementTypeCalendarResponsiveFormatTrans').val();

            mdata.value = JQuery('#bfElementTypeCalendarResponsiveValue').val();
            mdata['value_translation'+BFQMConfig.lang] = JQuery('#bfElementTypeCalendarResponsiveValueTrans').val();

            mdata.size = JQuery('#bfElementTypeCalendarResponsiveSize').val();
            mdata.icon = JQuery('#bfElementTypeCalendarResponsiveIcon').val();

            mdata.hint = JQuery('#bfElementTypeCalendarResponsiveHint').val();
            mdata['hint_translation'+BFQMConfig.lang] = JQuery('#bfElementTypeCalendarResponsiveHintTrans').val();

            mdata.hideLabel = JQuery('#bfElementCalendarResponsiveAdvancedHideLabel').prop('checked');
            mdata.logging = JQuery('#bfElementCalendarResponsiveAdvancedLogging').prop('checked');
            mdata.orderNumber = JQuery('#bfElementCalendarResponsiveAdvancedOrderNumber').val();
            // static properties
            mdata.bfName = JQuery('#bfElementName').val();

            mdata.label = JQuery('#bfElementLabel').val();
            mdata['label_translation'+BFQMConfig.lang] = JQuery('#bfElementLabelTrans').val();

            mdata.labelPosition = JQuery('#bfElementAdvancedLabelPosition').val();
            mdata.tabIndex = JQuery('#bfElementAdvancedTabIndex').val();
            mdata.hideInMailback = JQuery('#bfElementAdvancedHideInMailback').prop('checked');
            mdata.off = JQuery('#bfElementAdvancedTurnOff').prop('checked');
            mdata.required = JQuery('#bfElementValidationRequired').prop('checked');

            item.properties = mdata;
        };

        appScope.populateCalendarResponsiveProperties = function (mdata) {
            // dynamic properties
            JQuery('#bfElementTypeCalendarResponsiveFormat').val(mdata.format);
            JQuery('#bfElementTypeCalendarResponsiveFormatTrans').val(typeof mdata['format_translation'+BFQMConfig.lang] != "undefined" ? mdata['format_translation'+BFQMConfig.lang] : "");

            JQuery('#bfElementTypeCalendarResponsiveValue').val(mdata.value);
            JQuery('#bfElementTypeCalendarResponsiveValueTrans').val(typeof mdata['value_translation'+BFQMConfig.lang] != "undefined" ? mdata['value_translation'+BFQMConfig.lang] : "");

            JQuery('#bfElementTypeCalendarResponsiveSize').val(mdata.size);

            JQuery('#bfElementTypeCalendarResponsiveHint').val(mdata.hint);
            JQuery('#bfElementTypeCalendarResponsiveHintTrans').val(typeof mdata['hint_translation'+BFQMConfig.lang] != "undefined" ? mdata['hint_translation'+BFQMConfig.lang] : "");

            JQuery('#bfElementCalendarResponsiveAdvancedHideLabel').prop('checked', !!mdata.hideLabel);
            JQuery('#bfElementCalendarResponsiveAdvancedLogging').prop('checked', !!mdata.logging);
            JQuery('#bfElementCalendarResponsiveAdvancedOrderNumber').val(mdata.orderNumber);
            // static properties
            JQuery('#bfElementName').val(mdata.bfName);

            JQuery('#bfElementLabel').val(mdata.label);
            JQuery('#bfElementLabelTrans').val(typeof mdata['label_translation'+BFQMConfig.lang] != "undefined" ? mdata['label_translation'+BFQMConfig.lang] : "");

            JQuery('#bfElementAdvancedTabIndex').val(mdata.tabIndex);
            JQuery('#bfElementAdvancedHideInMailback').prop('checked', !!mdata.hideInMailback);
            JQuery('#bfElementAdvancedTurnOff').prop('checked', !!mdata.off);
            JQuery('#bfElementAdvancedLabelPosition').val(mdata.labelPosition);
            JQuery('#bfElementValidationRequired').prop('checked', !!mdata.required);

            JQuery('#bfElementTypeCalendarResponsiveIcon').val(mdata.icon);
        };

        // CALENDAR
        appScope.saveCalendarProperties = function (mdata, item) {
            // dynamic properties
            mdata.format = JQuery('#bfElementTypeCalendarFormat').val();
            mdata['format_translation'+BFQMConfig.lang] = JQuery('#bfElementTypeCalendarFormatTrans').val();

            mdata.value = JQuery('#bfElementTypeCalendarValue').val();
            mdata['value_translation'+BFQMConfig.lang] = JQuery('#bfElementTypeCalendarValueTrans').val();

            mdata.size = JQuery('#bfElementTypeCalendarSize').val();
            mdata.icon = JQuery('#bfElementTypeCalendarIcon').val();

            mdata.hint = JQuery('#bfElementTypeCalendarHint').val();
            mdata['hint_translation'+BFQMConfig.lang] = JQuery('#bfElementTypeCalendarHintTrans').val();

            mdata.hideLabel = JQuery('#bfElementCalendarAdvancedHideLabel').prop('checked');
            mdata.logging = JQuery('#bfElementCalendarAdvancedLogging').prop('checked');
            mdata.orderNumber = JQuery('#bfElementCalendarAdvancedOrderNumber').val();
            // static properties
            mdata.bfName = JQuery('#bfElementName').val();

            mdata.label = JQuery('#bfElementLabel').val();
            mdata['label_translation'+BFQMConfig.lang] = JQuery('#bfElementLabelTrans').val();

            mdata.labelPosition = JQuery('#bfElementAdvancedLabelPosition').val();
            mdata.tabIndex = JQuery('#bfElementAdvancedTabIndex').val();
            mdata.hideInMailback = JQuery('#bfElementAdvancedHideInMailback').prop('checked');
            mdata.off = JQuery('#bfElementAdvancedTurnOff').prop('checked');
            mdata.required = JQuery('#bfElementValidationRequired').prop('checked');

            /* versions > 3.7 */
            mdata.showTime = JQuery('#bfElementCalendarAdvancedShowTime').is(':checked');
            mdata.timeFormat = JQuery('#bfElementCalendarAdvancedTimeFormat').is(':checked');
            mdata.singleHeader = JQuery('#bfElementCalendarAdvancedSingleHeader').is(':checked');
            mdata.todayButton = JQuery('#bfElementCalendarAdvancedTodayButton').is(':checked');
            mdata.weekNumbers = JQuery('#bfElementCalendarAdvancedWeekNumbers').is(':checked');
            mdata.minYear = JQuery('#bfElementCalendarAdvancedMinYear').val();
            mdata.maxYear = JQuery('#bfElementCalendarAdvancedMaxYear').val();
            mdata.firstDay = JQuery('#bfElementCalendarAdvancedFirstDay').val();

            item.properties = mdata;
        };

        appScope.populateCalendarProperties = function (mdata) {
            // dynamic properties
            JQuery('#bfElementTypeCalendarFormat').val(mdata.format);
            JQuery('#bfElementTypeCalendarFormatTrans').val(typeof mdata['format_translation'+BFQMConfig.lang] != "undefined" ? mdata['format_translation'+BFQMConfig.lang] : "");

            JQuery('#bfElementTypeCalendarValue').val(mdata.value);
            JQuery('#bfElementTypeCalendarValueTrans').val(typeof mdata['value_translation'+BFQMConfig.lang] != "undefined" ? mdata['value_translation'+BFQMConfig.lang] : "");

            JQuery('#bfElementTypeCalendarSize').val(mdata.size);

            JQuery('#bfElementTypeCalendarHint').val(mdata.hint);
            JQuery('#bfElementTypeCalendarHintTrans').val(typeof mdata['hint_translation'+BFQMConfig.lang] != "undefined" ? mdata['hint_translation'+BFQMConfig.lang] : "");

            JQuery('#bfElementCalendarAdvancedHideLabel').prop('checked', !!mdata.hideLabel);
            JQuery('#bfElementCalendarAdvancedLogging').prop('checked', !!mdata.logging);
            JQuery('#bfElementCalendarAdvancedOrderNumber').val(mdata.orderNumber);
            // static properties
            JQuery('#bfElementName').val(mdata.bfName);

            JQuery('#bfElementLabel').val(mdata.label);
            JQuery('#bfElementLabelTrans').val(typeof mdata['label_translation'+BFQMConfig.lang] != "undefined" ? mdata['label_translation'+BFQMConfig.lang] : "");

            JQuery('#bfElementAdvancedTabIndex').val(mdata.tabIndex);
            JQuery('#bfElementAdvancedHideInMailback').prop('checked', !!mdata.hideInMailback);
            JQuery('#bfElementAdvancedTurnOff').prop('checked', !!mdata.off);
            JQuery('#bfElementAdvancedLabelPosition').val(mdata.labelPosition);
            JQuery('#bfElementValidationRequired').prop('checked', !!mdata.required);

            JQuery('#bfElementTypeCalendarIcon').val(mdata.icon);

            /* > 3.7 */
            JQuery('#bfElementCalendarAdvancedShowTime').prop('checked', !!mdata.showTime);
            JQuery('#bfElementCalendarAdvancedTimeFormat').prop('checked', !!mdata.timeFormat);
            JQuery('#bfElementCalendarAdvancedSingleHeader').prop('checked', !!mdata.singleHeader);
            JQuery('#bfElementCalendarAdvancedTodayButton').prop('checked', !!mdata.todayButton);
            JQuery('#bfElementCalendarAdvancedWeekNumbers').prop('checked', !!mdata.weekNumbers);
            JQuery('#bfElementCalendarAdvancedMinYear').val(mdata.minYear);
            JQuery('#bfElementCalendarAdvancedMaxYear').val(mdata.maxYear);
            JQuery('#bfElementCalendarAdvancedFirstDay').val(mdata.firstDay);
        };

        // Hidden
        appScope.saveHiddenProperties = function (mdata, item) {
            // dynamic properties
            mdata.value = JQuery('#bfElementTypeHiddenValue').val();
            mdata.logging = JQuery('#bfElementHiddenAdvancedLogging').prop('checked');
            mdata.orderNumber = JQuery('#bfElementHiddenAdvancedOrderNumber').val();
            // static properties
            mdata.bfName = JQuery('#bfElementName').val();

            mdata.label = JQuery('#bfElementLabel').val();
            mdata['label_translation'+BFQMConfig.lang] = JQuery('#bfElementLabelTrans').val();

            mdata.labelPosition = JQuery('#bfElementAdvancedLabelPosition').val();
            mdata.tabIndex = JQuery('#bfElementAdvancedTabIndex').val();
            mdata.hideInMailback = JQuery('#bfElementAdvancedHideInMailback').prop('checked');
            mdata.off = JQuery('#bfElementAdvancedTurnOff').prop('checked');

            item.properties = mdata;
        };

        appScope.populateHiddenProperties = function (mdata) {
            // dynamic properties
            populateElementValue('bfElementTypeHiddenValue', mdata.value);
            JQuery('#bfElementHiddenAdvancedLogging').prop('checked', !!mdata.logging);
            JQuery('#bfElementHiddenAdvancedOrderNumber').val(mdata.orderNumber);
            // static properties
            JQuery('#bfElementName').val(mdata.bfName);

            JQuery('#bfElementLabel').val(mdata.label);
            JQuery('#bfElementLabelTrans').val(typeof mdata['label_translation'+BFQMConfig.lang] != "undefined" ? mdata['label_translation'+BFQMConfig.lang] : "");

            JQuery('#bfElementAdvancedTabIndex').val(mdata.tabIndex);
            JQuery('#bfElementAdvancedHideInMailback').prop('checked', !!mdata.hideInMailback);
            JQuery('#bfElementAdvancedTurnOff').prop('checked', !!mdata.off);
            JQuery('#bfElementAdvancedLabelPosition').val(mdata.labelPosition);
        };

        // SEPARATOR
        var separatorNumbers = ['borderWidth', 'marginTop', 'marginBottom', 'marginLeft', 'marginRight'];
        var separatorInput = function (key) {
            return JQuery('#bfElementTypeSeparator' + key.charAt(0).toUpperCase() + key.slice(1));
        };

        // The picker cannot be empty: the text field holds the choice, empty meaning the theme colour.
        JQuery('#bfElementTypeSeparatorBorderColorPicker').on('input change', function () {
            JQuery('#bfElementTypeSeparatorBorderColor').val(this.value).trigger('change');
        });
        JQuery('#bfElementTypeSeparatorBorderColor').on('input', function () {
            if (/^#[0-9a-f]{6}$/i.test(this.value)) {
                JQuery('#bfElementTypeSeparatorBorderColorPicker').val(this.value);
            }
        });

        appScope.saveSeparatorProperties = function (mdata, item) {
            separatorNumbers.forEach(function (key) {
                mdata[key] = separatorInput(key).val();
            });
            mdata.borderColor = separatorInput('borderColor').val();
            mdata.text = separatorInput('text').val();
            mdata.cssClass = separatorInput('cssClass').val();
            mdata['text_translation'+BFQMConfig.lang] = separatorInput('textTrans').val();

            // static properties
            mdata.bfName = JQuery('#bfElementName').val();
            mdata.label = JQuery('#bfElementLabel').val();
            mdata['label_translation'+BFQMConfig.lang] = JQuery('#bfElementLabelTrans').val();
            item.properties = mdata;
        };

        appScope.populateSeparatorProperties = function (mdata) {
            separatorNumbers.forEach(function (key) {
                separatorInput(key).val(mdata[key]);
            });
            separatorInput('borderColor').val(mdata.borderColor);
            separatorInput('borderColorPicker').val(
                /^#[0-9a-f]{6}$/i.test(mdata.borderColor || '') ? mdata.borderColor : '#808080'
            );
            separatorInput('text').val(mdata.text);
            separatorInput('cssClass').val(mdata.cssClass);
            separatorInput('textTrans').val(typeof mdata['text_translation'+BFQMConfig.lang] != "undefined" ? mdata['text_translation'+BFQMConfig.lang] : "");

            // static properties
            JQuery('#bfElementName').val(mdata.bfName);
            JQuery('#bfElementLabel').val(mdata.label);
            JQuery('#bfElementLabelTrans').val(typeof mdata['label_translation'+BFQMConfig.lang] != "undefined" ? mdata['label_translation'+BFQMConfig.lang] : "");
        };

        // SUMMARIZE
        appScope.saveSummarizeProperties = function (mdata, item) {
            // dynamic properties
            var val = JQuery('#bfElementTypeSummarizeConnectWith').val();
            if (val != '') {
                var name = val.split(":")[0];
                var type = val.split(":")[1];
                mdata.connectWith = name;
                mdata.connectType = type;
            }

            mdata.useElementLabel = JQuery('#bfElementTypeSummarizeUseElementLabel').prop('checked');
            mdata.hideIfEmpty = JQuery('#bfElementTypeSummarizeHideIfEmpty').prop('checked');
            mdata.fieldCalc = JQuery('#bfElementAdvancedSummarizeCalc').val();

            mdata.emptyMessage = JQuery('#bfElementTypeSummarizeEmptyMessage').val();
            mdata['emptyMessage_translation'+BFQMConfig.lang] = JQuery('#bfElementTypeSummarizeEmptyMessageTrans').val();

            if (mdata.useElementLabel) {
                var items = new Array();
                appScope.getItemsFlattened(appScope.dataObject, items);
                for (var i = 0; i < items.length; i++) {
                    if (items[i].properties.bfName == name) {
                        JQuery('#bfElementLabel').val(items[i].properties.label);
                        JQuery('#bfElementLabelTrans').val(typeof items[i].properties['label_translation'+BFQMConfig.lang] != "undefined" ? items[i].properties['label_translation'+BFQMConfig.lang] : "");
                        break;
                    }
                }
            }
            // static properties
            mdata.bfName = JQuery('#bfElementName').val();

            mdata.label = JQuery('#bfElementLabel').val();
            mdata['label_translation'+BFQMConfig.lang] = JQuery('#bfElementLabelTrans').val();

            mdata.labelPosition = JQuery('#bfElementAdvancedLabelPosition').val();
            mdata.tabIndex = JQuery('#bfElementAdvancedTabIndex').val();
            mdata.hideInMailback = JQuery('#bfElementAdvancedHideInMailback').prop('checked');
            item.properties = mdata;
        };

        appScope.populateSummarizeProperties = function (mdata) {
            var items = new Array();
            appScope.getItemsFlattened(appScope.dataObject, items);
            JQuery('#bfElementTypeSummarizeConnectWith').empty();
            var option = document.createElement('option');
            JQuery(option).val('');
            JQuery(option).text(BFQMConfig.labels['COM_BREEZINGFORMSNG_CHOOSE_ONE']);
            JQuery('#bfElementTypeSummarizeConnectWith').append(option);
            for (var i = 0; i < items.length; i++) {
                switch (items[i].properties.bfType) {
                    case 'bfTextfield':
                    case 'bfTextarea':
                    case 'bfRadioGroup':
                    case 'bfCheckboxGroup':
                    case 'bfCheckbox':
                    case 'bfSelect':
                    case 'bfFile':
                    case 'bfHidden':
                    case 'bfCalendar':
                    case 'bfNumberInput':
                    case 'bfCalendarResponsive':
                        var option = document.createElement('option');
                        JQuery(option).val(items[i].properties.bfName + ":" + items[i].properties.bfType);
                        JQuery(option).text(items[i].properties.label + " (" + items[i].properties.bfName + ")");
                        JQuery('#bfElementTypeSummarizeConnectWith').append(option);
                        break;
                }
            }
            // dynamic properties
            JQuery('#bfElementTypeSummarizeConnectWith').val(mdata.connectWith + ":" + mdata.connectType);
            JQuery('#bfElementTypeSummarizeEmptyMesssage').val(mdata.emptyMessage);
            JQuery('#bfElementTypeSummarizeUseElementLabel').prop('checked', !!mdata.useElementLabel);

            JQuery('#bfElementTypeSummarizeEmptyMessage').val(mdata.emptyMessage);
            JQuery('#bfElementTypeSummarizeEmptyMessageTrans').val(typeof mdata['emptyMessage_translation'+BFQMConfig.lang] != "undefined" ? mdata['emptyMessage_translation'+BFQMConfig.lang] : "");

            JQuery('#bfElementTypeSummarizeHideIfEmpty').prop('checked', !!mdata.hideIfEmpty);
            JQuery('#bfElementAdvancedSummarizeCalc').val(mdata.fieldCalc);
            // static properties
            JQuery('#bfElementName').val(mdata.bfName);

            JQuery('#bfElementLabel').val(mdata.label);
            JQuery('#bfElementLabelTrans').val(typeof mdata['label_translation'+BFQMConfig.lang] != "undefined" ? mdata['label_translation'+BFQMConfig.lang] : "");

            JQuery('#bfElementAdvancedTabIndex').val(mdata.tabIndex);
            JQuery('#bfElementAdvancedLabelPosition').val(mdata.labelPosition);
            JQuery('#bfElementAdvancedHideInMailback').prop('checked', !!mdata.hideInMailback);
        };



        // STRIPE BUTTON
        appScope.saveStripeProperties = function (mdata, item) {
            // dynamic properties

            // DEFAULT

            // account
            mdata.secretKey = JQuery('#bfElementTypeStripeSecretKey').val();
            mdata.publishableKey = JQuery('#bfElementTypeStripePublishableKey').val();
            mdata.webhookSecret = JQuery('#bfElementTypeStripeWebhookSecret').val();
            mdata.itemname = JQuery('#bfElementTypeStripeItemname').val();
            mdata.amount = JQuery('#bfElementTypeStripeAmount').val();
            mdata.amountSource = JQuery('#bfElementTypeStripeAmountSourceField').prop('checked') ? 'field' : 'fixed';
            mdata.amountField = JQuery('#bfElementTypeStripeAmountField').val() || '';
            mdata.thankYouPage = JQuery('#bfElementTypeStripeThankYouPage').val();
            mdata.thankYouPageMode = JQuery('#bfStripeReturnExternalUrl').prop('checked') ? 'url' : 'bf';
            mdata.thankYouPageNumber = Math.max(1, parseInt(JQuery('#bfStripeReturnPageNumber').val(), 10) || 2);

            mdata.currencyCode = JQuery('#bfElementTypeStripeCurrencyCode').val();
            mdata.sendNotificationAfterPayment = JQuery('#bfElementTypeStripeSendNotificationAfterPayment').prop('checked');
            mdata.klarna = JQuery('#bfElementTypeStripeKlarna').prop('checked');
            mdata.ideal = JQuery('#bfElementTypeStripeIdeal').prop('checked');
            mdata.paymentMethodsMode = JQuery('#bfStripeMethodsAuto').prop('checked') ? 'auto' : 'manual';

            // ADVANCED

            mdata.image = JQuery('#bfElementStripeAdvancedImage').val();
            mdata['image_translation'+BFQMConfig.lang] = JQuery('#bfElementStripeAdvancedImageTrans').val();


            // file
            mdata.downloadableFile = JQuery('#bfElementStripeAdvancedDownloadableFile').prop('checked');
            mdata.filepath = JQuery('#bfElementStripeAdvancedFilepath').val();
            mdata.downloadTries = JQuery('#bfElementStripeAdvancedDownloadTries').val();

            // OTHER ADVANCED
            mdata.hint = JQuery('#bfElementTypeStripeHint').val();
            mdata['hint_translation'+BFQMConfig.lang] = JQuery('#bfElementTypeStripeHintTrans').val();

            mdata.hideLabel = JQuery('#bfElementStripeAdvancedHideLabel').prop('checked');
            mdata.emailfield = JQuery('#bfElementStripeAdvancedEmailField').val();

            // static properties
            mdata.bfName = JQuery('#bfElementName').val();

            mdata.label = JQuery('#bfElementLabel').val();
            mdata['label_translation'+BFQMConfig.lang] = JQuery('#bfElementLabelTrans').val();

            mdata.labelPosition = JQuery('#bfElementAdvancedLabelPosition').val();
            mdata.tabIndex = JQuery('#bfElementAdvancedTabIndex').val();
            mdata.hideInMailback = JQuery('#bfElementAdvancedHideInMailback').prop('checked');
            mdata.off = JQuery('#bfElementAdvancedTurnOff').prop('checked');
            item.properties = mdata;
        };

        // The fields of the form that hold one value; a chosen field since
        // removed or renamed stays listed, so the choice is not lost silently.
        appScope.populateStripeAmountSource = function (mdata) {
            var fromField = mdata.amountSource === 'field';
            var select = JQuery('#bfElementTypeStripeAmountField');
            var valueTypes = ['bfTextfield', 'bfHidden', 'bfNumberInput', 'bfSelect', 'bfRadioGroup'];
            var chosen = mdata.amountField || '';
            var items = [];

            select.find('option:not(:first)').remove();
            appScope.getItemsFlattened(appScope.dataObject, items);
            items.forEach(function (item) {
                if (valueTypes.indexOf(item.properties.bfType) !== -1) {
                    select.append(new Option(item.properties.label + ' — ' + item.properties.bfName, item.properties.bfName));
                }
            });
            if (chosen !== '' && select.find('option').filter(function () { return this.value === chosen; }).length === 0) {
                select.append(new Option(chosen, chosen));
            }
            select.val(chosen);

            JQuery('#bfElementTypeStripeAmountSourceField').prop('checked', fromField);
            JQuery('#bfElementTypeStripeAmountSourceFixed').prop('checked', !fromField);
            appScope.toggleStripeAmountSource(fromField);
        };

        // The mode is the one of the secret key: Stripe has no other setting for it.
        appScope.refreshStripeConnection = function () {
            var key = String(JQuery('#bfElementTypeStripeSecretKey').val() || '');
            var banner = JQuery('#bfStripeModeBanner');
            var mode = /^[sr]k_test_/.test(key) ? 'test' : (/^[sr]k_live_/.test(key) ? 'live' : 'unknown');
            var url = String(JQuery('#bfElementTypeStripeWebhookUrl').val() || '');

            banner.text(banner.attr('data-' + mode))
                .toggleClass('alert-warning', mode === 'test')
                .toggleClass('alert-success', mode === 'live')
                .toggleClass('alert-info', mode === 'unknown');
            JQuery('#bfStripeWebhookLocal').css('display', /^https?:\/\/(localhost|127\.|\[::1\])/.test(url) ? '' : 'none');
        };

        JQuery(document).on('input', '#bfElementTypeStripeSecretKey', appScope.refreshStripeConnection);

        JQuery(document).on('change', 'input[name="bfStripeMethodsMode"]', function () {
            JQuery('#bfStripeMethodsList').css('display', this.value === 'manual' && this.checked ? '' : 'none');
        });

        JQuery(document).on('click', '[data-bf-stripe-reveal]', function () {
            var input = document.getElementById(this.getAttribute('data-bf-stripe-reveal'));
            var label = this.textContent;

            input.type = input.type === 'password' ? 'text' : 'password';
            this.textContent = this.getAttribute('data-hide');
            this.setAttribute('data-hide', label);
        });

        JQuery(document).on('click', '[data-bf-stripe-copy]', function () {
            var field = document.getElementById(this.getAttribute('data-bf-stripe-copy'));
            // navigator.clipboard only exists on HTTPS and localhost.
            var selectAndCopy = function () {
                field.select();
                document.execCommand('copy');
            };

            if (navigator.clipboard) {
                navigator.clipboard.writeText(field.value).catch(selectAndCopy);
            } else {
                selectAndCopy();
            }
        });

        appScope.toggleStripeAmountSource = function (fromField) {
            JQuery('#bfElementTypeStripeAmountFixedWrap').css('display', fromField ? 'none' : '');
            JQuery('#bfElementTypeStripeAmountFieldWrap').css('display', fromField ? '' : 'none');
            JQuery('label[for="bfElementTypeStripeAmountSourceFixed"]').toggleClass('active', !fromField);
            JQuery('label[for="bfElementTypeStripeAmountSourceField"]').toggleClass('active', fromField);
        };

appScope.toggleStripeReturnMode = function (mode) {
    JQuery('#bfStripeReturnPageWrap').css('display', mode === 'url' ? 'none' : '');
    JQuery('#bfStripeReturnUrlWrap').css('display', mode === 'url' ? '' : 'none');
    JQuery('label[for="bfStripeReturnBfPage"]').toggleClass('active', mode !== 'url');
    JQuery('label[for="bfStripeReturnExternalUrl"]').toggleClass('active', mode === 'url');
};

JQuery(document).on('change', 'input[name="bfStripeReturnMode"]', function () {
    if (this.checked) appScope.toggleStripeReturnMode(this.value);
});

        JQuery(document).on('change', 'input[name="bfElementTypeStripeAmountSource"]', function () {
            appScope.toggleStripeAmountSource(this.value === 'field' && this.checked);
        });

        appScope.populateStripeProperties = function (mdata) {
            // dynamic properties

            // DEFAULT

            // account
            JQuery('#bfElementTypeStripeSecretKey').val(mdata.secretKey);
            JQuery('#bfElementTypeStripePublishableKey').val(mdata.publishableKey);
            JQuery('#bfElementTypeStripeWebhookSecret').val(typeof mdata.webhookSecret != "undefined" ? mdata.webhookSecret : "");
            JQuery('#bfElementTypeStripeWebhookUrl').val(BFQMConfig.siteRoot + 'index.php?option=com_breezingformsng&stripeWebhook=true&form_id=' + BFQMConfig.formId);

            JQuery('#bfElementTypeStripeItemname').val(mdata.itemname);
            JQuery('#bfElementTypeStripeAmount').val(mdata.amount);
            appScope.populateStripeAmountSource(mdata);
            JQuery('#bfElementTypeStripeThankYouPage').val(mdata.thankYouPage);
            var returnMode = mdata.thankYouPageMode || (mdata.thankYouPage ? 'url' : 'bf');
            JQuery('#bfStripeReturnExternalUrl').prop('checked', returnMode === 'url');
            JQuery('#bfStripeReturnBfPage').prop('checked', returnMode !== 'url');
            JQuery('#bfStripeReturnPageNumber').val(mdata.thankYouPageNumber || 2);
            appScope.toggleStripeReturnMode(returnMode);
            JQuery('#bfElementTypeStripeCurrencyCode').val(mdata.currencyCode);
            JQuery('#bfElementTypeStripeSendNotificationAfterPayment').prop('checked', !!mdata.sendNotificationAfterPayment);
            JQuery('#bfElementTypeStripeKlarna').prop('checked', mdata.klarna === true);
            JQuery('#bfElementTypeStripeIdeal').prop('checked', mdata.ideal === true);
            // Absent on an element saved before the mode existed: its options still apply.
            var stripeMethodsAuto = mdata.paymentMethodsMode === 'auto';
            JQuery('#bfStripeMethodsAuto').prop('checked', stripeMethodsAuto);
            JQuery('#bfStripeMethodsManual').prop('checked', !stripeMethodsAuto);
            JQuery('#bfStripeMethodsList').css('display', stripeMethodsAuto ? 'none' : '');
            appScope.refreshStripeConnection();
            // ADVANCED

            JQuery('#bfElementStripeAdvancedImage').val(mdata.image);
            JQuery('#bfElementStripeAdvancedImageTrans').val(typeof mdata['image_translation'+BFQMConfig.lang] != "undefined" ? mdata['image_translation'+BFQMConfig.lang] : "");

            JQuery('#bfElementStripeAdvancedEmailField').val(mdata.emailfield);

            // file
            JQuery('#bfElementStripeAdvancedDownloadableFile').prop('checked', !!mdata.downloadableFile);
            JQuery('#bfElementStripeAdvancedFilepath').val(mdata.filepath);
            JQuery('#bfElementStripeAdvancedDownloadTries').val(mdata.downloadTries);

            JQuery('#bfElementTypeStripeHint').val(mdata.hint);
            JQuery('#bfElementTypeStripeHintTrans').val(typeof mdata['hint_translation'+BFQMConfig.lang] != "undefined" ? mdata['hint_translation'+BFQMConfig.lang] : "");

            JQuery('#bfElementStripeAdvancedHideLabel').prop('checked', !!mdata.hideLabel);

            // static properties
            JQuery('#bfElementName').val(mdata.bfName);

            JQuery('#bfElementLabel').val(mdata.label);
            JQuery('#bfElementLabelTrans').val(typeof mdata['label_translation'+BFQMConfig.lang] != "undefined" ? mdata['label_translation'+BFQMConfig.lang] : "");

            JQuery('#bfElementAdvancedTabIndex').val(mdata.tabIndex);
            JQuery('#bfElementAdvancedHideInMailback').prop('checked', !!mdata.hideInMailback);
            JQuery('#bfElementAdvancedTurnOff').prop('checked', !!mdata.off);
            JQuery('#bfElementAdvancedLabelPosition').val(mdata.labelPosition);
        };


        // PAYPAL BUTTON
        appScope.savePayPalProperties = function (mdata, item) {
            // dynamic properties

            // DEFAULT

            // account
            mdata.business = JQuery('#bfElementTypePayPalBusiness').val();
            mdata.token = JQuery('#bfElementTypePayPalToken').val();
            mdata.cancelURL = JQuery('#bfElementTypePayPalCancelURL').val();
            mdata.itemname = JQuery('#bfElementTypePayPalItemname').val();
            mdata.itemnumber = JQuery('#bfElementTypePayPalItemnumber').val();
            mdata.amount = JQuery('#bfElementTypePayPalAmount').val();
            mdata.tax = JQuery('#bfElementTypePayPalTax').val();
            mdata.thankYouPage = JQuery('#bfElementTypePayPalThankYouPage').val();
            mdata.locale = JQuery('#bfElementTypePayPalLocale').val();
            mdata.currencyCode = JQuery('#bfElementTypePayPalCurrencyCode').val();
            mdata.sendNotificationAfterPayment = JQuery('#bfElementTypePayPalSendNotificationAfterPayment').prop('checked');

            // ADVANCED

            mdata.useIpn = JQuery('#bfElementPayPalAdvancedUseIpn').prop('checked');

            mdata.image = JQuery('#bfElementPayPalAdvancedImage').val();
            mdata['image_translation'+BFQMConfig.lang] = JQuery('#bfElementPayPalAdvancedImageTrans').val();

            // testaccount
            mdata.testaccount = JQuery('#bfElementPayPalAdvancedTestaccount').prop('checked');
            mdata.testBusiness = JQuery('#bfElementPayPalAdvancedTestBusiness').val();
            mdata.testToken = JQuery('#bfElementPayPalAdvancedTestToken').val();

            // file
            mdata.downloadableFile = JQuery('#bfElementPayPalAdvancedDownloadableFile').prop('checked');
            mdata.filepath = JQuery('#bfElementPayPalAdvancedFilepath').val();
            mdata.downloadTries = JQuery('#bfElementPayPalAdvancedDownloadTries').val();

            // OTHER ADVANCED
            mdata.hint = JQuery('#bfElementTypePayPalHint').val();
            mdata['hint_translation'+BFQMConfig.lang] = JQuery('#bfElementTypePayPalHintTrans').val();

            mdata.hideLabel = JQuery('#bfElementPayPalAdvancedHideLabel').prop('checked');

            // static properties
            mdata.bfName = JQuery('#bfElementName').val();

            mdata.label = JQuery('#bfElementLabel').val();
            mdata['label_translation'+BFQMConfig.lang] = JQuery('#bfElementLabelTrans').val();

            mdata.labelPosition = JQuery('#bfElementAdvancedLabelPosition').val();
            mdata.tabIndex = JQuery('#bfElementAdvancedTabIndex').val();
            mdata.hideInMailback = JQuery('#bfElementAdvancedHideInMailback').prop('checked');
            mdata.off = JQuery('#bfElementAdvancedTurnOff').prop('checked');
            item.properties = mdata;
        };

        appScope.populatePayPalProperties = function (mdata) {
            // dynamic properties

            // DEFAULT

            // account
            JQuery('#bfElementTypePayPalBusiness').val(mdata.business);
            JQuery('#bfElementTypePayPalToken').val(mdata.token);
            JQuery('#bfElementTypePayPalCancelURL').val(mdata.cancelURL);
            JQuery('#bfElementTypePayPalItemname').val(mdata.itemname);
            JQuery('#bfElementTypePayPalItemnumber').val(mdata.itemnumber);
            JQuery('#bfElementTypePayPalAmount').val(mdata.amount);
            JQuery('#bfElementTypePayPalTax').val(mdata.tax);
            JQuery('#bfElementTypePayPalThankYouPage').val(mdata.thankYouPage);
            JQuery('#bfElementTypePayPalLocale').val(mdata.locale);
            JQuery('#bfElementTypePayPalCurrencyCode').val(mdata.currencyCode);
            JQuery('#bfElementTypePayPalSendNotificationAfterPayment').prop('checked', !!mdata.sendNotificationAfterPayment);
            // ADVANCED

            JQuery('#bfElementPayPalAdvancedImage').val(mdata.image);
            JQuery('#bfElementPayPalAdvancedImageTrans').val(typeof mdata['image_translation'+BFQMConfig.lang] != "undefined" ? mdata['image_translation'+BFQMConfig.lang] : "");


            // testaccount
            JQuery('#bfElementPayPalAdvancedTestaccount').prop('checked', !!mdata.testaccount);
            JQuery('#bfElementPayPalAdvancedTestBusiness').val(mdata.testBusiness);
            JQuery('#bfElementPayPalAdvancedTestToken').val(mdata.testToken);

            // file
            JQuery('#bfElementPayPalAdvancedDownloadableFile').prop('checked', !!mdata.downloadableFile);
            JQuery('#bfElementPayPalAdvancedFilepath').val(mdata.filepath);
            JQuery('#bfElementPayPalAdvancedDownloadTries').val(mdata.downloadTries);
            if (typeof mdata.useIpn == "undefined") {
                mdata['useIpn'] = false;
            }
            JQuery('#bfElementPayPalAdvancedUseIpn').prop('checked', !!mdata.useIpn);

            JQuery('#bfElementTypePayPalHint').val(mdata.hint);
            JQuery('#bfElementTypePayPalHintTrans').val(typeof mdata['hint_translation'+BFQMConfig.lang] != "undefined" ? mdata['hint_translation'+BFQMConfig.lang] : "");

            JQuery('#bfElementPayPalAdvancedHideLabel').prop('checked', !!mdata.hideLabel);

            // static properties
            JQuery('#bfElementName').val(mdata.bfName);

            JQuery('#bfElementLabel').val(mdata.label);
            JQuery('#bfElementLabelTrans').val(typeof mdata['label_translation'+BFQMConfig.lang] != "undefined" ? mdata['label_translation'+BFQMConfig.lang] : "");

            JQuery('#bfElementAdvancedTabIndex').val(mdata.tabIndex);
            JQuery('#bfElementAdvancedHideInMailback').prop('checked', !!mdata.hideInMailback);
            JQuery('#bfElementAdvancedTurnOff').prop('checked', !!mdata.off);
            JQuery('#bfElementAdvancedLabelPosition').val(mdata.labelPosition);
        };

        appScope.saveSelectedElementProperties = function () {
            if (appScope.selectedTreeElement) {
                var mdata = appScope.getProperties(appScope.selectedTreeElement);
                if (mdata) {
                    var item = appScope.findDataObjectItem(appScope.selectedTreeElement.attributes.id, appScope.dataObject);
                    if (item) {

                        switch (mdata.bfType) {
                            case 'bfSeparator':
                                appScope.saveSeparatorProperties(mdata, item);
                                break;
                            case 'bfSummarize':
                                appScope.saveSummarizeProperties(mdata, item);
                                break;
                            case 'bfHidden':
                                appScope.saveHiddenProperties(mdata, item);
                                appScope.saveValidation(mdata, item);
                                appScope.saveInit(mdata, item);
                                break;
                            case 'bfTextfield':
                                appScope.saveTextProperties(mdata, item);
                                appScope.saveValidation(mdata, item);
                                appScope.saveInit(mdata, item);
                                appScope.saveAction(mdata, item);
                                break;
                            case 'bfTextarea':
                                appScope.saveTextareaProperties(mdata, item);
                                appScope.saveValidation(mdata, item);
                                appScope.saveInit(mdata, item);
                                appScope.saveAction(mdata, item);
                                break;
                            case 'bfRadioGroup':
                                appScope.saveRadioGroupProperties(mdata, item);
                                appScope.saveValidation(mdata, item);
                                appScope.saveInit(mdata, item);
                                appScope.saveAction(mdata, item);
                                break;
                            case 'bfSubmitButton':
                                appScope.saveSubmitButtonProperties(mdata, item);
                                appScope.saveAction(mdata, item);
                                break;
                            case 'bfStripe':
                                appScope.saveStripeProperties(mdata, item);
                                appScope.saveAction(mdata, item);
                                break;
                            case 'bfSignature':
                                appScope.saveSignatureProperties(mdata, item);
                                appScope.saveValidation(mdata, item);
                                appScope.saveInit(mdata, item);
                                appScope.saveAction(mdata, item);
                                break;
                            case 'bfPayPal':
                                appScope.savePayPalProperties(mdata, item);
                                appScope.saveAction(mdata, item);
                                break;
                            case 'bfCaptcha':
                                appScope.saveCaptchaProperties(mdata, item);
                                appScope.saveAction(mdata, item);
                                break;
                            case 'bfReCaptcha':
                                appScope.saveReCaptchaProperties(mdata, item);
                                appScope.saveAction(mdata, item);
                                break;
                            case 'bfCalendar':
                                appScope.saveCalendarProperties(mdata, item);
                                appScope.saveValidation(mdata, item);
                                break;
                            case 'bfCalendarResponsive':
                                appScope.saveCalendarResponsiveProperties(mdata, item);
                                appScope.saveValidation(mdata, item);
                                break;
                            case 'bfCheckboxGroup':
                                appScope.saveCheckboxGroupProperties(mdata, item);
                                appScope.saveValidation(mdata, item);
                                appScope.saveInit(mdata, item);
                                appScope.saveAction(mdata, item);
                                break;
                            case 'bfCheckbox':
                                appScope.saveCheckboxProperties(mdata, item);
                                appScope.saveValidation(mdata, item);
                                appScope.saveInit(mdata, item);
                                appScope.saveAction(mdata, item);
                                break;
                            case 'bfSelect':
                                appScope.saveSelectProperties(mdata, item);
                                appScope.saveValidation(mdata, item);
                                appScope.saveInit(mdata, item);
                                appScope.saveAction(mdata, item);
                                break;
                            case 'bfFile':
                                appScope.saveFileProperties(mdata, item);
                                appScope.saveValidation(mdata, item);
                                appScope.saveInit(mdata, item);
                                appScope.saveAction(mdata, item);
                                break;
                            case 'bfNumberInput':
                                appScope.saveNumberInputProperties(mdata, item);
                                appScope.saveValidation(mdata, item);
                                appScope.saveInit(mdata, item);
                                appScope.saveAction(mdata, item);
                                break;
                        }
                        // item === appScope.selectedTreeElement (same canonical node
                        // reference from treeModel.find()), so this already renames
                        // the tree's own model - no separate DOM element to sync
                        // anymore since jsTree only ever gets a re-derived read-only
                        // view of it (see refreshTree() in quickmode-app.js). The
                        // model's own id->node index is keyed by the OLD id though
                        // (built once in indexNode()/rebuildIndex()), so treeModel.find()
                        // would return null for the new id until that index is rebuilt.
                        // A name another node already bears is not taken as the id:
                        // the index would throw, and the save could not say why.
                        // Nor is an emptied one: the tree cannot hold a node without id.
                        var name = JQuery('#bfElementName').val();
                        var holder = appScope.treeModel.find(name);
                        var formerId = item.attributes.id;

                        if (name !== '' && (!holder || holder === item)) {
                            item.attributes.id = name;
                        }
                        // item.data.title is what the tree actually displays
                        // (toJsTreeNode()'s text field) - previously only synced by
                        // populateSelectedElementProperties() (i.e. the *next* time
                        // this node is opened), so the tree always showed the label
                        // from one edit ago instead of the one just saved.
                        item.data.title = JQuery('<div/>').text(mdata.label).html();
                        appScope.treeModel.rebuildIndex();

                        if (item.attributes.id !== formerId) {
                            appScope.renameTreeNode(formerId, item.attributes.id);
                        }
                    }
                }
            }
        };

        appScope.saveValidation = function (mdata, item) {
            mdata.validationId = JQuery('#bfValidationScriptSelection').val();
            mdata.validationCode = JoomlaEditor.get('bfValidationCode').getValue();
            mdata.validationMessage = JQuery('#bfValidationMessage').val();
            mdata['validationMessage_translation'+BFQMConfig.lang] = JQuery('#bfValidationMessageTrans').val();

            if (JQuery('#bfValidationTypeLibrary').get(0).checked) {
                mdata.validationCondition = 1;
                for (var i = 0; i < appScope.elementScripts.validation.length; i++) {
                    if (appScope.elementScripts.validation[i].id == JQuery('#bfValidationScriptSelection').val()) {
                        mdata.validationFunctionName = appScope.elementScripts.validation[i].name;
                        break;
                    }
                }

            } else if (JQuery('#bfValidationTypeCustom').get(0).checked) {
                mdata.validationCondition = 2;
                mdata.validationFunctionName = 'ff_' + mdata.bfName + '_validation';
            } else {
                mdata.validationCondition = 0;
            }
            item.properties = mdata;
        };

        appScope.saveInit = function (mdata, item) {
            if (JQuery('#bfInitFormEntry').get(0).checked) {
                mdata.initFormEntry = 1;
            } else {
                mdata.initFormEntry = 0;
            }

            if (JQuery('#bfInitPageEntry').get(0).checked) {
                mdata.initPageEntry = 1;
            } else {
                mdata.initPageEntry = 0;
            }

            mdata.initId = JQuery('#bfInitScriptSelection').val();
            mdata.initCode = JoomlaEditor.get('bfInitCode').getValue();

            if (JQuery('#bfInitTypeLibrary').get(0).checked) {
                mdata.initCondition = 1;
                for (var i = 0; i < appScope.elementScripts.init.length; i++) {
                    if (appScope.elementScripts.init[i].id == JQuery('#bfInitScriptSelection').val()) {
                        mdata.initScript = appScope.elementScripts.init[i].name;
                        break;
                    }
                }

            } else if (JQuery('#bfInitTypeCustom').get(0).checked) {
                mdata.initCondition = 2;
                mdata.initFunctionName = 'ff_' + mdata.bfName + '_init';
            } else {
                mdata.initCondition = 0;
            }
            item.properties = mdata;
        };

        appScope.saveAction = function (mdata, item) {

            mdata.actionId = JQuery('#bfActionsScriptSelection').val();
            mdata.actionCode = JoomlaEditor.get('bfActionCode').getValue();

            if (JQuery('#bfActionTypeLibrary').get(0).checked) {
                mdata.actionCondition = 1;
                for (var i = 0; i < appScope.elementScripts.action.length; i++) {
                    if (appScope.elementScripts.action[i].id == JQuery('#bfActionsScriptSelection').val()) {
                        mdata.actionFunctionName = appScope.elementScripts.action[i].name;
                        break;
                    }
                }
            } else if (JQuery('#bfActionTypeCustom').get(0).checked) {
                mdata.actionCondition = 2;
                mdata.actionFunctionName = 'ff_' + mdata.bfName + '_action';
            } else {
                mdata.actionCondition = 0;
            }

            if (JQuery('#bfActionClick').get(0).checked && mdata.actionCondition > 0) {
                mdata.actionClick = 1;
            } else {
                mdata.actionClick = 0;
            }

            if (JQuery('#bfActionBlur').get(0).checked && mdata.actionCondition > 0) {
                mdata.actionBlur = 1;
            } else {
                mdata.actionBlur = 0;
            }

            if (JQuery('#bfActionChange').get(0).checked && mdata.actionCondition > 0) {
                mdata.actionChange = 1;
            } else {
                mdata.actionChange = 0;
            }

            if (JQuery('#bfActionFocus').get(0).checked && mdata.actionCondition > 0) {
                mdata.actionFocus = 1;
            } else {
                mdata.actionFocus = 0;
            }

            if (JQuery('#bfActionSelect').get(0).checked && mdata.actionCondition > 0) {
                mdata.actionSelect = 1;
            } else {
                mdata.actionSelect = 0;
            }

            item.properties = mdata;
        };

        appScope.populateSelectedElementProperties = function () {
            if (appScope.selectedTreeElement) {
                var mdata = appScope.getProperties(appScope.selectedTreeElement);

                // compat 723
                if (typeof mdata.off == "undefined") {
                    mdata['off'] = false;
                }
                // compat 723 end

                if (mdata) {
                    var item = appScope.findDataObjectItem(appScope.selectedTreeElement.attributes.id, appScope.dataObject);
                    if (item) {
                        item.data.title = JQuery("<div/>").text(mdata.label).html();
                        JQuery('#bfValidationScript').css('display', 'none');
                        JQuery('#bfInitScript').css('display', 'none');
                        JQuery('#bfActionScript').css('display', 'none');

                        JQuery('#bfElementTypeText').css('display', 'none');
                        JQuery('#bfElementTypeTextarea').css('display', 'none');
                        JQuery('#bfElementTypeRadioGroup').css('display', 'none');
                        JQuery('#bfElementTypeSubmitButton').css('display', 'none');
                        JQuery('#bfElementTypeStripe').css('display', 'none');
                        JQuery('#bfElementTypeSignature').css('display', 'none');
                        JQuery('#bfElementTypePayPal').css('display', 'none');
                        JQuery('#bfElementTypeCaptcha').css('display', 'none');
                        JQuery('#bfElementTypeReCaptcha').css('display', 'none');
                        JQuery('#bfElementTypeCalendar').css('display', 'none');
                        JQuery('#bfElementTypeCalendarResponsive').css('display', 'none');
                        JQuery('#bfElementTypeCheckboxGroup').css('display', 'none');
                        JQuery('#bfElementTypeCheckbox').css('display', 'none');
                        JQuery('#bfElementTypeSelect').css('display', 'none');
                        JQuery('#bfElementTypeFile').css('display', 'none');
                        JQuery('#bfElementTypeHidden').css('display', 'none');
                        JQuery('#bfElementTypeSummarize').css('display', 'none');
                        JQuery('#bfElementTypeSeparator').css('display', 'none');
                        JQuery('#bfElementTypeNumberInput').css('display', 'none');

                        JQuery('#bfElementTypeTextAdvanced').css('display', 'none');
                        JQuery('#bfElementTypeTextareaAdvanced').css('display', 'none');
                        JQuery('#bfElementTypeRadioGroupAdvanced').css('display', 'none');
                        JQuery('#bfElementTypeSubmitButtonAdvanced').css('display', 'none');
                        JQuery('#bfElementTypeStripeAdvanced').css('display', 'none');
                        JQuery('#bfElementTypeSignatureAdvanced').css('display', 'none');
                        JQuery('#bfElementTypePayPalAdvanced').css('display', 'none');
                        JQuery('#bfElementTypeCaptchaAdvanced').css('display', 'none');
                        JQuery('#bfElementTypeReCaptchaAdvanced').css('display', 'none');
                        JQuery('#bfElementTypeCalendarAdvanced').css('display', 'none');
                        JQuery('#bfElementTypeCalendarResponsiveAdvanced').css('display', 'none');
                        JQuery('#bfElementTypeCheckboxGroupAdvanced').css('display', 'none');
                        JQuery('#bfElementTypeCheckboxAdvanced').css('display', 'none');
                        JQuery('#bfElementTypeSelectAdvanced').css('display', 'none');
                        JQuery('#bfElementTypeFileAdvanced').css('display', 'none');
                        JQuery('#bfElementTypeHiddenAdvanced').css('display', 'none');
                        JQuery('#bfElementTypeSummarizeAdvanced').css('display', 'none');
                        JQuery('#bfElementTypeSeparatorAdvanced').css('display', 'none');
                        JQuery('#bfElementTypeNumberInputAdvanced').css('display', 'none');
                        JQuery('#bfElementValidationRequiredSet').css('display', 'none');

                        JQuery('#bfAdvancedLeaf').css('display', '');
                        JQuery('#bfRobotMethodRow').hide();
                        JQuery('#bfHideInMailback').css('display', '');

                        switch (mdata.bfType) {
                            case 'bfNumberInput':
                                JQuery('#bfElementType').val(mdata.range ? 'bfElementTypeSlider' : 'bfElementTypeNumberInput');
                                appScope.populateNumberInputProperties(mdata);
                                appScope.populateElementValidationScript();
                                appScope.populateElementInitScript();
                                appScope.populateElementActionScript();
                                break;
                            case 'bfSeparator':
                                // A line of the page: nothing to validate, script or send.
                                JQuery('#bfElementType').val('bfElementTypeSeparator');
                                JQuery('#bfAdvancedLeaf').css('display', 'none');
                                JQuery('#bfHideInMailback').css('display', 'none');
                                appScope.populateSeparatorProperties(mdata);
                                break;
                            case 'bfSummarize':
                                JQuery('#bfHideInMailback').css('display', 'none');
                                JQuery('#bfElementType').val('bfElementTypeSummarize');
                                appScope.populateSummarizeProperties(mdata);
                                break;
                            case 'bfHidden':
                                JQuery('#bfElementType').val('bfElementTypeHidden');
                                JQuery('#bfAdvancedLeaf').css('display', 'none');
                                appScope.populateHiddenProperties(mdata);
                                appScope.populateElementInitScript();
                                break;
                            case 'bfTextfield':
                                JQuery('#bfElementType').val(appScope.treeModel.getWidgetOption(mdata.widget) || (mdata.password ? 'bfElementTypePassword' : 'bfElementTypeText'));
                                appScope.populateTextProperties(mdata);
                                appScope.populateElementValidationScript();
                                appScope.populateElementInitScript();
                                appScope.populateElementActionScript();
                                break;
                            case 'bfTextarea':
                                JQuery('#bfElementType').val('bfElementTypeTextarea');
                                appScope.populateTextareaProperties(mdata);
                                appScope.populateElementValidationScript();
                                appScope.populateElementInitScript();
                                appScope.populateElementActionScript();
                                break;
                            case 'bfRadioGroup':
                                JQuery('#bfElementType').val('bfElementTypeRadioGroup');
                                appScope.populateRadioGroupProperties(mdata);
                                appScope.populateElementValidationScript();
                                appScope.populateElementInitScript();
                                appScope.populateElementActionScript();
                                break;
                            case 'bfSubmitButton':
                                JQuery('#bfElementType').val('bfElementTypeSubmitButton');
                                appScope.populateSubmitButtonProperties(mdata);
                                appScope.populateElementActionScript();
                                break;
                            case 'bfStripe':
                                JQuery('#bfElementType').val('bfElementTypeStripe');
                                appScope.populateStripeProperties(mdata);
                                appScope.populateElementActionScript();
                                break;
                            case 'bfSignature':
                                JQuery('#bfElementType').val('bfElementTypeSignature');
                                appScope.populateSignatureProperties(mdata);
                                appScope.populateElementValidationScript();
                                appScope.populateElementInitScript();
                                appScope.populateElementActionScript();
                                break;
                            case 'bfPayPal':
                                JQuery('#bfElementType').val('bfElementTypePayPal');
                                appScope.populatePayPalProperties(mdata);
                                appScope.populateElementActionScript();
                                break;
                            case 'bfCaptcha':
                                JQuery('#bfHideInMailback').css('display', 'none');
                                JQuery('#bfElementType').val('bfElementTypeCaptcha');
                                appScope.populateCaptchaProperties(mdata);
                                break;
                            case 'bfReCaptcha':
                                JQuery('#bfHideInMailback').css('display', 'none');
                                JQuery('#bfElementType').val('bfElementTypeReCaptcha');
                                appScope.populateReCaptchaProperties(mdata);
                                break;
                            case 'bfCalendar':
                                JQuery('#bfElementType').val('bfElementTypeCalendar');
                                appScope.populateCalendarProperties(mdata);
                                appScope.populateElementValidationScript();
                                break;
                            case 'bfCalendarResponsive':
                                JQuery('#bfElementType').val('bfElementTypeCalendarResponsive');
                                appScope.populateCalendarResponsiveProperties(mdata);
                                appScope.populateElementValidationScript();
                                break;
                            case 'bfCheckboxGroup':
                                JQuery('#bfElementType').val('bfElementTypeCheckboxGroup');
                                appScope.populateCheckboxGroupProperties(mdata);
                                appScope.populateElementValidationScript();
                                appScope.populateElementInitScript();
                                appScope.populateElementActionScript();
                                break;
                            case 'bfCheckbox':
                                // A consent box is a checkbox with a type of its own in the list.
                                JQuery('#bfElementType').val(mdata.widget === 'consent' ? 'bfElementTypeConsent' : 'bfElementTypeCheckbox');
                                appScope.populateCheckboxProperties(mdata);
                                appScope.populateElementValidationScript();
                                appScope.populateElementInitScript();
                                appScope.populateElementActionScript();
                                break;
                            case 'bfSelect':
                                JQuery('#bfElementType').val('bfElementTypeSelect');
                                appScope.populateSelectProperties(mdata);
                                appScope.populateElementValidationScript();
                                appScope.populateElementInitScript();
                                appScope.populateElementActionScript();
                                break;
                            case 'bfFile':
                                JQuery('#bfElementType').val('bfElementTypeFile');
                                appScope.populateFileProperties(mdata);
                                appScope.populateElementValidationScript();
                                appScope.populateElementInitScript();
                                appScope.populateElementActionScript();
                                break;
                        }

                        var elementTypeValue = JQuery('#bfElementType').val();
                        var isRobot = appScope.treeModel.isRobotOption(elementTypeValue);
                        JQuery('#bfRobotMethodRow').toggle(isRobot);

                        if (isRobot) {
                            JQuery('#bfRobotMethod').val(elementTypeValue);
                        }
                        JQuery('#bfElementType').get(0).dispatchEvent(new CustomEvent('bfng:type-sync'));

                        if (elementTypeValue) {
                            var selectedElementType = elementTypeValue;
                            var mappedElementType = appScope.treeModel.getPropertiesPanel(selectedElementType);
                            JQuery('#bfElementTypeClass').css('display', 'none');
                            JQuery('#' + mappedElementType).css('display', '');
                            JQuery('#' + mappedElementType + "Advanced").css('display', '');
                            // The puzzle has nothing to require: the server checks it.
                            if (mdata.bfType != 'bfHidden' && mdata.bfType != 'bfSeparator' && mdata.widget !== 'robot') {
                                JQuery('#bfElementValidationRequiredSet').css('display', '');
                            }
                        }
                    }
                }
            }
        };

        // The extended mode lists every library validation; otherwise only the basic ones,
        // plus the one already chosen so that a saved choice never disappears.
        appScope.fillValidationScriptList = function (selectedId) {
            var extended = document.getElementById('bfValidationScriptExtended').checked;
            var scripts = orderedValidationScripts(appScope.elementScripts.validation).filter(function (script) {
                return extended || basicValidationScripts.includes(script.name) || String(script.id) === String(selectedId);
            });

            window.bfLibrarySelect.fill(document.getElementById('bfValidationScriptSelection'), scripts, selectedId);
        };

        JQuery(document).on('change', '#bfValidationScriptExtended', function () {
            appScope.fillValidationScriptList(JQuery('#bfValidationScriptSelection').val());
            appScope.setValidationScriptDescription();
        });

        appScope.populateElementValidationScript = function () {

            var mdata = appScope.getProperties(appScope.selectedTreeElement);
            if (mdata) {

                var warning = JQuery('#bfEmptyCustomValidationWarning');
                warning.text(Joomla.Text._('COM_BREEZINGFORMSNG_QM_EMPTY_CUSTOM_VALIDATION'));
                warning.prop('hidden', !(Number(mdata.validationCondition) === 2
                    && String(mdata.validationCode || '').trim() === ''));

                JQuery('#bfValidationScript').css('display', '');

                var chosen = appScope.elementScripts.validation.find(function (script) {
                    return String(script.id) === String(mdata.validationId);
                });
                document.getElementById('bfValidationScriptExtended').checked = Boolean(chosen)
                    && !basicValidationScripts.includes(chosen.name);
                appScope.fillValidationScriptList(mdata.validationId);

                JQuery('#bfValidationMessage').val(mdata.validationMessage);
                JQuery('#bfValidationMessageTrans').val(typeof mdata['validationMessage_translation'+BFQMConfig.lang] != "undefined" ? mdata['validationMessage_translation'+BFQMConfig.lang] : "");

                JoomlaEditor.get('bfValidationCode').setValue(mdata.validationCode);

                switch (mdata.validationCondition) {
                    case 1:
                        JQuery('.bfValidationType').prop('checked', '');
                        JQuery('#bfValidationTypeLibrary').prop('checked', true);
                        JQuery('#bfValidationScriptLibrary').css('display', '');
                        JQuery('#bfValidationScriptCustom').css('display', 'none');
                        JQuery('#bfValidationScriptFlags').css('display', '');
                        JQuery('#bfValidationScriptLibrary').css('display', '');
                        JQuery('#bfValidationScriptCustom').css('display', 'none');
                        appScope.setValidationScriptDescription();
                        break;
                    case 2:
                        JQuery('.bfValidationType').prop('checked', '');
                        JQuery('#bfValidationTypeCustom').prop('checked', true);
                        JQuery('#bfValidationScriptFlags').css('display', '');
                        JQuery('#bfValidationScriptLibrary').css('display', 'none');
                        JQuery('#bfValidationScriptCustom').css('display', '');
                        break;
                    default:
                        JQuery('.bfValidationType').prop('checked', '');
                        JQuery('#bfValidationTypeNone').prop('checked', true);
                        JQuery('#bfValidationScriptFlags').css('display', 'none');
                        JQuery('#bfValidationScriptLibrary').css('display', 'none');
                        JQuery('#bfValidationScriptCustom').css('display', 'none');
                }
            }

        };

        appScope.populateElementInitScript = function () {

            var mdata = appScope.getProperties(appScope.selectedTreeElement);
            if (mdata) {

                JQuery('#bfInitScript').css('display', '');

                window.bfLibrarySelect.fill(
                    document.getElementById('bfInitScriptSelection'),
                    appScope.elementScripts.init,
                    mdata.initId
                );

                if (mdata.initFormEntry == 1) {
                    JQuery('#bfInitFormEntry').get(0).checked = true;
                } else {
                    JQuery('#bfInitFormEntry').get(0).checked = false;
                }

                if (mdata.initPageEntry == 1) {
                    JQuery('#bfInitPageEntry').get(0).checked = true;
                } else {
                    JQuery('#bfInitPageEntry').get(0).checked = false;
                }

                JoomlaEditor.get('bfInitCode').setValue(mdata.initCode);

                switch (mdata.initCondition) {
                    case 1:
                        JQuery('.bfInitType').prop('checked', '');
                        JQuery('#bfInitTypeLibrary').prop('checked', true);
                        JQuery('#bfInitScriptLibrary').css('display', '');
                        JQuery('#bfInitScriptCustom').css('display', 'none');
                        JQuery('#bfInitScriptFlags').css('display', '');
                        JQuery('#bfInitScriptLibrary').css('display', '');
                        JQuery('#bfInitScriptCustom').css('display', 'none');
                        appScope.setInitScriptDescription();
                        break;
                    case 2:
                        JQuery('.bfInitType').prop('checked', '');
                        JQuery('#bfInitTypeCustom').prop('checked', true);
                        JQuery('#bfInitScriptFlags').css('display', '');
                        JQuery('#bfInitScriptLibrary').css('display', 'none');
                        JQuery('#bfInitScriptCustom').css('display', '');
                        break;
                    default:
                        JQuery('.bfInitType').prop('checked', '');
                        JQuery('#bfInitTypeNone').prop('checked', true);
                        JQuery('#bfInitScriptFlags').css('display', 'none');
                        JQuery('#bfInitScriptLibrary').css('display', 'none');
                        JQuery('#bfInitScriptCustom').css('display', 'none');
                }
            }
        };

        appScope.populateElementActionScript = function () {

            var mdata = appScope.getProperties(appScope.selectedTreeElement);
            if (mdata) {

                JQuery('#bfActionScript').css('display', '');

                if (mdata.bfType == 'bfStripe' || mdata.bfType == 'bfPayPal' || mdata.bfType == 'bfIcon' || mdata.bfType == 'bfImageButton' || mdata.bfType == 'bfSubmitButton') {
                    JQuery('.bfAction').css('display', 'none');
                    JQuery('.bfActionLabel').css('display', 'none');
                    JQuery('#bfActionClick').css('display', '');
                    JQuery('#bfActionClickLabel').css('display', '');
                } else {
                    JQuery('.bfAction').css('display', '');
                    JQuery('.bfActionLabel').css('display', '');
                }

                window.bfLibrarySelect.fill(
                    document.getElementById('bfActionsScriptSelection'),
                    appScope.elementScripts.action,
                    mdata.actionId
                );

                if (mdata.actionClick == 1) {
                    JQuery('#bfActionClick').get(0).checked = true;
                } else {
                    JQuery('#bfActionClick').get(0).checked = false;
                }

                if (mdata.actionBlur == 1) {
                    JQuery('#bfActionBlur').get(0).checked = true;
                } else {
                    JQuery('#bfActionBlur').get(0).checked = false;
                }

                if (mdata.actionChange == 1) {
                    JQuery('#bfActionChange').get(0).checked = true;
                } else {
                    JQuery('#bfActionChange').get(0).checked = false;
                }

                if (mdata.actionFocus == 1) {
                    JQuery('#bfActionFocus').get(0).checked = true;
                } else {
                    JQuery('#bfActionFocus').get(0).checked = false;
                }

                if (mdata.actionSelect == 1) {
                    JQuery('#bfActionSelect').get(0).checked = true;
                } else {
                    JQuery('#bfActionSelect').get(0).checked = false;
                }

                JoomlaEditor.get('bfActionCode').setValue(mdata.actionCode);

                switch (mdata.actionCondition) {
                    case 1:
                        JQuery('.bfActionType').prop('checked', '');
                        JQuery('#bfActionTypeLibrary').prop('checked', true);
                        JQuery('#bfActionScriptLibrary').css('display', '');
                        JQuery('#bfActionScriptCustom').css('display', 'none');
                        JQuery('#bfActionScriptFlags').css('display', '');
                        JQuery('#bfActionScriptLibrary').css('display', '');
                        JQuery('#bfActionScriptCustom').css('display', 'none');
                        appScope.setActionScriptDescription();
                        break;
                    case 2:
                        JQuery('.bfActionType').prop('checked', '');
                        JQuery('#bfActionTypeCustom').prop('checked', true);
                        JQuery('#bfActionScriptFlags').css('display', '');
                        JQuery('#bfActionScriptLibrary').css('display', 'none');
                        JQuery('#bfActionScriptCustom').css('display', '');
                        break;
                    default:
                        JQuery('.bfActionType').prop('checked', '');
                        JQuery('#bfActionTypeNone').prop('checked', true);
                        JQuery('#bfActionScriptFlags').css('display', 'none');
                        JQuery('#bfActionScriptLibrary').css('display', 'none');
                        JQuery('#bfActionScriptCustom').css('display', 'none');
                }

            }
        };

        appScope.createTreeItem = function (obj, onComplete) {
            if (appScope.selectedTreeElement) {
                var selectedId = appScope.selectedTreeElement.attributes.id;
                var selected = appScope.treeModel.find(selectedId);
                var inserted = false;
                var target = selected;
                var insertionIndex = null;

                if (selected && appScope.treeModel.getNodeType(selected) === 'element'
                    && appScope.treeModel.getNodeType(obj) === 'element') {
                    target = appScope.treeModel.getParent(selectedId);
                    insertionIndex = target ? target.children.indexOf(selected) + 1 : null;
                }

                if (target && appScope.treeModel.canContain(target, obj)) {
                    try {
                        inserted = Boolean(appScope.treeModel.insert(target.attributes.id, obj, insertionIndex));

                        if (appScope.treeModel.getNodeType(selected) === 'root') {
                            appScope.treeModel.renumberPages(BFQMConfig.labels['COM_BREEZINGFORMSNG_PAGE']);
                        }
                    } catch (error) {
                        appScope.showEditorErrors(BFQMConfig.labels['COM_BREEZINGFORMSNG_NEW_SECTION_ERROR']);
                    }
                } else {
                    var refusal = selected ? appScope.treeModel.getInsertionRefusal(selected, obj) : null;

                    appScope.showEditorErrors(BFQMConfig.labels[{
                        page: 'COM_BREEZINGFORMSNG_QM_NEW_ITEM_PAGE_ONLY_IN_FORM',
                        form: 'COM_BREEZINGFORMSNG_QM_NEW_ITEM_NOT_IN_FORM',
                        element: 'COM_BREEZINGFORMSNG_QM_NEW_ITEM_NOT_IN_ELEMENT'
                    }[refusal] || 'COM_BREEZINGFORMSNG_NEW_SECTION_ERROR']);
                }

                if (inserted) {
                    appScope.refreshTree(onComplete);

                    return;
                }
            }

            if (typeof onComplete === 'function') {
                onComplete();
            }
        };

        /**
         Section properties
         */
        appScope.saveSectionProperties = function () {
            var mdata = appScope.getProperties(appScope.selectedTreeElement);
            if (mdata) {
                var item = appScope.findDataObjectItem(appScope.selectedTreeElement.attributes.id, appScope.dataObject);
                if (item) {
                    mdata.bfType = JQuery('#bfSectionType').val();
                    mdata.displayType = JQuery('#bfSectionDisplayType').val();
                    mdata.title = JQuery('#bfSectionTitle').val();
                    mdata['title_translation'+BFQMConfig.lang] = JQuery('#bfSectionTitleTrans').val();

                    mdata.name = JQuery('#bfSectionName').val();
                    mdata.off = JQuery('#bfSectionAdvancedTurnOff').prop('checked');

                    item.properties = mdata;
                    item.data.title = JQuery('#bfSectionTitle').val();
                }
            }
        };

        appScope.populateSectionProperties = function () {
            if (appScope.selectedTreeElement) {
                var mdata = appScope.getProperties(appScope.selectedTreeElement);
                // compat 723
                if (typeof mdata.off == "undefined") {
                    mdata['off'] = false;
                }
                // compat 723 end
                if (mdata) {
                    var item = appScope.findDataObjectItem(appScope.selectedTreeElement.attributes.id, appScope.dataObject);
                    if (item) {
                        item.data.title = mdata.title;

                        JQuery('#bfSectionType').val(mdata.bfType);
                        JQuery('#bfSectionDisplayType').val(mdata.displayType);

                        JQuery('#bfSectionTitle').val(mdata.title);
                        JQuery('#bfSectionTitleTrans').val(typeof mdata['title_translation'+BFQMConfig.lang] != "undefined" ? mdata['title_translation'+BFQMConfig.lang] : "");

                        // compat 723
                        JQuery('#bfSectionName').val(typeof mdata.name == "undefined" ? '' : mdata.name);
                        // compat 723 end
                        JQuery('#bfSectionAdvancedTurnOff').prop('checked', !!mdata.off);
                        var preview = document.getElementById('bfSectionDescriptionPreview');
                        if (preview) {
                            var description = String(mdata.description || '');
                            preview.srcdoc = '<!doctype html><html><head><meta charset="utf-8"></head><body>' + description + '</body></html>';
                            preview.hidden = description.trim() === '';
                        }
                    }
                }
            }
        };

        /**
         Form properties
         */
        appScope.saveFormProperties = function () {
            var mdata = appScope.getProperties(appScope.selectedTreeElement);
            if (mdata) {
                var item = appScope.findDataObjectItem(appScope.selectedTreeElement.attributes.id, appScope.dataObject);
                if (item) {
                    mdata.title = JQuery('#bfFormTitle').val();
                    mdata['title_translation'+BFQMConfig.lang] = JQuery('#bfFormTitleTrans').val();

                    mdata.name = JQuery('#bfFormName').val();
                    mdata.description = JQuery('#bfFormDescription').val();
                    mdata.mailRecipient = JQuery('#bfFormMailRecipient').val();
                    mdata.mailNotification = JQuery('#bfFormMailNotification').prop('checked');
                    mdata.submitInclude = JQuery('#bfSubmitIncludeYes').prop('checked');
                    mdata.themebootstrapLabelTop = JQuery('#bfThemeBootstrapLabelTopYes').prop('checked');
                    mdata.themebootstrapUseHeroUnit = JQuery('#bfThemeBootstrapUseHeroUnitYes').prop('checked');
                    mdata.themebootstrapUseWell = JQuery('#bfThemeBootstrapUseWellYes').prop('checked');
                    mdata.themebootstrapUseProgress = JQuery('#bfThemeBootstrapUseProgressYes').prop('checked');

                    mdata.themebootstrapThemeEngine = JQuery('#bfThemeBootstrapThemeBootstrap').prop('checked') ? 'bootstrap' : 'breezingforms';

                    mdata.themebootstrapMode = JQuery('#bfThemeBootstrapModeYes').prop('checked');
                    delete mdata.themebootstrapUse3;
                    delete mdata.themebootstrap3builtin;
                    delete mdata.themebootstrap3classpfx;
                    delete mdata.themeusebootstraplegacy;

                    mdata.submitLabel = JQuery('#bfFormSubmitLabel').val();
                    mdata['submitLabel_translation'+BFQMConfig.lang] = JQuery('#bfFormSubmitLabelTrans').val();

                    mdata.cancelInclude = JQuery('#bfCancelIncludeYes').prop('checked');

                    mdata.cancelLabel = JQuery('#bfFormCancelLabel').val();
                    mdata['cancelLabel_translation'+BFQMConfig.lang] = JQuery('#bfFormCancelLabelTrans').val();

                    mdata.pagingInclude = JQuery('#bfPagingIncludeYes').prop('checked');

                    mdata.pagingNextLabel = JQuery('#bfFormPagingNextLabel').val();
                    mdata['pagingNextLabel_translation'+BFQMConfig.lang] = JQuery('#bfFormPagingNextLabelTrans').val();

                    mdata.pagingPrevLabel = JQuery('#bfFormPagingPrevLabel').val();
                    mdata['pagingPrevLabel_translation'+BFQMConfig.lang] = JQuery('#bfFormPagingPrevLabelTrans').val();

                    mdata.theme = JQuery('#bfTheme').val();
                    mdata.themebootstrap = JQuery('#bfThemeBootstrap').val();
                    mdata.themebootstrapvars = typeof JQuery('#bfThemeBootstrapVars').get(0) != "undefined" ? JQuery('#bfThemeBootstrapVars').val() : '';
                    if (!mdata.themebootstrapbefore) {
                        mdata['themebootstrapbefore'] = '';
                    }
                    mdata.themebootstrapbefore = typeof JQuery('#bfThemeBootstrapBefore').get(0) != "undefined" ? JQuery('#bfThemeBootstrapBefore').val() : '';
                    mdata.fadeIn = JQuery('#bfElementAdvancedFadeIn').prop('checked');
                    mdata.useErrorAlerts = JQuery('#bfElementAdvancedErrorDisplay').val() === 'alert';
                    mdata.showErrorSummary = JQuery('#bfElementAdvancedErrorDisplay').val() !== 'fields';

                    mdata.joomlaHint = JQuery('#bfElementAdvancedJoomlaHint').prop('checked');

                    // Former choices of the "no alert" case: errors are now always shown in the page.
                    mdata.useDefaultErrors = true;
                    mdata.useBalloonErrors = false;
                    mdata.lastPageThankYou = JQuery('#bfFormLastPageThankYou').prop('checked');
                    window.bfngThankYou.save(appScope.dataObject);
                    mdata.rollover = JQuery('#bfElementAdvancedRollover').prop('checked');
                    mdata.rolloverColor = JQuery('#bfElementAdvancedRolloverColor').val();
                    mdata.toggleFields = JQuery('#bfElementAdvancedToggleFields').val();
                    window.bfngValidity.save(mdata, appScope.dataObject);
                    mdata.antiSpamHoneypot = JQuery('#bfAntiSpamHoneypot').prop('checked');
                    mdata.antiSpamReply = (JQuery('#bfAntiSpamReply').val() || '').trim();
                    mdata.antiSpamMinFillSeconds = Math.max(0, Math.min(3600, parseInt(JQuery('#bfAntiSpamMinFillSeconds').val(), 10) || 0));
                    mdata.antiSpamMaxPerHour = Math.max(0, Math.min(1000, parseInt(JQuery('#bfAntiSpamMaxPerHour').val(), 10) || 0));
                    appScope.treeModel.updateThankYouPage(appScope.treeModel.getChildren(appScope.dataObject).length);
                    // item.data.title is what the tree actually displays
                    // (toJsTreeNode()'s text field) - previously only synced by
                    // populateFormProperties() (i.e. the *next* time the root is
                    // selected), so the tree always showed the title from one
                    // edit ago instead of the one just saved.
                    item.data.title = mdata.title;
                    item.properties = mdata;
                }
            }
        };

        appScope.populateFormProperties = function () {
            if (appScope.selectedTreeElement) {
                var mdata = appScope.getProperties(appScope.selectedTreeElement);
                if (mdata) {
                    // setting the node's data
                    var item = appScope.findDataObjectItem(appScope.selectedTreeElement.attributes.id, appScope.dataObject);
                    if (item) {
                        item.data.title = mdata.title;
                        JQuery('#bfFormTitle').val(mdata.title);
                        JQuery('#bfFormName').val(mdata.name);
                        // Every field saveFormProperties() reads is refilled, or an undone
                        // value would stay on screen and be saved again.
                        JQuery('#bfFormDescription').val(mdata.description || '');
                        JQuery('#bfFormMailRecipient').val(mdata.mailRecipient || '');
                        JQuery('#bfFormMailNotification').prop(
                            'checked',
                            mdata.mailNotification === true || Number(mdata.mailNotification) > 0
                        );
                        JQuery('#bfThemeBootstrapVars').val(function () {
                            return mdata.themebootstrapvars || this.defaultValue;
                        });
                        JQuery('#bfFormTitleTrans').val(typeof mdata['title_translation'+BFQMConfig.lang] != "undefined" ? mdata['title_translation'+BFQMConfig.lang] : "");

                        JQuery('#bfElementAdvancedFadeIn').prop('checked', !!mdata.fadeIn);
                        JQuery('#bfFormLastPageThankYou').prop('checked', !!mdata.lastPageThankYou);
                        window.bfngThankYou.populate(appScope.dataObject, BFQMConfig.labels['COM_BREEZINGFORMSNG_PAGE']);
                        var errorsInPage = mdata.showErrorSummary === false ? 'fields' : 'page';
                        JQuery('#bfElementAdvancedErrorDisplay').val(mdata.useErrorAlerts ? 'alert' : errorsInPage);

                        JQuery('#bfElementAdvancedJoomlaHint').prop('checked', !!mdata.joomlaHint);

                        if (mdata.submitInclude) {
                            JQuery('#bfSubmitIncludeYes').prop('checked', true).trigger('change');
                            JQuery('#bfSubmitIncludeNo').prop('checked', false);
                        } else {
                            JQuery('#bfSubmitIncludeYes').prop('checked', false).trigger('change');
                            JQuery('#bfSubmitIncludeNo').prop('checked', true);
                        }
                        if (mdata.themebootstrapLabelTop) {
                            JQuery('#bfThemeBootstrapLabelTopYes').prop('checked', true);
                            JQuery('#bfThemeBootstrapLabelTopNo').prop('checked', false);
                        } else {
                            JQuery('#bfThemeBootstrapLabelTopYes').prop('checked', false);
                            JQuery('#bfThemeBootstrapLabelTopNo').prop('checked', true);
                        }
                        if (mdata.themebootstrapMode) {
                            JQuery('#bfThemeBootstrapModeYes').prop('checked', true);
                            JQuery('#bfThemeBootstrapModeNo').prop('checked', false);
                        } else {
                            JQuery('#bfThemeBootstrapModeYes').prop('checked', false);
                            JQuery('#bfThemeBootstrapModeNo').prop('checked', true);
                        }

                        if (mdata.themebootstrapThemeEngine == 'bootstrap') {
                            JQuery('#bfThemeBootstrapThemeBootstrap').prop('checked', true);
                            JQuery('#bfThemeBootstrapThemeBreezingForms').prop('checked', false);
                            JQuery('#bfThemeBootstrapDiv').css("display", "block");
                            JQuery('#bfThemeBreezingFormsDiv').css("display", "none");

                            // disable rollover
                            JQuery("#bfRollOverToggle").css("display", "none");
                            // disable label positions
                            JQuery("#bfLabelPositionToggle").css("display", "none");
                            // disable fading
                            JQuery("#bfFadingEffectToggle").css("display", "none");

                        } else {
                            JQuery('#bfThemeBootstrapThemeBootstrap').prop('checked', false);
                            JQuery('#bfThemeBootstrapThemeBreezingForms').prop('checked', true);
                            JQuery('#bfThemeBootstrapDiv').css("display", "none");
                            JQuery('#bfThemeBreezingFormsDiv').css("display", "block");
                        }
                        if (mdata.themebootstrapUseHeroUnit) {
                            JQuery('#bfThemeBootstrapUseHeroUnitYes').prop('checked', true);
                            JQuery('#bfThemeBootstrapUseHeroUnitNo').prop('checked', false);
                        } else {
                            JQuery('#bfThemeBootstrapUseHeroUnitYes').prop('checked', false);
                            JQuery('#bfThemeBootstrapUseHeroUnitNo').prop('checked', true);
                        }
                        if (mdata.themebootstrapUseWell) {
                            JQuery('#bfThemeBootstrapUseWellYes').prop('checked', true);
                            JQuery('#bfThemeBootstrapUseWellNo').prop('checked', false);
                        } else {
                            JQuery('#bfThemeBootstrapUseWellYes').prop('checked', false);
                            JQuery('#bfThemeBootstrapUseWellNo').prop('checked', true);
                        }
                        if (mdata.themebootstrapUseProgress) {
                            JQuery('#bfThemeBootstrapUseProgressYes').prop('checked', true);
                            JQuery('#bfThemeBootstrapUseProgressNo').prop('checked', false);
                        } else {
                            JQuery('#bfThemeBootstrapUseProgressYes').prop('checked', false);
                            JQuery('#bfThemeBootstrapUseProgressNo').prop('checked', true);
                        }


                        JQuery('#bfFormSubmitLabel').val(mdata.submitLabel);
                        JQuery('#bfFormSubmitLabelTrans').val(typeof mdata['submitLabel_translation'+BFQMConfig.lang] != "undefined" ? mdata['submitLabel_translation'+BFQMConfig.lang] : "");

                        if (mdata.cancelInclude) {
                            JQuery('#bfCancelIncludeYes').prop('checked', true).trigger('change');
                            JQuery('#bfCancelIncludeNo').prop('checked', false);
                        } else {
                            JQuery('#bfCancelIncludeYes').prop('checked', false).trigger('change');
                            JQuery('#bfCancelIncludeNo').prop('checked', true);
                        }

                        JQuery('#bfFormCancelLabel').val(mdata.cancelLabel);
                        JQuery('#bfFormCancelLabelTrans').val(typeof mdata['cancelLabel_translation'+BFQMConfig.lang] != "undefined" ? mdata['cancelLabel_translation'+BFQMConfig.lang] : "");

                        if (mdata.pagingInclude) {
                            JQuery('#bfPagingIncludeYes').prop('checked', true).trigger('change');
                            JQuery('#bfPagingIncludeNo').prop('checked', false);
                        } else {
                            JQuery('#bfPagingIncludeYes').prop('checked', false).trigger('change');
                            JQuery('#bfPagingIncludeNo').prop('checked', true);
                        }

                        JQuery('#bfFormPagingNextLabel').val(mdata.pagingNextLabel);
                        JQuery('#bfFormPagingNextLabelTrans').val(typeof mdata['pagingNextLabel_translation'+BFQMConfig.lang] != "undefined" ? mdata['pagingNextLabel_translation'+BFQMConfig.lang] : "");

                        JQuery('#bfFormPagingPrevLabel').val(mdata.pagingPrevLabel);
                        JQuery('#bfFormPagingPrevLabelTrans').val(typeof mdata['pagingPrevLabel_translation'+BFQMConfig.lang] != "undefined" ? mdata['pagingPrevLabel_translation'+BFQMConfig.lang] : "");

                        JQuery('#bfTheme').val(mdata.theme);
                        JQuery('#bfThemeBootstrap').val(mdata.themebootstrap);
                        JQuery('#bfThemeBootstrapBefore').val(mdata.themebootstrap);
                        window.bfngThemeChoice.sync(mdata);
                        JQuery('#bfElementAdvancedRollover').prop('checked', !!mdata.rollover);
                        JQuery('#bfElementAdvancedRolloverColor').val(mdata.rolloverColor);
                        JQuery('#bfElementAdvancedToggleFields').val(mdata.toggleFields);
                        window.bfngValidity.populate(mdata, appScope.dataObject, BFQMConfig.labels['COM_BREEZINGFORMSNG_PAGE']);
                        JQuery('#bfAntiSpamHoneypot').prop('checked', mdata.antiSpamHoneypot === true);
                        JQuery('#bfAntiSpamReply').val(mdata.antiSpamReply || '');
                        JQuery('#bfAntiSpamMinFillSeconds').val(mdata.antiSpamMinFillSeconds || 0);
                        JQuery('#bfAntiSpamMaxPerHour').val(mdata.antiSpamMaxPerHour || 0);
                    }
                }
            }
        };

        /**
         Page Properties
         */
        appScope.savePageProperties = function () {
            var mdata = appScope.getProperties(appScope.selectedTreeElement);
            if (mdata) {
                var item = appScope.findDataObjectItem(appScope.selectedTreeElement.attributes.id, appScope.dataObject);
                if (item) {
                    var pageNumber = Number(mdata.pageNumber) || 1;
                    var title = JQuery('#bfPageTitle').val().trim();
                    var name = JQuery('#bfPageName').val().trim();

                    mdata.title = title || (BFQMConfig.labels['COM_BREEZINGFORMSNG_PAGE'].trim() + ' ' + pageNumber);
                    mdata['title_translation' + BFQMConfig.lang] = JQuery('#bfPageTitleTrans').val();
                    mdata.name = name || ('Page' + pageNumber);
                    item.properties = mdata;
                    item.data.title = mdata.title;
                }
            }
        };

        appScope.populatePageProperties = function () {
            if (appScope.selectedTreeElement) {
                var mdata = appScope.getProperties(appScope.selectedTreeElement);
                if (mdata) {
                    var preview = document.getElementById('bfPageIntroPreview');
                    // setting the node's data
                    var item = appScope.findDataObjectItem(appScope.selectedTreeElement.attributes.id, appScope.dataObject);
                    if (item) {
                        var pageNumber = Number(mdata.pageNumber) || 1;
                        var title = mdata.title || (BFQMConfig.labels['COM_BREEZINGFORMSNG_PAGE'].trim() + ' ' + pageNumber);

                        item.data.title = title;
                        JQuery('#bfPageTitle').val(title);
                        JQuery('#bfPageTitleTrans').val(typeof mdata['title_translation' + BFQMConfig.lang] !== 'undefined'
                            ? mdata['title_translation' + BFQMConfig.lang] : '');
                        JQuery('#bfPageName').val(mdata.name || ('Page' + pageNumber));
                    }
                    if (preview) {
                        var intro = String(mdata.pageIntro || '');
                        var base = document.createElement('base');
                        base.href = BFQMConfig.siteRoot;
                        // Approximate the frontend typography without applying the administrator stylesheet.
                        // Keep the frame sandboxed and let the introduction's own styles take precedence.
                        preview.srcdoc = `<!doctype html><html><head><meta charset="utf-8">${base.outerHTML}<style>
                            :where(body) { display: flow-root; font: 1rem/1.5 system-ui, sans-serif; }
                            :where(h1, h2, h3, h4, h5, h6) { margin: 0 0 .5rem; line-height: 1.2; }
                            :where(h3) { font-size: calc(1.3rem + .6vw); }
                            :where(p) { margin: 0 0 1rem; }
                            :where(img, svg) { max-inline-size: 100%; max-block-size: 100%; vertical-align: middle; }
                        </style></head><body>${intro}</body></html>`;
                        preview.parentElement.hidden = intro.trim() === '';
                    }
                }
            }
        };
    };
}());
