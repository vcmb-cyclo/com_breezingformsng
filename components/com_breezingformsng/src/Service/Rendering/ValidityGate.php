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
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Vcmb\Component\BreezingformsNG\Site\Service\Rendering\QuickMode\QuickModeThankYouPage;
use Vcmb\Component\BreezingformsNG\Administrator\Helper\Cast;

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
        $tree = $this->tree($processor);
        $period = $tree === null ? null : $this->period($processor, $tree);

        if ($tree === null || $period === null || $period->isEmpty()) {
            return null;
        }

        $closed = $period->closedBy(new \DateTimeImmutable(), $this->countedRecords($processor, $period));
        $visible = ValidityPages::visible($tree, $period);

        if ($closed === null) {
            $this->show($processor, $tree, $visible);

            return null;
        }

        // The thank-you page follows a submission, even one that took the last place.
        // The request can claim it: that page alone is then shown, with nothing to send.
        $thankYouPage = QuickModeThankYouPage::number($tree);
        if (
            $thankYouPage !== null
            && $processor->app->getInput()->getInt('ff_form_submitted', 0) === 1
        ) {
            $this->show($processor, $tree, [$thankYouPage], true);

            return null;
        }

        $page = ValidityPages::pageNumber($tree, $closed);

        if ($page === null) {
            return self::message($closed, self::properties($tree));
        }

        $this->show($processor, $tree, [$page], true);

        return null;
    }

    /**
     * The same conditions for a submission: a form left open in a browser does
     * not get past them. An accepted submission ignores the pages of the period,
     * as the visitor never saw them.
     *
     * @param bool $editing Whether an existing ContentBuilder NG record is being changed
     *
     * @return string|null Why the submission is refused, null when it is accepted
     */
    public function refusal(HTML_facileFormsProcessor $processor, bool $editing): ?string
    {
        $tree = $this->tree($processor);
        $period = $tree === null ? null : $this->period($processor, $tree);

        if ($tree === null || $period === null || $period->isEmpty()) {
            return null;
        }

        $records = $editing ? 0 : $this->countedRecords($processor, $period);
        $closed = $period->closedBy(new \DateTimeImmutable(), $records);

        if ($closed !== null) {
            return self::message($closed, self::properties($tree));
        }

        $this->show($processor, $tree, ValidityPages::visible($tree, $period));

        return null;
    }

    /**
     * @param array<string, mixed>|null $properties Root form properties
     */
    public static function message(string $condition, ?array $properties = null): string
    {
        $customKey = match ($condition) {
            ValidityPeriod::BEFORE => 'validityBeforeMessage',
            ValidityPeriod::AFTER => 'validityAfterMessage',
            ValidityPeriod::FULL => 'validityFullMessage',
            default => null,
        };
        $custom = $customKey === null ? null : ($properties[$customKey] ?? null);

        if (is_string($custom) && trim($custom) !== '') {
            return trim($custom);
        }

        return Text::_('COM_BREEZINGFORMSNG_VALIDITY_' . strtoupper($condition) . '_MESSAGE');
    }

    public function fullMessage(HTML_facileFormsProcessor $processor): string
    {
        return self::message(ValidityPeriod::FULL, self::properties($this->tree($processor)));
    }

    /** The maximum number of records of the form, 0 without a limit. */
    public function limit(HTML_facileFormsProcessor $processor): int
    {
        $tree = $this->tree($processor);

        return $tree === null ? 0 : $this->period($processor, $tree)->maxRecords;
    }

    /**
     * @return int Records of the form outside the trash, of one user when given
     */
    public function records(DatabaseInterface $database, int $formId, ?int $owner = null): int
    {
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
    }

    /**
     * @param array<string, mixed>|null $tree
     * @return array<string, mixed>|null
     */
    private static function properties(?array $tree): ?array
    {
        $properties = $tree['properties'] ?? null;
        if (!\is_array($properties)) {
            return null;
        }

        /** @var array<string, mixed> $properties */
        return $properties;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function tree(HTML_facileFormsProcessor $processor): ?array
    {
        $tree = json_decode((string) base64_decode((string) $processor->formrow->template_code), true);

        return \is_array($tree) && \is_array($tree['properties'] ?? null) ? $tree : null;
    }

    /**
     * @param array<string, mixed> $tree
     */
    private function period(HTML_facileFormsProcessor $processor, array $tree): ValidityPeriod
    {
        $zone = new \DateTimeZone(Cast::string($processor->app->get('offset', 'UTC')));

        return ValidityPeriod::fromProperties(self::properties($tree) ?? [], $zone);
    }

    /**
     * Keeps the given pages in the form being processed.
     *
     * @param array<string, mixed> $tree
     * @param list<int>            $pages
     */
    private function show(HTML_facileFormsProcessor $processor, array $tree, array $pages, bool $closed = false): void
    {
        $thankYouPage = QuickModeThankYouPage::number($tree);
        $kept = ValidityPages::keep($tree, $pages);
        $tree = $closed ? ValidityPages::withoutActions($kept['tree']) : $kept['tree'];
        $rows = ValidityPages::rows(array_values($processor->rows ?? []), $kept['numbers']);
        $count = \count(\is_array($tree['children'] ?? null) ? $tree['children'] : []);

        // The row is the copy of this request: nothing is saved.
        $processor->formrow->template_code = base64_encode((string) json_encode($tree));
        $processor->formrow->pages = $count;

        // The script of the editor goes to the thank-you page by its number, even
        // when that page is the only one shown.
        $processor->formrow->script2code = ValidityPages::thankYouScript(
            (string) $processor->formrow->script2code,
            $thankYouPage === null ? 1 : ($kept['numbers'][$thankYouPage] ?? 1)
        );

        $processor->rows = $rows;
        $processor->rowcount = \count($rows);

        if ($closed || (int) $processor->page > $count) {
            $processor->page = 1;
        }
    }

    /**
     * A user replacing their own record takes no new place.
     */
    private function countedRecords(HTML_facileFormsProcessor $processor, ValidityPeriod $period): int
    {
        if ($period->maxRecords === 0) {
            return 0;
        }

        $formId = (int) $processor->form;
        $userId = (int) ($processor->app->getIdentity()->id ?? 0);

        if (
            $processor->editable && $processor->editable_override && $userId > 0
            && $this->records($processor->database, $formId, $userId) > 0
        ) {
            return 0;
        }

        return $this->records($processor->database, $formId);
    }
}
