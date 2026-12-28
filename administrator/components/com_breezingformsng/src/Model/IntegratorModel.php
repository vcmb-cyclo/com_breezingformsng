<?php
/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2024-2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 *
 * Source history: admin/integrator.class.php (git mv — Phase 3).
 */

namespace Vcmb\Component\BreezingformsNG\Administrator\Model;

\defined('_JEXEC') or die;

use Vcmb\Component\BreezingformsNG\Administrator\Service\ReferenceTablePlan;
use Vcmb\Component\BreezingformsNG\Administrator\Service\TableOwner;
use Joomla\CMS\Date\Date;
use Joomla\CMS\MVC\Model\BaseDatabaseModel;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Vcmb\Component\BreezingformsNG\Administrator\Service\IntegratorVersioning;
use Vcmb\Component\BreezingformsNG\Site\Service\Integration\IntegratorCriteriaPolicy;
use Vcmb\Component\BreezingformsNG\Administrator\Helper\Cast;

class IntegratorModel extends BaseDatabaseModel
{
    private function db(): DatabaseInterface
    {
        return $this->getDatabase();
    }

    /** The trashed state of a rule (the Joomla value). */
    public const int TRASHED = -2;

    public function getRule(int $id): ?\stdClass
    {
        $db = $this->db();
        $query = $db->createQuery()
            ->select([
                'rules.*',
                'rules.id AS id',
                "CONCAT(" . $db->quote($db->getPrefix()) . ", rules.reference_table) AS reference_table",
                'forms.name AS form_name',
                'forms.id AS form_id',
            ])
            ->from($db->quoteName('#__facileforms_integrator_rules', 'rules'))
            ->join('INNER', $db->quoteName('#__facileforms_forms', 'forms') . ' ON rules.form_id = forms.id')
            ->where('rules.id = :id')
            ->group('rules.id')
            ->bind(':id', $id, ParameterType::INTEGER);
        $db->setQuery($query);
        $rows = $db->loadObjectList();
        return count($rows) === 1 ? $rows[0] : null;
    }

    /**
     * @return list<\stdClass>
     */
    public function getItems(int $ruleId): array
    {
        $db = $this->db();
        $query = $db->createQuery()
            ->select(['items.*', 'elements.name AS element_name', 'elements.type AS element_type'])
            ->from($db->quoteName('#__facileforms_integrator_items', 'items'))
            ->join('INNER', $db->quoteName('#__facileforms_elements', 'elements') . ' ON elements.id = items.element_id')
            ->where('items.rule_id = :ruleId')
            ->group('items.id')
            ->order('items.id DESC')
            ->bind(':ruleId', $ruleId, ParameterType::INTEGER);
        $db->setQuery($query);
        return $db->loadObjectList() ?: [];
    }

    /**
     * @param list<string> $tables Full table names
     *
     * @return array<string, string> The TableOwner of each table
     */
    public function getTableOwners(array $tables): array
    {
        $prefix = $this->db()->getPrefix();
        $components = $this->getComponentElements();
        $owners = [];

        foreach ($tables as $table) {
            $owners[$table] = TableOwner::of($table, $prefix, $components);
        }

        return $owners;
    }

