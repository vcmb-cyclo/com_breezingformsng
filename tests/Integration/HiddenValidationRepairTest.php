<?php

namespace Vcmb\Component\BreezingformsNG\Tests\Administrator\Service;

use Joomla\Database\DatabaseInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Vcmb\Component\BreezingformsNG\Administrator\Service\HiddenValidationRepair;

#[\PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses]
#[\PHPUnit\Framework\Attributes\PreserveGlobalState(false)]
final class HiddenValidationRepairTest extends TestCase
{
    protected function setUp(): void
    {
        $libraries = getenv('BFNG_JOOMLA_LIBRARIES');
        if (!$libraries || !is_file($libraries . '/vendor/autoload.php')) {
            self::markTestSkipped('Set BFNG_JOOMLA_LIBRARIES to a Joomla 6 libraries directory.');
        }
        require_once $libraries . '/vendor/autoload.php';
    }
    /** @return array<string, array{?string, ?string}> */
    public static function templateValues(): array
    {
        return [
            'strings' => ['', '[]'],
            'null template' => [null, '[]'],
            'null areas' => ['', null],
            'null template and areas' => [null, null],
        ];
    }

    #[DataProvider('templateValues')]
    public function testPreviewIgnoresUnchangedTemplates(?string $template, ?string $areas): void
    {
        $forms = [['id' => 1, 'checked_out' => 0, 'title' => 'Unchanged',
            'template_code' => $template, 'template_areas' => $areas]];
        $query = '';
        $db = $this->createMock(DatabaseInterface::class);
        $db->method('setQuery')->willReturnCallback(function ($sql) use ($db, &$query) {
            $query = (string) $sql;
            return $db;
        });
        $db->method('loadAssocList')->willReturnCallback(function () use (&$query, $forms) {
            return str_contains($query, 'facileforms_forms') ? $forms : [];
        });
        $db->expects(self::never())->method('updateObject');

        self::assertSame([], (new HiddenValidationRepair($db))->preview());
    }

    #[DataProvider('templateValues')]
    public function testBackupCleanAndRestorePreserveFieldValues(?string $template, ?string $areas): void
    {
        $forms = [['id' => 1, 'checked_out' => 0, 'title' => 'Membership',
            'template_code' => $template, 'template_areas' => $areas]];
        $originalForms = $forms;
        $elements = [['id' => 10, 'form' => 1, 'name' => 'Age', 'type' => 'Hidden Input', 'data1' => 'preserved',
            'script3cond' => 1, 'script3id' => 13, 'script3code' => '', 'script3msg' => 'Stale message']];
        $original = $elements;
        $query = '';
        $db = $this->createMock(DatabaseInterface::class);
        $db->expects(self::exactly(2))->method('transactionStart');
        $db->expects(self::exactly(2))->method('transactionCommit');
        $db->expects(self::never())->method('transactionRollback');
        $db->method('setQuery')->willReturnCallback(function ($sql) use ($db, &$query) {
            $query = (string) $sql;
            return $db;
        });
        $db->method('loadAssocList')->willReturnCallback(function () use (&$query, &$forms, &$elements) {
            return str_contains($query, 'facileforms_forms') ? $forms : $elements;
        });
        $db->method('loadAssoc')->willReturnCallback(fn () => $forms[0]);
        $db->method('updateObject')->willReturnCallback(function ($table, $object) use (&$forms, &$elements) {
            if ($table === '#__facileforms_forms') {
                $forms[0] = (array) $object;
            } else {
                $elements[0] = (array) $object;
            }
            return true;
        });
        $service = new HiddenValidationRepair($db);
        $preview = $service->preview();
        self::assertSame(['Age'], $preview[0]['names']);
        $directory = sys_get_temp_dir();
        $backup = $service->clean($directory, hash('sha256', serialize($preview)));
        try {
            self::assertStringStartsWith("<?php die; ?>\n", file_get_contents($directory . '/' . $backup));
            self::assertSame(0, $elements[0]['script3cond']);
            self::assertSame('preserved', $elements[0]['data1']);
            self::assertSame($originalForms, $forms);
            self::assertSame([], $service->preview());
            $service->restore($directory, $backup);
            self::assertSame($original, $elements);
            self::assertSame($originalForms, $forms);
        } finally {
            unlink($directory . '/' . $backup);
        }
    }
}
