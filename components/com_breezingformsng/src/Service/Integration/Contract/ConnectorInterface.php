<?php

/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2024-2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Site\Service\Integration\Contract;

use Vcmb\Component\BreezingformsNG\Site\Service\Integration\Value\ConnectorDescriptor;
use Vcmb\Component\BreezingformsNG\Site\Service\Integration\Value\ConnectorResult;
use Vcmb\Component\BreezingformsNG\Site\Service\Integration\Value\IntegrationExecutionContext;

\defined('_JEXEC') or die;

/** A connector is side-effect free until execute() is called by the outbox worker. */
interface ConnectorInterface
{
    public function descriptor(): ConnectorDescriptor;

    public function execute(IntegrationExecutionContext $context): ConnectorResult;
}
