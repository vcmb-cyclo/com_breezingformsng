/**
 * Chunked file upload of the QuickMode renderers: several files, thumbnails, progress and cancellation.
 * The files are sent when the form is submitted, by the queue controller (quickmode-flash-upload*.js),
 * which starts the uploaders of window.bfUploaders and waits for #bfFileQueue to be empty.
 *
 * @copyright Copyright (C) 2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */
(function () {
    'use strict';

    /* Must match FlashUploadSizeValidator::CHUNK_BYTES: the server derives the offset from the chunk number. */
    const CHUNK_BYTES = 102400;
    const MAX_RETRIES = 10;
    const RETRY_DELAY = 500;
    const ACKNOWLEDGEMENT = 'X-BreezingForms-Upload';
    const IMAGE_EXTENSIONS = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp', 'svg'];

    let sequence = 0;

    const byId = (id) => document.getElementById(id);

    const create = (tag, properties = {}) => Object.assign(document.createElement(tag), properties);

    const remove = (id) => byId(id)?.remove();

    const baseName = (name) => name.split(/[\\/]/).pop();

    const cleanName = (name) => name.replace(/[/\\?%*:|"<>]/g, '');

    const extensionOf = (name) => (name.includes('.') ? cleanName(name).split('.').pop().toLowerCase() : '');

    const formatSize = (bytes) => {
        const units = [['tb', 4, 1], ['gb', 3, 1], ['mb', 2, 1], ['kb', 1, 0]];

        for (const [unit, power, decimals] of units) {
            if (bytes > 1024 ** power) {
                const factor = 10 ** decimals;

                return `${Math.round((bytes / 1024 ** power) * factor) / factor} ${unit}`;
            }
        }

        return `${bytes} b`;
    };

    const message = (template, ...values) => template.replace(/%([12])\$s/g, (_, index) => String(values[index - 1]));

    /* Stops the submission in progress and gives the form back to the visitor. */
    const interrupt = (text) => {
        (window.bfUploaders || []).forEach((uploader) => uploader.stop());
        window.clearInterval(window.bfFlashUploadInterval);

        const overlay = byId('bfFileQueue');
        if (overlay) {
            overlay.style.visibility = 'hidden';
        }

        const button = byId('bfSubmitButton');
        if (button) {
            button.disabled = false;
        }

        window.bfSubmitSpinner?.stop();
        window.alert(text);
    };

    const createUploader = (config) => {
        const pick = byId(`bfPickFiles${config.elementId}`);
        const list = byId(`bfFlashFileQueue${config.elementId}`);

        if (!pick || !list) {
            return null;
        }

        /* iOS names every picture of the library alike: the file is sent under a unique name. */
        const iOS = /(iPad|iPhone|iPod)/i.test(navigator.userAgent);
        const files = [];
        let running = false;
        let current = null;

        const input = create('input', { type: 'file', multiple: config.multiple, hidden: true, tabIndex: -1 });
        input.id = `bfUploadInput${config.elementId}`;
        if (config.extensions.length > 0) {
            input.accept = config.extensions.map((extension) => `.${extension}`).join(',');
        }
        /* Outside the container: in the Classic engine it is a label, which would open the choice twice. */
        (byId(`bfUploadContainer${config.elementId}`) || pick).after(input);

        const setClosed = (closed) => {
            if (config.hideWhenFull) {
                pick.style.display = closed ? 'none' : 'block';
                const holder = byId(`bfPickFiles${config.elementId}holder`);
                if (holder) {
                    holder.style.display = closed ? 'block' : 'none';
                }

                return;
            }

            pick.disabled = closed;
        };

        const refreshButton = () => {
            if (!config.multiple) {
                setClosed(files.length > 0);
            }
        };

        const request = (fields) => {
            const body = new FormData();
            const parameters = {
                option: 'com_breezingformsng',
                view: 'form',
                format: 'html',
                flashUpload: 'true',
                Itemid: 0,
                form: config.formId,
                itemName: config.fieldName,
                bfFlashUploadTicket: config.ticket,
            };

            Object.entries(parameters).forEach(([key, value]) => body.append(key, value));
            Object.entries(fields).forEach(([key, value]) => body.append(key, value));

            return body;
        };

        /* Only the acknowledgement header tells that the server stored the chunk. */
        const post = (file, body, onProgress) => new Promise((resolve) => {
            const xhr = new XMLHttpRequest();
            file.xhr = xhr;
            xhr.open('POST', config.url);
            xhr.upload.addEventListener('progress', onProgress);
            xhr.addEventListener('load', () => {
                const stored = xhr.status === 200 && xhr.getResponseHeader(ACKNOWLEDGEMENT) === 'ok';
                resolve({ stored, status: xhr.status, text: xhr.status === 200 ? xhr.responseText.trim() : '' });
            });
            xhr.addEventListener('error', () => resolve({ stored: false, status: 0, text: '' }));
            xhr.addEventListener('abort', () => resolve({ stored: false, aborted: true, status: 0, text: '' }));
            xhr.send(body);
        });

        /* Deletes what the server already holds of a file the visitor takes back. */
        const discard = (file) => {
            if (!file.sent || files.some((other) => other.uploadName === file.uploadName)) {
                return;
            }

            const body = request({ name: file.uploadName, remove: 1 });
            fetch(config.url, { method: 'POST', body, credentials: 'same-origin', keepalive: true }).catch(() => {});
        };

        const showProgress = (file) => {
            const bar = byId(`${file.id}queue`)?.querySelector('b');
            if (!bar) {
                return;
            }

            const gauge = create('div');
            Object.assign(gauge.style, { height: '5px', width: `${file.percent * 1.5}px`, backgroundColor: '#9de24f' });
            bar.replaceChildren(`${file.percent}% `, gauge);
        };

        const fail = (file, text) => {
            const reason = text || `${file.shownName || file.uploadName}: ${config.messages.failed}`;
            file.failed = true;

            const label = byId(`${file.id}msg`);
            if (label) {
                label.textContent = ` ${reason}`;
            }

            interrupt(reason);
        };

        const send = async (file) => {
            const chunks = Math.max(1, Math.ceil(file.size / CHUNK_BYTES));
            let retries = 0;
            let chunk = 0;

            while (running && files.includes(file) && chunk < chunks) {
                const start = chunk * CHUNK_BYTES;
                const part = file.source.slice(start, start + CHUNK_BYTES);
                const body = request({ name: file.uploadName, chunk, chunks });
                body.append('Filedata', part, file.uploadName);
                file.sent = true;

                const result = await post(file, body, (event) => {
                    if (event.lengthComputable && file.size > 0) {
                        const loaded = start + (event.loaded / event.total) * part.size;
                        file.percent = Math.min(99, Math.floor((loaded / file.size) * 100));
                        showProgress(file);
                    }
                });

                if (result.aborted || !files.includes(file)) {
                    return false;
                }

                if (result.stored) {
                    chunk += 1;
                    retries = 0;
                    continue;
                }

                /* The server answered: it refused the file and deleted what it had. */
                if (result.status === 200 || retries >= MAX_RETRIES) {
                    fail(file, result.text);

                    return false;
                }

                retries += 1;
                /* A lost answer leaves the server's file at an unknown length: send it again from the start. */
                chunk = 0;
                await new Promise((resolve) => window.setTimeout(resolve, RETRY_DELAY));
            }

            return chunk >= chunks;
        };

        const run = async () => {
            if (current) {
                return;
            }

            while (running) {
                current = files.find((file) => !file.done && !file.failed);
                if (!current) {
                    break;
                }

                const file = current;
                if (await send(file)) {
                    file.done = true;
                    file.percent = 100;
                    remove(`${file.id}queue`);
                }
            }

            current = null;
            running = false;
        };

        const uploader = {
            files,
            init() {},
            refresh() {},
            start() {
                files.filter((file) => file.failed).forEach((file) => {
                    file.failed = false;
                    const label = byId(`${file.id}msg`);
                    if (label) {
                        label.textContent = '';
                    }
                });
                running = true;
                run();
            },
            stop() {
                running = false;
                current?.xhr?.abort();
            },
            removeFile(target) {
                const id = typeof target === 'string' ? target : target?.id;
                const index = files.findIndex((file) => file.id === id);
                if (index === -1) {
                    return;
                }

                const [file] = files.splice(index, 1);
                if (file === current) {
                    file.xhr?.abort();
                }
                discard(file);
                remove(`${file.id}queue`);
                remove(`${file.id}queueitem`);
                window.bfFlashUploadersLength -= 1;
                refreshButton();
            },
        };
        uploader.removeFileById = uploader.removeFile;

        const showThumbnail = (file, target) => {
            if (!(file.type.startsWith('image/') || IMAGE_EXTENSIONS.includes(extensionOf(file.name)))) {
                return;
            }

            const reader = new FileReader();
            reader.addEventListener('load', () => {
                const image = create('img', { alt: '' });
                Object.assign(image.style, { width: '100px', height: '60px', objectFit: 'cover' });
                image.addEventListener('load', () => target.replaceChildren(image));
                image.src = reader.result;
            });
            reader.readAsDataURL(file.source);
        };

        const addItem = (file) => {
            const item = create('div', { className: 'bfFileQueueItem', id: `${file.id}queueitem` });
            const thumbnail = create('div', { id: `${file.id}thumb` });
            const line = create('div', { id: file.id });
            const cancel = create('img', {
                id: `${file.id}cancel`, src: config.cancelImage, alt: config.messages.cancel,
                title: config.messages.cancel, tabIndex: 0,
            });
            cancel.setAttribute('role', 'button');
            Object.assign(cancel.style, { cursor: 'pointer', paddingRight: '10px' });
            const takeBack = () => uploader.removeFile(file.id);
            cancel.addEventListener('click', takeBack);
            cancel.addEventListener('keydown', (event) => {
                if (event.key === 'Enter' || event.key === ' ') {
                    event.preventDefault();
                    takeBack();
                }
            });
            const label = create('b', { id: `${file.id}msg` });
            label.style.color = 'red';
            line.append(cancel, `${file.shownName} (${formatSize(file.size)}) `, label);
            item.append(thumbnail, line);
            list.append(item);

            const progress = create('div', { id: `${file.id}queue` });
            progress.append(`${file.shownName} (${formatSize(file.size)}) `, create('b'));
            byId('bfFileQueue')?.append(progress);

            showThumbnail(file, thumbnail);
        };

        const refusal = (source) => {
            const name = baseName(source.name);

            if (config.maxBytes > 0 && source.size > config.maxBytes) {
                return message(config.messages.tooLarge, name, config.maxBytes);
            }

            if (config.extensions.length > 0 && !config.extensions.includes(extensionOf(source.name))) {
                return message(config.messages.extension, name, config.extensions.join(', '));
            }

            return '';
        };

        const add = (source) => {
            if (!config.multiple && files.length > 0) {
                return;
            }

            const reason = refusal(source);
            if (reason !== '') {
                window.alert(reason);

                return;
            }

            sequence += 1;
            const id = `o_${config.elementId}_${Date.now().toString(36)}${sequence}`;
            const extension = extensionOf(source.name);
            const file = {
                id,
                name: source.name,
                size: source.size,
                type: source.type,
                percent: 0,
                source,
                uploadName: iOS ? `${id}${extension ? `.${extension}` : ''}` : source.name,
                shownName: iOS ? '' : cleanName(source.name),
                getNative: () => source,
            };

            if (typeof window.bfUploadFileAdded === 'function') {
                window.bfUploadFileAdded(file);
            }

            files.push(file);
            window.bfFlashUploadersLength += 1;
            addItem(file);
            refreshButton();
        };

        const choose = () => {
            if (!pick.disabled) {
                input.click();
            }
        };

        pick.addEventListener('click', (event) => {
            event.preventDefault();
            choose();
        });
        if (pick.tagName !== 'BUTTON') {
            pick.tabIndex = 0;
            pick.setAttribute('role', 'button');
            pick.setAttribute('aria-label', config.messages.choose);
            pick.addEventListener('keydown', (event) => {
                if (event.key === 'Enter' || event.key === ' ') {
                    event.preventDefault();
                    choose();
                }
            });
        }
        input.addEventListener('change', () => {
            Array.from(input.files).forEach(add);
            input.value = '';
        });

        return uploader;
    };

    window.bfCreateUploader = (config) => {
        const uploader = createUploader(config);
        if (uploader) {
            window.bfUploaders.push(uploader);
        }

        return uploader;
    };
}());
