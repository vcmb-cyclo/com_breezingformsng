<?php

/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Tests\Site\Service\Rendering\QuickMode;

use PHPUnit\Framework\TestCase;
use Vcmb\Component\BreezingformsNG\Site\Service\Rendering\QuickMode\QuickModeThankYouPage;
use Vcmb\Component\BreezingformsNG\Site\Service\Rendering\ValidityPages;
use Vcmb\Component\BreezingformsNG\Site\Service\Submission\RequiredAnswerValidator;

final class QuickModeThankYouPageTest extends TestCase
{
    /** @return array<string, mixed> */
    private function tree(?int $selected = null): array
    {
        $pages = [];
        foreach ([1, 2, 3] as $number) {
            $pages[] = [
                'properties' => ['type' => 'page', 'pageNumber' => $number, 'thankYouPage' => $number === $selected],
                'children' => [],
            ];
        }

        return ['properties' => ['lastPageThankYou' => true], 'children' => $pages];
    }

    public function testAnExistingFormWithoutAMarkerStillUsesItsLastPage(): void
    {
        $tree = $this->tree();
        self::assertSame(3, QuickModeThankYouPage::number($tree));
        self::assertSame([1, 2], QuickModeThankYouPage::inputPages($tree));
        self::assertSame(1, QuickModeThankYouPage::firstInputPage($tree));
    }

    public function testASelectedMiddlePageLeavesTheInputSequenceWithoutRenumbering(): void
    {
        $tree = $this->tree(2);
        self::assertSame(2, QuickModeThankYouPage::number($tree));
        self::assertSame([1, 3], QuickModeThankYouPage::inputPages($tree));
        self::assertSame(3, QuickModeThankYouPage::next($tree, 1));
        self::assertSame(1, QuickModeThankYouPage::previous($tree, 3));
        self::assertNull(QuickModeThankYouPage::previous($tree, 1));
        self::assertNull(QuickModeThankYouPage::next($tree, 3));
        self::assertSame([1, 2, 3], array_column(array_column($tree['children'], 'properties'), 'pageNumber'));
    }

    public function testSelectingTheFirstPageStartsTheFormOnTheSecondPage(): void
    {
        self::assertSame(2, QuickModeThankYouPage::firstInputPage($this->tree(1)));
        self::assertSame([2, 3], QuickModeThankYouPage::inputPages($this->tree(1)));
    }

    public function testAnUncheckedOptionKeepsTheMarkerButUsesEveryPageForInput(): void
    {
        $tree = $this->tree(2);
        $tree['properties']['lastPageThankYou'] = false;
        self::assertNull(QuickModeThankYouPage::number($tree));
        self::assertSame([1, 2, 3], QuickModeThankYouPage::inputPages($tree));
        self::assertTrue($tree['children'][1]['properties']['thankYouPage']);
    }

    public function testAOnePageFormCannotLoseItsOnlyInputPage(): void
    {
        $tree = $this->tree(1);
        $tree['children'] = [$tree['children'][0]];
        self::assertNull(QuickModeThankYouPage::number($tree));
        self::assertSame([1], QuickModeThankYouPage::inputPages($tree));
    }

    public function testValidationRowsExcludeOnlyTheSelectedCompletionPage(): void
    {
        $rows = [(object) ['id' => 11, 'page' => 1], (object) ['id' => 12, 'page' => 2], (object) ['id' => 13, 'page' => 3]];
        self::assertSame([$rows[0], $rows[2]], QuickModeThankYouPage::inputRows($this->tree(2), $rows));
    }

    public function testRequiredAnswersOnTheSelectedPageAreNotDemandedBeforeSubmission(): void
    {
        $tree = $this->tree(2);
        $required = static fn (string $name): array => ['properties' => [
            'bfType' => 'bfRadioGroup', 'bfName' => $name, 'label' => $name,
            RequiredAnswerValidator::MARKER => true,
            'validationCondition' => 1, 'validationFunctionName' => 'ff_valuenotempty',
        ]];
        $tree['children'][1]['children'] = [$required('Completion')];
        $tree['children'][2]['children'] = [$required('Input')];
        $validator = new RequiredAnswerValidator();
        $missing = $validator->firstUnanswered($tree, static fn (string $name): array => []);
        self::assertNotNull($missing);
        self::assertSame('Input', $missing['name']);
        self::assertNull($validator->firstUnanswered($tree, static fn (string $name): array => $name === 'Input' ? ['yes'] : []));
    }

    public function testValidityFilteringKeepsTheChosenPageIdentityOnItsNewNumber(): void
    {
        $kept = ValidityPages::keep($this->tree(2), [2, 3]);
        self::assertSame(1, QuickModeThankYouPage::number($kept['tree']));
        self::assertSame([2], QuickModeThankYouPage::inputPages($kept['tree']));
        self::assertSame([2 => 1, 3 => 2], $kept['numbers']);
    }
}
