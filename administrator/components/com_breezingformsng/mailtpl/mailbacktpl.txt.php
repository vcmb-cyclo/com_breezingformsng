<?php

use Vcmb\Component\BreezingformsNG\Administrator\Helper\Cast;

/**
* BreezingForms - A Joomla Forms Application
* @package BreezingFormsNG
* @copyright (C) 2008-2020 by Markus Bopp
* @license Released under the terms of the GNU General Public License
 **/

defined('_JEXEC') or die('Direct Access to this location is not allowed.');

/** @var array<array<int, mixed>> $MAILDATA */
if (!isset(
    $RECORD_ID, $NL, $PROCESS_RECORDSAVEDID, $FORM, $PROCESS_FORMID,
    $PROCESS_FORMTITLE, $TITLE, $NAME, $PROCESS_FORMNAME, $SUBMITTED,
    $PROCESS_SUBMITTEDAT, $IP, $PROCESS_SUBMITTERIP, $SUBMITTERID,
    $PROCESS_SUBMITTERID, $SUBMITTERUSERNAME, $PROCESS_SUBMITTERUSERNAME,
    $SUBMITTERFULLNAME, $PROCESS_SUBMITTERFULLNAME, $PROVIDER, $PROCESS_PROVIDER,
    $BROWSER, $PROCESS_BROWSER, $OPSYS, $PROCESS_OPSYS, $MAILDATA
) || !is_array($MAILDATA)) {
    throw new \LogicException('Mail template context is incomplete.');
}
?>

<?php if ($RECORD_ID != ''): ?>
<?php echo $PROCESS_RECORDSAVEDID?> <?php echo $RECORD_ID ?><?php echo $NL ?>
<?php endif; ?>

<?php echo $PROCESS_FORMID?>: <?php echo $FORM ?><?php echo $NL ?>
<?php echo $PROCESS_FORMTITLE ?>: <?php echo $TITLE ?><?php echo $NL ?>
<?php echo $PROCESS_FORMNAME ?>: <?php echo $NAME ?><?php echo $NL ?>
<?php echo $PROCESS_SUBMITTEDAT ?>: <?php echo $SUBMITTED ?><?php echo $NL ?>
<?php echo $PROCESS_SUBMITTERIP ?>: <?php echo $IP ?><?php echo $NL ?>
<?php echo $PROCESS_SUBMITTERID ?>: <?php echo $SUBMITTERID ?><?php echo $NL ?>
<?php echo $PROCESS_SUBMITTERUSERNAME ?>: <?php echo $SUBMITTERUSERNAME ?><?php echo $NL ?>
<?php echo $PROCESS_SUBMITTERFULLNAME ?>: <?php echo $SUBMITTERFULLNAME ?><?php echo $NL ?>
<?php echo $PROCESS_PROVIDER ?>: <?php echo $PROVIDER ?><?php echo $NL ?>
<?php echo $PROCESS_BROWSER ?>: <?php echo $BROWSER ?><?php echo $NL ?>
<?php echo $PROCESS_OPSYS ?>: <?php echo $OPSYS ?><?php echo $NL ?>

<?php foreach ($MAILDATA as $DATA): ?>
<?php echo Cast::string($DATA[_FF_DATA_TITLE]) . ': '
    . Cast::string($DATA[_FF_DATA_VALUE]) . Cast::string($NL) ?>
<?php endforeach; ?>