    /**
     * Creates a table holding one column for each input field of the form, then
     * the rule filling it, its fields already mapped. Existing tables are never
     * touched.
     *
     * @return array{id: int, table: string, columns: int}
     *
     * @throws \InvalidArgumentException With the language key telling why nothing was created
     */
    public function createRuleWithNewTable(
        string $name,
        int $formId,
        string $newTable,
        string $type,
        string $comment = ''
    ): array {
        $db = $this->db();
        $table = ReferenceTablePlan::tableName(
            $newTable,
            $db->getPrefix(),
            array_values($db->getTableList()),
            $this->getComponentElements()
        );
        $columns = ReferenceTablePlan::columns(array_values($this->getFormElements($formId)));

        if ($columns === []) {
            throw new \InvalidArgumentException('COM_BREEZINGFORMSNG_INTEGRATOR_NEW_TABLE_NO_FIELD');
        }

        $db->setQuery(ReferenceTablePlan::createStatement(
            $table,
            $columns,
            static fn (string $identifier): string => $db->quoteName($identifier)
        ))->execute();

        $ruleId = $this->saveRule($name, $formId, $table, $type, $comment);

        foreach ($columns as $column) {
            $elementId = $column['element'];
            $columnName = $column['column'];
            $query = $db->createQuery()
                ->insert($db->quoteName('#__facileforms_integrator_items'))
                ->columns($db->quoteName(['rule_id', 'element_id', 'reference_column']))
                ->values(':ruleId, :elementId, :referenceColumn')
                ->bind(':ruleId', $ruleId, ParameterType::INTEGER)
                ->bind(':elementId', $elementId, ParameterType::INTEGER)
                ->bind(':referenceColumn', $columnName, ParameterType::STRING);
            $db->setQuery($query)->execute();
        }

        // One version holding every mapped field.
        $this->touchRule($ruleId);

        return ['id' => $ruleId, 'table' => $table, 'columns' => \count($columns)];
    }

    /**
     * @return list<string>
     */
    private function getComponentElements(): array
    {
        $db = $this->db();
        $elements = $db->setQuery(
            $db->createQuery()
                ->select($db->quoteName('element'))
                ->from($db->quoteName('#__extensions'))
                ->where($db->quoteName('type') . ' = ' . $db->quote('component'))
        )->loadColumn() ?: [];

        return array_values(array_map('strval', $elements));
    }

    /**
     * @return list<string>
     */
    public function getTableNames(): array
    {
        return $this->db()->getTableList();
    }

    /**
     * @return array<string, mixed>
     */
    public function getTableColumns(string $table): array
    {
        try {
            return $this->db()->getTableColumns($table) ?: [];
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * @return list<\stdClass>
     */
    public function getForms(string $filter = 'all'): array
    {
        $db    = $this->db();
        $query = $db->createQuery()
            ->select(['id', 'name', 'published'])
            ->from($db->quoteName('#__facileforms_forms', 'forms'));

        match ($filter) {
            'published'   => $query->where('forms.published = 1'),
            'unpublished' => $query->where('forms.published = 0'),
            default       => null,
        };

        $db->setQuery($query);
        return $db->loadObjectList() ?: [];
    }

    /**
     * @return list<\stdClass>
     */
    public function getFormElements(int $formId): array
    {
        $db = $this->db();
        $query = $db->createQuery()
            ->select(['id', 'name', 'type'])
            ->from($db->quoteName('#__facileforms_elements'))
            ->where('form = :formId')
            ->bind(':formId', $formId, ParameterType::INTEGER);
        $db->setQuery($query);
        return $db->loadObjectList() ?: [];
    }

    public function saveRule(
        string $name,
        int $formId,
        string $referenceTable,
        string $type,
        string $comment = ''
    ): int {
        $db  = $this->db();
        $pfx = $db->getPrefix();
        $tbl = str_starts_with($referenceTable, $pfx)
            ? substr($referenceTable, \strlen($pfx))
            : $referenceTable;
        $type = \in_array($type, ['insert', 'update'], true) ? $type : 'insert';
        $now = (new Date())->toSql();
        $username = (string) $this->getCurrentUser()->username;
        $comment = trim($comment);

        $query = $db->createQuery()
            ->insert($db->quoteName('#__facileforms_integrator_rules'))
            ->columns($db->quoteName([
                'name', 'comment', 'form_id', 'reference_table', 'type',
                'created', 'created_by', 'modified', 'modified_by',
            ]))
            ->values(':name, :comment, :formId, :referenceTable, :type, :now, :username, :now2, :username2')
            ->bind(':comment', $comment, ParameterType::STRING)
            ->bind(':now', $now, ParameterType::STRING)
            ->bind(':now2', $now, ParameterType::STRING)
            ->bind(':username', $username, ParameterType::STRING)
            ->bind(':username2', $username, ParameterType::STRING)
            ->bind(':name', $name, ParameterType::STRING)
            ->bind(':formId', $formId, ParameterType::INTEGER)
            ->bind(':referenceTable', $tbl, ParameterType::STRING)
            ->bind(':type', $type, ParameterType::STRING);
        $db->setQuery($query)->execute();
        $id = Cast::int($db->insertid());
        $this->versions()->record($id);

        return $id;
    }

    public function versions(): IntegratorVersioning
    {
        return new IntegratorVersioning($this->db());
    }

    /**
     * Stamps the date and the author of the last change of a rule.
     */
    public function touchRule(int $ruleId): void
    {
        if ($ruleId <= 0) {
            return;
        }

        $db       = $this->db();
        $now      = (new Date())->toSql();
        $username = (string) $this->getCurrentUser()->username;
        $query    = $db->createQuery()
            ->update($db->quoteName('#__facileforms_integrator_rules'))
            ->set($db->quoteName('modified') . ' = :now')
            ->set($db->quoteName('modified_by') . ' = :username')
            ->where($db->quoteName('id') . ' = :id')
            ->bind(':now', $now, ParameterType::STRING)
            ->bind(':username', $username, ParameterType::STRING)
            ->bind(':id', $ruleId, ParameterType::INTEGER);
        $db->setQuery($query)->execute();
        $this->versions()->record($ruleId);
    }

    /**
     * Permanently deletes the trashed rules among the ids, with their items
     * and criteria. A rule that is not in the trash is never deleted.
     *
     * @param array<int|string, mixed> $ids
     *
     * @return array{deleted: list<int>, refused: list<int>}
     */
    public function deleteRules(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map(Cast::int(...), $ids))));
        if (empty($ids)) {
            return ['deleted' => [], 'refused' => []];
        }
        $db = $this->db();
        $db->transactionStart();

