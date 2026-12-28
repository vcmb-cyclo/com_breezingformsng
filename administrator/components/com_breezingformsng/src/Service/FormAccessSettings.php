<?php

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Administrator\Service;

\defined('_JEXEC') or die;

use Joomla\CMS\Access\Rules;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Form\FormFactoryInterface;
use Joomla\CMS\Language\Text;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Vcmb\Component\BreezingformsNG\Site\Service\Security\FormAccess;
use Vcmb\Component\BreezingformsNG\Administrator\Helper\Cast;

final class FormAccessSettings
{
    public function __construct(private readonly DatabaseInterface $db)
    {
    }

    public function form(object $item, FormFactoryInterface $factory): Form
    {
        $form = $factory->createForm('com_breezingformsng.frontend-access', ['control' => '']);
        $form->loadFile(JPATH_ADMINISTRATOR . '/components/com_breezingformsng/forms/frontend-access.xml');
        $rules = json_decode((string) ($item->acl_rules ?? '{}'), true, 512, JSON_THROW_ON_ERROR);
        $path = (new FormAccess($this->db))->categories((int) ($item->catid ?? 0));
        $form->bind([
            'category_asset_id' => Cast::int($path[array_key_last($path)]['asset_id'] ?? 0),
            'bf_mode' => $item->bf_mode ?? 'inherit',
            'access' => (int) ($item->access ?? 0),
            'rules' => is_array($rules) ? $rules : [],
        ]);

        return $form;
    }

    public function validateLevel(int $level): void
    {
        if ($level === 0) {
            return;
        }

        $query = $this->db->createQuery()->select($this->db->quoteName('id'))
            ->from($this->db->quoteName('#__viewlevels'))->where($this->db->quoteName('id') . ' = :level')
            ->bind(':level', $level, ParameterType::INTEGER);
        if ($level < 0 || !(int) $this->db->setQuery($query)->loadResult()) {
            throw new \InvalidArgumentException(Text::_('COM_BREEZINGFORMSNG_FORM_ACCESS_INVALID'));
        }
    }

    /** @param array<mixed> $posted */
    public static function encodeRules(array $posted): string
    {
        $actions = [];
        foreach (FormAccess::ACTIONS as $action) {
            if (isset($posted[$action])) {
                $groups = self::grants($posted[$action]);
                if ($groups !== []) {
                    $actions[$action] = $groups;
                }
            }
        }

        return (string) new Rules($actions);
    }

    /** @return array<int, bool> */
    private static function grants(mixed $groups): array
    {
        if (!is_array($groups)) {
            throw new \InvalidArgumentException(Text::_('COM_BREEZINGFORMSNG_FORM_ACCESS_INVALID'));
        }

        $rules = [];
        foreach ($groups as $group => $grant) {
            if ($grant === '') {
                continue;
            }
            if (!ctype_digit((string) $group) || (int) $group < 1 || !in_array($grant, [0, 1, '0', '1', false, true], true)) {
                throw new \InvalidArgumentException(Text::_('COM_BREEZINGFORMSNG_FORM_ACCESS_INVALID'));
            }
            $rules[(int) $group] = (bool) $grant;
        }

        return $rules;
    }
}
