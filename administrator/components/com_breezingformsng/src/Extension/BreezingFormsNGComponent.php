<?php
/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2024-2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Vcmb\Component\BreezingformsNG\Administrator\Extension;

\defined('_JEXEC') or die;

use Joomla\CMS\Categories\CategoryServiceInterface;
use Joomla\CMS\Categories\CategoryServiceTrait;
use Joomla\CMS\Component\Router\RouterServiceInterface;
use Joomla\CMS\Component\Router\RouterServiceTrait;
use Joomla\CMS\Extension\BootableExtensionInterface;
use Joomla\CMS\Extension\MVCComponent;
use Joomla\CMS\Factory;
use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Log\Log;
use Psr\Container\ContainerInterface;
use Vcmb\Component\BreezingformsNG\Site\Service\EngineDispatcher;

class BreezingFormsNGComponent extends MVCComponent implements
    RouterServiceInterface,
    BootableExtensionInterface,
    CategoryServiceInterface
{
    use CategoryServiceTrait;
    use RouterServiceTrait;

    private EngineDispatcher $engineDispatcher;

    #[\Override]
    public function boot(ContainerInterface $container): void
    {
        /** @var EngineDispatcher $engineDispatcher */
        $engineDispatcher = $container->get(EngineDispatcher::class);
        $this->engineDispatcher = $engineDispatcher;

        // Joomla renders the category lists outside the component's own views.
        $app = Factory::getApplication();
        if ($app instanceof AdministratorApplication) {
            $input = $app->getInput();
            if (
                $input->getCmd('option') === 'com_categories'
                && $input->getCmd('view', 'categories') === 'categories'
                && in_array($input->getCmd('extension'), ['com_breezingformsng', 'com_breezingformsng.pieces', 'com_breezingformsng.scripts'], true)
                && $app->getDocument() instanceof HtmlDocument
            ) {
                $app->getDocument()->getWebAssetManager()->registerAndUseStyle(
                    'com_breezingformsng.category-list',
                    'media/com_breezingformsng/css/admin/category-list.css',
                    ['version' => 'auto']
                );
            }
        }

        // Without a logger, the component's warnings and errors (payment
        // problems, refused submissions) would be dropped.
        Log::addLogger(
            ['text_file' => 'com_breezingformsng.php'],
            Log::ALL & ~Log::DEBUG,
            ['com_breezingformsng']
        );
    }

    /** Table the category manager counts the items of. */
    protected function getTableNameForSection(?string $section = null): string
    {
        return match ($section) {
            'scripts' => 'facileforms_scripts',
            'pieces' => 'facileforms_pieces',
            default => 'facileforms_forms',
        };
    }

    protected function getStateColumnForSection(?string $section = null): string
    {
        return 'published';
    }

    public function getEngineDispatcher(): EngineDispatcher
    {
        return $this->engineDispatcher;
    }
}
