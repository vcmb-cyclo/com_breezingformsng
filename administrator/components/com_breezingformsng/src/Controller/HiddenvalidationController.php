<?php

namespace Vcmb\Component\BreezingformsNG\Administrator\Controller;

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\Database\DatabaseInterface;
use Vcmb\Component\BreezingformsNG\Administrator\Service\HiddenValidationRepair;
use Vcmb\Component\BreezingformsNG\Administrator\Helper\Cast;

/** @psalm-suppress PropertyNotSetInConstructor Joomla initializes dispatch properties when executing a task. */
final class HiddenvalidationController extends BaseController
{
    /** @param array<array-key, mixed> $urlparams */
    #[\Override]
    public function display($cachable = false, $urlparams = []): static
    {
        $this->authorize();
        $this->input->set('view', 'hiddenvalidation');
        return parent::display($cachable, $urlparams);
    }

    public function clean(): void
    {
        $this->authorize();
        $this->checkToken();
        if (!$this->input->post->getBool('confirm')) {
            throw new \RuntimeException(Text::_('JINVALID_TOKEN'), 400);
        }
        $repair = new HiddenValidationRepair(Factory::getContainer()->get(DatabaseInterface::class));
        $session = Factory::getContainer()->get(\Joomla\Session\SessionInterface::class);
        $expected = $session->get('bfng.hidden.validation.preview', '');
        if ($expected === '' || !hash_equals(Cast::string($expected), hash('sha256', serialize($repair->preview())))) {
            throw new \RuntimeException(Text::_('JLIB_APPLICATION_ERROR_RECORD_LOAD'), 409);
        }
        $backup = $repair->clean((string) $this->app->get('log_path'), Cast::string($expected));
        $session->set('bfng.hidden.validation.backup', $backup);
        $this->app->enqueueMessage(Text::_('COM_BREEZINGFORMSNG_HIDDEN_VALIDATION_DONE'));
        if ($backup !== '') {
            $this->app->enqueueMessage(Text::sprintf('COM_BREEZINGFORMSNG_HIDDEN_VALIDATION_BACKUP', $backup));
        }
        $this->setRedirect('index.php?option=com_breezingformsng&task=hiddenvalidation.display');
    }

    public function restore(): void
    {
        $this->authorize();
        $this->checkToken();
        $session = Factory::getContainer()->get(\Joomla\Session\SessionInterface::class);
        $backup = Cast::string($session->get('bfng.hidden.validation.backup', ''));
        (new HiddenValidationRepair(Factory::getContainer()->get(DatabaseInterface::class)))
            ->restore((string) $this->app->get('log_path'), $backup);
        $session->set('bfng.hidden.validation.backup', '');
        $this->app->enqueueMessage(Text::_('COM_BREEZINGFORMSNG_HIDDEN_VALIDATION_RESTORED'));
        $this->setRedirect('index.php?option=com_breezingformsng&task=hiddenvalidation.display');
    }

    private function authorize(): void
    {
        if (!$this->app->getIdentity()?->authorise('core.admin', 'com_breezingformsng')) {
            throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }
    }
}
