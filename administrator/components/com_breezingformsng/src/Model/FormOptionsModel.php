<?php
/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2024-2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Vcmb\Component\BreezingformsNG\Administrator\Model;

\defined('_JEXEC') or die;

use Vcmb\Component\BreezingformsNG\Administrator\Service\Categories\FormCategory;
use Joomla\CMS\Factory;
use Joomla\CMS\Access\Exception\NotAllowed;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Model\BaseDatabaseModel;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Joomla\Event\Event;
use Vcmb\Component\BreezingformsNG\Administrator\Service\AreaAccess;
use Vcmb\Component\BreezingformsNG\Administrator\Service\FormCodeGuard;
use Vcmb\Component\BreezingformsNG\Administrator\Service\FormAccessSettings;
use Vcmb\Component\BreezingformsNG\Administrator\Service\ItemName;
use Vcmb\Component\BreezingformsNG\Site\Service\Submission\SofortOnlyFormDetector;
use Vcmb\Component\BreezingformsNG\Administrator\Helper\Cast;

/**
 * The options of a form, edited from QuickMode or the advanced options page.
 */
class FormOptionsModel extends BaseDatabaseModel
{
    /** @var list<string> The code columns of the last save whose change was not kept. */
    private array $ignoredCodeColumns = [];

    /**
     * The code columns of the last save that were left as they were because
     * the user does not hold the permission to edit code.
     *
     * @return list<string>
     */
    public function getIgnoredCodeColumns(): array
    {
        return $this->ignoredCodeColumns;
    }

    private function db(): DatabaseInterface
    {
        return $this->getDatabase();
    }

    public function getForm(int $id, bool $forUpdate = false): ?\stdClass
    {
        if ($id <= 0) {
            return null;
        }

        $db = $this->db();
        $q  = $db->createQuery()
            ->select('*')
            ->from($db->quoteName('#__facileforms_forms'))
            ->where($db->quoteName('id') . ' = :id')
            ->bind(':id', $id, ParameterType::INTEGER);

        if ($forUpdate) {
            $q->setQuery((string) $q . ' FOR UPDATE');
        }

        return $db->setQuery($q)->loadObject() ?: null;
    }

    /** The editor's revision includes the tree and options even when version history is disabled. */
    public static function quickmodeRevision(\stdClass $form): string
    {
        $data = (array) $form;
        unset($data['checked_out'], $data['checked_out_time'], $data['debug_mode'], $data['ordering']);

        return hash('sha256', serialize($data));
    }

