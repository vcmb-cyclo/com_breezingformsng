<?php
/**
 * BreezingForms NG - A Joomla Forms Application
 * 
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2008-2020 by Markus Bopp
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 * 
 * SPDX-License-Identifier: GPL-2.0-or-later
 **/

defined('_JEXEC') or die('Direct Access to this location is not allowed.');

if (
    !isset($pdfForm, $pdfSubmitted, $pdfIp, $pdfBrowser, $pdfOpsys, $xmldata)
    || !is_array($xmldata)
) {
    throw new \LogicException('PDF attachment template context is incomplete.');
}

use Joomla\CMS\Language\Text;
use Vcmb\Component\BreezingformsNG\Administrator\Helper\Cast;
// IMPORTANT!
// Supported Tags: h1, h2, h3, h4, h5, h6, b, u, i, a, img, p, br, strong, em, font, blockquote, li, ul, ol, hr, td, th, tr, table, sup, sub, small
?>
<table border="1" width="100%">
	<tr>
		<td colspan="2" bgcolor="#cccccc" align="left" valign="middle">
			<h2><?php echo $pdfSubmitted; ?></h2>
		</td>
	</tr>
	<tr>
		<td>
			<strong><?php echo Text::_('COM_BREEZINGFORMSNG_ID') ?>:</strong>
		</td>
		<td>
			<?php echo $pdfForm; ?>
		</td>
	</tr>
	<tr>
		<td>
			<strong><?php echo Text::_('COM_BREEZINGFORMSNG_PROCESS_SUBMITTEDAT') ?>:</strong>
		</td>
		<td>
			<?php echo $pdfSubmitted; ?>
		</td>
	</tr>
	<tr>
		<td>
			<strong><?php echo Text::_('COM_BREEZINGFORMSNG_IP') ?>:</strong>
		</td>
		<td>
			<?php echo $pdfIp; ?>
		</td>
	</tr>
	<tr>
		<td>
			<strong><?php echo Text::_('COM_BREEZINGFORMSNG_BROWSER') ?>:</strong>
		</td>
		<td>
			<?php echo htmlentities($pdfBrowser, ENT_QUOTES, 'UTF-8');  ?>
		</td>
	</tr>
	<tr>
        <td>
            <strong><?php echo Text::_('COM_BREEZINGFORMSNG_PROCESS_OPSYS') ?>:</strong>
        </td>
        <td>
            <?php echo htmlentities($pdfOpsys, ENT_QUOTES, 'UTF-8');  ?>
        </td>
    </tr>
	<tr>
		<td colspan="2" bgcolor="#cccccc">
			<strong><?php echo Text::_('COM_BREEZINGFORMSNG_DATA') ?>:</strong>
		</td>
	</tr>
	<?php
	if (count($xmldata)){
		foreach ($xmldata as $data) {
			/** @var array<int, mixed> $data One submitted value: title, name, value, type… */
			?>
			<tr>
				<td>
					<strong><?php echo wordwrap(htmlentities(Cast::string($data[_FF_DATA_TITLE]), ENT_QUOTES, 'UTF-8'), 40, '<br />', true); ?>:</strong>
				</td>
				<td>
					<?php echo $data[_FF_DATA_TYPE] == 'Signature' && file_exists(JPATH_SITE.'/media/breezingforms/signatures/'.Cast::string($data[_FF_DATA_VALUE])) ? '<img src="'.JPATH_SITE.'/media/breezingforms/signatures/'.Cast::string($data[_FF_DATA_VALUE]).'" />' : nl2br(htmlentities(substr(Cast::string(is_array($data[_FF_DATA_VALUE]) ? implode('|', array_map(Cast::string(...), $data[_FF_DATA_VALUE])) : $data[_FF_DATA_VALUE]),0,10000), ENT_QUOTES, 'UTF-8')); ?>
				</td>
			</tr>
			<?php
		}
	}
	?>
</table>
