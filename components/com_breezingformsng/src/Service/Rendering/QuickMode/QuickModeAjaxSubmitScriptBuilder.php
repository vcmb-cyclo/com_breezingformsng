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

/** Builds the OnePage AJAX submit callback. */
final class QuickModeAjaxSubmitScriptBuilder
{
    /**
     * @param string $formElementId HTML id of the form, "ff_form<id>".
     * The messages and the redirect URL are JSON-encoded JavaScript strings.
     */
    public static function build(
        string $formElementId,
        bool $hasLastPage,
        string $errorMessage,
        string $successMessage,
        string $savedWithErrorMessage,
        string $unconfirmedMessage,
        string $redirectUrl,
        string $newline,
        ?int $thankYouPage = null,
    ): string {
        $form = 'JQuery("#' . $formElementId . '")';
        $thankYou = $thankYouPage === null ? 'JQuery(".bfPage").last()' : 'JQuery("#bfPage' . $thankYouPage . '")';
        $leave = [
            'if(typeof crbc_cart_url != "undefined"){',
            '    location.href = crbc_cart_url;',
            '}else{',
            '    location.href = ' . $redirectUrl . ';',
            '}',
        ];
        $lines = [
            // The form stays filled in: the visitor can correct it and send it again.
            'function bf_submit_not_done(message){',
            '    bfSubmitSpinner.stop();',
            '    JQuery("#bfSubmitMessage").css("visibility","hidden").css("display","none");',
            '    JQuery(".bfPage").css("pointer-events","auto");',
            '    JQuery(".bfPage").css("opacity","1.0");',
            '    JQuery(".bfCustomSubmitButton").prop("disabled", false);',
            '    bf_restore_submitbutton();',
            '    alert(message);',
            '}',
            'function bf_ajax_submit(){',
            '    var url = ' . $form . '.attr("action"); // the script where you handle the form input.',
            '    var transport = new XMLHttpRequest();',
            '    var posting = JQuery.ajax({',
            '        type: "POST",',
            '        url: url,',
            '        data: ' . $form . '.serialize(),',
            '        dataType: "html",',
            '        xhr: function(){ return transport; }',
            '    });',
            '',
            '    JQuery(".bfPage").css("pointer-events","none");',
            '    JQuery(".bfPage").css("opacity","0.4");',
            '    JQuery("#remodal-thankyou-msg").html("");',
            '',
            '    posting.fail(function(jqXHR, textStatus, errorThrown) {',
            '        console.log(errorThrown);',
            '        console.log(jqXHR);',
            '        bf_submit_not_done(' . $errorMessage . ' + ": " + textStatus);',
            '    });',
            '',
            '    posting.done(function( data ) {',
            '        JQuery("#bfSubmitMessage").css("visibility","hidden");',
            '        JQuery("#bfSubmitMessage").css("display","none");',
            '        JQuery("#bfSubmitMessage").css("z-index","999999");',
            '        var reply = bfSubmitReply.read(data);',
            '        if(reply.outcome === "unconfirmed"){',
            // The server sent the visitor elsewhere (after-submission redirect): follow it.
            '            var target = transport.responseURL;',
            '            if(target && target.split("#")[0] !== new URL(url, location.href).href.split("#")[0]){',
            '                location.href = target;',
            '                return;',
            '            }',
            '            bf_submit_not_done(' . $unconfirmedMessage . ');',
            '            return;',
            '        }',
            '        if(reply.outcome === "notice"){',
            '            bfSubmitSpinner.stop();',
            '            ' . $form . '.replaceWith(JQuery("<div>", '
                . '{ class: "alert alert-success", role: "status" }).text(reply.message));',
            '            return;',
            '        }',
            '        if(reply.outcome === "refused"){',
            '            bf_submit_not_done(reply.message || ' . $unconfirmedMessage . ');',
            '            return;',
            '        }',
            // A stored record must not be sent a second time: leave the form as after a success.
            '        if(reply.outcome === "saved"){',
            '            bfSubmitSpinner.stop();',
            '            alert(' . $savedWithErrorMessage . ' + "\n\n" + reply.message);',
            ...array_map(static fn (string $line): string => '            ' . $line, $leave),
            '            return;',
            '        }',
            '        if(' . ($hasLastPage ? 'true' : 'false') . '){',
            '            bfSubmitSpinner.stop();',
            '            var cloned = ' . $thankYou . '.clone();',
            '            JQuery("#remodal-thankyou-msg").html(cloned.html());',
            '            JQuery(cloned).remove();',
            '            ff_currentpage = JQuery(".bfPage").length + 1;',
            '            var inst = JQuery("[data-remodal-id=modal]").remodal();',
            '            inst.open();',
            '        }else{',
            '            alert(' . $successMessage . ');',
            '            JQuery(".bfPage").css("pointer-events","auto");',
            '            JQuery(".bfPage").css("opacity","1.0");',
            '            ff_currentpage = JQuery(".bfPage").length + 1;',
            '            bfSubmitSpinner.stop();',
            ...array_map(static fn (string $line): string => '            ' . $line, $leave),
            '        }',
            '    });',
            '}',
        ];

        return implode($newline, array_map(
            static fn (string $line): string => $line === '' ? '' : '                        ' . $line,
            $lines
        )) . $newline;
    }
}