        try {
            $trashedIds = $this->lockRules($ids, self::TRASHED);

            if ($trashedIds !== []) {
                $versions = $this->versions();
                foreach ($trashedIds as $id) {
                    $versions->deleteHistory($id);
                }

                $tables = [
                    ['#__facileforms_integrator_items', 'rule_id'],
                    ['#__facileforms_integrator_criteria_form', 'rule_id'],
                    ['#__facileforms_integrator_criteria_joomla', 'rule_id'],
                    ['#__facileforms_integrator_criteria_fixed', 'rule_id'],
                    ['#__facileforms_integrator_rules', 'id'],
                ];
                foreach ($tables as [$table, $column]) {
                    $query = $db->createQuery()
                        ->delete($db->quoteName($table))
                        ->whereIn($db->quoteName($column), $trashedIds, ParameterType::INTEGER);
                    $db->setQuery($query)->execute();
                }
            }

            $db->transactionCommit();
        } catch (\Throwable $exception) {
            $db->transactionRollback();

            throw $exception;
        }

        return ['deleted' => $trashedIds, 'refused' => array_values(array_diff($ids, $trashedIds))];
    }

    /**
     * @param list<int> $ids
     * @return list<int>
     */
    private function lockRules(array $ids, ?int $state = null): array
    {
        $db = $this->db();
        $query = $db->createQuery()
            ->select($db->quoteName('id'))
            ->from($db->quoteName('#__facileforms_integrator_rules'))
            ->whereIn($db->quoteName('id'), $ids, ParameterType::INTEGER)
            ->order($db->quoteName('id'));

        if ($state !== null) {
            $query->where($db->quoteName('published') . ' = :state')
                ->bind(':state', $state, ParameterType::INTEGER);
        }

        // Set the raw SQL on the query object so the bound values are retained.
        $query->setQuery((string) $query . ' FOR UPDATE');

        return array_values(array_map('intval', $db->setQuery($query)->loadColumn() ?: []));
    }

    /**
     * Moves the rules to the trash: a trashed rule never runs.
     *
     * @param array<int|string, mixed> $ids
     */
    public function trashRules(array $ids): int
    {
        $ids = array_values(array_unique(array_filter(array_map(Cast::int(...), $ids))));
        $count = 0;

        foreach ($ids as $id) {
            $this->publishRule($id, self::TRASHED);
            $count++;
        }

        return $count;
    }

    public function publishRule(int $id, int $state): void
    {
        $db = $this->db();
        $db->transactionStart();

        try {
            // Serialize restoration with deletion before touching version history.
            if ($this->lockRules([$id]) !== []) {
                $this->versions()->keepOrigin($id);
                $query = $db->createQuery()
                    ->update($db->quoteName('#__facileforms_integrator_rules'))
                    ->set($db->quoteName('published') . ' = :state')
                    ->where($db->quoteName('id') . ' = :id')
                    ->bind(':state', $state, ParameterType::INTEGER)
                    ->bind(':id', $id, ParameterType::INTEGER);
                $db->setQuery($query)->execute();
                $this->touchRule($id);
            }

            $db->transactionCommit();
        } catch (\Throwable $exception) {
            $db->transactionRollback();

            throw $exception;
        }
    }

    /**
     * @return list<\stdClass>
     */
    public function getCriteria(int $ruleId): array
    {
        $db = $this->db();
        $query = $db->createQuery()
            ->select(['crit.*', 'elements.name AS element_name', 'elements.type AS element_type'])
            ->from($db->quoteName('#__facileforms_integrator_criteria_form', 'crit'))
            ->join('INNER', $db->quoteName('#__facileforms_elements', 'elements') . ' ON elements.id = crit.element_id')
            ->where('crit.rule_id = :ruleId')
            ->group('crit.id')
            ->order('crit.id DESC')
            ->bind(':ruleId', $ruleId, ParameterType::INTEGER);
        $db->setQuery($query);
        return $db->loadObjectList() ?: [];
    }

    public function addCriteria(int $ruleId, string $operator, string $referenceColumn, int $elementId, string $andor): void
    {
        if (!IntegratorCriteriaPolicy::allowsOperator($operator)) {
            return;
        }
        $andor = IntegratorCriteriaPolicy::allowsConnector($andor) ? $andor : 'AND';
        $db    = $this->db();
        $query = $db->createQuery()
            ->insert($db->quoteName('#__facileforms_integrator_criteria_form'))
            ->columns($db->quoteName(['rule_id', 'operator', 'reference_column', 'element_id', 'andor']))
            ->values(':ruleId, :operator, :referenceColumn, :elementId, :andor')
            ->bind(':ruleId', $ruleId, ParameterType::INTEGER)
            ->bind(':operator', $operator, ParameterType::STRING)
            ->bind(':referenceColumn', $referenceColumn, ParameterType::STRING)
            ->bind(':elementId', $elementId, ParameterType::INTEGER)
            ->bind(':andor', $andor, ParameterType::STRING);
        $db->setQuery($query)->execute();
        $this->touchRule($ruleId);
    }

    public function removeCriteria(int $id): void
    {
        $db    = $this->db();
        $query = $db->createQuery()
            ->delete($db->quoteName('#__facileforms_integrator_criteria_form'))
            ->where($db->quoteName('id') . ' = :id')
            ->bind(':id', $id, ParameterType::INTEGER);
        $db->setQuery($query)->execute();
    }

    /**
     * @return list<\stdClass>
     */
    public function getCriteriaJoomla(int $ruleId): array
    {
        $db = $this->db();
        $query = $db->createQuery()
            ->select('crit.*')
            ->from($db->quoteName('#__facileforms_integrator_criteria_joomla', 'crit'))
            ->where('crit.rule_id = :ruleId')
            ->group('crit.id')
            ->order('crit.id DESC')
            ->bind(':ruleId', $ruleId, ParameterType::INTEGER);
        $db->setQuery($query);
        return $db->loadObjectList() ?: [];
    }

    public function addCriteriaJoomla(int $ruleId, string $operator, string $referenceColumn, string $joomlaObject, string $andor): void
    {
        if (!IntegratorCriteriaPolicy::allowsOperator($operator)) {
            return;
        }
        $allowed = ['Userid', 'Username', 'Language', 'Date'];
        $joomlaObject = \in_array($joomlaObject, $allowed, true) ? $joomlaObject : 'Userid';
        $andor = IntegratorCriteriaPolicy::allowsConnector($andor) ? $andor : 'AND';
        $db      = $this->db();
        $query   = $db->createQuery()
            ->insert($db->quoteName('#__facileforms_integrator_criteria_joomla'))
            ->columns($db->quoteName(['rule_id', 'operator', 'reference_column', 'joomla_object', 'andor']))
            ->values(':ruleId, :operator, :referenceColumn, :joomlaObject, :andor')
            ->bind(':ruleId', $ruleId, ParameterType::INTEGER)
            ->bind(':operator', $operator, ParameterType::STRING)
            ->bind(':referenceColumn', $referenceColumn, ParameterType::STRING)
            ->bind(':joomlaObject', $joomlaObject, ParameterType::STRING)
            ->bind(':andor', $andor, ParameterType::STRING);
        $db->setQuery($query)->execute();
        $this->touchRule($ruleId);
    }

    public function removeCriteriaJoomla(int $id): void
    {
        $db    = $this->db();
        $query = $db->createQuery()
            ->delete($db->quoteName('#__facileforms_integrator_criteria_joomla'))
            ->where($db->quoteName('id') . ' = :id')
            ->bind(':id', $id, ParameterType::INTEGER);
        $db->setQuery($query)->execute();
    }

    /**
     * @return list<\stdClass>
     */
    public function getCriteriaFixed(int $ruleId): array
    {
        $db = $this->db();
        $query = $db->createQuery()
            ->select('crit.*')
            ->from($db->quoteName('#__facileforms_integrator_criteria_fixed', 'crit'))
            ->where('crit.rule_id = :ruleId')
            ->group('crit.id')
            ->order('crit.id DESC')
            ->bind(':ruleId', $ruleId, ParameterType::INTEGER);
        $db->setQuery($query);
        return $db->loadObjectList() ?: [];
    }

    public function addCriteriaFixed(int $ruleId, string $operator, string $referenceColumn, string $fixedValue, string $andor): void
    {
        if (!IntegratorCriteriaPolicy::allowsOperator($operator)) {
            return;
        }
        $andor = IntegratorCriteriaPolicy::allowsConnector($andor) ? $andor : 'AND';
        $db    = $this->db();
        $query = $db->createQuery()
            ->insert($db->quoteName('#__facileforms_integrator_criteria_fixed'))
            ->columns($db->quoteName(['rule_id', 'operator', 'reference_column', 'fixed_value', 'andor']))
            ->values(':ruleId, :operator, :referenceColumn, :fixedValue, :andor')
            ->bind(':ruleId', $ruleId, ParameterType::INTEGER)
            ->bind(':operator', $operator, ParameterType::STRING)
            ->bind(':referenceColumn', $referenceColumn, ParameterType::STRING)
            ->bind(':fixedValue', $fixedValue, ParameterType::STRING)
            ->bind(':andor', $andor, ParameterType::STRING);
        $db->setQuery($query)->execute();
        $this->touchRule($ruleId);
    }

    public function removeCriteriaFixed(int $id): void
    {
        $db    = $this->db();
        $query = $db->createQuery()
            ->delete($db->quoteName('#__facileforms_integrator_criteria_fixed'))
            ->where($db->quoteName('id') . ' = :id')
            ->bind(':id', $id, ParameterType::INTEGER);
        $db->setQuery($query)->execute();
    }

    public function addItem(int $ruleId, int $elementId, string $referenceColumn): void
    {
        $db    = $this->db();
        $query = $db->createQuery()
            ->insert($db->quoteName('#__facileforms_integrator_items'))
            ->columns($db->quoteName(['rule_id', 'element_id', 'reference_column']))
            ->values(':ruleId, :elementId, :referenceColumn')
            ->bind(':ruleId', $ruleId, ParameterType::INTEGER)
            ->bind(':elementId', $elementId, ParameterType::INTEGER)
            ->bind(':referenceColumn', $referenceColumn, ParameterType::STRING);
        $db->setQuery($query)->execute();
        $this->touchRule($ruleId);
    }

    public function removeItem(int $id): void
    {
        $db    = $this->db();
        $query = $db->createQuery()
            ->delete($db->quoteName('#__facileforms_integrator_items'))
            ->where($db->quoteName('id') . ' = :id')
            ->bind(':id', $id, ParameterType::INTEGER);
        $db->setQuery($query)->execute();
    }

    public function saveCode(int $itemId, int $ruleId, string $code): void
    {
        $db    = $this->db();
        $query = $db->createQuery()
            ->update($db->quoteName('#__facileforms_integrator_items'))
            ->set($db->quoteName('code') . ' = :code')
            ->where($db->quoteName('id') . ' = :itemId')
            ->where($db->quoteName('rule_id') . ' = :ruleId')
            ->bind(':code', $code, ParameterType::STRING)
            ->bind(':itemId', $itemId, ParameterType::INTEGER)
            ->bind(':ruleId', $ruleId, ParameterType::INTEGER);
        $db->setQuery($query)->execute();
        $this->touchRule($ruleId);
    }

    /**
     * Saves the comment of a rule, shown in the administration only, and its
     * finalize code when given, as one version.
     */
    public function saveDetails(int $ruleId, string $comment, ?string $finalizeCode = null): void
    {
        $db      = $this->db();
        $comment = trim($comment);
        $query   = $db->createQuery()
            ->update($db->quoteName('#__facileforms_integrator_rules'))
            ->set($db->quoteName('comment') . ' = :comment')
            ->where($db->quoteName('id') . ' = :ruleId')
            ->bind(':comment', $comment, ParameterType::STRING)
            ->bind(':ruleId', $ruleId, ParameterType::INTEGER);

        if ($finalizeCode !== null) {
            $query->set($db->quoteName('finalize_code') . ' = :code')
                ->bind(':code', $finalizeCode, ParameterType::STRING);
        }

        $db->setQuery($query)->execute();
        $this->touchRule($ruleId);
    }

    public function saveFinalizeCode(int $ruleId, string $code): void
    {
        $db    = $this->db();
        $query = $db->createQuery()
            ->update($db->quoteName('#__facileforms_integrator_rules'))
            ->set($db->quoteName('finalize_code') . ' = :code')
            ->where($db->quoteName('id') . ' = :ruleId')
            ->bind(':code', $code, ParameterType::STRING)
            ->bind(':ruleId', $ruleId, ParameterType::INTEGER);
        $db->setQuery($query)->execute();
        $this->touchRule($ruleId);
    }

    public function publishItem(int $id, int $state): void
    {
        $db    = $this->db();
        $query = $db->createQuery()
            ->update($db->quoteName('#__facileforms_integrator_items'))
            ->set($db->quoteName('published') . ' = :state')
            ->where($db->quoteName('id') . ' = :id')
            ->bind(':state', $state, ParameterType::INTEGER)
            ->bind(':id', $id, ParameterType::INTEGER);
        $db->setQuery($query)->execute();
    }
}
