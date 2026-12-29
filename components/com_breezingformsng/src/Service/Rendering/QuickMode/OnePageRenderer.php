<?php

/**
 * BreezingForms NG - A Joomla Forms Application
 * @package       BreezingForms
 * @copyright Copyright (C) 2008-2020 by Markus Bopp
 * @copyright Copyright (C) 2024-2026 by XDA+GIL- EVH
 * @license       Released under the terms of the GNU General Public License
 * */

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Site\Service\Rendering\QuickMode;

\defined('_JEXEC') or die;

use HTML_facileFormsProcessor;


use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Editor\Editor;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Uri\Uri;
use Vcmb\Component\BreezingformsNG\Site\Service\Runtime\FieldHelpAssets;
use Vcmb\Component\BreezingformsNG\Site\Service\Runtime\RuntimeAssetLoader;
use Vcmb\Component\BreezingformsNG\Site\Service\Widget\WidgetAssets;
use Vcmb\Component\BreezingformsNG\Site\Service\Widget\WidgetFieldBuilder;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Component\ComponentHelper;
use Vcmb\Component\BreezingformsNG\Administrator\Helper\Cast;

/**
 * @phpstan-type QuickModeTreeNode array{
 *     properties: array<string, mixed>,
 *     attributes?: array{id: string},
 *     children: list<array<string, mixed>>
 * }
 * @phpstan-type QuickModeProcessNode array{
 *     properties: array<string, mixed>,
 *     attributes?: array{id: string},
 *     children: list<array<string, mixed>>
 * }
 * @phpstan-type QuickModeRootNode array{
 *     properties: array<string, mixed>,
 *     attributes?: array{id: string},
 *     children: list<array<string, mixed>>
 * }
 * @phpstan-type BootstrapStyleFieldData array<string, mixed>
 */
class OnePageRenderer
{
    use HiddenFieldTrait;
    use BootstrapStyleFieldTrait;
    use CalendarOptionsTrait;


    /**
     * @var HTML_facileFormsProcessor
     */
    private $p = null;
    /** @var QuickModeRootNode */
    private $dataObject;
    /** @var array<string, mixed> */
    private $rootMdata = array();
    /** @var mixed */
    private $fading = true;
    /** @var string */
    private $fadingClass = '';
    /** @var mixed */
    private $useErrorAlerts = false;
    /** @var mixed */
    private $rollover = false;
    /** @var mixed */
    private $rolloverColor = '';
    /** @var string */
    private $toggleFields = '';
    /** @var bool */
    private $hasFlashUpload = false;
    /** @var string */
    private $flashUploadTicket = '';
    /** @var string */
    private $cancelImagePath = '';
    /** @var list<string> */
    private $htmltextareas = array();
    /** @var list<string> */
    private $htmltextareasDbIds = array();
    /** @var string */
    private $language_tag = '';
    /** @var bool */
    private $hasResponsiveDatePicker = false;
    /** @var array<int, array<string, string>> */
    private $bsClasses = array();
    private ?QuickModeTextFieldStrategy $quickModeTextFieldStrategyService = null;
    private ?QuickModeTextareaStrategy $quickModeTextareaStrategyService = null;
    private ?QuickModeCheckboxStrategy $quickModeCheckboxStrategyService = null;
    private ?QuickModeSelectBuilder $quickModeSelectBuilderService = null;
    private ?QuickModeMaxLengthCounterBuilder $quickModeMaxLengthCounterBuilderService = null;
    private ?QuickModeGroupOptionBuilder $quickModeGroupOptionBuilderService = null;
    private ?QuickModeSubmitButtonBuilder $quickModeSubmitButtonBuilderService = null;
    private ?QuickModeCalendarButtonBuilder $quickModeCalendarButtonBuilderService = null;
    private ?QuickModeCalendarInputBuilder $quickModeCalendarInputBuilderService = null;
    private ?QuickModeCalendarInitScriptBuilder $quickModeCalendarInitScriptBuilderService = null;
    private ?QuickModeCaptchaUrlBuilder $quickModeCaptchaUrlBuilderService = null;
    private ?QuickModeCaptchaMarkupBuilder $quickModeCaptchaMarkupBuilderService = null;
    private ?QuickModeRequiredMarkupBuilder $quickModeRequiredMarkupBuilderService = null;
    private ?QuickModeCaptchaReloadScriptBuilder $quickModeCaptchaReloadScriptBuilderService = null;
    private ?QuickModeUploadOptionsBuilder $quickModeUploadOptionsBuilderService = null;
    private ?QuickModePagingActionBuilder $quickModePagingActionBuilderService = null;
    private ?QuickModeSubmitActionBuilder $quickModeSubmitActionBuilderService = null;
    private ?QuickModeHtmlTextareaScriptBuilder $quickModeHtmlTextareaScriptBuilderService = null;
    private ?QuickModeReCaptchaFieldBuilder $quickModeReCaptchaFieldBuilderService = null;
    private ?QuickModeDeactivationScriptBuilder $quickModeDeactivationScriptBuilderService = null;
    private ?QuickModeHintContentResolver $quickModeHintContentResolverService = null;

    private function quickModeDeactivationScriptBuilder(): QuickModeDeactivationScriptBuilder
    {
        return $this->quickModeDeactivationScriptBuilderService ??= new QuickModeDeactivationScriptBuilder();
    }

    private function quickModeHtmlTextareaScriptBuilder(): QuickModeHtmlTextareaScriptBuilder
    {
        return $this->quickModeHtmlTextareaScriptBuilderService ??= new QuickModeHtmlTextareaScriptBuilder();
    }

    private function quickModeReCaptchaFieldBuilder(): QuickModeReCaptchaFieldBuilder
    {
        return $this->quickModeReCaptchaFieldBuilderService ??= new QuickModeReCaptchaFieldBuilder();
    }

    private function quickModeHintContentResolver(): QuickModeHintContentResolver
    {
        return $this->quickModeHintContentResolverService ??= new QuickModeHintContentResolver();
    }

    /**
     * @param string $key
     * @return string
     */
    public function bsClass($key)
    {

        return $this->bsClasses[5][$key];
    }

    private function quickModeTextFieldStrategy(): QuickModeTextFieldStrategy
    {
        return $this->quickModeTextFieldStrategyService ??= new QuickModeTextFieldStrategy();
    }

    private function quickModeTextareaStrategy(): QuickModeTextareaStrategy
    {
        return $this->quickModeTextareaStrategyService ??= new QuickModeTextareaStrategy();
    }

    private function quickModeCheckboxStrategy(): QuickModeCheckboxStrategy
    {
        return $this->quickModeCheckboxStrategyService ??= new QuickModeCheckboxStrategy();
    }

    private function quickModeSelectBuilder(): QuickModeSelectBuilder
    {
        return $this->quickModeSelectBuilderService ??= new QuickModeSelectBuilder();
    }

    private function quickModeMaxLengthCounterBuilder(): QuickModeMaxLengthCounterBuilder
    {
        return $this->quickModeMaxLengthCounterBuilderService ??= new QuickModeMaxLengthCounterBuilder();
    }

    private function quickModeGroupOptionBuilder(): QuickModeGroupOptionBuilder
    {
        return $this->quickModeGroupOptionBuilderService ??= new QuickModeGroupOptionBuilder();
    }

    private function quickModeSubmitButtonBuilder(): QuickModeSubmitButtonBuilder
    {
        return $this->quickModeSubmitButtonBuilderService ??= new QuickModeSubmitButtonBuilder();
    }

    private function quickModeCalendarButtonBuilder(): QuickModeCalendarButtonBuilder
    {
        return $this->quickModeCalendarButtonBuilderService ??= new QuickModeCalendarButtonBuilder();
    }

    private function quickModeCalendarInputBuilder(): QuickModeCalendarInputBuilder
    {
        return $this->quickModeCalendarInputBuilderService ??= new QuickModeCalendarInputBuilder();
    }

    private function quickModeCalendarInitScriptBuilder(): QuickModeCalendarInitScriptBuilder
    {
        return $this->quickModeCalendarInitScriptBuilderService ??= new QuickModeCalendarInitScriptBuilder();
    }

    private function quickModeCaptchaUrlBuilder(): QuickModeCaptchaUrlBuilder
    {
        return $this->quickModeCaptchaUrlBuilderService ??= new QuickModeCaptchaUrlBuilder();
    }

