<?php

namespace Vcmb\Component\BreezingformsNG\Administrator\View\Hiddenvalidation;

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\Database\DatabaseInterface;
use Vcmb\Component\BreezingformsNG\Administrator\Service\HiddenValidationRepair;

/** @psalm-suppress PropertyNotSetInConstructor Joomla assigns the document during dispatch. */
final class HtmlView extends BaseHtmlView
{
    /** @var list<array{form: array<string, mixed>, elements: list<array<string, mixed>>, names: list<string>}> */
    public array $items = [];
    public bool $hasBackup = false;

    #[\Override]
    public function display($tpl = null)
    {
        if (!Factory::getApplication()->getIdentity()?->authorise('core.admin', 'com_breezingformsng')) {
            throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }
        $this->items = (new HiddenValidationRepair(Factory::getContainer()->get(DatabaseInterface::class)))->preview();
        $session = Factory::getContainer()->get(\Joomla\Session\SessionInterface::class);
        $session->set(
            'bfng.hidden.validation.preview',
            hash('sha256', serialize($this->items))
        );
        $this->hasBackup = $session->get('bfng.hidden.validation.backup', '') !== '';
        parent::display($tpl);
    }
}
