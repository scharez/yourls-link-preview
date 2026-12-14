(() => {
    'use strict';

    const dialog = document.querySelector('#ylp-dialog');
    if (!dialog || typeof dialog.showModal !== 'function') return;

    const form = dialog.querySelector('form');
    const toggle = form.elements.enabled;
    const fields = dialog.querySelector('.ylp-fields');
    const save = dialog.querySelector('.ylp-save');
    const status = dialog.querySelector('.ylp-status');
    const shortLink = dialog.querySelector('.ylp-short');
    const copyLink = dialog.querySelector('.ylp-copy');
    const copyStatus = dialog.querySelector('.ylp-copy-status');
    const loadingStatus = dialog.querySelector('.ylp-loading');
    const details = dialog.querySelector('.ylp-details');
    const domain = dialog.querySelector('.ylp-domain');
    const title = dialog.querySelector('.ylp-title');
    const description = dialog.querySelector('.ylp-description');
    const descriptionField = form.elements.description;
    const descriptionLength = dialog.querySelector('#ylp-description-length');
    const media = dialog.querySelector('.ylp-media');
    const image = dialog.querySelector('img');
    const imageStatus = dialog.querySelector('.ylp-image-status');
    const fieldNames = ['title', 'description', 'image_url'];
    let active;

    function request(session, data) {
        return fetch(session.endpoint, {
            method: 'POST',
            mode: 'same-origin',
            cache: 'no-store',
            signal: session.controller.signal,
            body: new URLSearchParams({ ...session.params, ...data }),
        });
    }

    async function requestJson(session, data) {
        const response = await request(session, data);
        const payload = await response.json().catch(() => null);
        if (!response.ok || !payload || payload.error) {
            throw new Error(payload?.error || 'Request failed. Try again.');
        }
        return payload;
    }

    function current(session) {
        return active === session && dialog.open;
    }

    function selectShortLink() {
        const range = document.createRange();
        range.selectNodeContents(shortLink);
        const selection = window.getSelection();
        selection.removeAllRanges();
        selection.addRange(range);
        return selection;
    }

    copyLink.addEventListener('click', async () => {
        const session = active;
        const url = shortLink.textContent;
        if (!session || !url) return;

        clearTimeout(session.copyTimer);
        copyLink.value = 'Copy link';
        copyStatus.textContent = '';
        copyStatus.classList.add('ylp-visually-hidden');
        try {
            await navigator.clipboard.writeText(url);
        } catch {
            if (!current(session)) return;
            const selection = selectShortLink();
            if (!document.execCommand?.('copy')) {
                copyStatus.classList.remove('ylp-visually-hidden');
                copyStatus.textContent = 'Could not copy automatically. Copy the selected link.';
                return;
            }
            selection.removeAllRanges();
        }

        if (!current(session)) return;
        copyLink.value = 'Copied!';
        copyStatus.textContent = 'Link copied.';
        session.copyTimer = setTimeout(() => {
            copyLink.value = 'Copy link';
        }, 1600);
    });

    function readDraft() {
        return Object.fromEntries(fieldNames.map(name => [name, form.elements[name].value]));
    }

    function fillDraft(session, source) {
        if (!source) return;
        for (const name of fieldNames) {
            form.elements[name].value = source[name] || '';
        }
        session.hasDraft = true;
    }

    function clearImage(session) {
        clearTimeout(session.imageTimer);
        if (session.blobUrl) URL.revokeObjectURL(session.blobUrl);
        session.blobUrl = '';
        image.hidden = true;
        image.removeAttribute('src');
        imageStatus.hidden = true;
        media.hidden = true;
    }

    function closeSession() {
        if (!active) return;
        active.controller.abort();
        clearTimeout(active.copyTimer);
        clearImage(active);
        active = null;
    }

    async function fetchImage(session, url) {
        const response = await request(session, { mode: 'image', image_url: url });
        if (response.ok && response.headers.get('Content-Type')?.startsWith('image/')) {
            return response.blob();
        }
        return null;
    }

    function showImage(session, url) {
        if (session.imageUrl === url) return;
        session.imageUrl = url;
        const revision = ++session.imageRevision;
        clearImage(session);
        if (!url) return;
        media.hidden = false;
        imageStatus.textContent = 'Loading image…';
        imageStatus.hidden = false;
        session.imageTimer = setTimeout(async () => {
            const blob = await fetchImage(session, url).catch(() => null);
            if (!current(session) || revision !== session.imageRevision) return;
            if (!blob) {
                imageStatus.textContent = 'Could not load the preview image.';
                return;
            }
            imageStatus.hidden = true;
            session.blobUrl = URL.createObjectURL(blob);
            image.src = session.blobUrl;
            image.hidden = false;
        }, 400);
    }

    function render(session) {
        const enabled = toggle.checked;
        const card = enabled ? readDraft() : session.original;
        const loading = !enabled && session.originalPending;
        fields.hidden = !enabled;
        details.hidden = loading;
        loadingStatus.textContent = loading ? 'Loading preview…' : '';
        domain.textContent = card?.domain || session.domain || '';
        title.textContent = card?.title || (enabled
            ? 'Your preview title'
            : card ? 'Original preview' : 'No preview metadata available');
        description.textContent = card?.description || '';
        description.hidden = !description.textContent;
        descriptionLength.textContent = `${descriptionField.value.length}/${descriptionField.maxLength}`;
        showImage(session, card?.image_url?.trim() || '');
    }

    async function loadOriginal(session) {
        if (session.originalRequested) return;
        session.originalRequested = true;
        session.originalPending = true;
        render(session);
        try {
            const payload = await requestJson(session, { mode: 'original' });
            if (!current(session)) return;
            session.original = payload.original;
            if (toggle.checked && !session.hasDraft) fillDraft(session, session.original);
        } catch {
            if (!current(session)) return;
            session.original = null;
        } finally {
            if (current(session)) {
                session.originalPending = false;
                render(session);
            }
        }
    }

    document.addEventListener('click', async event => {
        const action = event.target.closest('.button_ylp_preview');
        if (!action) return;
        event.preventDefault();
        if (dialog.open) return;
        closeSession();

        const url = new URL(action.href);
        const session = {
            endpoint: url.pathname,
            params: Object.fromEntries(url.searchParams),
            controller: new AbortController(),
            imageRevision: 0,
            originalPending: true,
        };
        active = session;
        form.reset();
        dialog.querySelector('.ylp-content').scrollTop = 0;
        toggle.disabled = save.disabled = copyLink.disabled = true;
        status.textContent = copyStatus.textContent = '';
        copyLink.value = 'Copy link';
        copyStatus.classList.add('ylp-visually-hidden');
        shortLink.textContent = action.closest('tr')?.querySelector('td.keyword a')?.href || '';
        render(session);
        dialog.showModal();

        try {
            const payload = await requestJson(session);
            if (!current(session)) return;
            session.domain = payload.domain;
            session.params.version = payload.version;
            session.saveNonce = payload.saveNonce;
            session.cardVersion = payload.cardVersion;
            shortLink.textContent = payload.shortUrl;
            copyLink.disabled = !payload.shortUrl;
            fillDraft(session, payload.draft);
            toggle.checked = Boolean(payload.draft?.enabled);
            toggle.disabled = save.disabled = false;
            render(session);
            if (!toggle.checked) loadOriginal(session);
        } catch (error) {
            if (!current(session)) return;
            session.originalPending = false;
            render(session);
            status.textContent = error.message;
        }
    });

    toggle.addEventListener('change', () => {
        if (toggle.checked && !active.hasDraft) fillDraft(active, active.original);
        render(active);
        if (!toggle.checked) loadOriginal(active);
    });

    fields.addEventListener('input', () => {
        active.hasDraft = true;
        status.textContent = '';
        render(active);
    });

    form.addEventListener('submit', async event => {
        event.preventDefault();
        const session = active;
        if (save.disabled) return;
        const enabled = toggle.checked;
        const draft = readDraft();
        if (enabled && (!draft.title.trim() || !draft.description.trim() || !/^https:\/\//i.test(draft.image_url.trim()))) {
            status.textContent = 'Enter a title, a description and an HTTPS image URL.';
            return;
        }
        session.saving = true;
        toggle.disabled = fields.disabled = save.disabled = true;
        status.textContent = 'Saving…';
        try {
            await requestJson(session, {
                ...draft,
                action: 'ylp_save',
                nonce: session.saveNonce,
                cardVersion: session.cardVersion,
                enabled: enabled ? '1' : '0',
                hasDraft: session.hasDraft ? '1' : '0',
            });
            if (current(session)) dialog.close();
        } catch (error) {
            if (current(session)) status.textContent = error.message;
        } finally {
            session.saving = false;
            fields.disabled = false;
            if (current(session)) toggle.disabled = save.disabled = false;
        }
    });

    dialog.querySelector('.ylp-cancel').addEventListener('click', () => {
        if (!active?.saving) dialog.close();
    });
    dialog.addEventListener('cancel', event => {
        if (active?.saving) event.preventDefault();
    });
    dialog.addEventListener('close', () => {
        if (!dialog.open) closeSession();
    });

    if (window.jQuery) {
        window.jQuery(document).on('ajaxSuccess', (_event, xhr) => {
            const result = xhr.responseJSON;
            if (!result?.ylp_preview || !result.url?.shorturl) return;
            for (const link of document.querySelectorAll('#main_table td.keyword a')) {
                if (link.href !== result.url.shorturl) continue;
                const action = link.closest('tr').querySelector('.button_ylp_preview');
                if (action) action.href = result.ylp_preview;
            }
        });
    }
})();
