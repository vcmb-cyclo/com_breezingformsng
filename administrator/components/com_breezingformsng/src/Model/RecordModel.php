<?php
/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2024-2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Vcmb\Component\BreezingformsNG\Administrator\Model;

\defined('_JEXEC') or die;

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Model\AdminModel;
use Joomla\Database\ParameterType;
use Joomla\Utilities\ArrayHelper;
use Vcmb\Component\BreezingformsNG\Administrator\Service\RecordState;
use Vcmb\Component\BreezingformsNG\Administrator\Service\AuditUserNames;
use Vcmb\Component\BreezingformsNG\Site\Service\Integration\ContentBuilderRecordCleanup;

class RecordModel extends AdminModel
{
    private const BULK_ID_BATCH_SIZE = 500;

    /**
     * Form group and field name prefix of the submitted values: the field of
     * element 12 is element.e12.
     */
    private const ELEMENT_GROUP = 'element';
    private const ELEMENT_PREFIX = 'e';

    /** @var array<int, \stdClass> */
    private array $items = [];

    /**
     * The record with the title and name of its form, and its submitted
     * values keyed by form field name.
     */
    #[\Override]
    public function getItem($pk = null)
    {
        $pk = self::intValue($pk ?: $this->getState($this->getName() . '.id'));

        if (isset($this->items[$pk])) {
            return $this->items[$pk];
        }

        if ($pk > 0) {
            (new \Vcmb\Component\BreezingformsNG\Administrator\Service\RecordAccess($this->getDatabase(), $this->getCurrentUser()))->check([$pk]);
        }
        $item = $pk > 0 ? parent::getItem($pk) : false;

        if (!$item instanceof \stdClass) {
            return false;
        }

        $db = $this->getDatabase();
        $formId = self::intValue($item->form);
        $query = $db->createQuery()
            ->select($db->quoteName(['title', 'name']))
            ->from($db->quoteName('#__facileforms_forms'))
            ->where($db->quoteName('id') . ' = :formId')
            ->bind(':formId', $formId, ParameterType::INTEGER);
        $form = $db->setQuery($query)->loadObject();

        // A deleted form keeps the title and name the record stored.
        $item->form_title = self::stringValue($form instanceof \stdClass ? ($form->title ?? $item->title) : $item->title);
        $item->form_name = self::stringValue($form instanceof \stdClass ? ($form->name ?? $item->name) : $item->name);

        // modified_by keeps the editor as stored at the time; show the current
        // name of the Joomla account while it exists.
        $modifiedBy = self::stringValue($item->modified_by);
        $item->modified_by_name = $this->getUserName(self::intValue($item->modified_user_id))
            ?? (AuditUserNames::resolve($db, [$modifiedBy], true)[$modifiedBy] ?? $modifiedBy);
        $item->checked_out_name = $this->getUserName(self::intValue($item->checked_out)) ?? '';
        $item->{self::ELEMENT_GROUP} = [];

        $item->name_matched = [];

        foreach ($this->getEditableRows($pk, self::intValue($item->form), self::stringValue($item->name)) as $row) {
            $item->{self::ELEMENT_GROUP}[self::ELEMENT_PREFIX . $row['element_id']] = $row['value'];

            if ($row['matched_from'] !== []) {
                $item->name_matched[$row['element_id']] = $row['matched_from'];
            }
        }

        $item->orphan_values = $this->getOrphanRows($pk, self::intValue($item->form));

        return $this->items[$pk] = $item;
    }

    /**
     * @return list<array{id: int|string, name: string, title: string, type: string}>
     */
    public function getEditableElements(int $formId): array
    {
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select(['id', 'title', 'name', 'type'])
            ->from($db->quoteName('#__facileforms_elements'))
            ->where($db->quoteName('published') . ' = 1')
            ->whereNotIn($db->quoteName('name'), ['bfFakeName', 'bfFakeName2', 'bfFakeName3', 'bfFakeName4', 'bfFakeName5'], ParameterType::STRING)
            ->where($db->quoteName('form') . ' = :formId')
            ->order($db->quoteName('ordering'))
            ->bind(':formId', $formId, ParameterType::INTEGER);
        $db->setQuery($query);
        $elements = [];

        foreach ($this->loadAssocRows() as $row) {
            $elements[] = [
                'id' => self::intValue($row['id'] ?? 0),
                'name' => self::stringValue($row['name'] ?? ''),
                'title' => self::stringValue($row['title'] ?? ''),
                'type' => self::stringValue($row['type'] ?? ''),
            ];
        }

        return $elements;
    }

