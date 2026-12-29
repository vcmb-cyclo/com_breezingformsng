<?php

namespace Vcmb\Component\BreezingformsNG\Administrator\Service;

\defined('_JEXEC') or die;

use Joomla\Database\DatabaseInterface;
use Joomla\CMS\Language\Text;
use Vcmb\Component\BreezingformsNG\Administrator\Helper\Cast;

/**
 * Database drivers can return numeric columns as strings; compare stored rows by value.
 * @psalm-suppress LooseEqualityComparison
 */
final class HiddenValidationRepair
{
    public function __construct(private DatabaseInterface $db)
    {
    }

    /** @return list<array{form: array<string, mixed>, elements: list<array<string, mixed>>, names: list<string>}> */
    public function preview(bool $lock = false): array
    {
        $forms = $this->db->setQuery(
            'SELECT * FROM #__facileforms_forms WHERE (checked_out = 0 OR checked_out IS NULL) ORDER BY id'
            . ($lock ? ' FOR UPDATE' : '')
        )->loadAssocList();
        $result = [];
        foreach ($forms as $form) {
            $id = (int) $form['id'];
            $elements = $this->db->setQuery(
                'SELECT * FROM #__facileforms_elements WHERE form = ' . $id . ' ORDER BY id'
                . ($lock ? ' FOR UPDATE' : '')
            )->loadAssocList();
            $names = [];
            foreach ($elements as $element) {
                if (HiddenInputValidation::element($element) != $element) {
                    $names[] = Cast::string($element['name']);
                }
            }
            $tree = json_decode(base64_decode(Cast::string($form['template_code'] ?? '')), true);
            if (is_array($tree)) {
                $collect = static function (array $node) use (&$collect, &$names): void {
                    if (
                        ($node['properties']['bfType'] ?? '') === 'bfHidden'
                        && HiddenInputValidation::tree($node) != $node
                    ) {
                        $names[] = (string) ($node['properties']['bfName'] ?? '');
                    }
                    foreach ($node['children'] ?? [] as $child) {
                        if (is_array($child)) {
                            $collect($child);
                        }
                    }
                };
                $collect($tree);
            }
            $areas = json_decode(Cast::string($form['template_areas'] ?? ''), true);
            foreach (is_array($areas) ? $areas : [] as $area) {
                $areaElements = is_array($area) && is_array($area['elements'] ?? null) ? $area['elements'] : [];
                foreach ($areaElements as $element) {
                    if (!is_array($element)) {
                        continue;
                    }
                    /** @var array<string, mixed> $element */
                    if (HiddenInputValidation::element($element) != $element) {
                        $names[] = Cast::string($element['name'] ?? '');
                    }
                }
            }
            $names = array_values(array_unique(array_filter($names)));
            if (
                $names !== []
                || HiddenInputValidation::storedTemplate(isset($form['template_code']) ? (string) $form['template_code'] : null) !== $form['template_code']
                || HiddenInputValidation::areas(isset($form['template_areas']) ? (string) $form['template_areas'] : null) !== $form['template_areas']
            ) {
                $result[] = ['form' => $form, 'elements' => $elements, 'names' => $names];
            }
        }
        return $result;
    }