    private function quickModeRequiredMarkupBuilder(): QuickModeRequiredMarkupBuilder
    {
        return $this->quickModeRequiredMarkupBuilderService ??= new QuickModeRequiredMarkupBuilder();
    }

    private function quickModeCaptchaMarkupBuilder(): QuickModeCaptchaMarkupBuilder
    {
        return $this->quickModeCaptchaMarkupBuilderService ??= new QuickModeCaptchaMarkupBuilder();
    }

    private function quickModeCaptchaReloadScriptBuilder(): QuickModeCaptchaReloadScriptBuilder
    {
        return $this->quickModeCaptchaReloadScriptBuilderService ??= new QuickModeCaptchaReloadScriptBuilder();
    }

    private function quickModeUploadOptionsBuilder(): QuickModeUploadOptionsBuilder
    {
        return $this->quickModeUploadOptionsBuilderService ??= new QuickModeUploadOptionsBuilder();
    }

    private function quickModePagingActionBuilder(): QuickModePagingActionBuilder
    {
        return $this->quickModePagingActionBuilderService ??= new QuickModePagingActionBuilder();
    }

    private function quickModeSubmitActionBuilder(): QuickModeSubmitActionBuilder
    {
        return $this->quickModeSubmitActionBuilderService ??= new QuickModeSubmitActionBuilder();
    }

    /**
     * @param mixed $editor
     * @return string
     */
    public static function getEditorContent($editor)
    {
        return QuickModeEditorValueBuilder::build($editor);
    }

    /** @return array<string, mixed> */
    private function pageRoutingTree(): array
    {
        return ['properties' => $this->rootMdata, 'children' => $this->dataObject['children'] ?? []];
    }

    public function __construct(HTML_facileFormsProcessor $p, ?string $theme = null)
    {
        $this->p = $p;
        $default = ComponentHelper::getParams('com_languages')->get('site');
        $language = $this->p->app->getLanguage() ?? throw new \RuntimeException('The language is not loaded.');
        $this->language_tag = $language->getTag() != $default ? $language->getTag() : 'zz-ZZ';

        $document = $this->p->app->getDocument() ?? throw new \RuntimeException('The document is not available.');
        $document->getWebAssetManager()->addInlineScript('<!--');

        $dataObject = $this->normalizedQuickModeRootNode(
            json_decode(bf_b64dec($this->p->formrow->template_code), true)
        );
        $this->dataObject = $dataObject;

        $this->rootMdata = $this->normalizeBootstrapStyleFieldData(
            $this->quickModeNodeProperties($dataObject)
        );
        if (array_key_exists('themebootstrap', $this->rootMdata)) {
            $this->rootMdata['themebootstrap'] = QuickModeThemeName::resolve(
                JPATH_SITE . '/media/com_breezingformsng/themes-bootstrap5',
                $this->rootMdata['themebootstrap'],
                ['carte']
            );
        }
        if ($theme !== null) {
            $this->rootMdata['themebootstrap'] = $theme;
        }

        $this->bsClasses[5] = QuickModeBootstrapClassMapBuilder::build();

        if ($this->p->app->getInput()->getString('ff_applic', '') != 'mod_facileforms' && $this->p->app->getInput()->getString('ff_applic', '') != 'plg_facileforms') {
            /* translatables */
            if (isset($this->rootMdata['title_translation' . $this->language_tag]) && $this->rootMdata['title_translation' . $this->language_tag] != '') {
                $this->rootMdata['title'] = $this->rootMdata['title_translation' . $this->language_tag];
                $document->setTitle(Cast::string($this->rootMdata['title']));
            }
            /* translatables end */
        }

        $this->fading = $this->rootMdata['fadeIn'];
        $this->useErrorAlerts = $this->rootMdata['useErrorAlerts'];
        $this->rollover = $this->rootMdata['rollover'];
        $this->rolloverColor = $this->rootMdata['rolloverColor'];
        $this->toggleFields = $this->parseToggleFields(isset($this->rootMdata['toggleFields']) ? $this->rootMdata['toggleFields'] : '[]');

        $this->flashUploadTicket = bin2hex(random_bytes(16));
        \Vcmb\Component\BreezingformsNG\Site\Service\Security\FrontendMode::bindUpload($this->p->app, (int) $this->p->form, $this->flashUploadTicket);

        $this->cancelImagePath = Uri::root(true) . '/components/com_breezingformsng/themes/quickmode-bootstrap' . '5' . '/cancel.png';
        if (isset($this->rootMdata['themebootstrap']) && is_file(JPATH_SITE . '/media/com_breezingformsng/themes-bootstrap' . '5' . '/' . Cast::string($this->rootMdata['themebootstrap']) . '/images/cancel.png')) {
            $this->cancelImagePath = Uri::root(true) . '/media/com_breezingformsng/themes-bootstrap' . '5' . '/' . Cast::string($this->rootMdata['themebootstrap']) . '/images/cancel.png';
        }
        if (isset($this->rootMdata['themebootstrap']) && is_file(JPATH_SITE . '/media/com_breezingformsng/themes-bootstrap' . '5' . '/' . Cast::string($this->rootMdata['themebootstrap']) . '/images/upload.png')) {
        }
    }

    /** @return void */
    public function headers()
    {

        if ($this->hasFlashUpload) {
            RuntimeAssetLoader::script($this->p->app, Uri::root(true) . '/media/com_breezingformsng/js/site/quickmode-upload.js');
        }

        RuntimeAssetLoader::style($this->p->app, Uri::root(true) . '/media/com_breezingformsng/css/site/quickmode-runtime.css');
        RuntimeAssetLoader::fontAwesome($this->p->app);

        $document = $this->p->app->getDocument() ?? throw new \RuntimeException('The document is not available.');
        $document->getWebAssetManager()->useScript('jquery');
        HTMLHelper::_('bootstrap.tooltip', '.hasTooltip');
        FieldHelpAssets::register($this->p->app);
        RuntimeAssetLoader::script($this->p->app, Uri::root(true) . '/media/com_breezingformsng/js/site/quickmode-tooltip-init.js');

        $jQuery = 'var JQuery = jQuery;' . "\n";

        RuntimeAssetLoader::script($this->p->app, Uri::root(true) . '/components/com_breezingformsng/libraries/jquery/scrollto.js');

        if ($this->useErrorAlerts) {
            RuntimeAssetLoader::script($this->p->app, Uri::root(true) . '/components/com_breezingformsng/libraries/js/sweetalert2.min.js');
        }

        // Custom field scripts can call bfToggleFields without declarative rules.
        RuntimeAssetLoader::script($this->p->app, Uri::root(true) . '/media/com_breezingformsng/js/site/quickmode-toggle-fields.js');
        $toggleCode = '
var toggleFieldsArray = ' . $this->toggleFields . ';
			';

        $has_last_page = 'false';
        if (QuickModeThankYouPage::number($this->pageRoutingTree()) !== null) {
            $has_last_page = 'true';

            // loading remodal
            RuntimeAssetLoader::style($this->p->app, Uri::root(true) . '/components/com_breezingformsng/libraries/jquery/remodal/remodal.css');
            RuntimeAssetLoader::style($this->p->app, Uri::root(true) . '/components/com_breezingformsng/libraries/jquery/remodal/remodal-default-theme.css');
            RuntimeAssetLoader::script($this->p->app, Uri::root(true) . '/components/com_breezingformsng/libraries/jquery/remodal/remodal.min.js');
            $document->getWebAssetManager()->addInlineScript(
                "\n"
                . (new QuickModeOnePageCallbackScriptBuilder())->closeRemodal(
                    (string) json_encode(Uri::getInstance()->toString()),
                    "\n"
                )
            );
        }

        RuntimeAssetLoader::script($this->p->app, Uri::root(true) . '/media/com_breezingformsng/js/site/quickmode-submit-spinner.js');
        RuntimeAssetLoader::script($this->p->app, Uri::root(true) . '/media/com_breezingformsng/js/site/quickmode-onepage-reply.js');

        $document->getWebAssetManager()->addInlineScript(
            $jQuery . '
			var inlineErrorElements = new Array();
			var bfSummarizers = new Array();
			var bfDeactivateField = new Array();
			var bfDeactivateSection = new Array();
			var bfCharsLeftLabel = ' . json_encode(Text::_('COM_BREEZINGFORMSNG_CHARS_LEFT')) . ';
                        var orig_submit_button = null;

			' . $toggleCode . '

                        JQuery(document).ready(function(){
                            // A submit error restores the button from this clone, see bf_restore_submitbutton().
                            orig_submit_button = JQuery( "#bfSubmitButton" ).clone(true);
                            JQuery(orig_submit_button).attr("id","bfSubmitButtonTmp");
                            bfSubmitSpinner.bind("#bfSubmitButton");
                        });

                        ' . QuickModeAjaxSubmitScriptBuilder::build(
                (string) $this->p->form_id,
                $has_last_page === 'true',
                (string) json_encode(Text::_('COM_BREEZINGFORMSNG_ERROR')),
                (string) json_encode(Text::_('COM_BREEZINGFORMSNG_PROCESS_SUBMITSUCCESS')),
                (string) json_encode(Text::_('COM_BREEZINGFORMSNG_SUBMIT_SAVED_WITH_ERROR')),
                (string) json_encode(Text::_('COM_BREEZINGFORMSNG_SUBMIT_UNCONFIRMED')),
                (string) json_encode(Uri::getInstance()->toString()),
                "\n",
                QuickModeThankYouPage::number($this->pageRoutingTree())
            ) . '

                        ' . (new QuickModeOnePageCallbackScriptBuilder())->restoreSubmitButton("\n") . '

                        ' . (new QuickModeSubmitValidationBuilder())->build("\n") . '

                        ' . (new QuickModeNextPageValidationBuilder())->build("\n") . '

                        ' . (new QuickModePreviousPageValidationBuilder())->build("\n") . '

'
        );

