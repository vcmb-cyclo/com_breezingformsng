<?php

/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2024-2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

defined('_JEXEC') or die;

/** @var string $active_language_code */
/** @var bool $isAzureBootstrapTheme */
/** @var list<array{key: string, labelKey?: string, label?: string, groupKey: string, labelArgument?: string, subGroup?: string}> $userValueOptions */
use Joomla\CMS\Language\Text;

$userValueOptions = isset($userValueOptions) && is_array($userValueOptions) ? $userValueOptions : [];

$userValuePicker = static function (string $target, bool $raw = false) use ($userValueOptions): void {
    if ($userValueOptions === []) {
        return;
    }
    $groupedOptions = [];
    foreach ($userValueOptions as $option) {
        $groupedOptions[$option['groupKey']][] = $option;
    }
    ?>
    <span class="bfng-type-select bfng-type-select--form bfng-user-value-picker">
        <select id="bfUserValue-<?php echo htmlspecialchars($target, ENT_QUOTES, 'UTF-8'); ?>"
            data-bfng-type-panel
            data-bfng-type-user-values
            data-prompt-label="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_USER_VALUE_PROMPT')); ?>"
            data-cancel-label="<?php echo bf_tooltipText(Text::_('JCANCEL')); ?>"
            data-reset-label="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_DEFAULT_RESET')); ?>"
            data-clear-label="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_USER_VALUE_EMPTY')); ?>"
            data-confirm-label="<?php echo bf_tooltipText(Text::_('JTOOLBAR_SAVE')); ?>"
            title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_USER_VALUE_SELECT_DESC')); ?>"
            <?php echo $raw ? 'data-bfng-user-value-raw' : ''; ?>
            data-storage-key="bfng-user-value-recent"
            data-search-label="<?php echo htmlspecialchars(Text::_('COM_BREEZINGFORMSNG_QM_USER_VALUE_SEARCH'), ENT_QUOTES, 'UTF-8'); ?>"
            data-recent-label="<?php echo htmlspecialchars(Text::_('COM_BREEZINGFORMSNG_QM_USER_VALUE_RECENT'), ENT_QUOTES, 'UTF-8'); ?>"
            data-empty-label="<?php echo htmlspecialchars(Text::_('COM_BREEZINGFORMSNG_QM_USER_VALUE_NONE'), ENT_QUOTES, 'UTF-8'); ?>"
            data-current-value-label="<?php echo htmlspecialchars(Text::_('COM_BREEZINGFORMSNG_QM_USER_VALUE_CURRENT'), ENT_QUOTES, 'UTF-8'); ?>"
            data-bfng-user-value-target="#<?php echo htmlspecialchars($target, ENT_QUOTES, 'UTF-8'); ?>"
            aria-label="<?php echo htmlspecialchars(Text::_('COM_BREEZINGFORMSNG_QM_USER_VALUE'), ENT_QUOTES, 'UTF-8'); ?>">
            <option value=""><?php echo Text::_('COM_BREEZINGFORMSNG_QM_USER_VALUE_SELECT'); ?></option>
            <?php foreach ($groupedOptions as $groupKey => $options) : ?>
                <optgroup label="<?php echo htmlspecialchars(Text::_($groupKey), ENT_QUOTES, 'UTF-8'); ?>"<?php echo $groupKey === 'COM_BREEZINGFORMSNG_QM_USER_VALUE_GROUP_CUSTOM' ? ' data-bfng-user-custom-fields' : ($groupKey === 'COM_BREEZINGFORMSNG_QM_USER_VALUE_GROUP_FUNCTIONS' ? ' data-bfng-user-functions' : ''); ?>>
                    <?php foreach ($options as $option) : ?>
                        <?php $subGroupTitle = isset($option['subGroup']) ? $option['subGroup'] : ''; ?>
                        <?php $subGroup = $subGroupTitle === '' ? '' : htmlspecialchars(Text::_($subGroupTitle), ENT_QUOTES, 'UTF-8'); ?>
                        <option value="<?php echo htmlspecialchars($option['key'], ENT_QUOTES, 'UTF-8'); ?>"<?php echo $subGroup === '' ? '' : ' data-bfng-subgroup="' . $subGroup . '" data-keywords="' . $subGroup . '"'; ?>><?php echo htmlspecialchars(isset($option['label']) ? $option['label'] : (isset($option['labelArgument']) ? Text::sprintf($option['labelKey'] ?? '', $option['labelArgument']) : Text::_($option['labelKey'] ?? '')), ENT_QUOTES, 'UTF-8'); ?></option>
                    <?php endforeach; ?>
                </optgroup>
            <?php endforeach; ?>
        </select>
    </span>
    <label class="bfng-value-custom" title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_USER_VALUE_CUSTOM_DESC')); ?>" hidden>
        <input type="checkbox" class="form-check-input" data-bfng-value-custom aria-controls="<?php echo htmlspecialchars($target, ENT_QUOTES, 'UTF-8'); ?>"
            aria-description="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_USER_VALUE_CUSTOM_DESC')); ?>">
        <?php echo Text::_('COM_BREEZINGFORMSNG_QM_USER_VALUE_EDIT'); ?>
    </label>
    <?php
};
?>
                                    <div class="bfProperties" id="bfElementProperties" style="display:none">
                                        <span class="badge bg-secondary mb-2" id="bfElementIdBadge" hidden title="<?php echo htmlspecialchars(Text::_('COM_BREEZINGFORMSNG_ELEMENT_ID_BADGE'), ENT_QUOTES, 'UTF-8'); ?>"></span>
                                        <div class="alert alert-danger" id="bfEmptyCustomValidationWarning" role="alert" hidden></div>
                                        <fieldset>
                                            <div class="bfPropertyWrap bfng-field">
                                                <label class="bfPropertyLabel bfng-field__label"
                                                    title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_ELEMENT_TYPE')); ?>"
                                                    for="bfElementType">
                                                    <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_TYPE'); ?>
                                                </label>
                                                <span class="bfng-type-select" id="bfElementTypeIcon">
                                                <select id="bfElementType" data-bfng-type-panel
                                                    data-search-label="<?php echo htmlspecialchars(Text::_('COM_BREEZINGFORMSNG_QM_TYPE_SEARCH'), ENT_QUOTES, 'UTF-8'); ?>"
                                                    data-recent-label="<?php echo htmlspecialchars(Text::_('COM_BREEZINGFORMSNG_QM_TYPE_RECENT'), ENT_QUOTES, 'UTF-8'); ?>"
                                                    data-empty-label="<?php echo htmlspecialchars(Text::_('COM_BREEZINGFORMSNG_QM_TYPE_NONE'), ENT_QUOTES, 'UTF-8'); ?>"
                                                    data-close-label="<?php echo htmlspecialchars(Text::_('COM_BREEZINGFORMSNG_QM_TYPE_CLOSE'), ENT_QUOTES, 'UTF-8'); ?>">
                                                    <option value="" disabled selected>
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_CHOOSE_ONE'); ?>
                                                    </option>
                                                    <?php
                                                    $elementTypeFamilies = array(
                                                        'COM_BREEZINGFORMSNG_ELEMENT_FAMILY_INPUT' => array(
                                                            'bfElementTypeText' => Text::_('COM_BREEZINGFORMSNG_TEXTFIELD'),
                                                            'bfElementTypePassword' => Text::_('COM_BREEZINGFORMSNG_ELEMENT_PASSWORD'),
                                                            'bfElementTypeTextarea' => Text::_('COM_BREEZINGFORMSNG_TEXTAREA'),
                                                            'bfElementTypeHidden' => Text::_('COM_BREEZINGFORMSNG_HIDDEN'),
                                                            'bfElementTypeNumberInput' => Text::_('COM_BREEZINGFORMSNG_NUMBER_INPUT'),
                                                            'bfElementTypeDateTime' => Text::_('COM_BREEZINGFORMSNG_ELEMENT_DATETIME'),
                                                            'bfElementTypeEmail' => Text::_('COM_BREEZINGFORMSNG_ELEMENT_EMAIL'),
                                                            'bfElementTypePhone' => Text::_('COM_BREEZINGFORMSNG_ELEMENT_PHONE'),
                                                            'bfElementTypeFile' => Text::_('COM_BREEZINGFORMSNG_FILE'),
                                                            'bfElementTypeAddress' => Text::_('COM_BREEZINGFORMSNG_ELEMENT_ADDRESS'),
                                                            'bfElementTypeCountry' => Text::_('COM_BREEZINGFORMSNG_ELEMENT_COUNTRY'),
                                                            'bfElementTypeUrl' => Text::_('COM_BREEZINGFORMSNG_ELEMENT_URL'),
                                                            'bfElementTypeCalendar' => Text::_('COM_BREEZINGFORMSNG_CALENDAR'),
                                                            'bfElementTypeCalendarResponsive' => Text::_('COM_BREEZINGFORMSNG_CALENDAR_RESPONSIVE'),
                                                        ),
                                                        'COM_BREEZINGFORMSNG_ELEMENT_FAMILY_CHOICE' => array(
                                                            'bfElementTypeRadioGroup' => Text::_('COM_BREEZINGFORMSNG_RADIO_GROUP'),
                                                            'bfElementTypeSelect' => Text::_('COM_BREEZINGFORMSNG_SELECT'),
                                                            'bfElementTypeCheckbox' => Text::_('COM_BREEZINGFORMSNG_CHECKBOX'),
                                                            'bfElementTypeCheckboxGroup' => Text::_('COM_BREEZINGFORMSNG_CHECKBOX_GROUP'),
                                                            'bfElementTypeConsent' => Text::_('COM_BREEZINGFORMSNG_ELEMENT_CONSENT'),
                                                            'bfElementTypeSlider' => 'Slider',
                                                        ),
                                                        'COM_BREEZINGFORMSNG_ELEMENT_FAMILY_SECURITY_PAYMENT' => array(
                                                            // One "Anti-robots" entry: the two older types stay hidden options, chosen by "Method".
                                                            'bfElementTypeCaptcha' => Text::_('COM_BREEZINGFORMSNG_ELEMENT_ROBOT'),
                                                            'bfElementTypeRobot' => Text::_('COM_BREEZINGFORMSNG_ELEMENT_ROBOT'),
                                                            'bfElementTypeReCaptcha' => Text::_('COM_BREEZINGFORMSNG_ELEMENT_ROBOT'),
                                                            'bfElementTypeStripe' => Text::_('COM_BREEZINGFORMSNG_STRIPE'),
                                                            'bfElementTypePayPal' => Text::_('COM_BREEZINGFORMSNG_PAYPAL'),
                                                            'bfElementTypeSignature' => Text::_('COM_BREEZINGFORMSNG_SIGNATURE'),
                                                        ),
                                                        'COM_BREEZINGFORMSNG_ELEMENT_FAMILY_ACTION_VIEW' => array(
                                                            'bfElementTypeSubmitButton' => Text::_('COM_BREEZINGFORMSNG_SUBMIT_BUTTON'),
                                                            'bfElementTypeSummarize' => Text::_('COM_BREEZINGFORMSNG_SUMMARIZE'),
                                                            'bfElementTypeSeparator' => Text::_('COM_BREEZINGFORMSNG_ELEMENT_SEPARATOR'),
                                                        ),
                                                    );

                                                    // Synonyms of the type search, for the types that people look for under another word.
                                                    $elementTypeKeywords = static function (string $elementType): string {
                                                        $key = 'COM_BREEZINGFORMSNG_QM_TYPE_KEYWORDS_' . strtoupper(substr($elementType, strlen('bfElementType')));
                                                        $words = Text::_($key);

                                                        return $words === $key ? '' : $words;
                                                    };

                                                    foreach ($elementTypeFamilies as $familyKey => $elementTypes) : ?>
                                                        <optgroup label="<?php echo htmlspecialchars(Text::_($familyKey), ENT_QUOTES, 'UTF-8'); ?>">
                                                            <?php foreach ($elementTypes as $elementType => $elementTypeLabel) : ?>
                                                                <option value="<?php echo $elementType; ?>" class="bfng-type-icon--<?php echo $elementType; ?>"
                                                                data-keywords="<?php echo htmlspecialchars($elementTypeKeywords($elementType), ENT_QUOTES, 'UTF-8'); ?>"
                                                                <?php echo in_array($elementType, array('bfElementTypeCaptcha', 'bfElementTypeReCaptcha'), true) ? 'hidden' : ''; ?>>
                                                                    <?php echo htmlspecialchars($elementTypeLabel, ENT_QUOTES, 'UTF-8'); ?>
                                                                </option>
                                                            <?php endforeach; ?>
                                                        </optgroup>
                                                    <?php endforeach; ?>
                                                </select>
                                                </span>
                                            </div>
                                            <legend>
                                                <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_PROPERTIES'); ?>
                                            </legend>
                                            <div class="bfPropertyWrap bfng-field">
                                                <label class="bfPropertyLabel bfng-field__label"
                                                    title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_ELEMENT_LABEL')); ?>"
                                                    for="bfElementLabel">
                                                    <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_LABEL'); ?>
                                                </label>
                                                <input type="text" value="" id="bfElementLabel" />
                                            </div>

                                            <div class="bfPropertyWrap bfTrans bfng-field">
                                                <label class="bfPropertyLabel bfng-field__label"
                                                    title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_ELEMENT_LABEL')); ?>"
                                                    for="bfElementLabelTrans">
                                                    <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_LABEL'); ?>
                                                    <br /><em>(
                                                        <?php echo $active_language_code ?>)
                                                    </em>
                                                </label>
                                                <input type="text" value="" id="bfElementLabelTrans" />
                                            </div>

                                            <div class="bfPropertyWrap bfng-field">
                                                <label class="bfPropertyLabel bfng-field__label"
                                                    title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_ELEMENT_NAME')); ?>"
                                                    for="bfElementName">
                                                    <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_NAME'); ?>
                                                </label>
                                                <input type="text" value="" id="bfElementName" />
                                            </div>

                                            <!-- NUMBER INPUT BEGIN -->
                                            <div class="bfElementTypeClass" id="bfElementTypeNumberInput" style="display:none">
                                                <div class="bfPropertyWrap bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_RATING_STYLE_DESC')); ?>"
                                                        for="bfElementTypeNumberInputRatingStyle">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_QM_RATING_STYLE'); ?>
                                                    </label>
                                                    <select id="bfElementTypeNumberInputRatingStyle">
                                                        <option value=""><?php echo Text::_('COM_BREEZINGFORMSNG_QM_RATING_STYLE_NONE'); ?></option>
                                                        <option value="stars"><?php echo Text::_('COM_BREEZINGFORMSNG_QM_RATING_STYLE_STARS'); ?></option>
                                                        <option value="scale"><?php echo Text::_('COM_BREEZINGFORMSNG_QM_RATING_STYLE_SCALE'); ?></option>
                                                    </select>
                                                </div>
                                                <div class="bfPropertyWrap bfng-field bfngRatingRow">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_RATING_LOW_DESC')); ?>"
                                                        for="bfElementTypeNumberInputRatingLow">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_QM_RATING_LOW'); ?>
                                                    </label>
                                                    <input type="text" value="" id="bfElementTypeNumberInputRatingLow" />
                                                </div>
                                                <div class="bfPropertyWrap bfng-field bfngRatingRow">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_RATING_HIGH_DESC')); ?>"
                                                        for="bfElementTypeNumberInputRatingHigh">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_QM_RATING_HIGH'); ?>
                                                    </label>
                                                    <input type="text" value="" id="bfElementTypeNumberInputRatingHigh" />
                                                </div>
                                                <div class="bfPropertyWrap bfng-field bfngRatingRow">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_RATING_LARGE_DESC')); ?>"
                                                        for="bfElementTypeNumberInputRatingLarge">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_QM_RATING_LARGE'); ?>
                                                    </label>
                                                    <input type="checkbox" value="" id="bfElementTypeNumberInputRatingLarge" />
                                                </div>
                                                <div class="bfPropertyWrap bfng-field bfngRatingRow">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_RATING_COLOR_DESC')); ?>"
                                                        for="bfElementTypeNumberInputRatingColor">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_QM_RATING_COLOR'); ?>
                                                    </label>
                                                    <input type="text" value="" maxlength="7" placeholder="#a15c07" id="bfElementTypeNumberInputRatingColor" />
                                                </div>
                                                <div class="bfPropertyWrap bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        for="bfElementTypeNumberInputValue">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_VALUE'); ?>
                                                    </label>
                                                    <input type="text" value="" id="bfElementTypeNumberInputValue" />
                                                </div>
                                                <div class="bfPropertyWrap bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        for="bfElementTypeNumberInputPlaceholder">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_TEXT_PLACEHOLDER'); ?>
                                                    </label>
                                                    <input type="text" value="" id="bfElementTypeNumberInputPlaceholder" />
                                                </div>
                                                <div class="bfPropertyWrap bfTrans bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        for="bfElementTypeNumberInputPlaceholderTrans">
                                                        <?php echo 'translated placeholder'; ?>
                                                        <br /><em>(
                                                            <?php echo $active_language_code ?>)
                                                        </em>
                                                    </label>
                                                    <input type="text" value="" id="bfElementTypeNumberInputPlaceholderTrans" />
                                                </div>
                                                <?php
                                                // Icon for Textfield
                                                // This code is only for NEW THEME

                                                if ($isAzureBootstrapTheme) {
                                                    ?>

                                                    <div class="bfPropertyWrap bfng-field">
                                                        <label class="bfPropertyLabel bfng-field__label"
                                                            for="bfElementTypeNumberInputIcon">
                                                            <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_ICON'); ?>
                                                        </label>
                                                        <input type="text" value="" id="bfElementTypeNumberInputIcon" />
                                                    </div>
                                                <?php } ?>

                                                <div class="bfPropertyWrap bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_ELEMENT_TEXTFIELD_SIZE')); ?>"
                                                        for="bfElementTypeNumberInputSize">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_SIZE'); ?>
                                                    </label>
                                                    <input type="text" value="" id="bfElementTypeNumberInputSize" />
                                                </div>
                                                <div class="bfPropertyWrap bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_ELEMENT_TEXTFIELD_MAXLENGTH')); ?>"
                                                        for="bfElementTypeNumberInputMaxLength">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_MAX_LENGTH'); ?>
                                                    </label>
                                                    <input type="text" value="" id="bfElementTypeNumberInputMaxLength" />
                                                </div>

                                                <div class="bfPropertyWrap bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_ELEMENT_TEXTFIELD_HINT')); ?>"
                                                        for="bfElementTypeNumberInputHint">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_HINT'); ?>
                                                    </label>
                                                    <textarea id="bfElementTypeNumberInputHint"></textarea>
                                                </div>

                                                <div class="bfPropertyWrap bfTrans bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_ELEMENT_TEXTFIELD_HINT')); ?>"
                                                        for="bfElementTypeNumberInputHintTrans">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_HINT'); ?>
                                                        <br /><em>(
                                                            <?php echo $active_language_code ?>)
                                                        </em>
                                                    </label>
                                                    <textarea id="bfElementTypeNumberInputHintTrans"></textarea>
                                                </div>
                                            </div>
                                            <!-- NUMBER INPUT END -->

                                            <!-- HIDDEN BEGIN -->
                                            <div class="bfElementTypeClass" id="bfElementTypeHidden" style="display:none">
                                                <div class="bfPropertyWrap bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_USER_VALUE_DESC')); ?>"
                                                        for="bfElementTypeHiddenValue">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_QM_USER_VALUE'); ?>
                                                    </label>
                                                    <span class="bfng-user-value-control">
                                                        <?php $userValuePicker('bfElementTypeHiddenValue'); ?>
                                                        <input type="text" value="" id="bfElementTypeHiddenValue" />
                                                    </span>
                                                </div>
                                            </div>
                                            <!-- HIDDEN END -->
                                            <!-- SEPARATOR BEGIN -->
                                            <div class="bfElementTypeClass" id="bfElementTypeSeparator" style="display:none">
                                                <legend><?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_SEPARATOR'); ?></legend>
                                                <div class="bfPropertyWrap bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_SEPARATOR_BORDER_WIDTH_DESC')); ?>"
                                                        for="bfElementTypeSeparatorBorderWidth">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_SEPARATOR_BORDER_WIDTH'); ?>
                                                    </label>
                                                    <input type="number" min="0" max="20" step="1" placeholder="1" value="" id="bfElementTypeSeparatorBorderWidth" />
                                                </div>
                                                <div class="bfPropertyWrap bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_SEPARATOR_BORDER_COLOR_DESC')); ?>"
                                                        for="bfElementTypeSeparatorBorderColor">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_SEPARATOR_BORDER_COLOR'); ?>
                                                    </label>
                                                    <span class="bfng-separator-color">
                                                        <input type="text" value="" maxlength="7" id="bfElementTypeSeparatorBorderColor" />
                                                        <input type="color" id="bfElementTypeSeparatorBorderColorPicker"
                                                            aria-label="<?php echo htmlspecialchars(Text::_('COM_BREEZINGFORMSNG_SEPARATOR_BORDER_COLOR_PICK'), ENT_QUOTES, 'UTF-8'); ?>" />
                                                    </span>
                                                </div>
                                                <div class="bfPropertyWrap bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_SEPARATOR_MARGIN_TOP_DESC')); ?>"
                                                        for="bfElementTypeSeparatorMarginTop">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_SEPARATOR_MARGIN_TOP'); ?>
                                                    </label>
                                                    <input type="number" min="0" max="200" step="1" placeholder="16" value="" id="bfElementTypeSeparatorMarginTop" />
                                                </div>
                                                <div class="bfPropertyWrap bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_SEPARATOR_MARGIN_BOTTOM_DESC')); ?>"
                                                        for="bfElementTypeSeparatorMarginBottom">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_SEPARATOR_MARGIN_BOTTOM'); ?>
                                                    </label>
                                                    <input type="number" min="0" max="200" step="1" placeholder="16" value="" id="bfElementTypeSeparatorMarginBottom" />
                                                </div>
                                                <div class="bfPropertyWrap bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_SEPARATOR_MARGIN_LEFT_DESC')); ?>"
                                                        for="bfElementTypeSeparatorMarginLeft">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_SEPARATOR_MARGIN_LEFT'); ?>
                                                    </label>
                                                    <input type="number" min="0" max="200" step="1" placeholder="0" value="" id="bfElementTypeSeparatorMarginLeft" />
                                                </div>
                                                <div class="bfPropertyWrap bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_SEPARATOR_MARGIN_RIGHT_DESC')); ?>"
                                                        for="bfElementTypeSeparatorMarginRight">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_SEPARATOR_MARGIN_RIGHT'); ?>
                                                    </label>
                                                    <input type="number" min="0" max="200" step="1" placeholder="0" value="" id="bfElementTypeSeparatorMarginRight" />
                                                </div>
                                                <div class="bfPropertyWrap bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_SEPARATOR_TEXT_DESC')); ?>"
                                                        for="bfElementTypeSeparatorText">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_SEPARATOR_TEXT'); ?>
                                                    </label>
                                                    <input type="text" value="" id="bfElementTypeSeparatorText" />
                                                </div>
                                                <div class="bfPropertyWrap bfTrans bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_SEPARATOR_TEXT_DESC')); ?>"
                                                        for="bfElementTypeSeparatorTextTrans">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_SEPARATOR_TEXT'); ?>
                                                        <br /><em>(
                                                            <?php echo $active_language_code ?>)
                                                        </em>
                                                    </label>
                                                    <input type="text" value="" id="bfElementTypeSeparatorTextTrans" />
                                                </div>
                                            </div>
                                            <!-- SEPARATOR END -->
                                            <!-- SUMMARIZE BEGIN -->
                                            <div class="bfElementTypeClass" id="bfElementTypeSummarize" style="display:none">
                                                <div class="bfPropertyWrap bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_ELEMENT_SUMMARIZE_CONNECTWITH')); ?>"
                                                        for="bfElementTypeSummarizeConnectWith">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_SUMMARIZE_CONNECT_WITH'); ?>
                                                    </label>
                                                    <select id="bfElementTypeSummarizeConnectWith">
                                                        <option value="">
                                                            <?php echo Text::_('COM_BREEZINGFORMSNG_CHOOSE_ONE'); ?>
                                                        </option>
                                                    </select>
                                                </div>

                                                <div class="bfPropertyWrap bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_ELEMENT_SUMMARIZE_EMPTY_MESSAGE')); ?>"
                                                        for="bfElementTypeSummarizeEmptyMessage">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_EMPTY_MESSAGE'); ?>
                                                    </label>
                                                    <input type="text" value="" id="bfElementTypeSummarizeEmptyMessage" />
                                                </div>

                                                <div class="bfPropertyWrap bfTrans bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_ELEMENT_SUMMARIZE_EMPTY_MESSAGE')); ?>"
                                                        for="bfElementTypeSummarizeEmptyMessageTrans">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_EMPTY_MESSAGE'); ?>
                                                        <br /><em>(
                                                            <?php echo $active_language_code ?>)
                                                        </em>
                                                    </label>
                                                    <input type="text" value="" id="bfElementTypeSummarizeEmptyMessageTrans" />
                                                </div>

                                                <div class="bfPropertyWrap bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_ELEMENT_SUMMARIZE_EMPTY_HIDE')); ?>"
                                                        for="bfElementTypeSummarizeHideIfEmpty">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_HIDE_EMPTY'); ?>
                                                    </label>
                                                    <input type="checkbox" value="" id="bfElementTypeSummarizeHideIfEmpty" />
                                                </div>
                                                <div class="bfPropertyWrap bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_ELEMENT_SUMMARIZE_USE_LABEL')); ?>"
                                                        for="bfElementTypeSummarizeUseElementLabel">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_USE_LABEL'); ?>
                                                    </label>
                                                    <input type="checkbox" value=""
                                                        id="bfElementTypeSummarizeUseElementLabel" />
                                                </div>
                                            </div>
                                            <!-- SUMMARIZE END -->
                                            <!-- TEXTFIELD BEGIN -->
                                            <div class="bfPropertyWrap bfng-field" id="bfRobotMethodRow" style="display:none">
                                                <label class="bfPropertyLabel bfng-field__label" for="bfRobotMethod"
                                                    title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_ROBOT_METHOD_DESC')); ?>">
                                                    <?php echo Text::_('COM_BREEZINGFORMSNG_QM_ROBOT_METHOD'); ?>
                                                </label>
                                                <select id="bfRobotMethod">
                                                    <option value="bfElementTypeRobot"><?php echo Text::_('COM_BREEZINGFORMSNG_QM_ROBOT_METHOD_PUZZLE'); ?></option>
                                                    <option value="bfElementTypeCaptcha"><?php echo Text::_('COM_BREEZINGFORMSNG_QM_ROBOT_METHOD_IMAGE'); ?></option>
                                                    <option value="bfElementTypeReCaptcha"><?php echo Text::_('COM_BREEZINGFORMSNG_QM_ROBOT_METHOD_RECAPTCHA'); ?></option>
                                                </select>
                                                <small class="bfng-field__help"><?php echo Text::_('COM_BREEZINGFORMSNG_QM_ROBOT_METHOD_DESC'); ?></small>
                                            </div>
                                            <!-- ANTI-ROBOT PUZZLE: only the sentence shown to the visitor -->
                                            <div class="bfElementTypeClass" id="bfElementTypeRobot" style="display:none">
                                                <div class="bfPropertyWrap bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_ELEMENT_HINT')); ?>"
                                                        for="bfElementTypeRobotHint">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_HINT'); ?>
                                                    </label>
                                                    <textarea id="bfElementTypeRobotHint"></textarea>
                                                </div>
                                                <div class="bfPropertyWrap bfTrans bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_ELEMENT_HINT')); ?>"
                                                        for="bfElementTypeRobotHintTrans">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_HINT'); ?>
                                                        <br /><em>(
                                                            <?php echo $active_language_code ?>)
                                                        </em>
                                                    </label>
                                                    <textarea id="bfElementTypeRobotHintTrans"></textarea>
                                                </div>
                                            </div>
                                            <div class="bfElementTypeClass" id="bfElementTypeText" style="display:none">
                                                <div class="bfPropertyWrap bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_USER_VALUE_DESC')); ?>"
                                                        for="bfElementTypeTextValue">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_QM_USER_VALUE'); ?>
                                                    </label>
                                                    <span class="bfng-user-value-control">
                                                        <?php $userValuePicker('bfElementTypeTextValue'); ?>
                                                        <input type="text" value="" id="bfElementTypeTextValue" />
                                                    </span>
                                                </div>

                                                <div class="bfPropertyWrap bfTrans bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_ELEMENT_TEXTFIELD_VALUE')); ?>"
                                                        for="bfElementTypeTextValueTrans">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_VALUE'); ?>
                                                        <br /><em>(
                                                            <?php echo $active_language_code ?>)
                                                        </em>
                                                    </label>
                                                    <input type="text" value="" id="bfElementTypeTextValueTrans" />
                                                </div>

                                                <div class="bfPropertyWrap bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_ELEMENT_TEXTFIELD_PLACEHOLDER')); ?>"
                                                        for="bfElementTypeTextPlaceholder">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_TEXT_PLACEHOLDER'); ?>
                                                    </label>
                                                    <input type="text" value="" id="bfElementTypeTextPlaceholder" />
                                                </div>

                                                <div class="bfPropertyWrap bfTrans bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_ELEMENT_TEXTFIELD_PLACEHOLDER')); ?>"
                                                        for="bfElementTypeTextPlaceholderTrans">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_TEXT_PLACEHOLDER'); ?>
                                                        <br /><em>(
                                                            <?php echo $active_language_code ?>)
                                                        </em>
                                                    </label>
                                                    <input type="text" value="" id="bfElementTypeTextPlaceholderTrans" />
                                                </div>
                                                <?php
                                                // Icon for Textfield
                                                // This code is only for NEW THEME

                                                if ($isAzureBootstrapTheme) {
                                                    ?>

                                                    <div class="bfPropertyWrap bfng-field">
                                                        <label class="bfPropertyLabel bfng-field__label"
                                                            title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_ELEMENT_ICON')); ?>"
                                                            for="bfElementTypeTextIcon">
                                                            <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_ICON'); ?>
                                                        </label>
                                                        <input type="text" value="" id="bfElementTypeTextIcon" />
                                                    </div>

                                                <?php } ?>

                                                <div class="bfPropertyWrap bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_ELEMENT_TEXTFIELD_SIZE')); ?>"
                                                        for="bfElementTypeTextSize">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_SIZE'); ?>
                                                    </label>
                                                    <input type="text" value="" id="bfElementTypeTextSize" />
                                                </div>
                                                <div class="bfPropertyWrap bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_ELEMENT_TEXTFIELD_MAXLENGTH')); ?>"
                                                        for="bfElementTypeTextMaxLength">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_MAX_LENGTH'); ?>
                                                    </label>
                                                    <input type="text" value="" id="bfElementTypeTextMaxLength" />
                                                </div>

                                                <div class="bfPropertyWrap bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_ELEMENT_TEXTFIELD_HINT')); ?>"
                                                        for="bfElementTypeTextHint">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_HINT'); ?>
                                                    </label>
                                                    <textarea id="bfElementTypeTextHint"></textarea>
                                                </div>

                                                <div class="bfPropertyWrap bfTrans bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_ELEMENT_TEXTFIELD_HINT')); ?>"
                                                        for="bfElementTypeTextHintTrans">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_HINT'); ?>
                                                        <br /><em>(
                                                            <?php echo $active_language_code ?>)
                                                        </em>
                                                    </label>
                                                    <textarea id="bfElementTypeTextHintTrans"></textarea>
                                                </div>

                                                <!-- WIDGET OPTIONS BEGIN -->
                                                <fieldset class="bfng-widget-options" id="bfElementTypeTextWidgetOptions" style="display:none">
                                                    <legend><?php echo Text::_('COM_BREEZINGFORMSNG_QM_WIDGET_OPTIONS'); ?></legend>
                                                    <div class="bfPropertyWrap bfng-field bfngWidgetRow" data-widgets="phone country">
                                                        <label class="bfPropertyLabel bfng-field__label"
                                                            title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_WIDGET_DEFAULT_COUNTRY_DESC')); ?>"
                                                            for="bfElementTypeTextWidgetDefaultCountry">
                                                            <?php echo Text::_('COM_BREEZINGFORMSNG_QM_WIDGET_DEFAULT_COUNTRY'); ?>
                                                        </label>
                                                        <input type="text" value="" id="bfElementTypeTextWidgetDefaultCountry" maxlength="2" />
                                                    </div>

                                                    <div class="bfPropertyWrap bfng-field bfngWidgetRow" data-widgets="phone country address">
                                                        <label class="bfPropertyLabel bfng-field__label"
                                                            title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_WIDGET_COUNTRIES_DESC')); ?>"
                                                            for="bfElementTypeTextWidgetCountries">
                                                            <?php echo Text::_('COM_BREEZINGFORMSNG_QM_WIDGET_COUNTRIES'); ?>
                                                        </label>
                                                        <input type="text" value="" id="bfElementTypeTextWidgetCountries" />
                                                    </div>

                                                    <div class="bfPropertyWrap bfng-field bfngWidgetRow" data-widgets="phone country">
                                                        <label class="bfPropertyLabel bfng-field__label"
                                                            title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_WIDGET_SHOW_FLAGS_DESC')); ?>"
                                                            for="bfElementTypeTextWidgetShowFlags">
                                                            <?php echo Text::_('COM_BREEZINGFORMSNG_QM_WIDGET_SHOW_FLAGS'); ?>
                                                        </label>
                                                        <input type="checkbox" value="" id="bfElementTypeTextWidgetShowFlags" />
                                                    </div>

                                                    <div class="bfPropertyWrap bfng-field bfngWidgetRow" data-widgets="phone">
                                                        <label class="bfPropertyLabel bfng-field__label"
                                                            title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_WIDGET_SHOW_DIAL_CODE_DESC')); ?>"
                                                            for="bfElementTypeTextWidgetShowDialCode">
                                                            <?php echo Text::_('COM_BREEZINGFORMSNG_QM_WIDGET_SHOW_DIAL_CODE'); ?>
                                                        </label>
                                                        <input type="checkbox" value="" id="bfElementTypeTextWidgetShowDialCode" />
                                                    </div>

                                                    <div class="bfPropertyWrap bfng-field bfngWidgetRow" data-widgets="email url phone">
                                                        <label class="bfPropertyLabel bfng-field__label"
                                                            title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_WIDGET_VALIDATE_DESC')); ?>"
                                                            for="bfElementTypeTextWidgetValidate">
                                                            <?php echo Text::_('COM_BREEZINGFORMSNG_QM_WIDGET_VALIDATE'); ?>
                                                        </label>
                                                        <input type="checkbox" value="" id="bfElementTypeTextWidgetValidate" />
                                                    </div>

                                                    <div class="bfPropertyWrap bfng-field bfngWidgetRow" data-widgets="datetime">
                                                        <label class="bfPropertyLabel bfng-field__label"
                                                            title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_WIDGET_MODE_DESC')); ?>"
                                                            for="bfElementTypeTextWidgetMode">
                                                            <?php echo Text::_('COM_BREEZINGFORMSNG_QM_WIDGET_MODE'); ?>
                                                        </label>
                                                        <select id="bfElementTypeTextWidgetMode">
                                                            <option value="datetime"><?php echo Text::_('COM_BREEZINGFORMSNG_QM_WIDGET_MODE_DATETIME'); ?></option>
                                                            <option value="date"><?php echo Text::_('COM_BREEZINGFORMSNG_QM_WIDGET_MODE_DATE'); ?></option>
                                                            <option value="time"><?php echo Text::_('COM_BREEZINGFORMSNG_QM_WIDGET_MODE_TIME'); ?></option>
                                                        </select>
                                                    </div>

                                                    <div class="bfPropertyWrap bfng-field bfngWidgetRow" data-widgets="datetime">
                                                        <label class="bfPropertyLabel bfng-field__label"
                                                            title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_WIDGET_MIN_DESC')); ?>"
                                                            for="bfElementTypeTextWidgetMin">
                                                            <?php echo Text::_('COM_BREEZINGFORMSNG_QM_WIDGET_MIN'); ?>
                                                        </label>
                                                        <input type="text" value="" id="bfElementTypeTextWidgetMin" placeholder="now" />
                                                    </div>

                                                    <div class="bfPropertyWrap bfng-field bfngWidgetRow" data-widgets="datetime">
                                                        <label class="bfPropertyLabel bfng-field__label"
                                                            title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_WIDGET_MAX_DESC')); ?>"
                                                            for="bfElementTypeTextWidgetMax">
                                                            <?php echo Text::_('COM_BREEZINGFORMSNG_QM_WIDGET_MAX'); ?>
                                                        </label>
                                                        <input type="text" value="" id="bfElementTypeTextWidgetMax" />
                                                    </div>

                                                    <div class="bfPropertyWrap bfng-field bfngWidgetRow" data-widgets="datetime">
                                                        <label class="bfPropertyLabel bfng-field__label"
                                                            title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_WIDGET_STEP_DESC')); ?>"
                                                            for="bfElementTypeTextWidgetStep">
                                                            <?php echo Text::_('COM_BREEZINGFORMSNG_QM_WIDGET_STEP'); ?>
                                                        </label>
                                                        <input type="number" min="0" step="1" value="" id="bfElementTypeTextWidgetStep" />
                                                    </div>

                                                    <div class="bfPropertyWrap bfng-field bfngWidgetRow" data-widgets="address">
                                                        <label class="bfPropertyLabel bfng-field__label"
                                                            title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_WIDGET_PROVIDER_DESC')); ?>"
                                                            for="bfElementTypeTextWidgetProvider">
                                                            <?php echo Text::_('COM_BREEZINGFORMSNG_QM_WIDGET_PROVIDER'); ?>
                                                        </label>
                                                        <select id="bfElementTypeTextWidgetProvider">
                                                            <option value=""><?php echo Text::_('COM_BREEZINGFORMSNG_QM_WIDGET_PROVIDER_NONE'); ?></option>
                                                            <option value="ban"><?php echo Text::_('COM_BREEZINGFORMSNG_QM_WIDGET_PROVIDER_BAN'); ?></option>
                                                            <option value="photon"><?php echo Text::_('COM_BREEZINGFORMSNG_QM_WIDGET_PROVIDER_PHOTON'); ?></option>
                                                        </select>
                                                    </div>

                                                    <div class="bfPropertyWrap bfng-field bfngWidgetRow" data-widgets="address">
                                                        <div class="alert alert-warning" role="note" id="bfElementTypeTextWidgetPrivacyNotice">
                                                            <?php echo Text::_('COM_BREEZINGFORMSNG_QM_WIDGET_PRIVACY_NOTICE'); ?>
                                                        </div>
                                                    </div>

                                                    <div class="bfPropertyWrap bfng-field bfngWidgetRow" data-widgets="address">
                                                        <label class="bfPropertyLabel bfng-field__label"
                                                            title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_WIDGET_MIN_CHARS_DESC')); ?>"
                                                            for="bfElementTypeTextWidgetMinChars">
                                                            <?php echo Text::_('COM_BREEZINGFORMSNG_QM_WIDGET_MIN_CHARS'); ?>
                                                        </label>
                                                        <input type="number" min="1" step="1" value="" id="bfElementTypeTextWidgetMinChars" />
                                                    </div>

                                                    <div class="bfPropertyWrap bfng-field bfngWidgetRow" data-widgets="address">
                                                        <label class="bfPropertyLabel bfng-field__label"
                                                            title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_WIDGET_FILL_DESC')); ?>"
                                                            for="bfElementTypeTextWidgetFill">
                                                            <?php echo Text::_('COM_BREEZINGFORMSNG_QM_WIDGET_FILL'); ?>
                                                        </label>
                                                        <textarea id="bfElementTypeTextWidgetFill" rows="4" placeholder="street=Street&#10;postcode=Zip&#10;city=City&#10;country=Country"></textarea>
                                                    </div>
                                                </fieldset>
                                                <!-- WIDGET OPTIONS END -->
                                            </div>
                                            <!-- TEXTFIELD END -->
                                            <!-- TEXTAREA BEGIN -->
                                            <div class="bfElementTypeClass" id="bfElementTypeTextarea" style="display:none">
                                                <div class="bfPropertyWrap bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_USER_VALUE_DESC')); ?>"
                                                        for="bfElementTypeTextareaValue">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_QM_USER_VALUE'); ?>
                                                    </label>
                                                    <span class="bfng-user-value-control">
                                                        <?php $userValuePicker('bfElementTypeTextareaValue'); ?>
                                                        <textarea id="bfElementTypeTextareaValue"></textarea>
                                                    </span>
                                                </div>

                                                <div class="bfPropertyWrap bfTrans bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_ELEMENT_TEXTAREA_VALUE')); ?>"
                                                        for="bfElementTypeTextareaValueTrans">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_VALUE'); ?>
                                                        <br /><em>(
                                                            <?php echo $active_language_code ?>)
                                                        </em>
                                                    </label>
                                                    <textarea id="bfElementTypeTextareaValueTrans"></textarea>
                                                </div>

                                                <div class="bfPropertyWrap bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_ELEMENT_TEXTAREA_PLACEHOLDER')); ?>"
                                                        for="bfElementTypeTextareaPlaceholder">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_TEXT_PLACEHOLDER'); ?>
                                                    </label>
                                                    <input type="text" value="" id="bfElementTypeTextareaPlaceholder" />
                                                </div>

                                                <div class="bfPropertyWrap bfTrans bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_ELEMENT_TEXTAREA_PLACEHOLDER')); ?>"
                                                        for="bfElementTypeTextareaPlaceholderTrans">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_TEXT_PLACEHOLDER'); ?>
                                                        <br /><em>(
                                                            <?php echo $active_language_code ?>)
                                                        </em>
                                                    </label>
                                                    <input type="text" value="" id="bfElementTypeTextareaPlaceholderTrans" />
                                                </div>
                                                <?php
                                                // Icon for Textarea
                                                // This code is only for NEW THEME

                                                if ($isAzureBootstrapTheme) {
                                                    ?>

                                                    <div class="bfPropertyWrap bfng-field">
                                                        <label class="bfPropertyLabel bfng-field__label"
                                                            title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_ELEMENT_ICON')); ?>"
                                                            for="bfElementTypeTextareaIcon">
                                                            <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_ICON'); ?>
                                                        </label>
                                                        <input type="text" value="" id="bfElementTypeTextareaIcon" />
                                                    </div>

                                                <?php } ?>
                                                <div class="bfPropertyWrap bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_ELEMENT_TEXTAREA_WIDTH')); ?>"
                                                        for="bfElementTypeTextareaWidth">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_WIDTH'); ?>
                                                    </label>
                                                    <input type="text" value="" id="bfElementTypeTextareaWidth" />
                                                </div>
                                                <div class="bfPropertyWrap bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_ELEMENT_TEXTAREA_HEIGHT')); ?>"
                                                        for="bfElementTypeTextareaHeight">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_HEIGHT'); ?>
                                                    </label>
                                                    <input type="text" value="" id="bfElementTypeTextareaHeight" />
                                                </div>
                                                <div class="bfPropertyWrap bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_ELEMENT_TEXTAREA_MAXLENGTH')); ?>"
                                                        for="bfElementTypeTextareaMaxLength">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_MAX_LENGTH'); ?>
                                                    </label>
                                                    <input type="text" value="" id="bfElementTypeTextareaMaxLength" />
                                                </div>
                                                <div class="bfPropertyWrap bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_ELEMENT_TEXTAREA_MAXLENGTH_SHOW')); ?>"
                                                        for="bfElementTypeTextareaMaxLengthShow">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_MAX_LENGTH_SHOW'); ?>
                                                    </label>
                                                    <input type="checkbox" value="" id="bfElementTypeTextareaMaxLengthShow" />
                                                </div>
                                                <div class="bfPropertyWrap bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_ELEMENT_TEXTAREA_HTML')); ?>"
                                                        for="bfElementTypeTextareaIsHtml">HTML</label>
                                                    <input type="checkbox" value="" id="bfElementTypeTextareaIsHtml" />
                                                </div>
                                                <div class="bfPropertyWrap bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_ELEMENT_HINT')); ?>"
                                                        for="bfElementTypeTextareaHint">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_HINT'); ?>
                                                    </label>
                                                    <textarea id="bfElementTypeTextareaHint"></textarea>
                                                </div>

                                                <div class="bfPropertyWrap bfTrans bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_ELEMENT_HINT')); ?>"
                                                        for="bfElementTypeTextareaHintTrans">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_HINT'); ?>
                                                        <br /><em>(
                                                            <?php echo $active_language_code ?>)
                                                        </em>
                                                    </label>
                                                    <textarea id="bfElementTypeTextareaHintTrans"></textarea>
                                                </div>
                                            </div>
                                            <!-- TEXTAREA END -->

                                            <!-- RADIOGROUP BEGIN -->
                                            <div class="bfElementTypeClass" id="bfElementTypeRadioGroup" style="display:none">

                                                <div class="bfPropertyWrap bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_ELEMENT_RADIO_GROUP')); ?>"
                                                        for="bfElementTypeRadioGroupGroups">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_GROUP'); ?>
                                                    </label>
                                                    <textarea id="bfElementTypeRadioGroupGroups"></textarea>
                                                </div>
                                                <div class="bfPropertyWrap bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_USER_VALUE_DESC')); ?>"
                                                        for="bfElementTypeRadioGroupDefaultValue">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_QM_USER_VALUE'); ?>
                                                    </label>
                                                    <div class="bfng-user-value-control">
                                                        <?php $userValuePicker('bfElementTypeRadioGroupDefaultValue', true); ?>
                                                        <input type="text" id="bfElementTypeRadioGroupDefaultValue" />
                                                    </div>
                                                </div>


                                                <div class="bfPropertyWrap bfTrans bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_ELEMENT_RADIO_GROUP')); ?>"
                                                        for="bfElementTypeRadioGroupGroupsTrans">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_GROUP'); ?>
                                                        <br /><em>(
                                                            <?php echo $active_language_code ?>)
                                                        </em>
                                                    </label>
                                                    <textarea id="bfElementTypeRadioGroupGroupsTrans"></textarea>
                                                </div>

                                                <div class="bfPropertyWrap bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_ELEMENT_RADIO_GROUP_READONLY')); ?>"
                                                        for="bfElementTypeRadioGroupReadonly">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_READONLY'); ?>
                                                    </label>
                                                    <input type="checkbox" value="" id="bfElementTypeRadioGroupReadonly" />
                                                </div>
                                                <div class="bfPropertyWrap bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_ELEMENT_RADIO_GROUP_WRAP')); ?>"
                                                        for="bfElementTypeRadioGroupWrap">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_WRAP'); ?>
                                                    </label>
                                                    <input type="checkbox" value="" id="bfElementTypeRadioGroupWrap" />
                                                </div>
                                                <div class="bfPropertyWrap bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_ELEMENT_HINT')); ?>"
                                                        for="bfElementTypeRadioGroupHint">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_HINT'); ?>
                                                    </label>
                                                    <textarea id="bfElementTypeRadioGroupHint"></textarea>
                                                </div>

                                                <div class="bfPropertyWrap bfTrans bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_ELEMENT_HINT')); ?>"
                                                        for="bfElementTypeRadioGroupHintTrans">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_HINT'); ?>
                                                        <br /><em>(
                                                            <?php echo $active_language_code ?>)
                                                        </em>
                                                    </label>
                                                    <textarea id="bfElementTypeRadioGroupHintTrans"></textarea>
                                                </div>
                                            </div>
                                            <!-- RADIOGROUP END -->
                                            <!-- SUBMITBUTTON BEGIN -->
                                            <div class="bfElementTypeClass" id="bfElementTypeSubmitButton" style="display:none">
                                                <div class="bfPropertyWrap bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_SUBMIT_VALUE')); ?>"
                                                        for="bfElementTypeSubmitButtonValue">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_VALUE'); ?>
                                                    </label>
                                                    <input type="text" value="" id="bfElementTypeSubmitButtonValue" />
                                                </div>


                                                <div class="bfPropertyWrap bfTrans bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_SUBMIT_VALUE')); ?>"
                                                        for="bfElementTypeSubmitButtonValueTrans">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_VALUE'); ?>
                                                        <br /><em>(
                                                            <?php echo $active_language_code ?>)
                                                        </em>
                                                    </label>
                                                    <input type="text" value="" id="bfElementTypeSubmitButtonValueTrans" />
                                                </div>

                                                <div class="bfPropertyWrap bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_ELEMENT_HINT')); ?>"
                                                        for="bfElementTypeSubmitButtonHint">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_HINT'); ?>
                                                    </label>
                                                    <textarea id="bfElementTypeSubmitButtonHint"></textarea>
                                                </div>

                                                <div class="bfPropertyWrap bfTrans bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_ELEMENT_HINT')); ?>"
                                                        for="bfElementTypeSubmitButtonHintTrans">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_HINT'); ?>
                                                        <br /><em>(
                                                            <?php echo $active_language_code ?>)
                                                        </em>
                                                    </label>
                                                    <textarea id="bfElementTypeSubmitButtonHintTrans"></textarea>
                                                </div>
                                            </div>
                                            <!-- SUBMITBUTTON END -->


                                            <!-- STRIPE BEGIN -->
                                            <div class="bfElementTypeClass" id="bfElementTypeStripe" style="display:none">
                                                <section class="bfng-stripe-section">
                                                    <h3 class="bfng-stripe-section__title"><?php echo Text::_('COM_BREEZINGFORMSNG_STRIPE_SECTION_CONNECTION'); ?></h3>
                                                    <div id="bfStripeModeBanner" class="alert mb-3" role="status" data-test="<?php echo Text::_('COM_BREEZINGFORMSNG_STRIPE_MODE_TEST'); ?>" data-live="<?php echo Text::_('COM_BREEZINGFORMSNG_STRIPE_MODE_LIVE'); ?>" data-unknown="<?php echo Text::_('COM_BREEZINGFORMSNG_STRIPE_MODE_UNKNOWN'); ?>"></div>
                                                <div class="bfPropertyWrap bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_STRIPE_PUBLISHABLEKEY')); ?>"
                                                        for="bfElementTypeStripePublishableKey">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_PUBLISHABLEKEY'); ?>
                                                    </label>
                                                    <input type="text" value="" id="bfElementTypeStripePublishableKey" />
                                                </div>
                                                <div class="bfPropertyWrap bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_STRIPE_SECRETKEY')); ?>"
                                                        for="bfElementTypeStripeSecretKey">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_SECRETKEY'); ?>
                                                    </label>
                                                    <span class="bfng-stripe-secret">
                                                        <input type="password" value="" id="bfElementTypeStripeSecretKey" autocomplete="new-password" />
                                                        <button type="button" class="btn btn-secondary btn-sm" data-bf-stripe-reveal="bfElementTypeStripeSecretKey" data-hide="<?php echo Text::_('COM_BREEZINGFORMSNG_STRIPE_HIDE'); ?>"><?php echo Text::_('COM_BREEZINGFORMSNG_STRIPE_SHOW'); ?></button>
                                                    </span>
                                                </div>
                                                <div class="bfPropertyWrap bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_STRIPE_WEBHOOKSECRET')); ?>"
                                                        for="bfElementTypeStripeWebhookSecret">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_STRIPE_WEBHOOKSECRET'); ?>
                                                    </label>
                                                    <span class="bfng-stripe-secret">
                                                        <input type="password" value="" id="bfElementTypeStripeWebhookSecret" autocomplete="new-password" />
                                                        <button type="button" class="btn btn-secondary btn-sm" data-bf-stripe-reveal="bfElementTypeStripeWebhookSecret" data-hide="<?php echo Text::_('COM_BREEZINGFORMSNG_STRIPE_HIDE'); ?>"><?php echo Text::_('COM_BREEZINGFORMSNG_STRIPE_SHOW'); ?></button>
                                                    </span>
                                                </div>
                                                <div class="bfPropertyWrap bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_STRIPE_WEBHOOKURL')); ?>"
                                                        for="bfElementTypeStripeWebhookUrl">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_STRIPE_WEBHOOKURL'); ?>
                                                    </label>
                                                    <span class="bfng-stripe-secret">
                                                        <input type="text" value="" id="bfElementTypeStripeWebhookUrl" readonly />
                                                        <button type="button" class="btn btn-secondary btn-sm" data-bf-stripe-copy="bfElementTypeStripeWebhookUrl"><?php echo Text::_('COM_BREEZINGFORMSNG_STRIPE_COPY'); ?></button>
                                                    </span>
                                                    <div class="alert alert-warning mt-2 mb-0" id="bfStripeWebhookLocal" role="note" style="display:none"><?php echo Text::_('COM_BREEZINGFORMSNG_STRIPE_WEBHOOK_LOCAL'); ?></div>
                                                </div>
                                                </section>

                                                <section class="bfng-stripe-section">
                                                    <h3 class="bfng-stripe-section__title"><?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_STRIPE_AMOUNT_SOURCE'); ?></h3>
                                                <div class="bfPropertyWrap bfng-field">
                                                    <span class="bfPropertyLabel bfng-field__label"></span>
                                                    <span class="btn-group" role="group">
                                                        <input type="radio" class="btn-check" name="bfElementTypeStripeAmountSource" id="bfElementTypeStripeAmountSourceFixed" value="fixed" autocomplete="off" />
                                                        <label class="btn btn-outline-primary btn-sm" for="bfElementTypeStripeAmountSourceFixed" title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_STRIPE_AMOUNT_SOURCE')); ?>"><?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_STRIPE_AMOUNT_FIXED'); ?></label>
                                                        <input type="radio" class="btn-check" name="bfElementTypeStripeAmountSource" id="bfElementTypeStripeAmountSourceField" value="field" autocomplete="off" />
                                                        <label class="btn btn-outline-primary btn-sm" for="bfElementTypeStripeAmountSourceField" title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_STRIPE_AMOUNT_SOURCE')); ?>"><?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_STRIPE_AMOUNT_FROM_FIELD'); ?></label>
                                                    </span>
                                                </div>
                                                <div class="bfPropertyWrap bfng-field" id="bfElementTypeStripeAmountFixedWrap">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_STRIPE_AMOUNT')); ?>"
                                                        for="bfElementTypeStripeAmount">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_AMOUNT'); ?>
                                                    </label>
                                                    <input type="text" value="" id="bfElementTypeStripeAmount" />
                                                </div>
                                                <div id="bfElementTypeStripeAmountFieldWrap" class="bfPropertyWrap bfng-field" style="display:none">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_STRIPE_AMOUNT_FIELD')); ?>"
                                                        for="bfElementTypeStripeAmountField">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_STRIPE_AMOUNT_FIELD'); ?>
                                                    </label>
                                                    <select id="bfElementTypeStripeAmountField">
                                                        <option value=""><?php echo Text::_('JGLOBAL_SELECT_AN_OPTION'); ?></option>
                                                    </select>
                                                    <div class="form-text"><?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_STRIPE_AMOUNT_FORMAT'); ?></div>
                                                    <div class="alert alert-warning mt-2 mb-0" role="note"><?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_STRIPE_AMOUNT_WARNING'); ?></div>
                                                </div>
                                                <div class="bfPropertyWrap bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_STRIPE_CURRENCY')); ?>"
                                                        for="bfElementTypeStripeCurrencyCode">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_CURRENCY_CODE'); ?>
                                                    </label>
                                                    <input type="text" value="" id="bfElementTypeStripeCurrencyCode" />
                                                </div>
                                                </section>

                                                <section class="bfng-stripe-section">
                                                    <h3 class="bfng-stripe-section__title"><?php echo Text::_('COM_BREEZINGFORMSNG_STRIPE_SECTION_METHODS'); ?></h3>
                                                    <p class="bfng-stripe-question"><?php echo Text::_('COM_BREEZINGFORMSNG_STRIPE_METHODS_QUESTION'); ?></p>
                                                    <label class="bfng-stripe-choice" for="bfStripeMethodsAuto">
                                                        <input type="radio" name="bfStripeMethodsMode" id="bfStripeMethodsAuto" value="auto" />
                                                        <span><strong><?php echo Text::_('COM_BREEZINGFORMSNG_STRIPE_METHODS_AUTO'); ?></strong><small><?php echo Text::_('COM_BREEZINGFORMSNG_STRIPE_METHODS_AUTO_DESC'); ?></small></span>
                                                    </label>
                                                    <label class="bfng-stripe-choice" for="bfStripeMethodsManual">
                                                        <input type="radio" name="bfStripeMethodsMode" id="bfStripeMethodsManual" value="manual" />
                                                        <span><strong><?php echo Text::_('COM_BREEZINGFORMSNG_STRIPE_METHODS_MANUAL'); ?></strong><small><?php echo Text::_('COM_BREEZINGFORMSNG_STRIPE_METHODS_MANUAL_DESC'); ?></small></span>
                                                    </label>
                                                    <ul id="bfStripeMethodsList" class="bfng-stripe-methods" style="display:none">
                                                        <li><input type="checkbox" id="bfStripeMethodCard" checked disabled /><label for="bfStripeMethodCard"><?php echo Text::_('COM_BREEZINGFORMSNG_STRIPE_METHOD_CARD'); ?></label><small><?php echo Text::_('COM_BREEZINGFORMSNG_STRIPE_METHOD_CARD_NOTE'); ?></small></li>
                                                        <li><input type="checkbox" id="bfElementTypeStripeKlarna" /><label for="bfElementTypeStripeKlarna" title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_STRIPE_KLARNA')); ?>">Klarna</label><small><?php echo Text::_('COM_BREEZINGFORMSNG_STRIPE_METHOD_KLARNA_NOTE'); ?></small></li>
                                                        <li><input type="checkbox" id="bfElementTypeStripeIdeal" /><label for="bfElementTypeStripeIdeal" title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_STRIPE_IDEAL')); ?>">Wero</label><small><?php echo Text::_('COM_BREEZINGFORMSNG_STRIPE_METHOD_WERO_NOTE'); ?></small></li>
                                                    </ul>
                                                    <p class="form-text mb-0"><?php echo Text::_('COM_BREEZINGFORMSNG_STRIPE_METHODS_DASHBOARD'); ?></p>
                                                </section>

                                                <section class="bfng-stripe-section">
                                                    <h3 class="bfng-stripe-section__title"><?php echo Text::_('COM_BREEZINGFORMSNG_STRIPE_SECTION_CUSTOMER'); ?></h3>
                                                <div class="bfPropertyWrap bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_STRIPE_ITEMNAME')); ?>"
                                                        for="bfElementTypeStripeItemname">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_ITEMNAME'); ?>
                                                    </label>
                                                    <input type="text" value="" id="bfElementTypeStripeItemname" />
                                                </div>
                                                <div class="bfPropertyWrap bfng-field" id="bfStripeReturnModeWrap">
                                                    <span class="bfPropertyLabel bfng-field__label">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_THANKYOU_PAGE'); ?>
                                                    </span>
                                                    <span class="btn-group" role="group">
                                                        <input type="radio" class="btn-check" name="bfStripeReturnMode" id="bfStripeReturnBfPage" value="bf" autocomplete="off" />
                                                        <label class="btn btn-outline-primary btn-sm" for="bfStripeReturnBfPage"><?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_STRIPE_RETURN_BF_PAGE'); ?></label>
                                                        <input type="radio" class="btn-check" name="bfStripeReturnMode" id="bfStripeReturnExternalUrl" value="url" autocomplete="off" />
                                                        <label class="btn btn-outline-primary btn-sm" for="bfStripeReturnExternalUrl"><?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_STRIPE_RETURN_EXTERNAL_URL'); ?></label>
                                                    </span>
                                                </div>
                                                <div class="bfPropertyWrap bfng-field" id="bfStripeReturnPageWrap">
                                                    <label class="bfPropertyLabel bfng-field__label" for="bfStripeReturnPageNumber"><?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_STRIPE_RETURN_PAGE_NUMBER'); ?></label>
                                                    <input type="number" id="bfStripeReturnPageNumber" min="1" step="1" value="2" />
                                                </div>
                                                <div class="bfPropertyWrap bfng-field" id="bfStripeReturnUrlWrap" style="display:none">
                                                    <label class="bfPropertyLabel bfng-field__label" for="bfElementTypeStripeThankYouPage"><?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_STRIPE_RETURN_EXTERNAL_URL'); ?></label>
                                                    <input type="url" value="" id="bfElementTypeStripeThankYouPage" />
                                                </div>
                                                <div class="bfPropertyWrap bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_STRIPE_SENDNOTAFPAY')); ?>"
                                                        for="bfElementTypeStripeSendNotificationAfterPayment">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_NOTIFICATION_AFTER_PAYMENT'); ?>
                                                    </label>
                                                    <input type="checkbox" value=""
                                                        id="bfElementTypeStripeSendNotificationAfterPayment" />
                                                </div>
                                                </section>

                                                <div class="bfPropertyWrap bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_ELEMENT_HINT')); ?>"
                                                        for="bfElementTypeStripeHint">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_HINT'); ?>
                                                    </label>
                                                    <textarea id="bfElementTypeStripeHint"></textarea>
                                                </div>

                                                <div class="bfPropertyWrap bfTrans bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_ELEMENT_HINT')); ?>"
                                                        for="bfElementTypeStripeHintTrans">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_HINT'); ?>
                                                        <br /><em>(
                                                            <?php echo $active_language_code ?>)
                                                        </em>
                                                    </label>
                                                    <textarea id="bfElementTypeStripeHintTrans"></textarea>
                                                </div>
                                            </div>
                                            <!-- STRIPE END -->


                                            <!-- PAYPAL BEGIN -->
                                            <div class="bfElementTypeClass" id="bfElementTypePayPal" style="display:none">
                                                <div class="bfPropertyWrap bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_PAYPAL_BUSINESS')); ?>"
                                                        for="bfElementTypePayPalBusiness">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_BUSINESS'); ?>
                                                    </label>
                                                    <input type="text" value="" id="bfElementTypePayPalBusiness" />
                                                </div>
                                                <div class="bfPropertyWrap bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_PAYPAL_TOKEN')); ?>"
                                                        for="bfElementTypePayPalToken">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_TOKEN'); ?>
                                                    </label>
                                                    <input type="text" value="" id="bfElementTypePayPalToken" />
                                                </div>
                                                <div class="bfPropertyWrap bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_PAYPAL_ITEMNAME')); ?>"
                                                        for="bfElementTypePayPalItemname">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_ITEMNAME'); ?>
                                                    </label>
                                                    <input type="text" value="" id="bfElementTypePayPalItemname" />
                                                </div>
                                                <div class="bfPropertyWrap bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_PAYPAL_ITEMNUMBER')); ?>"
                                                        for="bfElementTypePayPalItemnumber">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_ITEMNUMBER'); ?>
                                                    </label>
                                                    <input type="text" value="" id="bfElementTypePayPalItemnumber" />
                                                </div>
                                                <div class="bfPropertyWrap bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_PAYPAL_AMOUNT')); ?>"
                                                        for="bfElementTypePayPalAmount">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_AMOUNT'); ?>
                                                    </label>
                                                    <input type="text" value="" id="bfElementTypePayPalAmount" />
                                                </div>
                                                <div class="bfPropertyWrap bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_PAYPAL_TAX')); ?>"
                                                        for="bfElementTypePayPalTax">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_TAX'); ?>
                                                    </label>
                                                    <input type="text" value="" id="bfElementTypePayPalTax" />
                                                </div>
                                                <div class="bfPropertyWrap bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_PAYPAL_THANKYOUPAGE')); ?>"
                                                        for="bfElementTypePayPalThankYouPage">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_THANKYOU_PAGE'); ?>
                                                    </label>
                                                    <input type="text" value="" id="bfElementTypePayPalThankYouPage" />
                                                </div>
                                                <div class="bfPropertyWrap bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_PAYPAL_CANCEL')); ?>"
                                                        for="bfElementTypePayPalCancelURL">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_CANCEL_URL'); ?>
                                                    </label>
                                                    <input type="text" value="" id="bfElementTypePayPalCancelURL" />
                                                </div>
                                                <div class="bfPropertyWrap bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_PAYPAL_LOCALE')); ?>"
                                                        for="bfElementTypePayPalLocale">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_LOCALE'); ?>
                                                    </label>
                                                    <input type="text" value="" id="bfElementTypePayPalLocale" />
                                                </div>
                                                <div class="bfPropertyWrap bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_PAYPAL_CURRENCY')); ?>"
                                                        for="bfElementTypePayPalCurrencyCode">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_CURRENCY_CODE'); ?>
                                                    </label>
                                                    <input type="text" value="" id="bfElementTypePayPalCurrencyCode" />
                                                </div>
                                                <div class="bfPropertyWrap bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_PAYPAL_SENDNOTAFPAY')); ?>"
                                                        for="bfElementTypePayPalSendNotificationAfterPayment">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_NOTIFICATION_AFTER_PAYMENT'); ?>
                                                    </label>
                                                    <input type="checkbox" value=""
                                                        id="bfElementTypePayPalSendNotificationAfterPayment" />
                                                </div>
                                                <div class="bfPropertyWrap bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_ELEMENT_HINT')); ?>"
                                                        for="bfElementTypePayPalHint">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_HINT'); ?>
                                                    </label>
                                                    <textarea id="bfElementTypePayPalHint"></textarea>
                                                </div>

                                                <div class="bfPropertyWrap bfTrans bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_ELEMENT_HINT')); ?>"
                                                        for="bfElementTypePayPalHintTrans">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_HINT'); ?>
                                                        <br /><em>(
                                                            <?php echo $active_language_code ?>)
                                                        </em>
                                                    </label>
                                                    <textarea id="bfElementTypePayPalHintTrans"></textarea>
                                                </div>
                                            </div>
                                            <!-- PAYPAL END -->
                                            <!-- CAPTCHA BEGIN -->
                                            <div class="bfElementTypeClass" id="bfElementTypeCaptcha" style="display:none">
                                                <div class="bfPropertyWrap bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_ELEMENT_HINT')); ?>"
                                                        for="bfElementTypeCaptchaHint">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_HINT'); ?>
                                                    </label>
                                                    <textarea id="bfElementTypeCaptchaHint"></textarea>
                                                </div>

                                                <div class="bfPropertyWrap bfTrans bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_ELEMENT_HINT')); ?>"
                                                        for="bfElementTypeCaptchaHintTrans">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_HINT'); ?>
                                                        <br /><em>(
                                                            <?php echo $active_language_code ?>)
                                                        </em>
                                                    </label>
                                                    <textarea id="bfElementTypeCaptchaHintTrans"></textarea>
                                                </div>

                                                <div class="bfPropertyWrap bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_CAPTCHA_WIDTH')); ?>"
                                                        for="bfElementTypeCaptchaWidth">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_CAPTCHA_WIDTH'); ?>
                                                    </label>
                                                    <input type="text" value="" id="bfElementTypeCaptchaWidth" />
                                                </div>
                                            </div>
                                            <!-- CAPTCHA END -->
                                            <!-- RECAPTCHA BEGIN -->
                                            <div class="bfElementTypeClass" id="bfElementTypeReCaptcha" style="display:none">

                                                <div class="bfPropertyWrap bfng-field">
                                                    <label for="bfElementTypeReCaptchaNew" class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_RECAPTCHA_NEW_CAPTCHA_HINT')); ?>">reCaptcha</label>

                                                    <label>
                                                        <input type="radio" name="bfElementTypeReCaptchaNew" value=""
                                                            id="bfElementTypeReCaptchaNew" checked="checked" />
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_QM_RECAPTCHA_NEW_CAPTCHA'); ?>
                                                    </label>
                                                    <label>
                                                        <input type="radio" name="bfElementTypeReCaptchaNew" value=""
                                                            id="bfElementTypeReCaptchaInvisible" />
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_QM_RECAPTCHA_INVISIBLE_CAPTCHA'); ?>
                                                    </label>
                                                </div>
                                                <div class="bfPropertyWrap bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_RECAPTCHA_PUBKEY')); ?>"
                                                        for=bfElementTypeReCaptchaPubkey><?php echo Text::_('COM_BREEZINGFORMSNG_PUBLIC_KEY'); ?></label>
                                                    <input type="text" value="" id="bfElementTypeReCaptchaPubkey" />
                                                </div>
                                                <div class="bfPropertyWrap bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_RECAPTCHA_PRIVKEY')); ?>"
                                                        for=bfElementTypeReCaptchaPrivkey><?php echo Text::_('COM_BREEZINGFORMSNG_PRIVATE_KEY'); ?></label>
                                                    <input type="text" value="" id="bfElementTypeReCaptchaPrivkey" />
                                                </div>
                                                <div class="bfPropertyWrap bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_RECAPTCHA_THEME')); ?>"
                                                        for=bfElementTypeReCaptchaTheme><?php echo Text::_('COM_BREEZINGFORMSNG_Theme'); ?></label>
                                                    <input type="text" value="" id="bfElementTypeReCaptchaTheme" list="bfReCaptchaThemes" />
                                                    <datalist id="bfReCaptchaThemes"><option value="light"></option><option value="dark"></option></datalist>
                                                </div>
                                                <div class="bfPropertyWrap bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_RECAPTCHA_SIZE')); ?>"
                                                        for=bfElementTypeReCaptchaSize><?php echo Text::_('COM_BREEZINGFORMSNG_RECAPTCHA_SIZE'); ?></label>
                                                    <input type="text" value="normal" id="bfElementTypeReCaptchaSize" list="bfReCaptchaSizes" />
                                                    <datalist id="bfReCaptchaSizes"><option value="normal"></option><option value="compact"></option></datalist>
                                                </div>
                                                <div class="bfPropertyWrap bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_ELEMENT_HINT')); ?>"
                                                        for="bfElementTypeReCaptchaHint">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_HINT'); ?>
                                                    </label>
                                                    <textarea id="bfElementTypeReCaptchaHint"></textarea>
                                                </div>

                                                <div class="bfPropertyWrap bfTrans bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_ELEMENT_HINT')); ?>"
                                                        for="bfElementTypeReCaptchaHintTrans">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_HINT'); ?>
                                                        <br /><em>(
                                                            <?php echo $active_language_code ?>)
                                                        </em>
                                                    </label>
                                                    <textarea id="bfElementTypeReCaptchaHintTrans"></textarea>
                                                </div>
                                            </div>
                                            <!-- RECAPTCHA END -->
                                            <!-- CALENDAR Responsive BEGIN -->
                                            <div class="bfElementTypeClass" id="bfElementTypeCalendarResponsive"
                                                style="display:none">
                                                <div class="bfPropertyWrap bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_CALENDAR_FORMAT')); ?>"
                                                        for="bfElementTypeCalendarResponsiveFormat">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_FORMAT'); ?>
                                                    </label>
                                                    <input type="text" value="" id="bfElementTypeCalendarResponsiveFormat" />
                                                </div>

                                                <div class="bfPropertyWrap bfTrans bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_CALENDAR_FORMAT')); ?>"
                                                        for="bfElementTypeCalendarResponsiveFormatTrans">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_FORMAT'); ?>
                                                        <br /><em>(
                                                            <?php echo $active_language_code ?>)
                                                        </em>
                                                    </label>
                                                    <input type="text" value=""
                                                        id="bfElementTypeCalendarResponsiveFormatTrans" />
                                                </div>

                                                <div class="bfPropertyWrap bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_CALENDAR_VALUE')); ?>"
                                                        for="bfElementTypeCalendarResponsiveValue">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_VALUE'); ?>
                                                    </label>
                                                    <input type="text" value="" id="bfElementTypeCalendarResponsiveValue" />
                                                </div>

                                                <div class="bfPropertyWrap bfTrans bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_CALENDAR_VALUE')); ?>"
                                                        for="bfElementTypeCalendarResponsiveValueTrans">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_VALUE'); ?>
                                                        <br /><em>(
                                                            <?php echo $active_language_code ?>)
                                                        </em>
                                                    </label>
                                                    <input type="text" value=""
                                                        id="bfElementTypeCalendarResponsiveValueTrans" />
                                                </div>
                                                <?php
                                                // Icon for Responsive Calendar
                                                // This code is only for NEW THEME

                                                if ($isAzureBootstrapTheme) {
                                                    ?>

                                                    <div class="bfPropertyWrap bfng-field">
                                                        <label class="bfPropertyLabel bfng-field__label"
                                                            title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_ELEMENT_ICON')); ?>"
                                                            for="bfElementTypeCalendarResponsiveIcon">
                                                            <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_ICON'); ?>
                                                        </label>
                                                        <input type="text" value="" id="bfElementTypeCalendarResponsiveIcon" />
                                                    </div>

                                                <?php } ?>
                                                <div class="bfPropertyWrap bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_CALENDAR_SIZE')); ?>"
                                                        for="bfElementTypeCalendarResponsiveSize">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_SIZE'); ?>
                                                    </label>
                                                    <input type="text" value="" id="bfElementTypeCalendarResponsiveSize" />
                                                </div>
                                                <div class="bfPropertyWrap bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_ELEMENT_HINT')); ?>"
                                                        for="bfElementTypeCalendarResponsiveHint">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_HINT'); ?>
                                                    </label>
                                                    <textarea id="bfElementTypeCalendarResponsiveHint"></textarea>
                                                </div>

                                                <div class="bfPropertyWrap bfTrans bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_ELEMENT_HINT')); ?>"
                                                        for="bfElementTypeCalendarResponsiveHintTrans">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_HINT'); ?>
                                                        <br /><em>(
                                                            <?php echo $active_language_code ?>)
                                                        </em>
                                                    </label>
                                                    <textarea id="bfElementTypeCalendarResponsiveHintTrans"></textarea>
                                                </div>
                                            </div>
                                            <!-- CALENDAR RESPONSIVE END -->
                                            <!-- CALENDAR BEGIN -->
                                            <div class="bfElementTypeClass" id="bfElementTypeCalendar" style="display:none">
                                                <div class="bfPropertyWrap bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_CALENDAR_FORMAT')); ?>"
                                                        for="bfElementTypeCalendarFormat">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_FORMAT'); ?>
                                                    </label>
                                                    <input type="text" value="" id="bfElementTypeCalendarFormat" />
                                                </div>

                                                <div class="bfPropertyWrap bfTrans bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_CALENDAR_FORMAT')); ?>"
                                                        for="bfElementTypeCalendarFormatTrans">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_FORMAT'); ?>
                                                        <br /><em>(
                                                            <?php echo $active_language_code ?>)
                                                        </em>
                                                    </label>
                                                    <input type="text" value="" id="bfElementTypeCalendarFormatTrans" />
                                                </div>

                                                <div class="bfPropertyWrap bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_CALENDAR_VALUE')); ?>"
                                                        for="bfElementTypeCalendarValue">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_VALUE'); ?>
                                                    </label>
                                                    <input type="text" value="" id="bfElementTypeCalendarValue" />
                                                </div>

                                                <div class="bfPropertyWrap bfTrans bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_CALENDAR_VALUE')); ?>"
                                                        for="bfElementTypeCalendarValueTrans">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_VALUE'); ?>
                                                        <br /><em>(
                                                            <?php echo $active_language_code ?>)
                                                        </em>
                                                    </label>
                                                    <input type="text" value="" id="bfElementTypeCalendarValueTrans" />
                                                </div>

                                                <?php
                                                // Icon for Calendar
                                                // This code is only for NEW THEME

                                                if ($isAzureBootstrapTheme) {
                                                    ?>

                                                    <div class="bfPropertyWrap bfng-field">
                                                        <label class="bfPropertyLabel bfng-field__label"
                                                            title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_ELEMENT_ICON')); ?>"
                                                            for="bfElementTypeCalendarIcon">
                                                            <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_ICON'); ?>
                                                        </label>
                                                        <input type="text" value="" id="bfElementTypeCalendarIcon" />
                                                    </div>

                                                <?php } ?>

                                                <div class="bfPropertyWrap bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_CALENDAR_SIZE')); ?>"
                                                        for="bfElementTypeCalendarSize">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_SIZE'); ?>
                                                    </label>
                                                    <input type="text" value="" id="bfElementTypeCalendarSize" />
                                                </div>
                                                <div class="bfPropertyWrap bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_ELEMENT_HINT')); ?>"
                                                        for="bfElementTypeCalendarHint">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_HINT'); ?>
                                                    </label>
                                                    <textarea id="bfElementTypeCalendarHint"></textarea>
                                                </div>

                                                <div class="bfPropertyWrap bfTrans bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_ELEMENT_HINT')); ?>"
                                                        for="bfElementTypeCalendarHintTrans">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_HINT'); ?>
                                                        <br /><em>(
                                                            <?php echo $active_language_code ?>)
                                                        </em>
                                                    </label>
                                                    <textarea id="bfElementTypeCalendarHintTrans"></textarea>
                                                </div>
                                            </div>
                                            <!-- CALENDAR END -->
                                            <!-- SIGNATURE BEGIN -->
                                            <div class="bfElementTypeClass" id="bfElementTypeSignature" style="display:none">

                                                <div class="bfPropertyWrap bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_ELEMENT_HINT')); ?>"
                                                        for="bfElementTypeSignatureHint">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_HINT'); ?>
                                                    </label>
                                                    <textarea id="bfElementTypeSignatureHint"></textarea>
                                                </div>

                                                <div class="bfPropertyWrap bfTrans bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_ELEMENT_HINT')); ?>"
                                                        for="bfElementTypeSignatureHintTrans">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_HINT'); ?>
                                                        <br /><em>(
                                                            <?php echo $active_language_code ?>)
                                                        </em>
                                                    </label>
                                                    <textarea id="bfElementTypeSignatureHintTrans"></textarea>
                                                </div>
                                            </div>
                                            <!-- SIGNATURE END -->
                                            <!-- CHECKBOXGROUP BEGIN -->
                                            <div class="bfElementTypeClass" id="bfElementTypeCheckboxGroup"
                                                style="display:none">
                                                <div class="bfPropertyWrap bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_CHECKBOX_GROUP')); ?>"
                                                        for="bfElementTypeCheckboxGroupGroups">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_GROUP'); ?>
                                                    </label>
                                                    <textarea id="bfElementTypeCheckboxGroupGroups"></textarea>
                                                </div>
                                                <div class="bfPropertyWrap bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_USER_VALUE_DESC')); ?>"
                                                        for="bfElementTypeCheckboxGroupDefaultValue">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_QM_USER_VALUE'); ?>
                                                    </label>
                                                    <div class="bfng-user-value-control">
                                                        <?php $userValuePicker('bfElementTypeCheckboxGroupDefaultValue', true); ?>
                                                        <input type="text" id="bfElementTypeCheckboxGroupDefaultValue" />
                                                    </div>
                                                </div>


                                                <div class="bfPropertyWrap bfTrans bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_CHECKBOX_GROUP')); ?>"
                                                        for="bfElementTypeCheckboxGroupGroupsTrans">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_GROUP'); ?>
                                                        <br /><em>(
                                                            <?php echo $active_language_code ?>)
                                                        </em>
                                                    </label>
                                                    <textarea id="bfElementTypeCheckboxGroupGroupsTrans"></textarea>
                                                </div>

                                                <div class="bfPropertyWrap bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_CHECKBOX_GROUP_READONLY')); ?>"
                                                        for="bfElementTypeCheckboxGroupReadonly">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_READONLY'); ?>
                                                    </label>
                                                    <input type="checkbox" value="" id="bfElementTypeCheckboxGroupReadonly" />
                                                </div>
                                                <div class="bfPropertyWrap bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_CHECKBOX_GROUP_WRAP')); ?>"
                                                        for="bfElementTypeCheckboxGroupWrap">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_WRAP'); ?>
                                                    </label>
                                                    <input type="checkbox" value="" id="bfElementTypeCheckboxGroupWrap" />
                                                </div>
                                                <div class="bfPropertyWrap bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_ELEMENT_HINT')); ?>"
                                                        for="bfElementTypeCheckboxGroupHint">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_HINT'); ?>
                                                    </label>
                                                    <textarea id="bfElementTypeCheckboxGroupHint"></textarea>
                                                </div>

                                                <div class="bfPropertyWrap bfTrans bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_ELEMENT_HINT')); ?>"
                                                        for="bfElementTypeCheckboxGroupHintTrans">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_HINT'); ?>
                                                        <br /><em>(
                                                            <?php echo $active_language_code ?>)
                                                        </em>
                                                    </label>
                                                    <textarea id="bfElementTypeCheckboxGroupHintTrans"></textarea>
                                                </div>
                                            </div>
                                            <!-- CHECKBOXGROUP END -->
                                            <!-- CHECKBOX BEGIN -->
                                            <div class="bfElementTypeClass" id="bfElementTypeCheckbox" style="display:none">
                                                <div class="bfPropertyWrap bfng-field bfngConsentRow">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_CONSENT_TEXT_DESC')); ?>"
                                                        for="bfElementTypeCheckboxConsentText">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_QM_CONSENT_TEXT'); ?>
                                                    </label>
                                                    <textarea id="bfElementTypeCheckboxConsentText" rows="4"></textarea>
                                                </div>
                                                <div class="bfPropertyWrap bfTrans bfng-field bfngConsentRow">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        for="bfElementTypeCheckboxConsentTextTrans">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_QM_CONSENT_TEXT'); ?>
                                                    </label>
                                                    <textarea id="bfElementTypeCheckboxConsentTextTrans" rows="4"></textarea>
                                                </div>
                                                <div class="bfPropertyWrap bfng-field bfngConsentRow">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_CONSENT_URL_DESC')); ?>"
                                                        for="bfElementTypeCheckboxConsentUrl">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_QM_CONSENT_URL'); ?>
                                                    </label>
                                                    <input type="text" value="" id="bfElementTypeCheckboxConsentUrl"
                                                        placeholder="https://example.org/privacy" />
                                                </div>
                                                <div class="bfPropertyWrap bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_ELEMENT_CHECKBOX_VALUE')); ?>"
                                                        for="bfElementTypeCheckboxValue">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_VALUE'); ?>
                                                    </label>
                                                    <textarea id="bfElementTypeCheckboxValue"></textarea>
                                                </div>
                                                <div class="bfPropertyWrap bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_ELEMENT_CHECKBOX_CHECKED')); ?>"
                                                        for="bfElementTypeCheckboxChecked">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_CHECKED'); ?>
                                                    </label>
                                                    <input type="checkbox" value="" id="bfElementTypeCheckboxChecked" />
                                                </div>
                                                <div class="bfPropertyWrap bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_ELEMENT_CHECKBOX_READONLY')); ?>"
                                                        for="bfElementTypeCheckboxReadonly">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_READONLY'); ?>
                                                    </label>
                                                    <input type="checkbox" value="" id="bfElementTypeCheckboxReadonly" />
                                                </div>
                                                <div class="bfPropertyWrap bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_ELEMENT_HINT')); ?>"
                                                        for="bfElementTypeCheckboxHint">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_HINT'); ?>
                                                    </label>
                                                    <textarea id="bfElementTypeCheckboxHint"></textarea>
                                                </div>

                                                <div class="bfPropertyWrap bfTrans bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_ELEMENT_HINT')); ?>"
                                                        for="bfElementTypeCheckboxHintTrans">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_HINT'); ?>
                                                        <br /><em>(
                                                            <?php echo $active_language_code ?>)
                                                        </em>
                                                    </label>
                                                    <textarea id="bfElementTypeCheckboxHintTrans"></textarea>
                                                </div>
                                            </div>
                                            <!-- CHECKBOX END -->
                                            <!-- SELECT BEGIN -->
                                            <div class="bfElementTypeClass" id="bfElementTypeSelect" style="display:none">
                                                <div class="bfPropertyWrap bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_SELECTLIST')); ?>"
                                                        for="bfElementTypeSelectList">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_LIST'); ?>
                                                    </label>
                                                    <textarea id="bfElementTypeSelectList"></textarea>
                                                </div>
                                                <div class="bfPropertyWrap bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_USER_VALUE_DESC')); ?>"
                                                        for="bfElementTypeSelectDefaultValue">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_QM_USER_VALUE'); ?>
                                                    </label>
                                                    <div class="bfng-user-value-control">
                                                        <?php $userValuePicker('bfElementTypeSelectDefaultValue', true); ?>
                                                        <input type="text" id="bfElementTypeSelectDefaultValue" />
                                                    </div>
                                                </div>


                                                <div class="bfPropertyWrap bfTrans bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_SELECTLIST')); ?>"
                                                        for="bfElementTypeSelectListTrans">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_LIST'); ?>
                                                        <br /><em>(
                                                            <?php echo $active_language_code ?>)
                                                        </em>
                                                    </label>
                                                    <textarea id="bfElementTypeSelectListTrans"></textarea>
                                                </div>

                                                <div class="bfPropertyWrap bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_SELECTLIST_MULTIPLE')); ?>"
                                                        for="bfElementTypeSelectMultiple">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_MULTIPLE'); ?>
                                                    </label>
                                                    <input type="checkbox" value="" id="bfElementTypeSelectMultiple" />
                                                </div>
                                                <div class="bfPropertyWrap bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_SELECTLIST_WIDTH')); ?>"
                                                        for="bfElementTypeSelectListWidth">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_WIDTH'); ?>
                                                    </label>
                                                    <input type="text" value="" id="bfElementTypeSelectListWidth" />
                                                </div>
                                                <div class="bfPropertyWrap bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_SELECTLIST_HEIGHT')); ?>"
                                                        for="bfElementTypeSelectListHeight">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_HEIGHT'); ?>
                                                    </label>
                                                    <input type="text" value="" id="bfElementTypeSelectListHeight" />
                                                </div>
                                                <div class="bfPropertyWrap bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_SELECTLIST_READONLY')); ?>"
                                                        for="bfElementTypeSelectReadonly">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_READONLY'); ?>
                                                    </label>
                                                    <input type="checkbox" value="" id="bfElementTypeSelectReadonly" />
                                                </div>
                                                <div class="bfPropertyWrap bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_ELEMENT_HINT')); ?>"
                                                        for="bfElementTypeSelectHint">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_HINT'); ?>
                                                    </label>
                                                    <textarea id="bfElementTypeSelectHint"></textarea>
                                                </div>

                                                <div class="bfPropertyWrap bfTrans bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_ELEMENT_HINT')); ?>"
                                                        for="bfElementTypeSelectHintTrans">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_HINT'); ?>
                                                        <br /><em>(
                                                            <?php echo $active_language_code ?>)
                                                        </em>
                                                    </label>
                                                    <textarea id="bfElementTypeSelectHintTrans"></textarea>
                                                </div>
                                            </div>
                                            <!-- SELECT END -->
                                            <!-- FILE BEGIN -->
                                            <div class="bfElementTypeClass" id="bfElementTypeFile" style="display:none">
                                                <div class="bfPropertyWrap bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_FILE_READONLY')); ?>"
                                                        for="bfElementTypeFileReadonly">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_READONLY'); ?>
                                                    </label>
                                                    <input type="checkbox" value="" id="bfElementTypeFileReadonly" />
                                                </div>
                                                <div class="bfPropertyWrap bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_WIDGET_DROPZONE_DESC')); ?>"
                                                        for="bfElementTypeFileDropZone">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_QM_WIDGET_DROPZONE'); ?>
                                                    </label>
                                                    <input type="checkbox" value="" id="bfElementTypeFileDropZone" />
                                                </div>
                                                <div class="bfPropertyWrap bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_ELEMENT_HINT')); ?>"
                                                        for="bfElementTypeFileHint">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_HINT'); ?>
                                                    </label>
                                                    <textarea id="bfElementTypeFileHint"></textarea>
                                                </div>

                                                <div class="bfPropertyWrap bfTrans bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_ELEMENT_HINT')); ?>"
                                                        for="bfElementTypeFileHintTrans">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_HINT'); ?>
                                                        <br /><em>(
                                                            <?php echo $active_language_code ?>)
                                                        </em>
                                                    </label>
                                                    <textarea id="bfElementTypeFileHintTrans"></textarea>
                                                </div>
                                            </div>
                                            <!-- FILE END -->
                                        </fieldset>
                                    </div>
                                    <br />