    /**
     * Matches the stored values of a record with the editable elements of its form.
     *
     * A value belongs to an element by its element id. Failing that, a value whose
     * element no longer exists is attached by name, under the same rules as the About
     * audit: the name is unique in the form and the type is the same. Anything else
     * stays unmatched (listed as a value without an element).
     *
     * @return array{matches: list<array{element: array<string, mixed>, subs: list<array<string, mixed>>, byName: bool}>, subrecords: list<array<string, mixed>>, shown: array<int, true>}
     */
    private function matchSubrecords(int $recordId, int $formId): array
    {
        $elements = $this->getEditableElements($formId);
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select(['id', 'record', 'element', 'title', 'name', 'type', 'value'])
            ->from($db->quoteName('#__facileforms_subrecords'))
            ->where($db->quoteName('record') . ' = :recordId')
            ->order($db->quoteName('id'))
            ->bind(':recordId', $recordId, ParameterType::INTEGER);
        $db->setQuery($query);
        $subrecords = $this->loadAssocRows();

        $elementIds = array_values(array_unique(array_map(
            static fn (array $sub): int => self::intValue($sub['element'] ?? 0),
            $subrecords
        )));
        $existing = [];

        if ($elementIds !== []) {
            $db->setQuery(
                $db->createQuery()
                    ->select($db->quoteName('id'))
                    ->from($db->quoteName('#__facileforms_elements'))
                    ->whereIn($db->quoteName('id'), $elementIds)
            );
            $existing = array_flip(self::intList($db->loadColumn()));
        }

        $nameCounts = [];

        $countQuery = $db->createQuery()
            ->select([$db->quoteName('name'), 'COUNT(*) AS ' . $db->quoteName('total')])
            ->from($db->quoteName('#__facileforms_elements'))
            ->where($db->quoteName('form') . ' = :formId')
            ->group($db->quoteName('name'))
            ->bind(':formId', $formId, ParameterType::INTEGER);

        $db->setQuery($countQuery);
        foreach ($this->loadAssocRows() as $row) {
            $nameCounts[self::stringValue($row['name'] ?? '')] = self::intValue($row['total'] ?? 0);
        }

        $byElement = [];
        $missingByName = [];

        foreach ($subrecords as $sub) {
            $elementId = self::intValue($sub['element'] ?? 0);
            $byElement[$elementId][] = $sub;

            if (!isset($existing[$elementId])) {
                $missingByName[self::stringValue($sub['name'] ?? '')][] = $sub;
            }
        }

        $matches = [];
        $shown = [];

        foreach ($elements as $element) {
            $subs = $byElement[(int) $element['id']] ?? [];
            $byName = false;

            if ($subs === [] && ($nameCounts[$element['name']] ?? 0) === 1) {
                $subs = array_values(array_filter(
                    $missingByName[$element['name']] ?? [],
                    static fn (array $sub): bool => self::stringValue($sub['type'] ?? '') === $element['type']
                ));
                $byName = $subs !== [];
            }

            foreach ($subs as $sub) {
                $shown[self::intValue($sub['id'] ?? 0)] = true;
            }

            $matches[] = ['element' => $element, 'subs' => $subs, 'byName' => $byName];
        }

        return ['matches' => $matches, 'subrecords' => $subrecords, 'shown' => $shown];
    }

    /**
     * @return list<array{element_id: int, title: string, name: string, type: string, value: string, matched_from: list<int>}>
     */
    public function getEditableRows(int $recordId, int $formId, string $recordName): array
    {
        $rows = [];

        foreach ($this->matchSubrecords($recordId, $formId)['matches'] as $match) {
            $element = $match['element'];
            $name = self::stringValue($element['name']);
            $values = array_map(static fn (array $sub): string => self::stringValue($sub['value'] ?? ''), $match['subs']);

            if ($values === [] && $name === 'Formulaire') {
                $values[] = $recordName;
            }

            $rows[] = [
                'element_id'   => self::intValue($element['id']),
                'title'        => self::stringValue($element['title']),
                'name'         => $name,
                'type'         => self::stringValue($element['type']),
                'value'        => implode("\n", $values),
                // Deleted elements whose values are attached to this one by name.
                'matched_from' => $match['byName']
                    ? array_values(array_unique(array_map(
                        static fn (array $sub): int => self::intValue($sub['element'] ?? 0),
                        $match['subs']
                    )))
                    : [],
            ];
        }

        return $rows;
    }