        RuntimeAssetLoader::script($this->p->app, Uri::root(true) . '/media/com_breezingformsng/js/site/quickmode-field-helpers-bootstrap.js');
        RuntimeAssetLoader::script($this->p->app, Uri::root(true) . '/media/com_breezingformsng/js/site/quickmode-deactivation.js');

        if ($this->fading || !$this->useErrorAlerts || $this->rollover) {
            if (!$this->useErrorAlerts) {
                $showSummary = ($this->rootMdata['showErrorSummary'] ?? true) !== false;
                $document->getWebAssetManager()->addInlineScript(
                    QuickModeErrorRuntimeConfigBuilder::build(true, $showSummary, "\n")
                );
                RuntimeAssetLoader::script($this->p->app, Uri::root(true) . '/media/com_breezingformsng/js/site/quickmode-error-alerts-bootstrap.js');
            }
            if ($this->fading) {
                $this->fadingClass = ' bfFadingClass';
                RuntimeAssetLoader::script($this->p->app, Uri::root(true) . '/media/com_breezingformsng/js/site/quickmode-fade.js');
            }

            if ($this->rollover && trim(Cast::string($this->rolloverColor)) != '') {
                // removed in bootstrap
            }
        }
        RuntimeAssetLoader::script($this->p->app, Uri::root(true) . '/media/com_breezingformsng/js/site/quickmode-post-init-onepage.js');
        // loading system css

            RuntimeAssetLoader::style($this->p->app, Uri::root(true) . '/components/com_breezingformsng/themes/quickmode-bootstrap' . '5' . '/system.css');
            RuntimeAssetLoader::shippedTheme($this->p->app, Cast::string($this->rootMdata['themebootstrap'] ?? ''));

