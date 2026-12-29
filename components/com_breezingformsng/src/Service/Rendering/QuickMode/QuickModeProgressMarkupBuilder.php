<?php

/**
 * BreezingForms NG - A Joomla Forms Application
 *
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2024-2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 **/

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Site\Service\Rendering\QuickMode;

use Vcmb\Component\BreezingformsNG\Administrator\Helper\Cast;

/** Builds the shared Bootstrap QuickMode progress widget. */
final class QuickModeProgressMarkupBuilder
{
    /** @param list<int>|null $inputPages */
    public static function build(
        mixed $progressClass,
        mixed $barClass,
        bool $lastPageThankYou,
        ?array $inputPages = null
    ): string {
        $calculation = $inputPages === null
            ? 'var pages = JQuery(".bfPage").length' . ($lastPageThankYou ? '-1' : '') . ';'
                . 'var result = Math.round(((ff_currentpage-1) / pages)*100);'
            : 'var inputPages=' . json_encode($inputPages, JSON_THROW_ON_ERROR) . ';'
                . 'var index=inputPages.indexOf(Number(ff_currentpage));'
                . 'var result=index<0?100:Math.round(index/Math.max(1,inputPages.length)*100);';
        return '<div class="' . Cast::string($progressClass) . '"><div id="bfProgressBar" class="'
            . Cast::string($barClass) . '"></div></div>
                        <script type="text/javascript">
                        <!--
                        function bfUpdateProgress(){
                            if(' . ($inputPages === null ? 'ff_currentpage > 1' : 'true') . '){
                                ' . $calculation . '
                                JQuery("#bfProgressBar").css("width",result+"%");
                            }else{
                                JQuery("#bfProgressBar").css("width","0%");
                            }
                        }
                        JQuery(document).ready(function(){
                            setInterval("bfUpdateProgress()", 500);
                        });
                        -->
                        </script>';
    }
}
