<?php

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Site\Service\Security;

\defined('_JEXEC') or die;

use Joomla\CMS\Access\Access;
use Joomla\CMS\Access\Exception\NotAllowed;
use Joomla\CMS\Access\Rules;
use Joomla\CMS\Language\Text;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Vcmb\Component\BreezingformsNG\Administrator\Helper\Cast;

/** The same frontend controls apply to component, module and content-plugin forms. */
final class FormAccess
{
    public const UPLOAD = 'breezingformsng.upload';
    public const PAY = 'breezingformsng.pay';
    public const VIEWRECORDS = 'breezingformsng.viewrecords';
    public const EXPORTRECORDS = 'breezingformsng.exportrecords';
    public const DELETERECORDS = 'breezingformsng.deleterecords';
    public const ACTIONS = [self::UPLOAD, self::PAY, self::VIEWRECORDS, self::EXPORTRECORDS, self::DELETERECORDS];

    /** @var array<int, list<array<string, mixed>>> */
    private array $paths = [];

    public function __construct(private readonly DatabaseInterface $db)
    {
    }

    /** @return list<array<string, mixed>> */
    public function categories(int $categoryId): array
    {
        if (isset($this->paths[$categoryId])) {
            return $this->paths[$categoryId];
        }
        $query = $this->db->createQuery()
            ->select($this->db->quoteName(['parent.id', 'parent.alias', 'parent.title', 'parent.params', 'parent.published', 'parent.access', 'parent.asset_id']))
            ->from($this->db->quoteName('#__categories', 'category'))
            ->join('INNER', $this->db->quoteName('#__categories', 'parent')
                . ' ON ' . $this->db->quoteName('parent.lft') . ' <= ' . $this->db->quoteName('category.lft')
                . ' AND ' . $this->db->quoteName('parent.rgt') . ' >= ' . $this->db->quoteName('category.rgt'))
            ->where($this->db->quoteName('category.id') . ' = :categoryId')
            ->where($this->db->quoteName('category.extension') . ' = :extension')
            ->where($this->db->quoteName('parent.extension') . ' = :parentExtension')
            ->order($this->db->quoteName('parent.lft'));
        $extension = 'com_breezingformsng';
        $query->bind(':categoryId', $categoryId, ParameterType::INTEGER)
            ->bind(':extension', $extension)->bind(':parentExtension', $extension);

        return $this->paths[$categoryId] = $this->db->setQuery($query)->loadAssocList();
    }

    public function assertCanOpen(\stdClass|\Vcmb\Component\BreezingformsNG\Site\Table\FormTable $form, ?User $user): void
    {
        if (
            $user === null || (int) $form->published !== 1 || !FormAccessPolicy::allows(
                (int) $form->access,
                array_values(array_map('intval', $user->getAuthorisedViewLevels())),
                $this->categories((int) $form->catid)
            )
        ) {
            throw new NotAllowed(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }
    }

    public function allows(\stdClass|\Vcmb\Component\BreezingformsNG\Site\Table\FormTable $form, ?User $user, string $action): bool
    {
        $path = $this->categories((int) $form->catid);
        $asset = Cast::int($path[array_key_last($path)]['asset_id'] ?? 0);

        return $this->granted($asset, (string) ($form->acl_rules ?? '{}'), $user, $action);
    }

    public function granted(int $asset, string $local, ?User $user, string $action): bool
    {
        if ($user === null) {
            return false;
        }
        if ($user->authorise('core.admin')) {
            return true;
        }
        if ($asset < 1 || !in_array($action, self::ACTIONS, true)) {
            return false;
        }
        $rules = new Rules((string) Access::getAssetRules($asset, true));
        $rules->mergeCollection([json_decode($local, true, 512, JSON_THROW_ON_ERROR)]);

        return $rules->allow($action, $user->getAuthorisedGroups()) === true;
    }

    public function requireAction(\stdClass|\Vcmb\Component\BreezingformsNG\Site\Table\FormTable $form, ?User $user, string $action): void
    {
        $this->assertCanOpen($form, $user);
        if (!$this->allows($form, $user, $action)) {
            throw new NotAllowed(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }
    }
}
