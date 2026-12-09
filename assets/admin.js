/* global nupsg, wp, tinymce */
(() => {
    'use strict';
    const $ = (selector, root = document) => root.querySelector(selector);
    const config = window.nupsg;
    if (!config) return;

    async function request(action, data = {}, signal) {
        const response = await fetch(config.ajaxUrl, {
            method: 'POST', credentials: 'same-origin', signal,
            body: new URLSearchParams({ action, nonce: config.nonce, ...data }),
        });
        const result = await response.json();
        if (!response.ok || !result.success) throw new Error(result.data?.message || config.i18n.error);
        return result.data;
    }

    const editor = $('.nupsg-editor');
    if (editor) {
        const tabs = [...editor.querySelectorAll('[role="tab"]')];
        function activate(tab) {
            tabs.forEach(item => {
                const active = item === tab;
                item.setAttribute('aria-selected', String(active));
                item.tabIndex = active ? 0 : -1;
                $(`#${item.getAttribute('aria-controls')}`, editor).hidden = !active;
            });
        }
        tabs.forEach((tab, index) => {
            tab.addEventListener('click', () => activate(tab));
            tab.addEventListener('keydown', event => {
                let next;
                if (event.key === 'ArrowRight') next = (index + 1) % tabs.length;
                if (event.key === 'ArrowLeft') next = (index - 1 + tabs.length) % tabs.length;
                if (event.key === 'Home') next = 0;
                if (event.key === 'End') next = tabs.length - 1;
                if (next === undefined) return;
                event.preventDefault();
                activate(tabs[next]);
                tabs[next].focus();
            });
        });
        const field = name => $(`[name="nupsg[${name}]"]`, editor)?.value || '';
        const network = $('#nupsg-network');
        const publishing = $('.nupsg-publishing', editor);
        if (network && publishing) {
            const fallback = JSON.parse(publishing.dataset.fallback);
            const output = $('#nupsg-publishing-details');
            function socialDetails() {
                editor.querySelectorAll('.nupsg-network').forEach(panel => { panel.hidden = panel.dataset.network !== network.value; });
                const defaults = {
                    title: $('#nupsg-preview-title')?.textContent || fallback.title,
                    description: field('description') || fallback.description,
                    image: fallback.image,
                    keywords: field('keywords') || field('keyword'),
                };
                const values = ['title', 'description', 'image', 'keywords'].map(key => field(`social_${network.value}_${key}`) || field(`social_${key}`) || defaults[key] || '');
                output.value = `${network.options[network.selectedIndex].text}\n\n${values[0]}\n\n${values[1]}\n\n${values[3]}\n\n${values[2]}`.trim();
                $('#nupsg-copy-status').textContent = '';
            }
            network.addEventListener('change', socialDetails);
            editor.addEventListener('input', socialDetails);
            new MutationObserver(socialDetails).observe($('#nupsg-preview-title'), {childList:true,subtree:true});
            $('#nupsg-copy-social').addEventListener('click', async () => {
                try {
                    await navigator.clipboard.writeText(output.value);
                    $('#nupsg-copy-status').textContent = config.i18n.copied;
                } catch {
                    output.focus(); output.select();
                    $('#nupsg-copy-status').textContent = config.i18n.copyFailed;
                }
            });
            socialDetails();
        }
        editor.querySelectorAll('.nupsg-choose-image').forEach(button => {
            const input = document.getElementById(button.dataset.field);
            const preview = $('.nupsg-image-preview', button.closest('.nupsg-field'));
            function showImage() {
                const featured = publishing ? JSON.parse(publishing.dataset.fallback).image : '';
                const shared = input.id === 'nupsg-social_image' ? '' : field('social_image');
                const url = input.value || shared || featured;
                // Only http(s) images are previewed; PHP also validates saved URLs.
                const valid = /^https?:\/\//i.test(url);
                preview.hidden = !valid;
                if (valid) {
                    if (preview.getAttribute('src') !== url) preview.src = url;
                } else preview.removeAttribute('src');
            }
            editor.addEventListener('input', showImage);
            $('.nupsg-clear-image', button.parentElement).addEventListener('click', () => {
                input.value = ''; input.dispatchEvent(new Event('input', {bubbles:true}));
            });
            let frame;
            button.addEventListener('click', () => {
                if (!window.wp?.media) return;
                if (!frame) {
                    frame = wp.media({title:config.i18n.chooseImage,button:{text:config.i18n.useImage},library:{type:'image'},multiple:false});
                    frame.on('select', () => {
                        const selected = frame.state().get('selection').first()?.toJSON();
                        if (selected?.url) { input.value = selected.url; input.dispatchEvent(new Event('input', {bubbles:true})); }
                    });
                }
                frame.open();
            });
            showImage();
        });
        function snapshot() {
            let title = $('#title')?.value || '';
            let content = $('#content')?.value || '';
            let excerpt = $('#excerpt')?.value || '';
            let slug = $('#post_name')?.value || $('#editable-post-name-full')?.textContent || '';
            const store = window.wp?.data?.select('core/editor');
            if (store?.getCurrentPostId?.()) {
                title = store.getEditedPostAttribute('title') || '';
                content = store.getEditedPostContent() || '';
                excerpt = store.getEditedPostAttribute('excerpt') || '';
                slug = store.getEditedPostAttribute('slug') || '';
            } else {
                const tiny = window.tinymce?.get('content');
                if (tiny && !tiny.isHidden()) content = tiny.getContent();
            }
            return {
                post_id: editor.dataset.postId, title, content, excerpt, slug,
                seo_title: field('title'), description: field('description'), keyword: field('keyword'),
            };
        }
        let timer, controller, sequence = 0, last = '';
        const status = $('#nupsg-analysis-status');
        function schedule() {
            const data = snapshot();
            const serialized = JSON.stringify(data);
            if (serialized === last) return;
            last = serialized;
            clearTimeout(timer);
            // Invalidate any in-flight response as soon as the content changes.
            sequence++;
            controller?.abort();
            timer = setTimeout(() => analyze(data), 700);
        }
        async function analyze(data = snapshot()) {
            const current = ++sequence;
            controller?.abort();
            controller = new AbortController();
            status.textContent = config.i18n.working;
            try {
                const result = await request('nupsg_analyze', data, controller.signal);
                if (current !== sequence) return;
                // HTML comes only from our authenticated, escaped PHP renderer.
                $('#nupsg-seo-report').innerHTML = result.seo;
                $('#nupsg-geo-report').innerHTML = result.geo;
                $('#nupsg-preview-title').textContent = result.preview.title;
                $('#nupsg-preview-description').textContent = result.preview.description;
                status.textContent = '';
            } catch (error) {
                if (error.name !== 'AbortError' && current === sequence) status.textContent = error.message;
            }
        }
        document.addEventListener('input', schedule);
        document.addEventListener('change', schedule);
        $('#nupsg-refresh').addEventListener('click', () => { clearTimeout(timer); analyze(); });
        if (window.wp?.data?.subscribe) window.wp.data.subscribe(schedule);
        // TinyMCE events do not bubble out of its iframe.
        const boundEditors = new WeakSet();
        function bindTiny(instance) {
            if (instance.id === 'content' && !boundEditors.has(instance)) {
                boundEditors.add(instance);
                instance.on('input change undo redo SetContent', schedule);
            }
        }
        if (window.tinymce) {
            window.tinymce.editors?.forEach(bindTiny);
            window.tinymce.on('AddEditor', event => bindTiny(event.editor));
        }
        schedule();
    }

    const scan = $('#nupsg-scan');
    if (scan) {
        const stop = $('#nupsg-stop');
        const status = $('#nupsg-scan-status');
        let stopped = false, cursor = 0, count = 0;
        const initialLabel = scan.textContent;
        stop.addEventListener('click', () => { stopped = true; stop.disabled = true; });
        scan.addEventListener('click', async () => {
            stopped = false;
            scan.disabled = true;
            stop.hidden = false;
            stop.disabled = false;
            status.textContent = config.i18n.working;
            try {
                while (!stopped) {
                    const batch = await request('nupsg_scan', { cursor });
                    cursor = batch.cursor;
                    count += batch.count;
                    status.textContent = `${count} ${count === 1 ? config.i18n.processedOne : config.i18n.processed}.`;
                    if (!batch.more) {
                        status.textContent = `${count} ${config.i18n.processed}. ${config.i18n.complete}`;
                        cursor = 0; count = 0;
                        break;
                    }
                }
                if (stopped) status.textContent += ` ${config.i18n.stopped}`;
            } catch (error) { status.textContent = error.message; }
            finally { scan.disabled = false; stop.hidden = true; scan.textContent = initialLabel; }
        });
    }

    const importer = $('#nupsg-importer');
    if (importer) {
        const labels = JSON.parse(importer.dataset.labels);
        const preview = $('#nupsg-import-preview');
        const start = $('#nupsg-import-start');
        const resume = $('#nupsg-import-resume');
        const pause = $('#nupsg-import-pause');
        const status = $('#nupsg-import-status');
        let job = {}, busy = false, paused = false;
        const running = () => ['preview', 'import'].includes(job.phase);
        function render() {
            preview.disabled = busy;
            start.disabled = busy || job.phase !== 'ready' || !job.counts?.eligible;
            resume.hidden = busy || !running();
            pause.hidden = !busy;
            pause.disabled = paused;
            if (job.phase) status.textContent = labels[job.phase] + (!busy && running() ? ` ${labels.paused}` : '');
            const table = document.createElement('table');
            table.className = 'widefat striped';
            const body = table.createTBody();
            Object.entries(job.counts || {}).forEach(([key, value]) => {
                const row = body.insertRow();
                const label = document.createElement('th');
                label.scope = 'row'; label.textContent = labels[key] || key;
                row.append(label); row.insertCell().textContent = String(value);
            });
            $('#nupsg-import-counts').replaceChildren(table);
            const reasons = $('#nupsg-import-reasons');
            reasons.replaceChildren();
            Object.entries(job.reasons || {}).forEach(([reason, count]) => {
                const li = document.createElement('li'); li.textContent = `${count}: ${labels[reason] || reason}`; reasons.append(li);
            });
            const examples = $('#nupsg-import-examples');
            examples.replaceChildren();
            (job.examples || []).forEach(item => {
                const li = document.createElement('li');
                li.textContent = `#${item.id} · ${labels.fields[item.field] || item.field} · ${labels[item.reason] || item.reason}`;
                examples.append(li);
            });
            $('#nupsg-import-details').hidden = !job.examples?.length;
        }
        async function run(operation) {
            if (busy) return;
            busy = true; paused = false; render(); status.textContent = config.i18n.working;
            let failure = '';
            try {
                if (operation !== 'resume') job = await request('nupsg_import', { operation, job_id: job.id || '' });
                render();
                while (running() && !paused) {
                    job = await request('nupsg_import', { operation: 'step', job_id: job.id });
                    render();
                }
            } catch (error) { failure = error.message; }
            finally {
                busy = false; render();
                if (failure) status.textContent = failure;
            }
        }
        pause.addEventListener('click', () => { paused = true; pause.disabled = true; });
        preview.addEventListener('click', () => run('preview'));
        start.addEventListener('click', () => run('import'));
        resume.addEventListener('click', () => run('resume'));
        request('nupsg_import', { operation: 'status' }).then(result => { job = result; render(); }).catch(error => { status.textContent = error.message; });
    }

    const researchButtons = [...document.querySelectorAll('[data-openseo]')];
    function renderResult(result, operation) {
        const target = $('#nupsg-openseo-results');
        target.replaceChildren();
        let rows = result.data?.rows;
        if (operation === 'research') rows = (result.data?.results || []).flatMap(seed => seed.rows || []);
        if (Array.isArray(rows) && rows.length && rows[0].keyword !== undefined) {
            const table = document.createElement('table');
            table.className = 'widefat striped';
            const head = table.createTHead().insertRow();
            config.i18n.researchHeaders.forEach(label => {
                const th = document.createElement('th'); th.scope = 'col'; th.textContent = label; head.append(th);
            });
            const body = table.createTBody();
            rows.forEach(row => {
                const tr = body.insertRow();
                ['keyword', 'searchVolume', 'keywordDifficulty', 'cpc', 'intent'].forEach(key => {
                    tr.insertCell().textContent = row[key] ?? '—';
                });
            });
            target.append(table);
        }
        if (result.text) {
            const pre = document.createElement('pre');
            pre.className = 'nupsg-output';
            pre.textContent = result.text;
            target.append(pre);
        } else if (!target.childNodes.length) {
            const pre = document.createElement('pre');
            pre.className = 'nupsg-output';
            pre.textContent = JSON.stringify(result.data || {}, null, 2);
            target.append(pre);
        }
    }
    researchButtons.forEach(button => button.addEventListener('click', async () => {
        const status = $('#nupsg-openseo-status');
        researchButtons.forEach(item => { item.disabled = true; });
        status.textContent = config.i18n.working;
        try {
            const operation = button.dataset.openseo;
            const result = await request('nupsg_openseo', {
                operation, seed: $('#nupsg-seed')?.value || '', paid: $('#nupsg-paid')?.checked ? '1' : '0',
            });
            renderResult(result, operation);
            status.textContent = result.cached ? config.i18n.cached : '';
        } catch (error) { status.textContent = error.message; }
        finally { researchButtons.forEach(item => { item.disabled = false; }); }
    }));
})();
