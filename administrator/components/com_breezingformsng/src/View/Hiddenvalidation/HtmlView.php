<?php

namespace Vcmb\Component\BreezingformsNG\Administrator\View\Hiddenvalidation;

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\Database\DatabaseInterface;
use Vcmb\Component\BreezingformsNG\Administrator\Service\HiddenValidationRepair;

final class HtmlView extends BaseHtmlView
{
    public array $items = [];
    public bool $hasBackup = false;

    public function display($tpl = null)
    {
        if (!Factory::getApplication()->getIdentity()->authorise('core.admin', 'com_breezingformsng')) {
            throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }
        $this->items = (new HiddenValidationRepair(Factory::getContainer()->get(DatabaseInterface::class)))->preview();
        Factory::getApplication()->getSession()->set(
            'bfng.hidden.validation.preview',
            hash('sha256', serialize($this->items))
        );
        $this->hasBackup = Factory::getApplication()->getSession()->get('bfng.hidden.validation.backup', '') !== '';
        parent::display($tpl);
    }
}