    /**
     * Stored values that no field of the edit form shows: their element was
     * deleted (or is not editable) and no current element of the same name and
     * type, unique in the form, takes them over. They stay in the database and
     * are not changed when the record is saved.
     *
     * @return list<array{element_id: int, name: string, title: string, value: string}>
     */
    public function getOrphanRows(int $recordId, int $formId): array
    {
        $matched = $this->matchSubrecords($recordId, $formId);
        $orphans = [];

        foreach ($matched['subrecords'] as $sub) {
            if (!isset($matched['shown'][self::intValue($sub['id'] ?? 0)])) {
                $orphans[] = [
                    'element_id' => self::intValue($sub['element'] ?? 0),
                    'name' => self::stringValue($sub['name'] ?? ''),
                    'title' => self::stringValue($sub['title'] ?? ''),
                    'value' => self::stringValue($sub['value'] ?? ''),
                ];
            }
        }

        return $orphans;
    }

    /**
     * @param array<int, string> $values
     */
    private function saveRecord(int $recordId, array $values): void
    {
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName('form'))
            ->from($db->quoteName('#__facileforms_records'))
            ->where($db->quoteName('id') . ' = :recordId')
            ->bind(':recordId', $recordId, ParameterType::INTEGER);
        $db->setQuery($query);
        $formId = self::intValue($db->loadResult());

        if ($formId < 1) {
            return;
        }

        foreach ($this->getEditableElements($formId) as $element) {
            $elementId = (int) $element['id'];
            if (!array_key_exists($elementId, $values)) {
                continue;
            }
            $this->saveElementValue(self::intValue($recordId), $element, self::stringValue($values[$elementId]));
        }