    public function clean(string $directory, string $expected): string
    {
        $this->db->transactionStart();
        try {
            $items = $this->preview(true);
            if (!hash_equals($expected, hash('sha256', serialize($items)))) {
                throw new \RuntimeException(Text::_('COM_BREEZINGFORMSNG_HIDDEN_VALIDATION_PREVIEW_CHANGED'));
            }
            if ($items === []) {
                $this->db->transactionCommit();
                return '';
            }
            $name = 'bfng-hidden-validation-' . bin2hex(random_bytes(16)) . '.php';
            $path = $directory . '/' . $name;
            $payload = "<?php die; ?>\n" . json_encode($items, JSON_THROW_ON_ERROR);
            $handle = fopen($path, 'xb');
            if ($handle === false) {
                throw new \RuntimeException(Text::_('COM_BREEZINGFORMSNG_HIDDEN_VALIDATION_BACKUP_FAILED'));
            }
            try {
                if (!chmod($path, 0600) || fwrite($handle, $payload) !== strlen($payload) || !fflush($handle)) {
                    throw new \RuntimeException(Text::_('COM_BREEZINGFORMSNG_HIDDEN_VALIDATION_BACKUP_FAILED'));
                }
            } finally {
                fclose($handle);
            }
            foreach ($items as $item) {
                $form = $item['form'];
                $form['template_code'] = HiddenInputValidation::storedTemplate(
                    isset($form['template_code']) ? Cast::string($form['template_code']) : null
                );
                $form['template_areas'] = HiddenInputValidation::areas(
                    isset($form['template_areas']) ? Cast::string($form['template_areas']) : null
                );
                $object = (object) $form;
                $this->db->updateObject('#__facileforms_forms', $object, 'id');
                foreach ($item['elements'] as $element) {
                    $object = (object) HiddenInputValidation::element($element);
                    $this->db->updateObject('#__facileforms_elements', $object, 'id');
                }
            }
            $this->db->transactionCommit();
        } catch (\Throwable $error) {
            $this->db->transactionRollback();
            throw $error;
        }
        return $name;
    }

    public function restore(string $directory, string $name): void
    {
        if (!preg_match('/^bfng-hidden-validation-[a-f0-9]{32}\.php$/D', $name)) {
            throw new \RuntimeException(Text::_('COM_BREEZINGFORMSNG_HIDDEN_VALIDATION_INVALID_BACKUP'));
        }
        $payload = file_get_contents($directory . '/' . $name);
        $prefix = "<?php die; ?>\n";
        if (!is_string($payload) || !str_starts_with($payload, $prefix)) {
            throw new \RuntimeException(Text::_('COM_BREEZINGFORMSNG_HIDDEN_VALIDATION_INVALID_BACKUP'));
        }
        $items = json_decode(substr($payload, strlen($prefix)), true, flags: JSON_THROW_ON_ERROR);
        if (!is_array($items)) {
            throw new \RuntimeException(Text::_('COM_BREEZINGFORMSNG_HIDDEN_VALIDATION_INVALID_BACKUP'));
        }
        // The backup was written by clean(), in the shape preview() returns.
        /** @var list<array{form: array<string, mixed>, elements: list<array<string, mixed>>}> $items */
        $this->db->transactionStart();
        try {
            foreach ($items as $item) {
                $original = $item['form'];
                $id = Cast::int($original['id']);
                $current = $this->db->setQuery(
                    'SELECT * FROM #__facileforms_forms WHERE id = ' . $id . ' FOR UPDATE'
                )->loadAssoc();
                $cleaned = $original;
                $cleaned['template_code'] = HiddenInputValidation::storedTemplate(
                    isset($original['template_code']) ? Cast::string($original['template_code']) : null
                );
                $cleaned['template_areas'] = HiddenInputValidation::areas(
                    isset($original['template_areas']) ? Cast::string($original['template_areas']) : null
                );
                if ($current != $cleaned || (int) ($current['checked_out'] ?? 0) !== 0) {
                    throw new \RuntimeException(Text::_('COM_BREEZINGFORMSNG_HIDDEN_VALIDATION_RESTORE_CHANGED'));
                }
                $elements = $this->db->setQuery(
                    'SELECT * FROM #__facileforms_elements WHERE form = ' . $id . ' ORDER BY id FOR UPDATE'
                )->loadAssocList();
                if ($elements != array_map(HiddenInputValidation::element(...), $item['elements'])) {
                    throw new \RuntimeException(Text::_('COM_BREEZINGFORMSNG_HIDDEN_VALIDATION_RESTORE_CHANGED'));
                }
                $object = (object) $original;
                $this->db->updateObject('#__facileforms_forms', $object, 'id');
                foreach ($item['elements'] as $element) {
                    $object = (object) $element;
                    $this->db->updateObject('#__facileforms_elements', $object, 'id');
                }
            }
            $this->db->transactionCommit();
        } catch (\Throwable $error) {
            $this->db->transactionRollback();
            throw $error;
        }
    }
}
