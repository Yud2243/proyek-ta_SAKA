const editor = document.querySelector('[data-article-editor]');
if (editor) initializeEditor(editor);

function initializeEditor(editor) {
    const list = editor.querySelector('[data-article-blocks]');
    const tools = editor.querySelector('[data-article-tools]');
    const preview = editor.querySelector('[data-article-preview]');
    const previewButton = editor.querySelector('[data-open-article-preview]');
    const coverInput = editor.querySelector('#cover_image');
    const authorPhoto = editor.querySelector('#article_author_photo');
    const tableMode = editor.querySelector('#article_with_table');
    const autoLinks = editor.querySelector('[data-auto-internal-links]');
    const linksStatus = editor.querySelector('[data-internal-links-status]');
    const photoUrls = new WeakMap();
    const templates = new Map(Array.from(tools.querySelectorAll('template'), template => [template.dataset.articleTemplate, template]));
    const addButtons = Array.from(tools.querySelectorAll('[data-article-add]'));
    const blocks = () => Array.from(list.children);
    const value = id => editor.querySelector('#' + id)?.value.trim() ?? '';
    const lines = text => text.split(/\r?\n/).map(line => line.trim()).filter(Boolean);
    const tableEnabled = () => tableMode?.value === '1';
    let nextKey = 0;
    let linkKey = '';
    let linkResult = null;
    let linkRequest;
    let linkTimeout;

    function releasePhoto(input) {
        const cached = photoUrls.get(input);
        if (cached) URL.revokeObjectURL(cached.url);
        photoUrls.delete(input);
    }

    function photoUrl(input) {
        const file = input.files[0];
        const cached = photoUrls.get(input);
        if (file && cached?.file === file) return cached.url;

        releasePhoto(input);
        if (!file) return input.dataset.savedSrc;
        const url = URL.createObjectURL(file);
        photoUrls.set(input, { file, url });
        return url;
    }

    function showPhoto(image, src) {
        if (src) image.src = src;
        else image.removeAttribute('src');
        image.hidden = !src;
    }

    function updatePhotoFrame(input) {
        const frame = input.parentElement.querySelector('[data-article-photo]');
        const src = photoUrl(input);
        const placeholder = frame.querySelector('[data-photo-placeholder]');
        showPhoto(frame.querySelector('[data-photo-image]'), src);
        if (placeholder) placeholder.hidden = Boolean(src);
        else frame.hidden = !src;
    }

    function createText(tag, text, className) {
        const node = document.createElement(tag);
        node.textContent = text;
        if (className) node.className = className;
        return node;
    }

    function previewText(selector, value, fallback = '') {
        const node = preview.querySelector(selector);
        node.textContent = value || fallback;
        node.hidden = !node.textContent;
        return node;
    }

    function showLinkStatus(message) {
        linksStatus.textContent = message;
        linksStatus.hidden = !message;
    }

    function queueInternalLinks(title, paragraphs) {
        const websites = editor.dataset.fixedWebsites
            ? editor.dataset.fixedWebsites.split(',')
            : Array.from(editor.querySelectorAll('input[name="website_ids[]"]:checked'), input => input.value);
        const problem = websites.length !== 1 ? 'Pilih satu website untuk menampilkan internal link.'
            : !title && !paragraphs.some(Boolean) ? 'Isi judul atau paragraf untuk mencari tautan.' : '';
        const payload = { website_id: websites[0], article_id: editor.dataset.articleId || null, title, paragraphs };
        const key = !autoLinks.checked ? 'off' : problem || JSON.stringify(payload);
        if (key === linkKey) return;

        linkKey = key;
        linkResult = null;
        clearTimeout(linkTimeout);
        linkRequest?.abort();
        if (!autoLinks.checked || problem) {
            showLinkStatus(autoLinks.checked ? problem : '');
            return;
        }

        showLinkStatus('Mencari internal link…');
        linkTimeout = setTimeout(async () => {
            const request = new AbortController();
            linkRequest = request;
            try {
                const response = await fetch(editor.dataset.internalLinksUrl, {
                    method: 'POST',
                    headers: {
                        Accept: 'application/json', 'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': editor.elements._token.value,
                    },
                    body: JSON.stringify(payload), signal: request.signal,
                });
                if (!response.ok) throw new Error('Internal link lookup failed');
                const result = await response.json();
                if (key !== linkKey) return;
                linkResult = result;
                showLinkStatus(result.count ? `${result.count} internal link ditemukan.` : 'Belum ada tautan yang relevan untuk isi ini.');
                renderPreview();
            } catch (error) {
                if (error.name === 'AbortError' || key !== linkKey) return;
                linkKey = '';
                showLinkStatus('Tautan belum bisa dimuat di pratinjau.');
            }
        }, 350);
    }

    function internalLink(url, text) {
        const link = createText('a', text);
        link.href = url;
        link.target = '_blank';
        link.rel = 'noopener noreferrer';
        return link;
    }

    function showLinkedText(node, parts) {
        if (parts) node.replaceChildren(...parts.map(part => part.url ? internalLink(part.url, part.text) : part.text));
    }

    function createTable(block) {
        const cells = line => line.split('|').map(cell => cell.trim());
        const columns = cells(block.querySelector('[data-table-columns]').value);
        const rows = lines(block.querySelector('[data-table-rows]').value).map(cells);
        if (columns.length < 2 || rows.length === 0 || rows.some(row => row.length !== columns.length)) return null;
        const wrapper = createText('div', '', 'ui-article-table');
        const table = document.createElement('table');
        const caption = block.querySelector('[data-block-caption]').value.trim();
        if (caption) table.createCaption().textContent = caption;
        for (const column of columns) {
            const cell = createText('th', column);
            cell.scope = 'col';
            (table.tHead?.rows[0] ?? table.createTHead().insertRow()).append(cell);
        }
        const body = table.createTBody();
        for (const row of rows) {
            body.insertRow().append(...row.map(cell => createText('td', cell)));
        }
        wrapper.append(table);
        return wrapper;
    }

    function renderPreview() {
        if (!preview.open) return;

        const title = editor.querySelector('#title').value.trim();
        const intro = editor.querySelector('#content').value.trim();
        const items = blocks();
        const paragraphs = [intro, ...items.filter(block => block.dataset.articleBlock === 'paragraph')
            .map(block => block.querySelector('[data-block-text]').value.trim())];
        queueInternalLinks(title, paragraphs);
        previewText('[data-preview-title]', title, 'Judul artikel');
        previewText('[data-preview-crumb]', title, 'Judul artikel');
        previewText('[data-preview-excerpt]', editor.querySelector('#excerpt').value.trim());
        showLinkedText(previewText('[data-preview-intro]', intro), linkResult?.parts[0]);
        const status = value('status');
        const scheduled = value('scheduled_at');
        const timestamp = status === 'scheduled' && scheduled ? new Date(scheduled + '+07:00')
            : status === 'published' ? new Date(editor.dataset.publishedAt || Date.now()) : null;
        const dateLabel = timestamp ? new Intl.DateTimeFormat('id-ID', { dateStyle: 'long', timeZone: 'Asia/Jakarta' }).format(timestamp) : '';
        const date = previewText('[data-preview-date]', dateLabel && (status === 'scheduled' ? 'Dijadwalkan ' : 'Dipublikasikan ') + dateLabel);
        date.dateTime = timestamp?.toISOString() ?? '';
        const author = value('article_author');
        previewText('[data-preview-author]', author && 'Penulis ' + author);
        const avatar = author && authorPhoto ? photoUrl(authorPhoto) : '';
        showPhoto(preview.querySelector('[data-preview-avatar]'), avatar);
        if (authorPhoto) {
            const words = paragraphs.join(' ').trim().split(/\s+/).filter(Boolean).length;
            previewText('[data-preview-reading]', 'Waktu baca ' + Math.max(1, Math.ceil(words / 200)) + ' menit');
        }
        const cover = photoUrl(coverInput);
        showPhoto(preview.querySelector('[data-preview-cover]'), cover);
        preview.querySelector('[data-preview-figure]').hidden = !cover;
        previewText('[data-preview-cover-caption]', value('article_cover_caption'));
        const highlights = preview.querySelector('[data-preview-highlights]');
        const points = lines(value('article_highlights'));
        highlights.querySelector('ul').replaceChildren(...points.map(point => createText('li', point)));
        highlights.hidden = points.length === 0;

        const toc = preview.querySelector('[data-preview-toc]');
        const entries = toc.querySelector('ol');
        const body = preview.querySelector('[data-preview-body]');
        const sectionFragment = document.createDocumentFragment();
        const tocFragment = document.createDocumentFragment();
        const faq = [];
        let paragraphIndex = 1;
        let sectionNumber = 0;

        function addHeading(text, id) {
            const heading = createText('h3', ++sectionNumber + '. ' + text);
            heading.id = id;
            const li = document.createElement('li');
            const link = createText('a', heading.textContent);
            link.href = '#' + id;
            li.append(link);
            tocFragment.append(li);
            sectionFragment.append(heading);
        }

        items.forEach((block, index) => {
            const type = block.dataset.articleBlock;
            if (type === 'table') {
                const table = tableEnabled() ? createTable(block) : null;
                if (table) sectionFragment.append(table);
                return;
            }
            if (type === 'image') {
                const src = photoUrl(block.querySelector('[data-photo-input]'));
                if (!src) return;
                const caption = block.querySelector('[data-block-caption]').value.trim();
                const figure = document.createElement('figure');
                const image = document.createElement('img');
                image.src = src;
                image.alt = caption;
                figure.append(image);
                if (caption) figure.append(createText('figcaption', caption));
                sectionFragment.append(figure);
                return;
            }

            const text = block.querySelector('[data-block-text]').value.trim();
            const parts = type === 'paragraph' ? linkResult?.parts[paragraphIndex++] : null;
            if (!text) return;
            if (type === 'heading') {
                addHeading(text, `pratinjau-bagian-${index + 1}`);
            } else if (type === 'subheading') {
                sectionFragment.append(createText('h4', text));
            } else if (type === 'faq') {
                const answer = block.querySelector('[data-block-answer]').value.trim();
                if (answer) {
                    const detail = createText('details', '', 'ui-article-faq');
                    detail.append(createText('summary', text), createText('p', answer, 'ui-article-copy'));
                    faq.push(detail);
                }
            } else {
                const paragraph = createText('p', text, 'ui-article-copy');
                showLinkedText(paragraph, parts);
                sectionFragment.append(paragraph);
            }
        });
        if (faq.length) {
            addHeading('Pertanyaan yang sering ditanyakan', 'pratinjau-faq');
            sectionFragment.append(...faq);
        }
        const conclusion = value('article_conclusion');
        if (conclusion) {
            addHeading('Kesimpulan', 'pratinjau-kesimpulan');
            sectionFragment.append(createText('p', conclusion, 'ui-article-copy'));
        }
        const footer = preview.querySelector('[data-preview-footer]');
        footer.replaceChildren();
        if (author) {
            const authorCard = createText('aside', '', 'ui-article-author');
            if (avatar) {
                const photo = document.createElement('img');
                photo.src = avatar;
                photo.alt = '';
                authorCard.append(photo);
            }
            const profile = document.createElement('div');
            profile.append(createText('strong', 'Ditulis oleh ' + author));
            if (value('article_author_bio')) profile.append(createText('p', value('article_author_bio')));
            authorCard.append(profile);
            footer.append(authorCard);
        }
        const cta = value('article_cta_url');
        const label = value('article_cta_label');
        if (/^https?:\/\//i.test(cta) && label) {
            const callout = createText('aside', '', 'ui-article-cta');
            if (value('article_cta_title')) callout.append(createText('strong', value('article_cta_title')));
            if (value('article_cta_description')) callout.append(createText('p', value('article_cta_description')));
            callout.append(internalLink(cta, label));
            footer.append(callout);
        }

        entries.replaceChildren(tocFragment);
        toc.hidden = entries.childElementCount === 0;
        body.replaceChildren(sectionFragment);
        const related = preview.querySelector('[data-preview-related]');
        const relatedItems = (linkResult?.related ?? []).map(item => {
            const li = document.createElement('li');
            li.append(internalLink(item.url, item.title));
            return li;
        });
        related.querySelector('ul').replaceChildren(...relatedItems);
        related.hidden = relatedItems.length === 0;
    }

    function updateActions() {
        const items = blocks();
        items.forEach((block, index) => {
            block.querySelector('[data-block-actions]').hidden = false;
            block.querySelector('[data-block-action="up"]').disabled = index === 0;
            block.querySelector('[data-block-action="down"]').disabled = index === items.length - 1;
        });
    }

    function updateTableControls() {
        if (!tableMode) return;
        tools.querySelector('[data-article-add="table"]').hidden = !tableEnabled();
        for (const table of list.querySelectorAll('[data-article-block="table"]')) {
            table.hidden = !tableEnabled();
            for (const input of table.querySelectorAll('input, textarea')) input.disabled = !tableEnabled();
        }
    }

    tools.addEventListener('click', event => {
        const button = event.target.closest('[data-article-add]');
        if (!button) return;

        const existingKeys = new Set(blocks().map(block => block.dataset.blockKey));
        let key;
        do { key = `bagian-${nextKey++}`; } while (existingKeys.has(key));
        const fragment = templates.get(button.dataset.articleAdd).content.cloneNode(true);
        const block = fragment.firstElementChild;
        block.dataset.blockKey = key;
        for (const field of block.querySelectorAll('[name], [id], [for]')) {
            for (const attribute of ['name', 'id', 'for']) {
                const value = field.getAttribute(attribute);
                if (value) field.setAttribute(attribute, value.replace('__BLOCK__', key));
            }
        }
        list.append(block);
        updateActions();
        updateTableControls();
        block.querySelector('[data-block-text], [data-photo-input], [data-table-columns]').focus();
    });

    list.addEventListener('click', event => {
        const button = event.target.closest('[data-block-action]');
        if (!button) return;
        const block = button.closest('[data-article-block]');
        let focus = button;
        switch (button.dataset.blockAction) {
            case 'up':
                if (block.previousElementSibling) list.insertBefore(block, block.previousElementSibling);
                break;
            case 'down':
                if (block.nextElementSibling) list.insertBefore(block.nextElementSibling, block);
                break;
            case 'remove': {
                const input = block.querySelector('[data-photo-input]');
                if (input) releasePhoto(input);
                block.remove();
                focus = addButtons[0];
                break;
            }
        }
        updateActions();
        if (focus.disabled) focus = block.querySelector('[data-block-action="remove"]');
        focus.focus();
        renderPreview();
    });

    editor.addEventListener('input', renderPreview);
    editor.addEventListener('change', event => {
        if (event.target.matches('[data-photo-input]')) updatePhotoFrame(event.target);
        if (event.target === tableMode) updateTableControls();
        renderPreview();
    });
    preview.addEventListener('toggle', renderPreview);
    previewButton.addEventListener('click', () => {
        preview.open = true;
        preview.querySelector('summary').focus();
        preview.scrollIntoView({ block: 'start' });
    });
    tools.hidden = false;
    preview.hidden = false;
    previewButton.hidden = false;
    updateActions();
    updateTableControls();
}
