<?php

/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Tests\Site\Service\Rendering;

use PHPUnit\Framework\TestCase;
use Vcmb\Component\BreezingformsNG\Site\Service\Rendering\ValidityPages;
use Vcmb\Component\BreezingformsNG\Site\Service\Rendering\ValidityPeriod;

final class ValidityPagesTest extends TestCase
{
    /** @return array<string, mixed> Two normal pages around one shown before the opening, one when full */
    private function tree(): array
    {
        $page = static fn (int $number, array $conditions = []): array => [
            'properties' => ['type' => 'page', 'pageNumber' => $number, 'validityPages' => $conditions],
            'attributes' => ['id' => 'bfQuickModePage' . $number],
        ];

        return [
            'properties' => ['submitInclude' => true, 'pagingInclude' => true, 'name' => 'f'],
            'children' => [$page(1), $page(2, ['before']), $page(3), $page(4, ['full'])],
        ];
    }

    private function period(array $properties): ValidityPeriod
    {
        return ValidityPeriod::fromProperties($properties, new \DateTimeZone('UTC'));
    }

    public function testOnlyThePagesOfASetConditionLeaveTheNavigation(): void
    {
        $opening = $this->period(['validityOpenDate' => '2027-01-03']);

        self::assertSame([1, 3, 4], ValidityPages::visible($this->tree(), $opening));
        self::assertSame(
            [1, 3],
            ValidityPages::visible($this->tree(), $this->period([
                'validityOpenDate' => '2027-01-03',
                'validityMaxRecords' => 5,
            ]))
        );
    }

    public function testAFormMadeOfSuchPagesKeepsThem(): void
    {
        $tree = ['children' => [['properties' => ['pageNumber' => 1, 'validityPages' => ['full']]]]];

        self::assertSame([1], ValidityPages::visible($tree, $this->period(['validityMaxRecords' => 5])));
    }

    public function testPagesAndElementsAreNumberedAgain(): void
    {
        $kept = ValidityPages::keep($this->tree(), [1, 3]);

        self::assertSame([1 => 1, 3 => 2], $kept['numbers']);
        self::assertSame([1, 2], array_column(array_column($kept['tree']['children'], 'properties'), 'pageNumber'));
        self::assertSame('bfQuickModePage2', $kept['tree']['children'][1]['attributes']['id']);

        $rows = [(object) ['id' => 7, 'page' => '1'], (object) ['id' => 8, 'page' => 2], (object) ['id' => 9, 'page' => 3]];
        $moved = ValidityPages::rows($rows, $kept['numbers']);

        self::assertSame([[7, 1], [9, 2]], array_map(static fn (object $row): array => [$row->id, $row->page], $moved));
        // The loaded rows are not changed.
        self::assertSame(3, $rows[2]->page);
    }

    public function testTheShownPageOffersNothingToSend(): void
    {
        $tree = ValidityPages::withoutActions($this->tree());

        self::assertFalse($tree['properties']['submitInclude']);
        self::assertFalse($tree['properties']['pagingInclude']);
        self::assertFalse($tree['properties']['lastPageThankYou']);
        self::assertSame('f', $tree['properties']['name']);
    }

    public function testASubmissionIsCheckedBeforeAnythingAndTheLimitUnderALock(): void
    {
        $base = __DIR__ . '/../../../../components/com_breezingformsng/src/Service/';
        $submit = (string) file_get_contents($base . 'Submission/SubmissionEngine.php');
        $store = (string) file_get_contents($base . 'Export/ExportEngine.php');

        // Refused before the robot checks, the uploads, the record and the mails.
        self::assertMatchesRegularExpression('/->refusal\(.*?checkRobotAnswers\(\);.*?logToDatabase\(/s', $submit);
        // The lock comes first in the transaction, the count after the replaced records.
        self::assertMatchesRegularExpression(
            '/->run\(function.*?\$gate->lock\(.*?deleteReplacedRecords\(.*?\$gate->records\(.*?\$record->store\(\)/s',
            $store
        );
    }

    public function testAClosedFormShowsOnlyItsThankYouPageAfterASubmission(): void
    {
        $gate = (string) file_get_contents(
            __DIR__ . '/../../../../components/com_breezingformsng/src/Service/Rendering/ValidityGate.php'
        );

        self::assertMatchesRegularExpression(
            '/lastPageThankYou.*?ff_form_submitted.*?\$this->show\(\$processor, \$tree, \[\$visible\[.*?\], true\)/s',
            $gate
        );
    }

    public function testTheThankYouScriptFollowsTheLastPage(): void
    {
        $code = 'function ff_f_submitted(status, message){if(status==0){ff_switchpage(4);}else{alert(message);}}';

        self::assertSame(str_replace('(4)', '(2)', $code), ValidityPages::thankYouScript($code, 2));
        self::assertSame('ff_switchpage(4); custom();', ValidityPages::thankYouScript('ff_switchpage(4); custom();', 2));
    }
}
