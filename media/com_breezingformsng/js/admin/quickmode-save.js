import { readEditorValue } from 'com_breezingformsng.editor-value';

/** Acknowledge persisted changes only after the server confirms the save. */
export function markEditorSaved(editor) {
    const type = editor?.getType?.();
    if (type === 'jce' || type === 'tinymce') {
        editor.getRawInstance().setDirty(false);
    }
}

/** Split the base64-encoded JSON tree into the chunks expected by QuickmodeController. */
export function splitQuickmodeSavePayload(payload, chunkSize = 20000) {
    var chunks = [];

    for (var index = 0; index < payload.length; index += chunkSize) {
        chunks.push(payload.slice(index, index + chunkSize));
    }

    return chunks;
}

/** Own the two-step QuickMode tree and Options save workflow. */
export function createQuickmodeSave({ getApp, getLoadedSubmittedScript, config, editor }) {
    var Joomla = window.Joomla;
    var JQuery = window.JQuery;
    var saveOptions = Joomla.getOptions('com_breezingformsng.quickmode-save', {});
    var formRevision = saveOptions.revision || '';
    var chunkIndex = 0;
    var randomAdd = Math.random();
    var chunks = [];
    var saveButtonClicked = false;
    var closeWhenSaved = false;

    // A publication made from this page must not be taken for someone else's change.
    window.addEventListener('bfqm:published', function (event) {
        var revision = event.detail.revision;

        if (revision && revision[0] === formRevision) {
            formRevision = revision[1];
        }
    });

    function lockEditor(locked) {
        document.querySelectorAll('#bfQuickModeWrapper, #subhead-container').forEach(function (element) {
            element.inert = locked;
        });
        document.body.style.cursor = locked ? 'progress' : '';
    }

    function showSaveMessage(text) {
        JQuery('#bfSaveQueue')
            .text(text)
            .css({ display: '', visibility: 'visible' })
            .bfcenter();
    }

    function hideSaveMessage() {
        JQuery('#bfSaveQueue').css({ display: 'none', visibility: 'hidden' });
    }

    function endSave() {
        lockEditor(false);
        hideSaveMessage();
        saveButtonClicked = false;
    }

    function treeSaveFailed() {
        endSave();
        Joomla.renderMessages({ error: [config.labels['COM_BREEZINGFORMSNG_QM_SAVE_FAILED']] });
    }

    function retrySaveLater() {
        var seconds = 120;
        var text = document.createElement('span');
        var cancel = document.createElement('button');
        var count = function () {
            text.textContent = config.labels['COM_BREEZINGFORMSNG_QM_SAVE_RETRY'].replace('%s', seconds);
        };
        var timer = setInterval(function () {
            seconds--;
            if (seconds > 0) {
                count();
                return;
            }
            clearInterval(timer);
            postTheStuff();
        }, 1000);

        cancel.type = 'button';
        cancel.className = 'bfng-btn ms-3';
        cancel.textContent = config.labels['JCANCEL'];
        cancel.addEventListener('click', function () {
            clearInterval(timer);
            endSave();
        });

        count();
        showSaveMessage('');
        JQuery('#bfSaveQueue').append(text, cancel).bfcenter();
    }

    function optionsSaveFailed(message) {
        endSave();
        var messages = [config.labels['COM_BREEZINGFORMSNG_QM_SAVE_FAILED']];
        if (message) {
            messages.push(message);
        }
        Joomla.renderMessages({ error: messages });
    }

    function syncOptionsEditors(wrap) {
        wrap.find('textarea').each(function () {
            var field = this;
            var instance = editor.get(field.id);

            if (!instance && field.name) {
                instance = editor.get(field.name);
            }

            if (instance && typeof instance.getValue === 'function') {
                field.value = readEditorValue(instance, field);
            }
        });
    }

    function syncTreeValuesToOptions(wrap) {
        var app = getApp();
        var mdata = app.findDataObjectItem('bfQuickModeRoot', app.dataObject).properties;
        var recipient = String(mdata.mailRecipient || '');

        JQuery('#jf_pages').val(app.dataObject.children.length);

        if (recipient !== config.formEmailadr || !!mdata.mailNotification !== !!config.formEmailntf) {
            JQuery('#jf_emailadr').val(recipient);
            // As QuickmodeModel::save2().
            JQuery('#entf' + (!mdata.mailNotification ? 0 : (recipient.trim() === '' ? 1 : 2))).prop('checked', true);
        }

        var loadedScript = getLoadedSubmittedScript();
        if (mdata.submittedScriptCondidtion != -1
            && (mdata.submittedScriptCondidtion != loadedScript.condition
                || mdata.submittedScriptCode !== loadedScript.code)) {
            JQuery('#s2c' + mdata.submittedScriptCondidtion).prop('checked', true);
            wrap.find('[name="script2code"]').val(mdata.submittedScriptCode);
        }
    }

    function submitOptionsTab(callback) {
        var wrap = JQuery('#bfOptionsFieldsWrap');
        if (wrap.length === 0) {
            callback();
            return;
        }

        // The Options form also stores columns copied from QuickMode's tree.
        // Refresh them now so this second request cannot restore stale values.
        JQuery('#jf_title').val(JQuery('#bfFormTitle').val());
        JQuery('#jf_name').val(JQuery('#bfFormName').val());
        JQuery('#jf_description').val(JQuery('#bfFormDescription').val());
        syncOptionsEditors(wrap);
        syncTreeValuesToOptions(wrap);

        var body = new URLSearchParams();
        wrap.find(':input').serializeArray().forEach(function (field) {
            body.append(field.name, field.value);
        });

        fetch('index.php?option=com_breezingformsng', { method: 'POST', body: body })
            .then(function (response) {
                return response.json();
            })
            .then(function (answer) {
                if (answer.success) {
                    // The editors' own beforeunload guards must agree with the
                    // server before the successful save reloads the document.
                    wrap.find('textarea').each(function () {
                        markEditorSaved(editor.get(this.id) || editor.get(this.name));
                    });
                    // The note belongs to the version just stored: the next save starts without one.
                    JQuery('#jf_version_note').val('');
                    callback();
                } else {
                    optionsSaveFailed(answer.message);
                }
            })
            .catch(function () {
                optionsSaveFailed('');
            });
    }

    function postTheStuff() {
        var postData = {
            option: 'com_breezingformsng',
            task: 'quickmode.doAjaxSave',
            form: document.adminForm.form.value,
            chunksLength: chunks.length,
            chunkIdx: chunkIndex,
            chunk: chunks[chunkIndex],
            rndAdd: randomAdd,
            formRevision: formRevision,
            initialPackage: saveOptions.initialPackage || '',
            versionNote: JQuery('#jf_version_note').val() || '',
            // The Options post records the version if present; otherwise this request does.
            recordVersion: JQuery('#bfOptionsFieldsWrap').length === 0 ? 1 : 0
        };
        postData[config.csrfToken] = '1';

        lockEditor(true);

        if (chunks.length > 1) {
            showSaveMessage(config.labels['COM_BREEZINGFORMSNG_QM_SAVE_PROGRESS']
                .replace('%1$s', chunkIndex + 1)
                .replace('%2$s', chunks.length));
        } else {
            hideSaveMessage();
        }

        JQuery.ajax({
            type: 'POST',
            url: 'index.php',
            data: postData,
            success: function (data, _status, xhr) {
                var answer = JQuery.trim(data);
                var lastChunk = chunkIndex === chunks.length - 1;

                if (lastChunk && /^[1-9][0-9]*$/.test(answer)) {
                    formRevision = xhr.getResponseHeader('X-BFNG-Form-Revision') || '';
                    document.adminForm.form.value = answer;
                    var activeTab = JQuery('#menutab > .tab-content > .tab-pane.active').attr('id');
                    var returnUrl = 'index.php?option=com_breezingformsng&task=quickmode.display&form='
                        + encodeURIComponent(answer) + '&active_language_code='
                        + encodeURIComponent(document.adminForm.active_language_code.value)
                        + (activeTab ? '#' + activeTab : '');

                    try {
                        submitOptionsTab(function () {
                            window.dispatchEvent(new Event('bfqm:saved'));

                            if (closeWhenSaved) {
                                // quickmode.close checks the form in before going back to the list.
                                location.href = 'index.php?option=com_breezingformsng&task=quickmode.close&form='
                                    + encodeURIComponent(answer) + '&' + Joomla.getOptions('csrf.token') + '=1';
                                return;
                            }

                            var target = new URL(returnUrl, location.href);
                            if (target.pathname + target.search === location.pathname + location.search) {
                                location.hash = target.hash;
                                location.reload();
                            } else {
                                location.href = returnUrl;
                            }
                        });
                    } catch (error) {
                        window.console.error(error);
                        optionsSaveFailed('');
                    }
                } else if (!lastChunk && answer === '') {
                    chunkIndex++;
                    postTheStuff();
                } else {
                    treeSaveFailed();
                }
            },
            error: function (xhr) {
                if (xhr.status === 409) {
                    endSave();
                    Joomla.renderMessages({ error: [Joomla.Text._('COM_BREEZINGFORMSNG_QM_SAVE_CONFLICT')] });
                } else if ([0, 408, 429, 502, 503, 504].indexOf(xhr.status) !== -1) {
                    retrySaveLater();
                } else {
                    treeSaveFailed();
                }
            }
        });
    }

    return {
        isSaving: function () {
            return saveButtonClicked;
        },
        reset: function () {
            saveButtonClicked = false;
        },
        start: function (form, beforeSerialize, closeAfterSave) {
            if (saveButtonClicked) {
                return false;
            }

            saveButtonClicked = true;
            closeWhenSaved = closeAfterSave === true;
            form.task.value = 'quickmode.display';

            if (beforeSerialize) {
                beforeSerialize();
            }

            var bytes = new TextEncoder().encode(JSON.stringify(getApp().dataObject));
            var binary = '';
            for (var byte of bytes) {
                binary += String.fromCharCode(byte);
            }

            var base64 = btoa(binary);
            randomAdd = Math.random();
            chunkIndex = 0;
            chunks = splitQuickmodeSavePayload(base64);
            postTheStuff();

            return true;
        }
    };
}
