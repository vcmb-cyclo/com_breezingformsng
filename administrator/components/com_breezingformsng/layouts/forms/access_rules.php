<?php

declare(strict_types=1);

\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;

/** @var array{categories: array<mixed>, groups: array<mixed>, html: string} $displayData */
$policy = [
    'categories' => $displayData['categories'],
    'groups' => $displayData['groups'],
    'labels' => [
        'allow' => Text::_('JLIB_RULES_ALLOWED'),
        'deny' => Text::_('JLIB_RULES_NOT_ALLOWED'),
        'inheritAllow' => Text::_('JLIB_RULES_ALLOWED_INHERITED'),
        'inheritDeny' => Text::_('JLIB_RULES_NOT_ALLOWED_INHERITED'),
        'locked' => Text::_('JLIB_RULES_NOT_ALLOWED_LOCKED'),
        'admin' => Text::_('JLIB_RULES_ALLOWED_ADMIN'),
    ],
];
?>
<fieldset data-bf-policy="<?= htmlspecialchars(json_encode($policy, JSON_THROW_ON_ERROR), ENT_QUOTES, 'UTF-8'); ?>">
    <legend class="visually-hidden"><?= Text::_('JCONFIG_PERMISSIONS_LABEL'); ?></legend>
    <?= $displayData['html']; ?>
</fieldset>
