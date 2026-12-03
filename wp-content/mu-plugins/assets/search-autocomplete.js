/**
 * SpicyHOF - Clean, Modern E-Commerce Search Bar Engine
 * Version 1.3.0 - Complete Clean Redesign
 */
(function () {
    'use strict';

    if (typeof spicyhof_search_params === 'undefined') {
        return;
    }

    const config = {
        restUrl: spicyhof_search_params.rest_url,
        catalogUrl: spicyhof_search_params.catalog_url,
        staticCatalogUrl: spicyhof_search_params.static_catalog_url || '',
        ajaxUrl: spicyhof_search_params.ajax_url,
        ajaxCatalogUrl: spicyhof_search_params.ajax_catalog_url,
        minChars: parseInt(spicyhof_search_params.min_chars, 10) || 2,
        currency: spicyhof_search_params.currency || 'CHF',
        i18n: spicyhof_search_params.i18n || {}
    };

    let fullCatalog = [];
    let isCatalogLoaded = false;
    let isCatalogLoading = false;
    const queryCache = {};

    const STORAGE_KEY = 'spicy_catalog_v5';
    const STORAGE_TTL = 2 * 60 * 60 * 1000; // 2 hours

    try {
        const stored = sessionStorage.getItem(STORAGE_KEY);
        if (stored) {
            const parsed = JSON.parse(stored);
            if (parsed && parsed.timestamp && (Date.now() - parsed.timestamp < STORAGE_TTL) && Array.isArray(parsed.items)) {
                fullCatalog = parsed.items;
                isCatalogLoaded = true;
            }
        }
    } catch (e) {}

    function prefetchCatalog() {
        if (isCatalogLoaded || isCatalogLoading) return;
        isCatalogLoading = true;

        const targetUrl = config.staticCatalogUrl || config.catalogUrl || (config.restUrl + '?catalog=1');
        const restFallbackUrl = config.catalogUrl || (config.restUrl + '?catalog=1');

        fetch(targetUrl)
            .then(res => {
                if (!res.ok) throw new Error('Catalog fetch error: ' + res.status);
                return res.json();
            })
            .then(data => {
                const items = data.catalog || [];
                if (Array.isArray(items) && items.length > 0) {
                    fullCatalog = items;
                    isCatalogLoaded = true;
                    try {
                        sessionStorage.setItem(STORAGE_KEY, JSON.stringify({
                            timestamp: Date.now(),
                            items: items
                        }));
                    } catch (err) {}
                    isCatalogLoading = false;
                    return;
                }
                throw new Error('Empty catalog');
            })
            .catch(() => {
                const fallbackTarget = (config.staticCatalogUrl && targetUrl === config.staticCatalogUrl)
                    ? restFallbackUrl
                    : (config.ajaxCatalogUrl || (config.ajaxUrl + '?action=spicyhof_search&catalog=1'));
                fetch(fallbackTarget)
                    .then(r => r.json())
                    .then(res => {
                        const catalogList = res.catalog || (res.data && res.data.catalog);
                        if (Array.isArray(catalogList)) {
                            fullCatalog = catalogList;
                            isCatalogLoaded = true;
                            try {
                                sessionStorage.setItem(STORAGE_KEY, JSON.stringify({
                                    timestamp: Date.now(),
                                    items: fullCatalog
                                }));
                            } catch (err) {}
                        }
                    })
                    .finally(() => {
                        isCatalogLoading = false;
                    });
            });
    }

    if (!isCatalogLoaded) {
        if ('requestIdleCallback' in window) {
            window.requestIdleCallback(prefetchCatalog, { timeout: 1500 });
        } else {
            setTimeout(prefetchCatalog, 300);
        }
    }

    function escapeRegex(string) {
        return string.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
    }

    function escapeHtml(text) {
        if (!text) return '';
        const map = {
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#039;'
        };
        return String(text).replace(/[&<>"']/g, m => map[m]);
    }

    function highlightText(text, query) {
        if (!text || !query) return escapeHtml(text);
        const tokens = query.trim().split(/\s+/).filter(t => t.length > 0);
        if (tokens.length === 0) return escapeHtml(text);

        const pattern = '(' + tokens.map(escapeRegex).join('|') + ')';
        const regex = new RegExp(pattern, 'gi');
        return escapeHtml(text).replace(regex, '<mark class="spicy-hl">$1</mark>');
    }

    function searchCatalogLocally(query, limit = 8) {
        const cleanTerm = query.trim().toLowerCase();
        if (cleanTerm.length < config.minChars) {
            return { total: 0, results: [] };
        }

        const tokens = cleanTerm.split(/\s+/).filter(t => t.length > 0);
        const matches = [];

        for (let i = 0; i < fullCatalog.length; i++) {
            const item = fullCatalog[i];

            // In-stock products only
            if (!item.in_stock) {
                continue;
            }

            const titleLower = (item.title || '').toLowerCase();
            const brandLower = (item.brand || '').toLowerCase();
            const skuLower   = (item.sku || '').toLowerCase();
            const catLower   = (item.category || (item.sku ? item.sku.replace(/-\d+$/, '') : '')).toLowerCase();

            let matchesAll = true;
            for (let t = 0; t < tokens.length; t++) {
                const token = tokens[t];
                if (!titleLower.includes(token) && !brandLower.includes(token) && !skuLower.includes(token) && !catLower.includes(token)) {
                    matchesAll = false;
                    break;
                }
            }

            if (!matchesAll) continue;

            let score = 10;
            if (skuLower === cleanTerm || titleLower === cleanTerm || catLower === cleanTerm) {
                score = 0;
            } else if (titleLower.startsWith(cleanTerm)) {
                score = 1;
            } else if (brandLower.startsWith(cleanTerm)) {
                score = 2;
            } else if (catLower.startsWith(cleanTerm)) {
                score = 2;
            } else if (titleLower.includes(cleanTerm)) {
                score = 3;
            } else if (brandLower.includes(cleanTerm)) {
                score = 4;
            } else if (catLower.includes(cleanTerm)) {
                score = 4;
            } else if (skuLower.includes(cleanTerm)) {
                score = 5;
            }

            matches.push({
                item: item,
                score: score,
                title: item.title
            });
        }

        matches.sort((a, b) => {
            if (a.score !== b.score) {
                return a.score - b.score;
            }
            return a.title.localeCompare(b.title);
        });

        const total = matches.length;
        const results = matches.slice(0, limit).map(m => m.item);

        return {
            total: total,
            results: results
        };
    }

    function initSearchInstance(input) {
        if (input.dataset.spicySearchInit) {
            return;
        }
        input.dataset.spicySearchInit = 'true';

        const form = input.closest('form');
        if (!form) return;

        // 1. Remove all legacy theme clutter from form
        form.querySelectorAll('.d-inline-block, .header-search-select, .header-search-button, .spicy-search-icon-left, .spicy-search-actions-right').forEach(el => el.remove());

        // 2. Build single clean inner pill wrapper
        let barInner = form.querySelector('.spicy-search-bar-inner');
        if (!barInner) {
            barInner = document.createElement('div');
            barInner.className = 'spicy-search-bar-inner';
            barInner.innerHTML = `
                <span class="spicy-search-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" aria-hidden="true">
                        <path d="M15.5 14h-.79l-.28-.27A6.471 6.471 0 0 0 16 9.5 6.5 6.5 0 1 0 9.5 16c1.61 0 3.09-.59 4.23-1.57l.27.28v.79l5 4.99L20.49 19l-4.99-5zm-6 0C7.01 14 5 11.99 5 9.5S7.01 5 9.5 5 14 7.01 14 9.5 11.99 14 9.5 14z"/>
                    </svg>
                </span>
            `;

            form.insertBefore(barInner, input);
            barInner.appendChild(input);

            // Clear button
            const clearBtn = document.createElement('button');
            clearBtn.type = 'button';
            clearBtn.className = 'spicy-search-clear';
            clearBtn.setAttribute('aria-label', 'Clear search');
            clearBtn.title = 'Clear';
            clearBtn.innerHTML = '✕';
            barInner.appendChild(clearBtn);

            // Red Submit button on right
            const submitBtn = document.createElement('button');
            submitBtn.type = 'submit';
            submitBtn.className = 'spicy-search-submit';
            submitBtn.setAttribute('aria-label', 'Search');
            submitBtn.title = 'Search';
            submitBtn.innerHTML = `
                <svg viewBox="0 0 24 24" aria-hidden="true">
                    <path d="M15.5 14h-.79l-.28-.27A6.471 6.471 0 0 0 16 9.5 6.5 6.5 0 1 0 9.5 16c1.61 0 3.09-.59 4.23-1.57l.27.28v.79l5 4.99L20.49 19l-4.99-5zm-6 0C7.01 14 5 11.99 5 9.5S7.01 5 9.5 5 14 7.01 14 9.5 11.99 14 9.5 14z"/>
                </svg>
            `;
            barInner.appendChild(submitBtn);
        }

        input.placeholder = 'Search for products...';
        input.setAttribute('autocomplete', 'off');

        const clearBtn = barInner.querySelector('.spicy-search-clear');

        // 3. Dropdown Container
        let dropdown = form.querySelector('.spicy-search-dropdown');
        if (!dropdown) {
            dropdown = document.createElement('div');
            dropdown.className = 'spicy-search-dropdown';
            dropdown.setAttribute('role', 'listbox');
            dropdown.setAttribute('aria-label', 'Product suggestions');
            dropdown.innerHTML = `
                <div class="spicy-dropdown-body"></div>
                <div class="spicy-dropdown-footer" style="display: none;"></div>
            `;
            form.appendChild(dropdown);
        }

        const dropdownBody   = dropdown.querySelector('.spicy-dropdown-body');
        const dropdownFooter = dropdown.querySelector('.spicy-dropdown-footer');

        let debounceTimer   = null;
        let activeIndex     = -1;
        let abortController = null;
        let currentResults  = [];

        function updateClearBtn() {
            if (input.value.trim().length > 0) {
                clearBtn.style.display = 'flex';
            } else {
                clearBtn.style.display = 'none';
            }
        }

        function showDropdown() {
            dropdown.style.display = 'flex';
            input.setAttribute('aria-expanded', 'true');
        }

        function hideDropdown() {
            dropdown.style.display = 'none';
            input.setAttribute('aria-expanded', 'false');
            activeIndex = -1;
            updateActiveItem();
        }

        function renderEmpty(query) {
            dropdownBody.innerHTML = `
                <div class="spicy-dropdown-empty">
                    <p>${config.i18n.no_results || 'No products found for'} "<strong>${escapeHtml(query)}</strong>"</p>
                    <small>Try searching with another keyword, brand, or SKU</small>
                </div>
            `;
            dropdownFooter.style.display = 'none';
            showDropdown();
        }

        function renderResults(data, query) {
            currentResults = (data.results || []).filter(item => item.in_stock);
            activeIndex = -1;

            if (currentResults.length === 0) {
                renderEmpty(query);
                return;
            }

            let html = '';
            currentResults.forEach((item, idx) => {
                const itemClass = 'spicy-suggestion-item';
                const titleHl     = highlightText(item.title, query);
                const brandHl     = item.brand ? highlightText(item.brand, query) : '';
                const rawCategory = item.category || (item.sku ? item.sku.replace(/-\d+$/, '') : '');
                const categoryHl  = rawCategory ? highlightText(rawCategory, query) : '';

                const stockBadge = `<span class="spicy-stock-badge in-stock">${config.i18n.in_stock || 'In Stock'}</span>`;

                html += `
                    <a href="${escapeHtml(item.url)}" class="${itemClass}" data-index="${idx}" role="option" aria-selected="false">
                        <div class="spicy-item-thumb-box">
                            <img src="${escapeHtml(item.thumbnail)}" alt="${escapeHtml(item.title)}" loading="lazy" />
                        </div>
                        <div class="spicy-item-info">
                            <div class="spicy-item-meta-row">
                                ${item.brand ? `<span class="spicy-item-brand">${brandHl}</span>` : ''}
                                ${categoryHl ? `<span class="spicy-item-category">${categoryHl}</span>` : ''}
                            </div>
                            <div class="spicy-item-title">${titleHl}</div>
                            <div class="spicy-item-bottom-row">
                                <span class="spicy-item-price">${escapeHtml(item.price_html)}</span>
                                ${stockBadge}
                            </div>
                        </div>
                    </a>
                `;
            });

            dropdownBody.innerHTML = html;

            const totalCount = data.total || currentResults.length;
            const viewAllUrl = data.view_all_url || form.action + '?s=' + encodeURIComponent(query) + '&post_type=product';

            dropdownFooter.innerHTML = `
                <a href="${escapeHtml(viewAllUrl)}" class="spicy-view-all-link">
                    <span>${config.i18n.view_all || 'View all results'} (${totalCount})</span>
                    <svg viewBox="0 0 24 24" aria-hidden="true">
                        <path d="M5 12h14M12 5l7 7-7 7"/>
                    </svg>
                </a>
            `;
            dropdownFooter.style.display = 'block';

            showDropdown();
        }

        function updateActiveItem() {
            const items = dropdownBody.querySelectorAll('.spicy-suggestion-item');
            items.forEach((item, idx) => {
                if (idx === activeIndex) {
                    item.classList.add('is-active');
                    item.setAttribute('aria-selected', 'true');
                    item.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
                } else {
                    item.classList.remove('is-active');
                    item.setAttribute('aria-selected', 'false');
                }
            });
        }

        function executeSearch(query) {
            const trimmed = query.trim();
            if (trimmed.length < config.minChars) {
                hideDropdown();
                return;
            }

            // 1. FAST PATH: Instant local catalog search (< 1ms)
            if (isCatalogLoaded && fullCatalog.length > 0) {
                const localData = searchCatalogLocally(trimmed, 8);
                localData.view_all_url = form.action + '?s=' + encodeURIComponent(trimmed) + '&post_type=product';
                renderResults(localData, trimmed);
                return;
            }

            // 2. Query cache check
            if (queryCache[trimmed]) {
                renderResults(queryCache[trimmed], trimmed);
                return;
            }

            // 3. Fallback remote REST / AJAX call
            if (abortController) {
                abortController.abort();
            }
            abortController = new AbortController();

            const url = config.restUrl + (config.restUrl.includes('?') ? '&' : '?') + 'q=' + encodeURIComponent(trimmed);

            fetch(url, { signal: abortController.signal })
                .then(response => {
                    if (!response.ok) throw new Error('HTTP ' + response.status);
                    return response.json();
                })
                .then(data => {
                    queryCache[trimmed] = data;
                    renderResults(data, trimmed);
                })
                .catch(err => {
                    if (err.name === 'AbortError') return;

                    const fallbackUrl = config.ajaxUrl + '?action=spicyhof_search&q=' + encodeURIComponent(trimmed);
                    fetch(fallbackUrl)
                        .then(r => r.json())
                        .then(res => {
                            if (res.success && res.data) {
                                queryCache[trimmed] = res.data;
                                renderResults(res.data, trimmed);
                            }
                        })
                        .catch(() => {});
                });
        }

        // --- Event Listeners ---

        input.addEventListener('input', function () {
            updateClearBtn();
            const val = input.value;

            clearTimeout(debounceTimer);
            if (val.trim().length < config.minChars) {
                hideDropdown();
                return;
            }

            if (isCatalogLoaded && fullCatalog.length > 0) {
                executeSearch(val);
            } else {
                debounceTimer = setTimeout(() => {
                    executeSearch(val);
                }, 150);
            }
        });

        input.addEventListener('focus', function () {
            const val = input.value.trim();
            if (val.length >= config.minChars) {
                executeSearch(val);
            }
        });

        input.addEventListener('keydown', function (e) {
            const items = dropdownBody.querySelectorAll('.spicy-suggestion-item');

            if (e.key === 'ArrowDown') {
                if (dropdown.style.display === 'none' || items.length === 0) {
                    if (input.value.trim().length >= config.minChars) {
                        executeSearch(input.value);
                    }
                    return;
                }
                e.preventDefault();
                activeIndex = (activeIndex + 1) % items.length;
                updateActiveItem();
            } else if (e.key === 'ArrowUp') {
                if (dropdown.style.display === 'none' || items.length === 0) return;
                e.preventDefault();
                activeIndex = (activeIndex - 1 + items.length) % items.length;
                updateActiveItem();
            } else if (e.key === 'Enter') {
                if (dropdown.style.display !== 'none' && activeIndex >= 0 && items[activeIndex]) {
                    e.preventDefault();
                    items[activeIndex].click();
                }
            } else if (e.key === 'Escape') {
                hideDropdown();
            }
        });

        clearBtn.addEventListener('click', function (e) {
            e.preventDefault();
            input.value = '';
            updateClearBtn();
            hideDropdown();
            input.focus();
        });

        document.addEventListener('click', function (e) {
            if (!form.contains(e.target)) {
                hideDropdown();
            }
        });

        dropdown.addEventListener('touchstart', function () {}, { passive: true });

        updateClearBtn();
    }

    function initAll() {
        const inputs = document.querySelectorAll('input.header-search-input');
        inputs.forEach(initSearchInstance);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initAll);
    } else {
        initAll();
    }
})();
