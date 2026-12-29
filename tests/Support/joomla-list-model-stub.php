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

namespace Joomla\CMS\MVC\Model;

if (!class_exists(ListModel::class)) {
    class ListModel
    {
        // Declared so that #[\Override] in the component code finds a parent method; never called by the tests.
        protected function getListQuery()
        {
            throw new \LogicException(__METHOD__);
        }

        protected function getStoreId($id = '')
        {
            throw new \LogicException(__METHOD__);
        }

        protected function populateState($ordering = null, $direction = null)
        {
            throw new \LogicException(__METHOD__);
        }

        /** @var array<string, mixed> */
        private array $stubState = [];

        public function getState($property = null, $default = null)
        {
            return $this->stubState[$property] ?? $default;
        }

        public function setState($property, $value = null)
        {
            $this->stubState[$property] = $value;
        }
    }
}
