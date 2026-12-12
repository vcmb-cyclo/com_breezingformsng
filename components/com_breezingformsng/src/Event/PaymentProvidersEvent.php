<?php

/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Site\Event;

\defined('_JEXEC') or die;

use Joomla\CMS\Event\AbstractImmutableEvent;
use Vcmb\Component\BreezingformsNG\Site\Service\Payment\PaymentProviderRegistry;

/** Allows enabled payment plugins to register their provider descriptors. */
final class PaymentProvidersEvent extends AbstractImmutableEvent
{
    public const NAME = 'onBreezingformsngPaymentProviders';

    public function __construct(PaymentProviderRegistry $registry)
    {
        parent::__construct(self::NAME, ['registry' => $registry]);
    }
}
