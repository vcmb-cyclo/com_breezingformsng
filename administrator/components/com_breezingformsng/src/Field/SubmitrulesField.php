<?php

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Administrator\Field;

\defined('_JEXEC') or die;

use Joomla\CMS\Access\Access;
use Joomla\CMS\Form\Field\RulesField;
use Joomla\CMS\Layout\LayoutHelper;
use Vcmb\Component\BreezingformsNG\Administrator\Helper\Cast;

/** Save local decisions with the form, without Joomla's live asset editor. */
final class SubmitrulesField extends RulesField
{
    protected $type = 'Submitrules';

    /** @return array<string, mixed> */
    #[\Override]
    protected function getLayoutData()
    {
        $data = parent::getLayoutData();
        $data['assetId'] = $data['parentAssetId'] = Cast::int($this->form->getValue('category_asset_id'));
        $data['assetRules'] = new \Joomla\CMS\Access\Rules(is_array($this->value) ? $this->value : []);
        $data['newItem'] = false;

        return $data;
    }

    #[\Override]
    protected function getInput()
    {
        $db = $this->getDatabase();
        $query = $db->createQuery()->select(['id', 'asset_id'])
            ->from($db->quoteName('#__categories'))
            ->where('extension = ' . $db->quote('com_breezingformsng'));
        $inherited = [];
        foreach ($db->setQuery($query)->loadObjectList() as $category) {
            if ((int) $category->asset_id > 0) {
                $rules = Access::getAssetRules((int) $category->asset_id, true);
                $inherited[$category->id] = array_intersect_key(
                    (array) json_decode((string) $rules, true, 512, JSON_THROW_ON_ERROR),
                    array_flip(\Vcmb\Component\BreezingformsNG\Site\Service\Security\FormAccess::ACTIONS)
                );
            }
        }

        $groups = [];
        /** @var \stdClass $group */
        foreach ($this->getUserGroups() as $group) {
            $groups[$group->id] = [
                'path' => $group->path,
                'super' => Access::checkGroup($group->id, 'core.admin') === true,
            ];
        }

        // Keep the Joomla layout. BF saves these rules with the form, never via com_config.
        $html = str_replace('data-onchange-task="permissions.apply"', '', parent::getInput());

        return LayoutHelper::render('forms.access_rules', [
            'categories' => $inherited,
            'groups' => $groups,
            'html' => $html,
        ], JPATH_ADMINISTRATOR . '/components/com_breezingformsng/layouts');
    }
}
