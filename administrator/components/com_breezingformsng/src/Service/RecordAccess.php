<?php

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Administrator\Service;

\defined('_JEXEC') or die;

use Joomla\CMS\Access\Exception\NotAllowed;
use Joomla\CMS\Language\Text;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\QueryInterface;
use Vcmb\Component\BreezingformsNG\Site\Service\Security\FormAccess;
use Vcmb\Component\BreezingformsNG\Administrator\Helper\Cast;

final class RecordAccess
{
    public function __construct(private DatabaseInterface $db, private User $user)
    {
    }

    public function restrict(QueryInterface $query, string $column, string $action = FormAccess::VIEWRECORDS): void
    {
        if ($this->user->authorise('core.admin')) {
            return;
        }
        $db = $this->db;
        $forms = $db->createQuery()
            ->select(['f.id', 'f.acl_rules', 'c.asset_id'])
            ->from($db->quoteName('#__facileforms_forms', 'f'))
            ->join('INNER', $db->quoteName('#__categories', 'c') . ' ON c.id = f.catid')
            ->where('c.extension = ' . $db->quote('com_breezingformsng'));
        $access = new FormAccess($db);
        $ids = [];
        foreach ($db->setQuery($forms)->loadObjectList() as $form) {
            $asset = (int) $form->asset_id;
            $rules = (string) ($form->acl_rules ?? '{}');
            if (
                $access->granted($asset, $rules, $this->user, FormAccess::VIEWRECORDS)
                && ($action === FormAccess::VIEWRECORDS || $access->granted($asset, $rules, $this->user, $action))
            ) {
                $ids[] = (int) $form->id;
            }
        }
        $query->where($ids === [] ? '1 = 0' : $db->quoteName($column) . ' IN (' . implode(',', $ids) . ')');
    }

    public function canExport(int $recordId = 0): bool
    {
        $query = $this->db->createQuery()->select('id')
            ->from($this->db->quoteName('#__facileforms_records'));
        if ($recordId > 0) {
            $query->where('id = ' . $recordId);
        }
        $this->restrict($query, 'form', FormAccess::EXPORTRECORDS);

        return (bool) $this->db->setQuery($query, 0, 1)->loadResult();
    }

    /** @param array<mixed> $ids */
    public function check(array $ids, string $action = FormAccess::VIEWRECORDS): void
    {
        if ($this->user->authorise('core.admin') || !$ids) {
            return;
        }
        $ids = array_unique(array_map(Cast::int(...), $ids));
        $query = $this->db->createQuery()->select('COUNT(*)')
            ->from($this->db->quoteName('#__facileforms_records'))
            ->where('id IN (' . implode(',', $ids) . ')');
        $this->restrict($query, 'form', $action);
        if ((int) $this->db->setQuery($query)->loadResult() !== count($ids)) {
            throw new NotAllowed(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }
    }
}
