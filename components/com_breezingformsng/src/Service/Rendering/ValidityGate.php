<?php

/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Site\Service\Rendering;

\defined('_JEXEC') or die;

use HTML_facileFormsProcessor;
use Joomla\CMS\Language\Text;
use Joomla\Database\ParameterType;

/**
 * Applies the validity period to a form about to be displayed.
 */
final class ValidityGate
{
    /**
     * @return string|null The message replacing a closed form that has no page for it, else null
     */
    public function apply(HTML_facileFormsProcessor $processor): ?string
    {
        $tree = json_decode((string) base64_decode((string) $processor->formrow->template_code), true);

        if (!\is_array($tree) || !\is_array($tree['properties'] ?? null)) {
            return null;
        }

        $zone = new \DateTimeZone((string) $processor->app->get('offset', 'UTC'));
        $period = ValidityPeriod::fromProperties($tree['properties'], $zone);

        if ($period->isEmpty()) {
            return null;
        }

        // After a submission, the form shows its outcome, even if it just took the last place.
        $closed = (string) $processor->status === ''
            ? $period->closedBy(new \DateTimeImmutable(), $this->countedRecords($processor, $period))
            : null;
        $page = null;

        if ($closed !== null) {
            $page = ValidityPeriod::pageFor(
                array_values(array_column($tree['children'] ?? [], 'properties')),
                $closed
            );

            if ($page === null) {
                return Text::_('COM_BREEZINGFORMSNG_VALIDITY_' . strtoupper($closed) . '_MESSAGE');
            }
        }

        $kept = ValidityPages::keep($tree, $page === null ? ValidityPages::visible($tree, $period) : [$page]);
        $tree = $page === null ? $kept['tree'] : ValidityPages::withoutActions($kept['tree']);
        $rows = ValidityPages::rows(array_values($processor->rows ?? []), $kept['numbers']);
        $count = \count($tree['children']);

        // The row is the copy of this display: nothing is saved.
        $processor->formrow->template_code = base64_encode((string) json_encode($tree));
        $processor->formrow->pages = $count;
        $processor->formrow->script2code = !empty($tree['properties']['lastPageThankYou'])
            ? ValidityPages::thankYouScript((string) $processor->formrow->script2code, $count)
            : $processor->formrow->script2code;
        $processor->rows = $rows;
        $processor->rowcount = \count($rows);

        if ($page !== null || (int) $processor->page > $count) {
            $processor->page = 1;
        }

        return null;
    }

    /**
     * Records outside the trash. A user editing their own record takes no new place.
     */
    private function countedRecords(HTML_facileFormsProcessor $processor, ValidityPeriod $period): int
    {
        if ($period->maxRecords === 0) {
            return 0;
        }

        $database = $processor->database;
        $formId = (int) $processor->form;
        $userId = (int) ($processor->app->getIdentity()->id ?? 0);
        $count = static function (?int $owner) use ($database, $formId): int {
            $query = $database->createQuery()
                ->select('COUNT(*)')
                ->from($database->quoteName('#__facileforms_records'))
                ->where($database->quoteName('form') . ' = :form')
                ->where($database->quoteName('state') . ' <> -2')
                ->bind(':form', $formId, ParameterType::INTEGER);

            if ($owner !== null) {
                $query->where($database->quoteName('user_id') . ' = :owner')
                    ->bind(':owner', $owner, ParameterType::INTEGER);
            }

            return (int) $database->setQuery($query)->loadResult();
        };

        if ($processor->editable && $userId > 0 && $count($userId) > 0) {
            return 0;
        }

        return $count(null);
    }
}