    /**
     * @param array<string, mixed> $data
     */
    public function saveForm(array $data): int
    {
        $db  = $this->db();
        $now = (new \Joomla\CMS\Date\Date())->toSql();
        $uid = (string) $this->getCurrentUser()->username;
        $id  = Cast::int($data['id'] ?? 0);
        $user = $this->getCurrentUser();
        $editAction = $id > 0 ? 'core.edit' : 'core.create';

        if (!$user->authorise($editAction, 'com_breezingformsng')) {
            throw new NotAllowed(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }

        if ($id > 0) {
            $form = $this->getForm($id);

            if ($form === null) {
                throw new NotAllowed(Text::_('JLIB_APPLICATION_ERROR_NOT_EXIST'), 404);
            }

            if ((int) $form->published === -2) {
                throw new NotAllowed(Text::_('JLIB_APPLICATION_ERROR_EDIT_NOT_PERMITTED'), 403);
            }
        }

        // A form editor may change its content without holding the separate
        // permission to publish, unpublish or trash it.
        if (!$user->authorise('core.edit.state', 'com_breezingformsng')) {
            if ($id > 0) {
                unset($data['published']);
            } else {
                $data['published'] = 0;
            }
        }

        // The code of a form is run by the site: editing the form is not enough to change it.
        $guarded = (new FormCodeGuard())->apply(
            $data,
            $id > 0 ? $this->getForm($id) : null,
            AreaAccess::isAllowed($user, AreaAccess::CODE)
        );
        $data = $guarded['data'];
        $this->ignoredCodeColumns = $guarded['ignored'];

        if ($id > 0 && !empty($data['published'])) {
            $form = $this->getForm($id);

            if (
                $form !== null
                && (new SofortOnlyFormDetector())->requiresReplacementPayment((string) $form->template_areas)
            ) {
                throw new \RuntimeException(Text::_('COM_BREEZINGFORMSNG_QM_SOFORT_ONLY_UNPUBLISHED'));
            }
        }

        // A partial update that leaves the title or the name out keeps the stored one.
        if (($id === 0 || array_key_exists('title', $data)) && trim(Cast::string($data['title'] ?? '')) === '') {
            throw new \RuntimeException(Text::_('COM_BREEZINGFORMSNG_FORMS_TITLEEMPTY'));
        }

        // A stored name that is posted back unchanged is not revalidated: a legacy name stays saveable.
        $nameProblem = $id === 0 || array_key_exists('name', $data)
            ? ItemName::problemOnSave(Cast::string($data['name'] ?? ''), $id > 0 ? Cast::string($this->getForm($id)->name ?? '') : null)
            : null;
        if ($nameProblem !== null) {
            throw new \RuntimeException(Text::_($nameProblem));
        }

        // Only the validated native rules input can write the stored permission column.
        unset($data['acl_rules']);
        // Changing frontend access is an ACL operation, independent of editing the form content.
        if (!$user->authorise('core.admin', 'com_breezingformsng')) {
            unset($data['access'], $data['rules'], $data['bf_mode']);
            if ($id > 0) {
                unset($data['catid']);
            }
        }
        if ($id === 0 || isset($data['bf_mode'])) {
            $data['bf_mode'] = \Vcmb\Component\BreezingformsNG\Site\Service\Security\FrontendMode::validate($data['bf_mode'] ?? 'inherit');
        }
        if (array_key_exists('access', $data)) {
            (new FormAccessSettings($db))->validateLevel(Cast::int($data['access']));
        }
        if (isset($data['rules'])) {
            $data['acl_rules'] = FormAccessSettings::encodeRules((array) $data['rules']);
        }

        $cols = [
            'package', 'catid', 'access', 'bf_mode', 'acl_rules', 'title', 'name', 'description',
            'class1', 'width', 'widthmode', 'height', 'heightmode', 'pages',
            'published', 'ordering', 'runmode', 'prevmode', 'prevwidth', 'autoheight',
            'emailntf', 'emaillog', 'emailxml', 'dblog', 'emailadr',
            'custom_mail_subject', 'alt_mailfrom', 'alt_fromname',
            'email_type', 'email_custom_html', 'email_custom_template',
            'mb_emailntf', 'mb_emaillog', 'mb_emailxml',
            'mb_custom_mail_subject', 'mb_alt_mailfrom', 'mb_alt_fromname',
            'mb_email_type', 'mb_email_custom_html', 'mb_email_custom_template',
            'script1cond', 'script1id', 'script1code',
            'script2cond', 'script2id', 'script2code',
            'piece1cond', 'piece1id', 'piece1code',
            'piece2cond', 'piece2id', 'piece2code',
            'piece3cond', 'piece3id', 'piece3code',
            'piece4cond', 'piece4id', 'piece4code',
            'mailchimp_email_field', 'mailchimp_checkbox_field', 'mailchimp_api_key', 'mailchimp_list_id',
            'mailchimp_double_optin', 'mailchimp_mergevars', 'mailchimp_text_html_mobile_field',
            'mailchimp_send_errors', 'mailchimp_default_type', 'mailchimp_delete_member',
            'mailchimp_unsubscribe_field', 'salesforce_token', 'salesforce_username', 'salesforce_password',
            'salesforce_type', 'salesforce_fields', 'salesforce_enabled', 'dropbox_email', 'dropbox_password',
            'dropbox_folder', 'dropbox_submission_enabled', 'dropbox_submission_types',
        ];

        $sets = [];
        foreach ($cols as $col) {
            // A column the screen did not post keeps its value: only a new form
            // takes its defaults, so a field missing from a screen loses nothing.
            if ($id > 0 && !isset($data[$col])) {
                continue;
            }

            $val = $data[$col] ?? ($col === 'acl_rules' ? '{}' : '');
            $sets[$col] = in_array($col, ['catid', 'access', 'width', 'widthmode', 'height', 'heightmode', 'pages',
                'published', 'ordering', 'runmode', 'prevmode', 'prevwidth', 'autoheight',
                'emailntf', 'emaillog', 'emailxml', 'dblog', 'email_custom_html', 'mb_email_custom_html',
                'email_type', 'mb_email_type', 'mb_emailntf', 'mb_emaillog', 'mb_emailxml',
                'script1cond', 'script1id', 'script2cond', 'script2id',
                'piece1cond', 'piece1id', 'piece2cond', 'piece2id',
                'piece3cond', 'piece3id', 'piece4cond', 'piece4id',
                'mailchimp_double_optin', 'mailchimp_send_errors', 'mailchimp_delete_member',
                'salesforce_enabled', 'dropbox_submission_enabled',
            ], true) ? Cast::int($val) : Cast::string($val);
        }

        // Only a category of the forms is stored; a new form without one takes the default.
        if (isset($sets['catid'])) {
            $sets['catid'] = (new FormCategory($db))->resolve((int) $sets['catid']);
        }

        if ($id > 0) {
            $sets['modified']    = $now;
            $sets['modified_by'] = $uid;

            $q = $db->createQuery()->update($db->quoteName('#__facileforms_forms'));
            foreach ($sets as $col => $val) {
                $q->set($db->quoteName($col) . ' = ' . $db->quote((string) $val));
            }
            $q->set($db->quoteName('modified') . ' = ' . $db->quote($now));
            $q->set($db->quoteName('modified_by') . ' = ' . $db->quote($uid));
            $q->where($db->quoteName('id') . ' = ' . (int) $id);
            $db->setQuery($q)->execute();
        } else {
            $sets['created']    = $now;
            $sets['created_by'] = $uid;
            $sets['modified']   = $now;
            $sets['modified_by']= $uid;

            $q = $db->createQuery()
                ->insert($db->quoteName('#__facileforms_forms'))
                ->columns(array_map(fn($c) => $db->quoteName($c), array_keys($sets)))
                ->values(implode(',', array_map(fn($v) => $db->quote((string) $v), array_values($sets))));
            $db->setQuery($q)->execute();
            $id = Cast::int($db->insertid());
        }

        $this->reorder((string) ($sets['package'] ?? $this->getForm($id)->package ?? ''));

        PluginHelper::importPlugin('breezingforms_addons');
        $this->getDispatcher()
            ->dispatch('onPropertiesSave', new Event('onPropertiesSave', [$id]));

        return $id;
    }

    public function setDebugMode(int $id, int $state): void
    {
        if (!$this->getCurrentUser()->authorise('core.edit', 'com_breezingformsng')) {
            throw new NotAllowed(Text::_('JLIB_APPLICATION_ERROR_EDIT_NOT_PERMITTED'), 403);
        }

        $db = $this->db();
        $db->setQuery(
            $db->createQuery()
                ->update($db->quoteName('#__facileforms_forms'))
                ->set($db->quoteName('debug_mode') . ' = ' . (int) $state)
                ->where($db->quoteName('id') . ' = ' . (int) $id)
        )->execute();
    }

    private function reorder(string $pkg): void
    {
        $db = $this->db();
        $q  = $db->createQuery()
            ->select($db->quoteName('id'))
            ->from($db->quoteName('#__facileforms_forms'))
            ->order($db->quoteName('ordering') . ' ASC, ' . $db->quoteName('id') . ' ASC');

        // The forms of no package are ordered among themselves too, as FormModel does.
        $q->where($db->quoteName('package') . ' = ' . $db->quote($pkg));

        $ids = $db->setQuery($q)->loadColumn() ?: [];
        foreach (array_values($ids) as $pos => $rowId) {
            $db->setQuery(
                $db->createQuery()
                    ->update($db->quoteName('#__facileforms_forms'))
                    ->set($db->quoteName('ordering') . ' = ' . ($pos + 1))
                    ->where($db->quoteName('id') . ' = ' . $db->quote((string) $rowId))
            )->execute();
        }
    }
}