        $user = $this->getCurrentUser();
        // Stored in UTC like submitted, and displayed in the user's time zone.
        $now  = Factory::getDate()->toSql();
        $username = (string) $user->username;
        $userId = (int) $user->id;
        $query = $db->createQuery()
            ->update($db->quoteName('#__facileforms_records'))
            ->set($db->quoteName('modified') . ' = :now')
            ->set($db->quoteName('modified_by') . ' = :username')
            ->set($db->quoteName('modified_user_id') . ' = :userId')
            ->where($db->quoteName('id') . ' = :recordId')
            ->bind(':now', $now, ParameterType::STRING)
            ->bind(':username', $username, ParameterType::STRING)
            ->bind(':userId', $userId, ParameterType::INTEGER)
            ->bind(':recordId', $recordId, ParameterType::INTEGER);
        $db->setQuery($query)->execute();
    }

    /**
     * Writes the value of one form element of a record.
     *
     * @param array{id: int|string, name: string, title: string, type: string} $element
     */
    public function saveElementValue(int $recordId, array $element, string $value): void
    {
        $db = $this->getDatabase();
        $elementId = (int) $element['id'];
        $name = (string) $element['name'];
        $title = (string) $element['title'];
        $type = (string) $element['type'];

        $query = $db->createQuery()
            ->select($db->quoteName('id'))
            ->from($db->quoteName('#__facileforms_subrecords'))
            ->where($db->quoteName('record') . ' = :recordId')
            ->where($db->quoteName('element') . ' = :elementId')
            ->order($db->quoteName('id'))
            ->bind(':recordId', $recordId, ParameterType::INTEGER)
            ->bind(':elementId', $elementId, ParameterType::INTEGER);
        $db->setQuery($query);
        $subrecordIds = self::intList($db->loadColumn());

        if ($subrecordIds === []) {
            $subrecordIds = $this->getNameMatchedSubrecordIds(self::intValue($recordId), self::intValue($elementId), $name, $type);
        }

        $values = $this->splitValue($value, $type) ?: [''];

        foreach ($subrecordIds as $index => $subrecordId) {
            if (!array_key_exists($index, $values)) {
                break;
            }
            $rowValue = $values[$index];
            $updateQuery = $db->createQuery()
                ->update($db->quoteName('#__facileforms_subrecords'))
                ->set($db->quoteName('element') . ' = :elementId')
                ->set($db->quoteName('title') . ' = :title')
                ->set($db->quoteName('name') . ' = :name')
                ->set($db->quoteName('type') . ' = :type')
                ->set($db->quoteName('value') . ' = :value')
                ->where($db->quoteName('id') . ' = :subrecordId')
                ->where($db->quoteName('record') . ' = :recordId')
                ->bind(':elementId', $elementId, ParameterType::INTEGER)
                ->bind(':title', $title, ParameterType::STRING)
                ->bind(':name', $name, ParameterType::STRING)
                ->bind(':type', $type, ParameterType::STRING)
                ->bind(':value', $rowValue, ParameterType::STRING)
                ->bind(':subrecordId', $subrecordId, ParameterType::INTEGER)
                ->bind(':recordId', $recordId, ParameterType::INTEGER);
            $db->setQuery($updateQuery)->execute();
        }

        for ($i = count($subrecordIds); $i < count($values); $i++) {
            if ($values[$i] === '') {
                continue;
            }
            $rowValue = $values[$i];
            $insertQuery = $db->createQuery()
                ->insert($db->quoteName('#__facileforms_subrecords'))
                ->columns($db->quoteName(['record', 'element', 'title', 'name', 'type', 'value']))
                ->values(':recordId, :elementId, :title, :name, :type, :value')
                ->bind(':recordId', $recordId, ParameterType::INTEGER)
                ->bind(':elementId', $elementId, ParameterType::INTEGER)
                ->bind(':title', $title, ParameterType::STRING)
                ->bind(':name', $name, ParameterType::STRING)
                ->bind(':type', $type, ParameterType::STRING)
                ->bind(':value', $rowValue, ParameterType::STRING);
            $db->setQuery($insertQuery)->execute();
        }
    }

    /**
     * Values of a record attached by name to an element, when their own element no
     * longer exists: the name is unique in the form of the element and the type is the
     * same (the rules of the About audit). Saving the record then attaches them to it.
     *
     * @return list<int>
     */
    private function getNameMatchedSubrecordIds(int $recordId, int $elementId, string $name, string $type): array
    {
        $db = $this->getDatabase();
        $formId = self::intValue($db->setQuery(
            $db->createQuery()
                ->select($db->quoteName('form'))
                ->from($db->quoteName('#__facileforms_elements'))
                ->where($db->quoteName('id') . ' = :elementId')
                ->bind(':elementId', $elementId, ParameterType::INTEGER)
        )->loadResult());

        if ($formId < 1) {
            return [];
        }

        $sameName = self::intValue($db->setQuery(
            $db->createQuery()
                ->select('COUNT(*)')
                ->from($db->quoteName('#__facileforms_elements'))
                ->where($db->quoteName('form') . ' = :formId')
                ->where($db->quoteName('name') . ' = :name')
                ->bind(':formId', $formId, ParameterType::INTEGER)
                ->bind(':name', $name, ParameterType::STRING)
        )->loadResult());

        if ($sameName !== 1) {
            return [];
        }

        $elements = $db->createQuery()
            ->select('1')
            ->from($db->quoteName('#__facileforms_elements', 'elements'))
            ->where($db->quoteName('elements.id') . ' = ' . $db->quoteName('#__facileforms_subrecords.element'));
        $query = $db->createQuery()
            ->select($db->quoteName('id'))
            ->from($db->quoteName('#__facileforms_subrecords'))
            ->where($db->quoteName('record') . ' = :recordId')
            ->where($db->quoteName('name') . ' = :name')
            ->where($db->quoteName('type') . ' = :type')
            ->where('NOT EXISTS (' . (string) $elements . ')')
            ->order($db->quoteName('id'))
            ->bind(':recordId', $recordId, ParameterType::INTEGER)
            ->bind(':name', $name, ParameterType::STRING)
            ->bind(':type', $type, ParameterType::STRING);

        $db->setQuery($query);
        return self::intList($db->loadColumn());
    }

    /**
     * @return list<string>
     */
    private function splitValue(string $value, string $type): array
    {
        $value = str_replace("\r", '', $value);
        if (!in_array($type, ['Checkbox', 'Checkbox Group', 'Select List'], true)) {
            return [$value];
        }
        return array_values(array_map(
            'trim',
            str_contains($value, "\n") ? explode("\n", $value) : explode(', ', $value)
        ));
    }

    /**
     * @param string               $name
     * @param string               $prefix
     * @param array<string, mixed> $options
     */
    #[\Override]
    public function getTable($name = 'Record', $prefix = 'Site', $options = [])
    {
        return parent::getTable($name, $prefix, $options);
    }

    /**
     * @param array<string, mixed> $data
     * @param bool                 $loadData
     */
    #[\Override]
    public function getForm($data = [], $loadData = true)
    {
        // The fields depend on the record: keep the id of the submitted one.
        if (self::intValue($data['id'] ?? 0) > 0) {
            $this->setState($this->getName() . '.id', self::intValue($data['id']));
        }

        return $this->loadForm('com_breezingformsng.record', 'record', ['control' => 'jform', 'load_data' => $loadData]);
    }

    /**
     * @return array<string, mixed>|object|false
     */
    #[\Override]
    protected function loadFormData()
    {
        $data = $this->getApplication()->getUserState('com_breezingformsng.edit.record.data', []);

        if (empty($data)) {
            $data = $this->getItem();
        }

        $this->preprocessData('com_breezingformsng.record', $data);

        return is_array($data) || is_object($data) || $data === false ? $data : [];
    }

    private function getUserName(int $userId): ?string
    {
        if ($userId <= 0) {
            return null;
        }

        $db = $this->getDatabase();
        $name = $db->setQuery(
            $db->createQuery()
                ->select($db->quoteName('name'))
                ->from($db->quoteName('#__users'))
                ->where($db->quoteName('id') . ' = :userId')
                ->bind(':userId', $userId, ParameterType::INTEGER)
        )->loadResult();

        return $name === null ? null : self::stringValue($name);
    }

    /**
     * Adds one field per editable element of the form the record belongs to.
     */
    #[\Override]
    protected function preprocessForm(Form $form, $data, $group = 'content')
    {
        $record = (array) $data;
        $recordId = self::intValue($record['id'] ?? 0) ?: self::intValue($this->getState($this->getName() . '.id'));
        $formId = self::intValue($this->getFormIds([$recordId])[$recordId] ?? 0);
        $values = (array) ($record[self::ELEMENT_GROUP] ?? []);

        $xml = new \SimpleXMLElement('<form><fields name="' . self::ELEMENT_GROUP . '"><fieldset name="values"/></fields></form>');
        $fieldset = $xml->fields->fieldset;

        foreach ($this->getEditableElements($formId) as $element) {
            $name = self::ELEMENT_PREFIX . self::intValue($element['id']);
            $lines = substr_count(self::stringValue($values[$name] ?? ''), "\n");

            $field = $fieldset->addChild('field');
            $field->addAttribute('name', $name);
            $field->addAttribute('type', 'textarea');
            // Joomla prints labels as HTML, like its own language strings: escape the
            // titles and names of the elements. The code of the element is shown under
            // the title, in the label.
            $from = self::intList(((array) ($record['name_matched'] ?? []))[self::intValue($element['id'])] ?? []);
            $note = $from === [] ? '' : '<small class="d-block form-text text-warning-emphasis">'
                . htmlspecialchars(Text::sprintf('COM_BREEZINGFORMSNG_RECORD_NAME_MATCHED', '#' . implode(', #', $from)), ENT_QUOTES, 'UTF-8')
                . '</small>';
            $field->addAttribute(
                'label',
                htmlspecialchars(self::stringValue($element['title']), ENT_QUOTES, 'UTF-8')
                . '<small class="d-block form-text">' . htmlspecialchars(self::stringValue($element['name']), ENT_QUOTES, 'UTF-8') . '</small>'
                . $note
            );
            $field->addAttribute('translateLabel', 'false');
            $field->addAttribute('rows', (string) ($lines > 0 ? min(10, $lines + 2) : 1));
            $field->addAttribute('filter', 'raw');
        }

        $form->load($xml);

        parent::preprocessForm($form, $data, $group);
    }

    /**
     * Saves the submitted values of an existing record.
     *
     * @param array<string, mixed> $data
     */
    #[\Override]
    public function save($data)
    {
        if (!$this->getCurrentUser()->authorise('core.edit', 'com_breezingformsng')) {
            throw new \Joomla\CMS\Access\Exception\NotAllowed(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }
        $recordId = self::intValue($data['id'] ?? 0);

        $values = [];

        foreach ((array) ($data[self::ELEMENT_GROUP] ?? []) as $name => $value) {
            $values[self::intValue(substr(self::stringValue($name), strlen(self::ELEMENT_PREFIX)))] = self::stringValue($value);
        }

        $db = $this->getDatabase();
        $db->transactionStart();

        try {
            $this->lockRecords([$recordId]);
            (new \Vcmb\Component\BreezingformsNG\Administrator\Service\RecordAccess($this->getDatabase(), $this->getCurrentUser()))->check([$recordId]);

            if ($recordId < 1 || !isset($this->getFormIds([$recordId])[$recordId])) {
                throw new \OutOfBoundsException(Text::_('JLIB_APPLICATION_ERROR_NOT_EXIST'));
            }

            $this->saveRecord($recordId, $values);
            $db->transactionCommit();
        } catch (\Throwable $exception) {
            $db->transactionRollback();
            throw $exception;
        }

        unset($this->items[$recordId]);
        $this->setState($this->getName() . '.id', $recordId);

        return true;
    }

    private function getApplication(): CMSApplication
    {
        $application = Factory::getApplication();

        if (!$application instanceof CMSApplication) {
            throw new \RuntimeException(Text::_('JERROR_AN_ERROR_HAS_OCCURRED'));
        }

        return $application;
    }

    /**
     * As in Joomla content, a record is deleted for good only from the trash.
     */
    #[\Override]
    protected function canDelete($record)
    {
        return $record instanceof \stdClass
            && (int) $record->state === RecordState::TRASHED
            && parent::canDelete($record);
    }

    /**
     * @param array<mixed> $pks
     * @param int          $value
     */
    #[\Override]
    public function publish(&$pks, $value = 1)
    {
        (new \Vcmb\Component\BreezingformsNG\Administrator\Service\RecordAccess($this->getDatabase(), $this->getCurrentUser()))->check((array) $pks, (int) $value === RecordState::TRASHED ? \Vcmb\Component\BreezingformsNG\Site\Service\Security\FormAccess::DELETERECORDS : \Vcmb\Component\BreezingformsNG\Site\Service\Security\FormAccess::VIEWRECORDS);
        if (!RecordState::isValid((int) $value)) {
            throw new \InvalidArgumentException(Text::_('JLIB_APPLICATION_ERROR_EDITSTATE_NOT_PERMITTED'));
        }

        return parent::publish($pks, $value);
    }

    /**
     * Deletes trashed records, then what ContentBuilder NG keeps about them.
     * The selected records are locked, then checked as a whole before anything
     * is deleted, and everything is undone when a step fails or when a
     * selected record is still there afterwards: $pks ends up holding the ids
     * actually deleted.
     *
     * @param array<mixed> $pks
     */
    #[\Override]
    public function delete(&$pks)
    {
        $ids = array_values(array_unique(ArrayHelper::toInteger((array) $pks)));
        $pks = [];
        $db = $this->getDatabase();
        $db->transactionStart();

        try {
            $this->lockRecords($ids);
            (new \Vcmb\Component\BreezingformsNG\Administrator\Service\RecordAccess($this->getDatabase(), $this->getCurrentUser()))->check($ids, \Vcmb\Component\BreezingformsNG\Site\Service\Security\FormAccess::DELETERECORDS);
            $records = $this->getFormsAndStates($ids);
            $refusal = RecordState::deletionRefusal($ids, array_column($records, 'state', 'id'));

            if ($refusal === null && !$this->getCurrentUser()->authorise('core.delete', $this->option)) {
                $refusal = 'JLIB_APPLICATION_ERROR_DELETE_NOT_PERMITTED';
            }

            if ($refusal !== null) {
                throw new \RuntimeException(Text::_($refusal));
            }

            if (!parent::delete($ids)) {
                throw new \RuntimeException(Text::_('JERROR_AN_ERROR_HAS_OCCURRED'));
            }

            // Joomla stops without an error at an id it no longer finds, as
            // when someone else deleted it meanwhile: the records after it are
            // then still there, and their ContentBuilder NG data has to stay.
            if ($this->getFormsAndStates($ids) !== []) {
                throw new \RuntimeException(Text::_('JLIB_APPLICATION_ERROR_NOT_EXIST'));
            }

            $idsByForm = [];

            foreach ($records as $record) {
                $idsByForm[$record['form']][] = $record['id'];
            }

            $cleanup = new ContentBuilderRecordCleanup($db, $this->getApplication(), $this->getCacheControllerFactory());

            foreach ($idsByForm as $formId => $recordIds) {
                $cleanup->remove($formId, $recordIds);
            }

            $db->transactionCommit();
        } catch (\Throwable $exception) {
            $db->transactionRollback();
            throw $exception;
        }

        $pks = $ids;

        return true;
    }

    /**
     * Empties the whole trash. Returns the ids actually deleted.
     *
     * @return int[]
     */
    public function emptyTrash(): array
    {
        $db = $this->getDatabase();
        $trashed = RecordState::TRASHED;
        $query = $db->createQuery()
            ->select($db->quoteName('id'))
            ->from($db->quoteName('#__facileforms_records'))
            ->where($db->quoteName('state') . ' = :trashed')
            ->bind(':trashed', $trashed, ParameterType::INTEGER);
        (new \Vcmb\Component\BreezingformsNG\Administrator\Service\RecordAccess($this->getDatabase(), $this->getCurrentUser()))->restrict($query, 'form', \Vcmb\Component\BreezingformsNG\Site\Service\Security\FormAccess::DELETERECORDS);
        $db->setQuery($query);
        $trashedIds = self::intList($db->loadColumn());

        if ($trashedIds !== []) {
            $idsToDelete = $trashedIds;
            $this->delete($idsToDelete);
            $trashedIds = self::intList($idsToDelete);
        }

        return $trashedIds;
    }

    /**
     * Locks the records until the end of the transaction, with an update that
     * changes nothing: they are then read as they are now, and a change made
     * by someone else, such as restoring one from the trash, waits for the end.
     *
     * @param int[] $ids
     */
    private function lockRecords(array $ids): void
    {
        if ($ids === []) {
            return;
        }

        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->update($db->quoteName('#__facileforms_records'))
            ->set($db->quoteName('state') . ' = ' . $db->quoteName('state'))
            ->whereIn($db->quoteName('id'), $ids, ParameterType::INTEGER);
        $db->setQuery($query)->execute();
    }

    /**
     * @param int[] $ids
     *
     * @return list<array{id: int, form: int, state: int}> The records that exist.
     */
    private function getFormsAndStates(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName(['id', 'form', 'state']))
            ->from($db->quoteName('#__facileforms_records'))
            ->whereIn($db->quoteName('id'), $ids, ParameterType::INTEGER);

        $db->setQuery($query);
        $records = [];

        foreach ($this->loadAssocRows() as $row) {
            $records[] = [
                'id' => self::intValue($row['id'] ?? 0),
                'form' => self::intValue($row['form'] ?? 0),
                'state' => self::intValue($row['state'] ?? 0),
            ];
        }

        return $records;
    }

    /**
     * @param int[] $ids
     *
     * @return array<int, int> Form id by record id.
     */
    private function getFormIds(array $ids): array
    {
        return array_column($this->getFormsAndStates($ids), 'form', 'id');
    }

    /**
     * @param array<mixed> $ids
     */
    public function setFlagsBatch(array $ids, string $column, int $value = 1): void
    {
        (new \Vcmb\Component\BreezingformsNG\Administrator\Service\RecordAccess($this->getDatabase(), $this->getCurrentUser()))->check($ids);
        if (!in_array($column, ['viewed', 'exported'], true)) {
            return;
        }
        $ids = array_values(array_filter(self::intList($ids)));
        if (!$ids) {
            return;
        }
        $db = $this->getDatabase();
        $flag = $value ? 1 : 0;
        $query = $db->createQuery()
            ->update($db->quoteName('#__facileforms_records'))
            ->set($db->quoteName($column) . ' = :flag')
            ->whereIn($db->quoteName('id'), $ids, ParameterType::INTEGER)
            ->bind(':flag', $flag, ParameterType::INTEGER);
        $db->setQuery($query)->execute();
    }

    /**
     * Sets the viewed or exported flag of one record: false when the column
     * is not a flag or the record does not exist.
     */
    public function setFlagSingle(int $recordId, string $column, int $value): bool
    {
        (new \Vcmb\Component\BreezingformsNG\Administrator\Service\RecordAccess($this->getDatabase(), $this->getCurrentUser()))->check([$recordId]);
        $col = preg_replace('/^bfrecord_/', '', $column);
        if (!in_array($col, ['viewed', 'exported'], true)) {
            return false;
        }
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->update($db->quoteName('#__facileforms_records'))
            ->set($db->quoteName($col) . ' = :value')
            ->where($db->quoteName('id') . ' = :recordId')
            ->bind(':value', $value, ParameterType::INTEGER)
            ->bind(':recordId', $recordId, ParameterType::INTEGER);
        $db->setQuery($query)->execute();

        // An unchanged flag counts no affected row: check that the record exists.
        return $db->getAffectedRows() > 0 || self::intValue($db->setQuery(
            $db->createQuery()
                ->select('COUNT(*)')
                ->from($db->quoteName('#__facileforms_records'))
                ->where($db->quoteName('id') . ' = :recordId')
                ->bind(':recordId', $recordId, ParameterType::INTEGER)
        )->loadResult()) > 0;
    }

    public function getExportConfig(): \stdClass
    {
        $params = ComponentHelper::getParams('com_breezingformsng');

        $config = new \stdClass();
        $config->csvdelimiter = $params->get('csvdelimiter', ';');
        $config->csvquote     = $params->get('csvquote', '"');
        $config->cellnewline  = self::intValue($params->get('cellnewline', 1));
        $config->csvinverted  = false;

        return $config;
    }

    /**
     * @return list<\stdClass>
     */
    public function getSubrecords(int $recordId): array
    {
        (new \Vcmb\Component\BreezingformsNG\Administrator\Service\RecordAccess($this->getDatabase(), $this->getCurrentUser()))->check([$recordId]);
        return $this->getSubrecordsByRecordIds([$recordId])[$recordId] ?? [];
    }

    /**
     * Load subrecords for a bounded set of records in one query.
     *
     * @param list<int> $recordIds
     * @return array<int, list<\stdClass>>
     */
    public function getSubrecordsByRecordIds(array $recordIds): array
    {
        (new \Vcmb\Component\BreezingformsNG\Administrator\Service\RecordAccess($this->getDatabase(), $this->getCurrentUser()))->check($recordIds);
        $recordIds = array_values(array_filter(
            self::intList($recordIds),
            static fn (int $recordId): bool => $recordId > 0
        ));

        if ($recordIds === []) {
            return [];
        }

        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName('subs') . '.*')
            ->from($db->quoteName('#__facileforms_subrecords', 'subs'))
            ->join(
                'INNER',
                $db->quoteName('#__facileforms_elements', 'els')
                . ' ON ' . $db->quoteName('els.id') . ' = ' . $db->quoteName('subs.element')
            )
            ->whereIn($db->quoteName('subs.record'), $recordIds, ParameterType::INTEGER)
            ->order([
                $db->quoteName('subs.record'),
                $db->quoteName('els.ordering'),
                $db->quoteName('subs.id'),
            ]);
        $db->setQuery($query);
        $subrecordsByRecord = [];

        foreach ($this->loadObjectRows() as $subrecord) {
            $subrecordsByRecord[self::intValue($subrecord->record ?? 0)][] = $subrecord;
        }

        return $subrecordsByRecord;
    }

    /**
     * @param array<mixed> $ids
     */
    public function markExported(array $ids): void
    {
        $ids = array_values(array_filter(self::intList($ids)));
        if (!$ids) {
            return;
        }
        $db = $this->getDatabase();

        foreach (array_chunk($ids, self::BULK_ID_BATCH_SIZE) as $idBatch) {
            $query = $db->createQuery()
                ->update($db->quoteName('#__facileforms_records'))
                ->set($db->quoteName('exported') . ' = 1')
                ->whereIn($db->quoteName('id'), $idBatch, ParameterType::INTEGER);
            $db->setQuery($query)->execute();
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function loadAssocRows(): array
    {
        $rows = $this->getDatabase()->loadAssocList();

        if (!is_array($rows)) {
            return [];
        }

        $normalized = [];

        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }

            $normalizedRow = [];
            foreach ($row as $key => $value) {
                if (is_string($key)) {
                    $normalizedRow[$key] = $value;
                }
            }
            $normalized[] = $normalizedRow;
        }

        return $normalized;
    }

    /**
     * @return list<\stdClass>
     */
    private function loadObjectRows(): array
    {
        $rows = $this->getDatabase()->loadObjectList();

        if (!is_array($rows)) {
            return [];
        }

        $objects = [];
        foreach ($rows as $row) {
            if ($row instanceof \stdClass) {
                $objects[] = $row;
            }
        }

        return $objects;
    }

    /**
     * @param mixed $values
     * @return list<int>
     */
    private static function intList(mixed $values): array
    {
        if (!is_array($values)) {
            return [];
        }

        $result = [];
        foreach ($values as $value) {
            $result[] = self::intValue($value);
        }

        return $result;
    }

    private static function intValue(mixed $value): int
    {
        if (is_int($value)) {
            return $value;
        }

        if (is_bool($value)) {
            return $value ? 1 : 0;
        }

        if (is_float($value)) {
            return (int) $value;
        }

        return is_string($value) && is_numeric($value) ? (int) $value : 0;
    }

    private static function stringValue(mixed $value): string
    {
        if (is_string($value)) {
            return $value;
        }

        if (is_int($value) || is_float($value) || is_bool($value)) {
            return (string) $value;
        }

        return '';
    }
}
