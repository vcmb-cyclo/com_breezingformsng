<?php

/**
 * BreezingForms NG - A Joomla Forms Application
 *
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2024-2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 **/

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Site\Service\Runtime;

defined('_JEXEC') or die;

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Uri\Uri;

final class RuntimeContextInitializer
{
    public function __construct(
        private readonly CMSApplication $application,
    ) {
    }

    /**
     * @param array<string, mixed>|null $otherParameters
     * @return array{siteUrl: string, componentUrl: string, otherParameters: array<string, mixed>}
     */
    public function initialize(?string $siteUrl, ?string $componentUrl, ?array $otherParameters): array
    {
        $siteUrl ??= $this->resolveSiteUrl();
        $siteUrl = rtrim($siteUrl, '/');
        $componentUrl ??= $siteUrl . '/components/com_breezingformsng';
        $otherParameters ??= $this->collectOtherParameters();

        return [
            'siteUrl' => $siteUrl,
            'componentUrl' => $componentUrl,
            'otherParameters' => $otherParameters,
        ];
    }

    /** The site URL always comes from Joomla: request headers (Host, PHP_SELF) are never trusted. */
    private function resolveSiteUrl(): string
    {
        return Uri::root();
    }

    /** @return array<string, string> */
    private function collectOtherParameters(): array
    {
        $input = $this->application->getInput();
        $result = [];
        $option = $this->saveParameter($result, 'option');

        $names = match ($option) {
            'com_content' => ['Itemid', 'task', 'sectionid', 'id'],
            'com_contact', 'com_contacts' => ['id', 'Itemid', 'task', 'catid', 'view', 'contact_id'],
            'com_weblinks' => ['Itemid', 'catid'],
            default => ['Itemid'],
        };

        foreach ($names as $name) {
            $this->saveParameter($result, $name);
        }

        return $result;
    }

    /** @param array<string, string> $parameters */
    private function saveParameter(array &$parameters, string $name): ?string
    {
        $value = $this->application->getInput()->get($name, null, 'string');

        if (!is_string($value)) {
            return null;
        }

        $parameters[$name] = $value;

        return $value;
    }
}
