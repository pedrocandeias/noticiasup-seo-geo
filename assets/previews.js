/* global wp, nupsgPreviewLabels */
(() => {
    'use strict';
    const editor = document.querySelector('.nupsg-editor');
    if (!editor) return;
    const $ = selector => editor.querySelector(selector);
    const config = JSON.parse(editor.dataset.preview);
    const labels = window.nupsgPreviewLabels;
    const field = name => $(`[name="nupsg[${name}]"]`)?.value.trim() || '';
    const network = $('#nupsg-network');
    let input = {title:config.initial.title, excerpt:config.initial.excerpt, content:'', slug:config.slug};
    let hasSnapshot = false, verified = null, verifiedKey = '';
    let featuredId = config.featuredId, featured = config.featuredImage;
    const mediaCache = new Map([[featuredId, featured]]);

    function plain(value, collapse = true) {
        const template = document.createElement('template');
        template.innerHTML = String(value || '').replace(/<\/(p|div|h[1-6]|li)>|<br\s*\/?>/gi, ' ');
        template.content.querySelectorAll('script,style').forEach(el => el.remove());
        const text = template.content.textContent || '';
        return collapse ? text.replace(/\s+/gu, ' ').trim() : text.trim();
    }
    function safeImage(value) {
        if (!/^https?:\/\//i.test(value)) return '';
        try { const url = new URL(value); return ['http:', 'https:'].includes(url.protocol) ? url.href : ''; }
        catch { return ''; }
    }
    function image(img, value, placeholder) {
        const url = safeImage(value);
        if (img.dataset.previewUrl === url) return;
        img.dataset.previewUrl = url;
        img.hidden = !url;
        if (placeholder) { placeholder.hidden = !!url; placeholder.textContent = labels.noImage; }
        if (!url) { img.removeAttribute('src'); return; }
        img.onerror = () => {
            if (img.dataset.previewUrl !== url) return;
            img.hidden = true;
            if (placeholder) { placeholder.hidden = false; placeholder.textContent = labels.imageUnavailable; }
        };
        img.src = url;
    }
    function title() {
        const tokens = {'%%title%%':input.title, '%%sitename%%':config.siteName, '%%sep%%':config.separator, '%%tagline%%':config.tagline, '%%excerpt%%':input.excerpt, '%%page%%':''};
        return plain((field('title') || config.titleTemplate).replace(/%%[^%]+%%/g, token => tokens[token] || ''));
    }
    function description() {
        if (field('description')) return plain(field('description'));
        if (!hasSnapshot) return config.initial.description;
        const text = plain(input.excerpt || input.content);
        return [...text].length > 160 ? [...text].slice(0,157).join('').trimEnd() + '…' : text;
    }
    function key() { return JSON.stringify([input.title,input.content,input.excerpt,field('title'),field('description')]); }
    function permalink() {
        const canonical = safeImage(field('canonical'));
        if (canonical) return canonical;
        if (input.slug && /%(postname|pagename)%/.test(config.permalinkTemplate)) {
            // WordPress may return an already percent-encoded slug.
            let slug = input.slug;
            try { slug = decodeURIComponent(slug); } catch { /* Keep malformed drafts as text. */ }
            return config.permalinkTemplate.replace(/%(postname|pagename)%/g, encodeURIComponent(slug));
        }
        return config.permalink;
    }
    function render() {
        const base = verified && verifiedKey === key() ? verified : {title:title(),description:description()};
        $('#nupsg-preview-title').textContent = base.title || labels.articleTitle;
        $('#nupsg-preview-description').textContent = base.description || labels.articleDescription;
        $('#nupsg-preview-url').textContent = permalink();
        image($('#nupsg-google-image'), featured);
        $('#nupsg-preview-noindex').hidden = config.searchVisible && !$('[name="nupsg[noindex]"]').checked;
        const selected = network.value;
        editor.querySelectorAll('.nupsg-network').forEach(panel => { panel.hidden = panel.dataset.network !== selected; });
        const defaults = {title:base.title,description:base.description,image:featured,keywords:field('keywords') || field('keyword')};
        const values = Object.fromEntries(['title','description','image','keywords'].map(name => [name, field(`social_${selected}_${name}`) || field(`social_${name}`) || defaults[name] || '']));
        $('#nupsg-social-preview').dataset.network = selected;
        $('#nupsg-preview-network').textContent = network.options[network.selectedIndex].text;
        $('#nupsg-social-card-title').textContent = plain(values.title) || labels.articleTitle;
        $('#nupsg-social-card-description').textContent = plain(values.description, false) || labels.articleDescription;
        $('#nupsg-social-card-keywords').textContent = plain(values.keywords);
        $('.nupsg-preview-topics').hidden = !values.keywords;
        image($('#nupsg-social-card-image'), values.image, $('#nupsg-social-empty-image'));
        $('#nupsg-social-image-source').textContent = field(`social_${selected}_image`) ? labels.networkImage : field('social_image') ? labels.sharedImage : featured ? labels.featuredImage : labels.noImage;
        $('#nupsg-social-preview-note').textContent = ['facebook','x'].includes(selected) ? labels.linkNote : selected === 'youtube' ? labels.youtubeNote : labels.manualNote;
        const output = $('#nupsg-publishing-details');
        const next = `${network.options[network.selectedIndex].text}\n\n${values.title}\n\n${values.description}\n\n${values.keywords}\n\n${values.image}`.trim();
        if (output.value !== next) { output.value = next; $('#nupsg-copy-status').textContent = ''; }
    }
    function currentFeaturedId() {
        const store = window.wp?.data?.select('core/editor');
        if (store?.getCurrentPostId?.()) {
            const id = store.getEditedPostAttribute('featured_media');
            return typeof id === 'number' ? id : config.featuredId;
        }
        const classic = document.querySelector('#postimagediv');
        return classic ? Math.max(0, Number(classic.querySelector('#_thumbnail_id')?.value || 0)) : config.featuredId;
    }
    function changedFeatured() {
        render();
        editor.dispatchEvent(new CustomEvent('nupsg:featured'));
    }
    async function syncFeatured() {
        const id = currentFeaturedId();
        if (id === featuredId) return;
        featuredId = id;
        featured = mediaCache.get(id) || '';
        changedFeatured();
        if (!id || mediaCache.has(id)) return;
        try {
            let url = '';
            const core = window.wp?.data?.resolveSelect('core');
            if (core?.getMedia) {
                const media = await core.getMedia(id);
                url = media?.source_url || '';
            } else if (window.wp?.media?.attachment) {
                const attachment = wp.media.attachment(id);
                await attachment.fetch();
                url = attachment.get('url') || '';
            }
            mediaCache.set(id, safeImage(url));
            // Ignore a response for an image that was changed or removed meanwhile.
            if (id === featuredId) { featured = mediaCache.get(id); changedFeatured(); }
        } catch { /* Leave an empty preview when the media record is unavailable. */ }
    }
    editor.querySelectorAll('[data-preview-device]').forEach(button => button.addEventListener('click', () => {
        const target = document.getElementById(button.getAttribute('aria-controls'));
        target.dataset.device = button.dataset.previewDevice;
        button.parentElement.querySelectorAll('button').forEach(item => item.setAttribute('aria-pressed', String(item === button)));
    }));
    network.addEventListener('change', render);
    const classic = document.querySelector('#postimagediv');
    if (classic) new MutationObserver(syncFeatured).observe(classic, {childList:true,subtree:true,attributes:true,attributeFilter:['value','src']});
    window.nupsgPreviews = {
        refresh(snapshot) { input = snapshot; hasSnapshot = true; render(); syncFeatured(); },
        analyzed(result) { verified = result; verifiedKey = key(); render(); },
        featured: () => featured,
        safeImage,
    };
    render();
})();