            // loading theme
        if (isset($this->rootMdata['themebootstrap'])) {
            $vars = '';
            $themecss = '';
            $scriptjs = '';
            $scriptphp = '';

            $themecss_path = JPATH_SITE . '/media/com_breezingformsng/themes-bootstrap' . '5' . '/' . Cast::string($this->rootMdata['themebootstrap']) . '/theme.css';
            $vars_path = JPATH_SITE . '/media/com_breezingformsng/themes-bootstrap' . '5' . '/' . Cast::string($this->rootMdata['themebootstrap']) . '/vars.txt';
            $scriptjs_path = JPATH_SITE . '/media/com_breezingformsng/themes-bootstrap' . '5' . '/' . Cast::string($this->rootMdata['themebootstrap']) . '/script.js';
            $scriptphp_path = JPATH_SITE . '/media/com_breezingformsng/themes-bootstrap' . '5' . '/' . Cast::string($this->rootMdata['themebootstrap']) . '/script.php';

            if ($this->rootMdata['themebootstrap'] != '' && $this->rootMdata['themebootstrap'] != 'none' && file_exists($themecss_path)) {
                if (file_exists($vars_path)) {
                    $vars = (string) file_get_contents($vars_path);
                }
                $themecss = (string) file_get_contents($themecss_path);
                if (file_exists($scriptphp_path)) {
                    require_once($scriptphp_path);
                }
                if (file_exists($scriptjs_path)) {
                    $scriptjs = file_get_contents($scriptjs_path);
                }

                $vars = str_replace("\r", '', $vars);
                $vars = explode("\n", $vars);
                foreach ($vars as $var) {
                    if (trim($var)) {
                        $keyvalue = explode('=', $var);
                        if (count($keyvalue) == 2) {
                            $themecss = str_replace('{' . trim($keyvalue[0]) . '}', trim($keyvalue[1]), $themecss);
                        }
                    }
                }

                $manager = $document->getWebAssetManager();
                $manager->addInlineStyle($themecss);
                if ($scriptjs) {
                    $manager->addInlineScript($scriptjs);
                }
            }
        }
    }

    /**
     * @param QuickModeProcessNode $dataObject
     * @param array<string, mixed>|null $parent
     * @param array<string, mixed>|null $parentPage
     * @param int $index
     * @param int $childrenLength
     * @param QuickModeTreeNode|null $parentFull
     * @return void
     */
    public function process(&$dataObject, $parent = null, $parentPage = null, $index = 0, $childrenLength = 0, $parentFull = null)
    {
        $mdata = null;

        if (isset($dataObject['attributes']) && isset($dataObject['properties'])) {
            $this->assertQuickModeProcessNode($dataObject);
            $mdata = $this->normalizeBootstrapStyleFieldData($this->quickModeNodeProperties($dataObject));
            if (
                (($mdata['bfType'] ?? '') === 'bfFile' && !$this->p->mayUpload)
                || (in_array($mdata['bfType'] ?? '', ['bfStripe', 'bfPayPal'], true) && !$this->p->mayPay)
            ) {
                return;
            }
            HTMLHelper::_('bootstrap.tooltip', '.hasTooltip');

            $options = array('type' => 'normal', 'displayType' => 'breaks');
            if ($parent != null && $parent['type'] == 'section') {
                $options['type'] = $parent['bfType'];
                $options['displayType'] = $parent['displayType'];
            }
            $parentInline = false;
            $class = ' class="' . $this->fadingClass . '"';
            if ($options['displayType'] == 'inline') {
                $class = ' class="' . $this->fadingClass . '"';
                $parentInline = true;
            }

            //determine non-elements and reduce them from the children total to determine the right span sizes
            $reduce = 0;
            $parentFullChildrenLength = 0;

            if ($parentFull != null && isset($parentFull['children'])) {
                $this->assertQuickModeTreeNode($parentFull);
                $siblings = is_array($parentFull['children']) ? $parentFull['children'] : [];
                $parentFullChildrenLength = count($siblings);
                foreach ($siblings as $child) {
                    $childProperties = is_array($child) && is_array($child['properties'] ?? null)
                        ? $child['properties']
                        : null;
                    $childType = $childProperties['type'] ?? null;
                    if (
                        $childProperties === null
                        || (isset($childProperties['bfType']) && $childProperties['bfType'] == 'bfHidden')
                        || ($childType != 'element' && $childType != 'section')
                    ) {
                        $reduce++;
                    }
                    //if(isset($child['properties']) && isset($child['properties']['off']) && $child['properties']['off'] && $child['properties']['type'] == 'section'){
                    //    $reduce++;
                    //}
                }
            }

            $span = '';
            if (($parentFullChildrenLength - $reduce) > 0 && $parentInline) {
                switch (12 / ($parentFullChildrenLength - $reduce)) {
                    case 6:
                        $span = ' ' . $this->bsClass('span6');
                        break;
                    case 4:
                        $span = ' ' . $this->bsClass('span4');
                        break;
                    case 3:
                        $span = ' ' . $this->bsClass('span3');
                        break;
                    case 2.4:
                        $span = ' ' . $this->bsClass('span2');
                        break;
                    case 2:
                        $span = ' ' . $this->bsClass('span2');
                        break;
                }
            }

            // Sofort was discontinued by Klarna and removed: an element still
            // stored in a form renders nothing until the form is saved again.
            if (($mdata['bfType'] ?? '') === 'bfSofortueberweisung') {
                return;
            }

            if ($mdata['type'] == 'page') {
                $parentPage = $mdata;
                if ($parentPage['pageNumber'] > 1) {
                    echo '</div><!-- bfPage end -->' . "\n"; // closing previous pages
                }

                $display = '';

                if ($parentPage['pageNumber'] > 1) {
                    $display = ' style="pointer-events:none;opacity:0.4"';
                }

                $thankYouPage = QuickModeThankYouPage::number($this->pageRoutingTree());
                $submitted = $this->p->app->getInput()->getInt('ff_form_submitted', 0) === 1;
                if ($thankYouPage === Cast::int($parentPage['pageNumber'])) {
                    $display = $submitted ? '' : ' style="display:none;"';
                } elseif ($submitted && $thankYouPage !== null) {
                    $display = ' style="display:none;"';
                } elseif ((int) $this->p->page >= $parentPage['pageNumber']) {
                    $display = ' style="pointer-events:auto;opacity:1.0"';
                } else {
                    $display = ' style="pointer-events:none;opacity:0.4"';
                }

                echo '<div id="bfPage' . Cast::string($parentPage['pageNumber']) . '" class="bfPage bfQuickModeOnePage"' . Cast::string($display) . '>' . "\n"; // opening current page

                /* translatables */
                if (isset($mdata['pageIntro_translation' . $this->language_tag]) && $mdata['pageIntro_translation' . $this->language_tag] != '') {
                    $mdata['pageIntro'] = $mdata['pageIntro_translation' . $this->language_tag];
                }
                /* translatables end */

                if (trim(Cast::string($mdata['pageIntro'])) != '') {
                    echo '<div class="' . (isset($this->rootMdata['themebootstrapUseHeroUnit']) && $this->rootMdata['themebootstrapUseHeroUnit'] ? $this->bsClass('hero-unit') : '') . $this->fadingClass . '">' . "\n";

                    $regex = '/{loadposition\s+(.*?)}/i';
                    $introtext = Cast::string($mdata['pageIntro']);

                    preg_match_all($regex, Cast::string($introtext), $matches, PREG_SET_ORDER);

                    $document = $this->p->app->getDocument() ?? throw new \RuntimeException('The document is not available.');
                    $renderer = $document->loadRenderer('modules');
                    $options = array('style' => 'xhtml');

                    foreach ($matches as $match) {
                        $matcheslist = explode(',', $match[1]);
                        $position = trim($matcheslist[0]);
                        $output = $renderer->render($position, $options, null);
                        $introtext = Cast::string(
                            preg_replace("|$match[0]|", addcslashes($output, '\\'), $introtext, 1)
                        );
                    }

                    echo Cast::string($introtext) . "\n";

                    echo '</div>' . "\n";
                }

                if (!$this->useErrorAlerts) {
                    echo QuickModeErrorMessageMarkupBuilder::build(
                        $this->bsClass('alert'),
                        $this->bsClass('alert-error'),
                        Text::_('COM_BREEZINGFORMSNG_QM_ERROR_FIELD_TITLE_SINGULAR'),
                        Text::_('COM_BREEZINGFORMSNG_QM_ERROR_FIELD_TITLE_PLURAL'),
                        "\n"
                    );
                }
            } elseif ($mdata['type'] == 'section') {
                if (isset($dataObject['properties']['name']) && isset($mdata['off']) && $mdata['off']) {
                    echo $this->quickModeDeactivationScriptBuilder()->section(
                        Cast::string($dataObject['properties']['name'])
                    );
                }

                /* translatables */
                if (isset($mdata['title_translation' . $this->language_tag]) && $mdata['title_translation' . $this->language_tag] != '') {
                    $mdata['title'] = $mdata['title_translation' . $this->language_tag];
                }
                /* translatables end */

                $normal = false;

                if ($mdata['bfType'] == 'section') {
                    echo '<fieldset' . (Cast::string(isset($mdata['off']) && $mdata['off'] ? ' style="display:none" ' : '')) . '' . (Cast::string(isset($mdata['off']) && $mdata['off'] ? '' : ' class="' . Cast::string($span) . ' ' . Cast::string($this->fadingClass) . '"')) . (Cast::string(isset($dataObject['properties']['name']) && $dataObject['properties']['name'] != "" ? ' id="' . Cast::string($dataObject['properties']['name']) . '"' : '')) . '>' . "\n";

                    if (trim(Cast::string($mdata['title'])) != '') {
                        echo '<legend>' . htmlentities(trim(Cast::string($mdata['title'])), ENT_QUOTES, 'UTF-8') . '</legend>' . "\n";
                    }

                    echo '<div>';
                } elseif ($mdata['bfType'] == 'normal') {
                    if (isset($dataObject['properties']['name']) && $dataObject['properties']['name'] != '') {
                        $normal = true;

                        echo '<section ' . (Cast::string(isset($mdata['off']) && $mdata['off'] ? 'style="display:none" ' : ' class="' . Cast::string($span) . ' ' . Cast::string($this->fadingClass) . '"')) . (Cast::string(isset($dataObject['properties']['name']) && $dataObject['properties']['name'] != "" ? ' id="' . Cast::string($dataObject['properties']['name']) . '"' : '')) . '>' . "\n";
                        echo '<div>';
                    }
                }

                /* translatables */
                if (isset($mdata['description_translation' . $this->language_tag]) && $mdata['description_translation' . $this->language_tag] != '') {
                    $mdata['description'] = $mdata['description_translation' . $this->language_tag];
                }
                /* translatables end */

                if (trim(Cast::string($mdata['description'])) != '') {
                    echo '<div class="bfSectionDescription mb-2' . (isset($this->rootMdata['themebootstrapUseWell']) && $this->rootMdata['themebootstrapUseWell'] ? ' ' . $this->bsClass('well') . ' ' . $this->bsClass('well-small') . '' : '') . '">' . "\n";

                    $regex = '/{loadposition\s+(.*?)}/i';
                    $introtext = Cast::string($mdata['description']);

                    preg_match_all($regex, Cast::string($introtext), $matches, PREG_SET_ORDER);

                    if ($matches) {
                        $document = $this->p->app->getDocument() ?? throw new \RuntimeException('The document is not available.');
                        $renderer = $document->loadRenderer('modules');
                        $options = array('style' => 'xhtml');

                        foreach ($matches as $match) {
                            $matcheslist = explode(',', $match[1]);
                            $position = trim($matcheslist[0]);
                            $output = $renderer->render($position, $options, null);
                            $introtext = Cast::string(
                                preg_replace("|$match[0]|", addcslashes($output, '\\'), $introtext, 1)
                            );
                        }
                    }

                    echo Cast::string($introtext) . "\n";
                    echo '</div>' . "\n";
                }
            } elseif ($mdata['type'] == 'element') {
                $onclick = '';
                if (isset($mdata['actionClick']) && $mdata['actionClick'] == 1) {
                    $onclick = 'onclick="' . Cast::string($mdata['actionFunctionName']) . '(this,\'click\');" ';
                }

                $onblur = '';
                if (isset($mdata['actionBlur']) && $mdata['actionBlur'] == 1) {
                    $onblur = 'onblur="' . Cast::string($mdata['actionFunctionName']) . '(this,\'blur\');" ';
                }

                $onchange = '';
                if (isset($mdata['actionChange']) && $mdata['actionChange'] == 1) {
                    $onchange = 'onchange="' . Cast::string($mdata['actionFunctionName']) . '(this,\'change\');" ';
                }

                $onfocus = '';
                if (isset($mdata['actionFocus']) && $mdata['actionFocus'] == 1) {
                    $onfocus = 'onfocus="' . Cast::string($mdata['actionFunctionName']) . '(this,\'focus\');" ';
                }

                $onselect = '';
                if (isset($mdata['actionSelect']) && $mdata['actionSelect'] == 1) {
                    $onselect = 'onselect="' . Cast::string($mdata['actionFunctionName']) . '(this,\'select\');" ';
                }

                if ($mdata['bfType'] != 'bfHidden') {
                    echo '<div ' . (Cast::string(isset($mdata['off']) && $mdata['off'] ? 'style="display:none" ' : '')) . 'class="bfElemWrap ' . Cast::string($this->bsClass('control-group')) . '' . Cast::string($span) . (Cast::string(isset($mdata['off']) && $mdata['off'] ? '' : $this->fadingClass)) . '" id="bfElemWrap' . Cast::string($mdata['dbId']) . '">' . "\n";
                }

                $label = '';
                if (!$mdata['hideLabel']) {
                    $badge = '';

                    if (isset($mdata['theme'])) {
                        $badge = str_replace('invisible_', '', trim(Cast::string($mdata['theme'])));
                    }

                    if (!($mdata['bfType'] == 'bfReCaptcha' && isset($mdata['invisibleCaptcha']) && $mdata['invisibleCaptcha'] && $badge != 'inline')) {
                        $maxlengthCounter = '';
                        if ($mdata['bfType'] == 'bfTextarea' && isset($mdata['maxlength']) && $mdata['maxlength'] > 0 && isset($mdata['showMaxlengthCounter']) && $mdata['showMaxlengthCounter']) {
                            $maxlengthCounter = $this->quickModeMaxLengthCounterBuilder()->build(Cast::int($mdata['dbId']), Cast::int($mdata['maxlength']), Text::_('COM_BREEZINGFORMSNG_CHARS_LEFT'));
                        }

                        /* translatables */
                        if (isset($mdata['label_translation' . $this->language_tag]) && $mdata['label_translation' . $this->language_tag] != '') {
                            $mdata['label'] = $mdata['label_translation' . $this->language_tag];
                        }
                        if (isset($mdata['hint_translation' . $this->language_tag]) && $mdata['hint_translation' . $this->language_tag] != '') {
                            $mdata['hint'] = $mdata['hint_translation' . $this->language_tag];
                        }
                        /* translatables end */

                        $tipOpen = '';
                        $tipClose = '';
                        $labelText = trim(Cast::string($mdata['label'])) . str_replace("***", "\"", $maxlengthCounter);
                        if (trim(Cast::string($mdata['hint'])) != '') {
                            if (isset($this->rootMdata['joomlaHint']) && $this->rootMdata['joomlaHint']) {
                                HTMLHelper::_('bootstrap.tooltip', '.hasTooltip');
                                $content = trim(Cast::string($mdata['hint']));
                                $tipOpen = '<span title="' . htmlspecialchars(trim(Cast::string($mdata['label'])), ENT_QUOTES, 'UTF-8') . '::' . str_replace(
                                    array(
                                        "\n",
                                        "\r"
                                    ),
                                    array(
                                        "",
                                        ""
                                    ),
                                    htmlentities($content, ENT_QUOTES, 'UTF-8')
                                ) . '" class="editlinktip hasTooltip">';
                                $tipClose = '</span>';
                            } else {
                                $content = $this->quickModeHintContentResolver()->resolve(
                                    Cast::string($mdata['hint']),
                                    false
                                );
                                $tipOpen = '<span class="hasTooltip" title="' . HTMLHelper::tooltipText($content) . '">';
                                $tipClose = '</span>';
                            }
                        }

                        if ($tipOpen) {
                            $tipOpen = $tipOpen . '<i class="' . $this->bsClass('icon-question-sign') . '">&nbsp;</i> ';
                        }

                        $for = '';
                        if (
                            $mdata['bfType'] == 'bfTextfield' ||
                            $mdata['bfType'] == 'bfTextarea' ||
                            $mdata['bfType'] == 'bfCheckbox' ||
                            $mdata['bfType'] == 'bfNumberInput' ||
                            $mdata['bfType'] == 'bfCalendar' ||
                            $mdata['bfType'] == 'bfCalendarResponsive' ||
                            $mdata['bfType'] == 'bfSelect' ||
                            ($mdata['bfType'] == 'bfFile' && ((!isset($mdata['flashUploader']) && !isset($mdata['html5'])) || (isset($mdata['flashUploader']) && !$mdata['flashUploader']) && (isset($mdata['html5']) && !$mdata['html5'])))
                        ) {
                            $for = 'for="ff_elem' . Cast::string($mdata['dbId']) . '"';
                        }

                        if ($mdata['bfType'] == 'bfCaptcha') {
                            $for = 'for="bfCaptchaEntry"';
                        } elseif ($mdata['bfType'] == 'bfReCaptcha') {
                            $for = 'for="recaptcha_response_field"';
                        }
                        $required = '';
                        if ($mdata['required']) {
                            $required = ' ' . $this->quickModeRequiredMarkupBuilder()->marker('<i class="' . $this->bsClass('icon-asterisk') . '" aria-hidden="true"></i>');
                        }
                        $labelTag = in_array($mdata['bfType'], ['bfRadioGroup', 'bfCheckboxGroup'], true) ? 'legend' : 'label';
                        $label = '<' . Cast::string($labelTag) . ' class="' . Cast::string($this->bsClass('control-label')) . '' . (Cast::string(isset($this->rootMdata['themebootstrapLabelTop']) && $this->rootMdata['themebootstrapLabelTop'] ? ' bfLabelBlock' : '')) . '" id="bfLabel' . Cast::string($mdata['dbId']) . '" ' . Cast::string($for) . '>' . Cast::string($tipOpen) . str_replace("***", "\"", $labelText) . Cast::string($tipClose) . Cast::string($required) . '</' . Cast::string($labelTag) . '>' . "\n";
                    }
                }

                $readonly = '';
                if (isset($mdata['readonly']) && $mdata['readonly']) {
                    $readonly = 'readonly="readonly" ';
                }

                $tabIndex = '';
                if ($mdata['tabIndex'] != -1 && is_numeric($mdata['tabIndex'])) {
                    $tabIndex = 'tabindex="' . intval($mdata['tabIndex']) . '" ';
                }
                $tabIndex .= $this->quickModeRequiredMarkupBuilder()->ariaRequiredAttribute(Cast::string($mdata['bfType']), !empty($mdata['required']));

                /* translatables */
                if (isset($mdata['value_translation' . $this->language_tag]) && $mdata['value_translation' . $this->language_tag] != '') {
                    $mdata['value'] = $mdata['value_translation' . $this->language_tag];
                }

                $mdata = QuickModeSubmittedValueHydrator::hydrate($this->p, $mdata, $this->language_tag);

                if (WidgetFieldBuilder::hasWidget($mdata)) {
                    WidgetAssets::register($this->p->app);
                    $mdata = WidgetAssets::withRobotChallenge($this->p->app, $mdata);
                }

                switch ($mdata['bfType']) {
                    case 'bfTextfield':
                        $this->renderBootstrapStyleTextfieldField($mdata, $label, $tabIndex, $onclick, $onblur, $onchange, $onfocus, $onselect, $readonly);
                        break;

                    case 'bfTextarea':
                        $width = '';
                        if ($mdata['width'] != '') {
                            $width = 'width:' . htmlentities(strip_tags(Cast::string($mdata['width']))) . ' !important; min-width:' . htmlentities(strip_tags(Cast::string($mdata['width']))) . ' !important;';
                        }
                        $height = '';
                        if ($mdata['height'] != '') {
                            $height = 'height:' . htmlentities(strip_tags(Cast::string($mdata['height']))) . ';';
                        }
                        $size = '';
                        if ($height != '' || $width != '') {
                            $size = 'style="' . $width . $height . '" ';
                        }
                        $icon = '';
                        if ($this->rootMdata['themebootstrapThemeEngine'] == 'bootstrap' && $this->rootMdata['themebootstrap'] == 'Azure') {
                            if (!isset($mdata['icon']) || $mdata['icon'] == '') {
                                $icon = '<i class="fa-solid fa-pencil iconf--fumi" aria-hidden="true"></i>';
                            } else {
                                $icon = '<i class="fa-solid ' . htmlentities(Cast::string($mdata['icon']), ENT_QUOTES, 'UTF-8') . ' iconf--fumi" aria-hidden="true"></i>';
                            }
                        }

                        $onkeyup = '';
                        if (isset($mdata['maxlength']) && $mdata['maxlength'] > 0) {
                            $onkeyup = 'onkeyup="bfCheckMaxlength(' . intval(Cast::int($mdata['dbId'])) . ', ' . intval(Cast::int($mdata['maxlength'])) . ', ' . (isset($mdata['showMaxlengthCounter']) && $mdata['showMaxlengthCounter'] ? 'true' : 'false') . ')" ';
                        }

                        /* translatables */
                        if (isset($mdata['placeholder_translation' . $this->language_tag]) && $mdata['placeholder_translation' . $this->language_tag] != '') {
                            $mdata['placeholder'] = $mdata['placeholder_translation' . $this->language_tag];
                        }
                        if (isset($mdata['value_translation' . $this->language_tag]) && $mdata['value_translation' . $this->language_tag] != '') {
                            $mdata['value'] = $mdata['value_translation' . $this->language_tag];
                        }
                        /* translatables end */

                        echo '<div class="' . $this->bsClass('controls') . ' ' . $this->bsClass('form-inline') . '">';
                        echo '<div class="' . $this->bsClass('form-group') . '">';
                        echo $label;
                        echo $icon;
                        if (isset($mdata['is_html']) && $mdata['is_html']) {
                            echo '<div style="display: inline-block; vertical-align: top; width: ' . htmlspecialchars(strip_tags(Cast::string($mdata['width'])), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . ';">';
                            $editor = Editor::getInstance('tinymce');
                            $this->htmltextareas[] = 'ff_nm_' . Cast::string($mdata['bfName']) . '[]';
                            $this->htmltextareasDbIds[] = 'ff_elem' . Cast::string($mdata['dbId']);
                            echo $editor->display('ff_nm_' . Cast::string($mdata['bfName']) . '[]', htmlentities(trim(Cast::string($mdata['value'])), ENT_QUOTES, 'UTF-8'), strip_tags(Cast::string($mdata['width'])), strip_tags(Cast::string($mdata['height'])), 75, 20, true, 'ff_elem' . Cast::string($mdata['dbId']));
                            echo '</div>';
                            echo '<style type="text/css">.toggle-editor{display: none;}</style>';
                        } else {
                            echo $this->quickModeTextareaStrategy()->build(
                                $mdata,
                                $this->language_tag,
                                $this->bsClass('form-control') . ' ff_elem inputbox',
                                $tabIndex . $onclick . $onblur . $onchange . $onfocus . $onselect . $readonly,
                                ' ',
                                true
                            );
                        }
                        echo '</div>';
                        echo '</div>';
                        break;

                    case 'bfRadioGroup':
                        $this->renderBootstrapStyleRadioGroupField($mdata, $label, $tabIndex, $onclick, $onblur, $onchange, $onfocus, $onselect, $readonly, 'bfRadioGroupWrap');
                        break;

                    case 'bfCheckboxGroup':
                        $this->renderBootstrapStyleCheckboxGroupField($mdata, $label, $tabIndex, $onclick, $onblur, $onchange, $onfocus, $onselect, $readonly, 'bfCheckboxGroupWrap');
                        break;

                    case 'bfCheckbox':
                        $this->renderBootstrapStyleCheckboxField($mdata, $label, $tabIndex, $onclick, $onblur, $onchange, $onfocus, $onselect, $readonly);
                        break;

                    case 'bfSelect':
                        $this->renderBootstrapStyleSelectField($mdata, $label, $tabIndex, $onclick, $onblur, $onchange, $onfocus, $onselect, $readonly);
                        break;

                    case 'bfFile':
                        echo '<div class="' . $this->bsClass('controls') . ' ' . $this->bsClass('form-inline') . '">';
                        echo '<div class="' . $this->bsClass('form-group') . ' ' . $this->bsClass('other-form-group') . '">';
                        echo $label;
                        echo '<span class="' . $this->bsClass('nonform-control') . '">';
                        //if( ( isset( $mdata['flashUploader'] ) && $mdata['flashUploader'] ) || ( isset( $mdata['html5'] ) && $mdata['html5'] ) ){

                        echo '<input type="hidden" id="flashUpload' . htmlspecialchars(Cast::string($mdata['bfName']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '" name="flashUpload' . htmlspecialchars(Cast::string($mdata['bfName']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '" value="bfFlashFileQueue' . Cast::int($mdata['dbId']) . '"/>' . "\n";
                        $this->hasFlashUpload = true;
                        $uploadOptions = $this->quickModeUploadOptionsBuilder()->build($mdata);
                        echo "
                                                        <span id=\"bfUploadContainer" . Cast::string($mdata['dbId']) . "\">
                                                            <button type=\"button\" class=\"" . Cast::string($this->bsClass('btn')) . " " . Cast::string($this->bsClass('btn-primary')) . " bfUploadButton button\" id=\"bfPickFiles" . Cast::string($mdata['dbId']) . "\"><i class=\"" . Cast::string($this->bsClass('icon-upload')) . "\"></i></button>
							</span>
                                                        <span id=\"bfUploader" . Cast::string($mdata['bfName']) . "\"></span>
                                                        <div class=\"bfFlashFileQueueClass\" id=\"bfFlashFileQueue" . Cast::string($mdata['dbId']) . "\"></div>
"
                            . Cast::string((new QuickModeUploadScriptBuilder())->build(
                                (int) $this->p->form,
                                Cast::string($mdata['bfName']),
                                Cast::int($mdata['dbId']),
                                $this->flashUploadTicket,
                                Route::link('site', 'index.php?option=com_breezingformsng&view=form', false),
                                $this->cancelImagePath,
                                $uploadOptions,
                                false,
                                $this->quickModeUploadMessages()
                            ));
                        echo QuickModeFileInputBuilder::build(
                            $tabIndex . $onclick . $onblur . $onchange . $onfocus . $onselect . $readonly,
                            'hidden',
                            Cast::string($mdata['bfName']),
                            Cast::int($mdata['dbId']),
                            WidgetFieldBuilder::fileAttributes($mdata)
                        );
                        //}else{
                        //    echo '<input class="ff_elem" '.$tabIndex.$onclick.$onblur.$onchange.$onfocus.$onselect.$readonly.'type="file" name="ff_nm_'.$mdata['bfName'].'[]" id="ff_elem'.$mdata['dbId'].'"/>'."\n";
                        //}
                        if ($mdata['attachToAdminMail']) {
                            echo '<input type="hidden" name="attachToAdminMail[' . htmlspecialchars(Cast::string($mdata['bfName']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . ']" value="true"/>' . "\n";
                        }
                        if ($mdata['attachToUserMail']) {
                            echo '<input type="hidden" name="attachToUserMail[' . htmlspecialchars(Cast::string($mdata['bfName']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . ']" value="true"/>' . "\n";
                        }
                        echo '</span>';
                        echo '</div>';
                        echo '</div>';
                        break;

                    case 'bfSubmitButton':
                        $this->renderBootstrapStyleSubmitButtonField($mdata, $label, $tabIndex, $onblur, $onchange, $onfocus, $onselect, $readonly);
                        break;

                    case 'bfHidden':
                        $this->renderHiddenField($mdata);
                        break;

                    case 'bfSeparator':
                        QuickModeSeparatorBuilder::registerStyle($this->p->app);
                        echo QuickModeSeparatorBuilder::build($mdata, $this->language_tag);
                        break;

                    case 'bfSummarize':
                        $this->renderBootstrapStyleSummarizeField($mdata, $label);
                        break;

                    case 'bfReCaptcha':
                        echo '<div class="' . $this->bsClass('controls') . ' ' . $this->bsClass('form-inline') . '' . (isset($mdata['pubkey']) && $mdata['pubkey'] ? '' : ' ' . $this->bsClass('well') . ' ' . $this->bsClass('well-small') . '') . '">';
                        echo '<div class="' . $this->bsClass('form-group') . ' ' . $this->bsClass('other-form-group') . '">';
                        echo $label;
                        echo '<span class="' . $this->bsClass('nonform-control') . '">';
                        echo $this->quickModeReCaptchaFieldBuilder()->build(
                            $mdata,
                            $this->p->app,
                            $this->hasFlashUpload,
                            false,
                            true,
                            $this->bsClass('control-group'),
                            $this->bsClass('controls'),
                            false,
                            'bf_validate_submit'
                        );

                        echo '</span>';
                        echo '</div>';
                        echo '</div>';

                        break;

                    case 'bfNumberInput':
                        $this->renderBootstrapStyleNumberInputField($mdata, $label, $tabIndex, $onclick, $onblur, $onchange, $onfocus, $onselect, $readonly);
                        break;

                    case 'bfCaptcha':
                        echo '<div class="' . $this->bsClass('controls') . ' ' . $this->bsClass('form-inline') . '">';
                        echo '<div class="' . $this->bsClass('form-group') . ' ' . $this->bsClass('other-form-group') . '">';
                        echo $label;
                        echo '<span class="' . $this->bsClass('nonform-control') . '">';

                        $captcha_url = $this->quickModeCaptchaUrlBuilder()->build(
                            Uri::root(true),
                            $this->p->app->isClient('administrator')
                        );

                        echo '<div style="display: inline-block;">';

                        echo $this->quickModeCaptchaMarkupBuilder()->buildImage(
                            isset($mdata['width']) && intval(Cast::int($mdata['width'])) > 0 ? ' style="width: ' . intval(Cast::int($mdata['width'])) . 'px;max-width: 100% !important;height: auto;"' : 'style="width: 230px;max-width: 100% !important;height: auto;"',
                            'ff_capimgValue',
                            'ff_capimg ' . $this->bsClass('img-thumbnail'),
                            $captcha_url,
                            '',
                            Text::_('COM_BREEZINGFORMSNG_CAPTCHA_IMAGE_ALT')
                        );
                        echo '<div style="height: 10px;"></div>';
                        echo '<div class="' . $this->bsClass('input-append') . '">';
                        echo $this->quickModeCaptchaMarkupBuilder()->buildResponseInput(
                            isset($mdata['width']) && intval(Cast::int($mdata['width'])) > 0 ? ' style="width:' . (intval(Cast::int($mdata['width'])) - 45) . 'px !important;min-width:' . (intval(Cast::int($mdata['width'])) - 45) . 'px !important;max-width:' . (intval(Cast::int($mdata['width'])) - 45) . 'px !important;"' : '',
                            $this->bsClass('form-control') . ' ' . $this->bsClass('custom-form-control') . ' ff_elem bfCaptchaField',
                            '',
                            true
                        );
                        echo '<button type="button" class="ff_elem ' . $this->bsClass('btn') . ' ' . $this->bsClass('btn-primary') . ' button" aria-label="' . htmlspecialchars(Text::_('COM_BREEZINGFORMSNG_RC_REFRESH'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '" onclick="' . $this->quickModeCaptchaReloadScriptBuilder()->build($captcha_url) . '"><i class="' . $this->bsClass('icon-refresh') . '" aria-hidden="true"></i></button>' . "\n";
                        echo '</div>';
                        echo '</div>';

                        echo '</span>';
                        echo '</div>';
                        echo '</div>';

                        break;

                    case 'bfCalendar':
                        $this->renderBootstrapStyleCalendarField($mdata, $label);
                        break;

                    case 'bfCalendarResponsive':
                        $this->renderBootstrapStyleCalendarResponsiveField($mdata, $label);
                        break;

                    case 'bfSignature':
                        $this->renderBootstrapStyleSignatureField($mdata, $label);
                        break;

                    case 'bfStripe':
                        $this->renderBootstrapStyleStripeField($mdata, $label, $tabIndex, $onblur, $onchange, $onfocus, $onselect, $readonly);
                        break;

                    case 'bfPayPal':
                        $this->renderBootstrapStylePayPalField($mdata, $label, $tabIndex, $onblur, $onchange, $onfocus, $onselect, $readonly);
                        break;
                }

                if (isset($mdata['bfName']) && isset($mdata['off']) && $mdata['off']) {
                    echo $this->quickModeDeactivationScriptBuilder()->field(Cast::string($mdata['bfName']));
                }

                if ($mdata['bfType'] == 'bfFile') {
                    echo '<span id="ff_elem' . Cast::int($mdata['dbId']) . '_files"></span>';
                }

                if ($mdata['bfType'] != 'bfHidden') {
                    echo '</div>' . "\n";
                }
            }
        }

        /**
         * Paging and wrapping of inline element containers
         */
        if (isset($dataObject['properties']) && $dataObject['properties']['type'] == 'section' && $dataObject['properties']['displayType'] == 'inline') {
            echo '<div class="bfClearfix ' . $this->bsClass('row') . '">' . "\n";
        }

        if (isset($dataObject['children']) && count($dataObject['children']) != 0) {
            $childrenAmount = count($dataObject['children']);
            for ($i = 0; $i < $childrenAmount; $i++) {
                $child = $this->normalizedQuickModeProcessNode($dataObject['children'][$i]);
                $this->process($child, $mdata, $parentPage, $i, $childrenAmount, $dataObject);
            }
        }

        if (isset($dataObject['properties']) && $dataObject['properties']['type'] == 'section' && $dataObject['properties']['displayType'] == 'inline') {
            echo '</div>' . "\n";
        }

        if (isset($dataObject['properties']) && $dataObject['properties']['type'] == 'section' && $dataObject['properties']['bfType'] == 'section') {
            echo '</div>'; // row-fluid
            echo '</fieldset>' . "\n";
        } elseif (isset($dataObject['properties']) && $dataObject['properties']['type'] == 'section' && $dataObject['properties']['bfType'] == 'normal') {
            if (isset($dataObject['properties']['name']) && $dataObject['properties']['name'] != '') {
                echo '</div>'; // row-fluid
                echo '</section>' . "\n";
            }
        } elseif (isset($dataObject['properties']) && $dataObject['properties']['type'] == 'page') {
            $pageTree = $this->pageRoutingTree();
            $pageNumber = Cast::int($dataObject['properties']['pageNumber']);
            $isThankYouPage = $pageNumber === QuickModeThankYouPage::number($pageTree);
            $previousPage = QuickModeThankYouPage::previous($pageTree, $pageNumber);
            $nextPage = QuickModeThankYouPage::next($pageTree, $pageNumber);

            if (!$isThankYouPage) {
                echo '<div class="bfClearfix ' . $this->bsClass('row') . '"></div>';
                echo '<div class="' . $this->bsClass('form-actions') . '">';
                echo '<div class="' . $this->bsClass('form-actions-buttons') . '">';

                //
                /*
                  if($this->rootMdata['pagingInclude'] && $previousPage !== null){

                  if(isset($this->rootMdata['pagingPrevLabel_translation'.$this->language_tag]) && $this->rootMdata['pagingPrevLabel_translation'.$this->language_tag] != ''){
                  $this->rootMdata['pagingPrevLabel'] = $this->rootMdata['pagingPrevLabel_translation'.$this->language_tag];
                  }

                  echo '<button type="button" class="bfPrevButton ' . $this->bsClass('btn') . ' ' . $this->bsClass('btn-primary') . ' ' . $this->bsClass('float-start') . ' button' . $this->fadingClass . '" type="submit" onclick="bf_validate_prevpage(' . ($dataObject['properties']['pageNumber'] - 1) . ');populateSummarizers();if(typeof bfRefreshAll != \'undefined\'){bfRefreshAll();}" value="' . htmlentities(trim($this->rootMdata['pagingPrevLabel']), ENT_QUOTES, 'UTF-8') . '"><span>' . htmlentities(trim($this->rootMdata['pagingPrevLabel']), ENT_QUOTES, 'UTF-8') . '</span></button>' . "\n";
                  } */

                if ($this->rootMdata['pagingInclude'] && $nextPage !== null) {
                    /* translatables */
                    if (isset($this->rootMdata['pagingNextLabel_translation' . $this->language_tag]) && $this->rootMdata['pagingNextLabel_translation' . $this->language_tag] != '') {
                        $this->rootMdata['pagingNextLabel'] = $this->rootMdata['pagingNextLabel_translation' . $this->language_tag];
                    }
                    /* translatables end */
                    echo '<button type="button" class="bfNextButton ' . $this->bsClass('btn') . ' ' . $this->bsClass('btn-primary') . ' ' . $this->bsClass('float-end') . ' button' . $this->fadingClass . '" type="submit" onclick="' . $this->quickModePagingActionBuilder()->onePageNext($pageNumber, $nextPage) . '" value="' . htmlentities(trim(Cast::string($this->rootMdata['pagingNextLabel'])), ENT_QUOTES, 'UTF-8') . '"><span>' . htmlentities(trim(Cast::string($this->rootMdata['pagingNextLabel'])), ENT_QUOTES, 'UTF-8') . '</span></button>' . "\n";
                }

                $callSubmit = $this->quickModeSubmitActionBuilder()->build(true, $this->hasFlashUpload);
                if ($this->rootMdata['submitInclude'] && $nextPage === null) {
                    /* translatables */
                    if (isset($this->rootMdata['submitLabel_translation' . $this->language_tag]) && $this->rootMdata['submitLabel_translation' . $this->language_tag] != '') {
                        $this->rootMdata['submitLabel'] = $this->rootMdata['submitLabel_translation' . $this->language_tag];
                    }
                    /* translatables end */
                    echo '<button type="button" id="bfSubmitButton" class="bfSubmitButton ' . $this->bsClass('btn') . ' ' . $this->bsClass('btn-primary') . ' ' . $this->bsClass('float-end') . ' button' . $this->fadingClass . '" onclick="this.disabled=true;if(typeof bf_htmltextareainit != \'undefined\'){ bf_htmltextareainit() }if(document.getElementById(\'bfPaymentMethod\')){document.getElementById(\'bfPaymentMethod\').value=\'\';};' . $callSubmit . ';" value="' . htmlentities(trim(Cast::string($this->rootMdata['submitLabel'])), ENT_QUOTES, 'UTF-8') . '"><span>' . htmlentities(trim(Cast::string($this->rootMdata['submitLabel'])), ENT_QUOTES, 'UTF-8') . '</span></button>' . "\n";
                }

                if ($this->rootMdata['cancelInclude'] && $nextPage === null) {
                    /* translatables */
                    if (isset($this->rootMdata['cancelLabel_translation' . $this->language_tag]) && $this->rootMdata['cancelLabel_translation' . $this->language_tag] != '') {
                        $this->rootMdata['cancelLabel'] = $this->rootMdata['cancelLabel_translation' . $this->language_tag];
                    }
                    /* translatables end */
                    echo '<button class="bfCancelButton ' . $this->bsClass('btn') . ' ' . $this->bsClass('btn-secondary') . ' button' . $this->fadingClass . '" type="button" onclick="' . $this->quickModePagingActionBuilder()->cancel() . '"  value="' . htmlentities(trim(Cast::string($this->rootMdata['cancelLabel'])), ENT_QUOTES, 'UTF-8') . '"><span>' . htmlentities(trim(Cast::string($this->rootMdata['cancelLabel'])), ENT_QUOTES, 'UTF-8') . '</span></button>' . "\n";
                }

                echo '</div>';
                echo '</div>';
            }
        }
    }

    /**
     * @param mixed $dataObject
     * @return QuickModeProcessNode
     */
    private function normalizedQuickModeProcessNode(mixed $dataObject): array
    {
        $this->assertQuickModeProcessNode($dataObject);
        if (!array_key_exists('children', $dataObject)) {
            $dataObject['children'] = [];
        }

        return $dataObject;
    }

    /** @return void */
    public function render()
    {

        if (isset($this->rootMdata['themebootstrapUseProgress']) && $this->rootMdata['themebootstrapUseProgress']) {
            echo QuickModeProgressMarkupBuilder::build(
                $this->bsClass('progress'),
                $this->bsClass('bar'),
                QuickModeThankYouPage::number($this->pageRoutingTree()) !== null,
                QuickModeThankYouPage::inputPages($this->pageRoutingTree())
            );
        }

        $dataObject = $this->dataObject;
        $this->process($dataObject);
        echo '</div>' . "\n"; // closing last page

        $this->headers();

        if ($this->hasResponsiveDatePicker) {
            RuntimeAssetLoader::script($this->p->app, Uri::root(true) . '/components/com_breezingformsng/libraries/jquery/pickadate/picker.js');
            RuntimeAssetLoader::script($this->p->app, Uri::root(true) . '/components/com_breezingformsng/libraries/jquery/pickadate/picker.date.js');

            $language = $this->p->app->getLanguage() ?? throw new \RuntimeException('The language is not loaded.');
            $lang = $language->getTag();
            $lang = explode('-', $lang);
            $lang = strtolower($lang[0]);
            if (file_exists(JPATH_SITE . '/components/com_breezingformsng/libraries/jquery/pickadate/translations/' . $lang . '.js')) {
                RuntimeAssetLoader::script($this->p->app, Uri::root(true) . '/components/com_breezingformsng/libraries/jquery/pickadate/translations/' . $lang . '.js');
            }

            RuntimeAssetLoader::style($this->p->app, Uri::root(true) . '/components/com_breezingformsng/libraries/jquery/pickadate/themes/default.css');
            RuntimeAssetLoader::style($this->p->app, Uri::root(true) . '/components/com_breezingformsng/libraries/jquery/pickadate/themes/default.date.css');
        }

        // we gonna add a blank to each textarea, since the value is transferred upon submit
        // requires a different mandatory validation than ff_valuenotempty
        $area_count = count($this->htmltextareas);
        if ($area_count) {
            $editor = Editor::getInstance('tinymce');
            RuntimeAssetLoader::script(
                $this->p->app,
                Uri::root(true) . '/media/com_breezingformsng/js/site/quickmode-html-textareas.js'
            );
            for ($i = 0; $i < $area_count; $i++) {
                $htmltextarea = $this->htmltextareas[$i];
                $dbId = $this->htmltextareasDbIds[$i];
                echo $this->quickModeHtmlTextareaScriptBuilder()->build(
                    $htmltextarea,
                    $this->getEditorContent($dbId)
                );
            }
        }

        if ($this->hasFlashUpload) {
            $tickets = (array) $this->p->app->getSession()->get('bfFlashUploadTickets', array());
            $tickets[$this->flashUploadTicket] = array(); // stores file info for later processing
            $this->p->app->getSession()->set('bfFlashUploadTickets', $tickets);
            echo '<input type="hidden" name="bfFlashUploadTicket" value="' . $this->flashUploadTicket . '"/>' . "\n";
            RuntimeAssetLoader::script($this->p->app, Uri::root(true) . '/components/com_breezingformsng/libraries/jquery/center.js');
            RuntimeAssetLoader::script($this->p->app, Uri::root(true) . '/media/com_breezingformsng/js/site/quickmode-flash-upload-onepage.js');
            echo "<div style=\"visibility:hidden;\" id=\"bfFileQueue\"></div>";
            echo "<div style=\"visibility:hidden;display:none;\" id=\"bfSubmitMessage\">" . Text::_('COM_BREEZINGFORMSNG_SUBMIT_MESSAGE') . "</div>";
        }
        echo '<noscript>' . Text::_('COM_BREEZINGFORMSNG_JAVASCRIPT_REQUIRED') . '</noscript>' . "\n";
        RuntimeAssetLoader::script($this->p->app, Uri::root(true) . '/media/com_breezingformsng/js/site/quickmode-onepage-switchpage.js');
        if (QuickModeThankYouPage::number($this->pageRoutingTree()) !== null) {
            echo '
                        <div class="remodal" data-remodal-id="modal">
                        <button data-remodal-action="close" class="remodal-close"></button>
                        <p id="remodal-thankyou-msg"></p>
                        <br>
                        <button data-remodal-action="confirm" class="' . $this->bsClass('btn') . ' ' . $this->bsClass('btn-primary') . '">' . Text::_('COM_BREEZINGFORMSNG_OK') . '</button>
                      </div>
                      <script type="text/javascript">
                      <!--
                      JQuery(document).ready(function(){
                        JQuery(document).on("closing", ".remodal", function (e) {
                            bf_remodal_close();
                        });
                      });
                      //-->
                      </script>
                    ';
        }
        $document = $this->p->app->getDocument() ?? throw new \RuntimeException('The document is not available.');
        $document->getWebAssetManager()->addInlineScript('//-->');
    }

    /**
     * @param mixed $code
     * @return string
     */
    public function parseToggleFields($code)
    {
        /*
          example codes:

          turn on element bla if blub is on
          turn off section bla if blub is on
          turn on section bla if blub is off
          turn off element bla if blub is off

          if element opener is off set opener huhuu

          syntax:
          ACTION STATE TARGETCATEGORY TARGETNAME if SRCNAME is VALUE
         */

        return (new QuickModeToggleFieldsParser())->parse(Cast::string($code));
    }

    /**
     * @return array{choose: string, cancel: string, tooLarge: string, extension: string, failed: string}
     */
    private function quickModeUploadMessages(): array
    {
        return [
            'choose' => Text::_('COM_BREEZINGFORMSNG_CHOOSE_FILE'),
            'cancel' => Text::_('JCANCEL'),
            'tooLarge' => Text::_('COM_BREEZINGFORMSNG_UPLOAD_FILE_TOO_LARGE_DETAIL'),
            'extension' => Text::_('COM_BREEZINGFORMSNG_UPLOAD_EXTENSION_NOT_ALLOWED_DETAIL'),
            'failed' => Text::_('COM_BREEZINGFORMSNG_PROCESS_UPLOADFAILED'),
        ];
    }
}
