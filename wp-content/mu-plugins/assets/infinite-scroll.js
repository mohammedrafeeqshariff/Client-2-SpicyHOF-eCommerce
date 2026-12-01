/**
 * SpicyHOF - Seamless Infinite Scroll for WooCommerce Catalogs & Search
 * Version 1.0.0
 */
(function () {
    'use strict';

    function initInfiniteScroll() {
        const grid = document.querySelector('ul.products');
        const pagination = document.querySelector('nav.woocommerce-pagination, .woocommerce-pagination');

        if (!grid || !pagination) {
            return;
        }

        const nextLink = pagination.querySelector('a.next');
        if (!nextLink || !nextLink.href) {
            return;
        }

        let nextPageUrl = nextLink.href;
        let isLoading = false;
        let isDone = false;
        let observer = null;

        document.body.classList.add('spicyhof-infinite-active');
        pagination.classList.add('spicyhof-hidden');

        // Build status wrapper with explicit single-state control
        const statusWrap = document.createElement('div');
        statusWrap.className = 'spicyhof-infinite-status';
        statusWrap.id = 'spicyhof-infinite-status';
        statusWrap.setAttribute('data-state', 'idle');

        function setStatusState(state) {
            statusWrap.setAttribute('data-state', state);
            loadingEl.style.display = state === 'loading' ? 'inline-flex' : 'none';
            retryBtn.style.display = state === 'error' ? 'inline-flex' : 'none';
            endEl.style.display = state === 'done' ? 'inline-flex' : 'none';
        }

        const loadingEl = document.createElement('div');
        loadingEl.className = 'spicyhof-infinite-loading';
        loadingEl.style.display = 'none';
        loadingEl.innerHTML = `
            <span class="spicyhof-spinner" aria-hidden="true"></span>
            <span class="spicyhof-loading-label">${(window.spicyhof_infinite_params && window.spicyhof_infinite_params.loading_text) || 'Loading more groceries...'}</span>
        `;

        const endEl = document.createElement('div');
        endEl.className = 'spicyhof-infinite-end';
        endEl.style.display = 'none';
        endEl.innerHTML = `<span>✓ ${(window.spicyhof_infinite_params && window.spicyhof_infinite_params.end_text) || 'You have reached the end of the catalog'}</span>`;

        const retryBtn = document.createElement('button');
        retryBtn.type = 'button';
        retryBtn.className = 'spicyhof-infinite-retry';
        retryBtn.style.display = 'none';
        retryBtn.textContent = (window.spicyhof_infinite_params && window.spicyhof_infinite_params.retry_text) || 'Failed to load. Click to retry';

        statusWrap.appendChild(loadingEl);
        statusWrap.appendChild(retryBtn);
        statusWrap.appendChild(endEl);

        // Invisible sentinel element for scroll observation
        const sentinel = document.createElement('div');
        sentinel.id = 'spicyhof-infinite-sentinel';
        sentinel.style.cssText = 'height: 10px; width: 100%; pointer-events: none; clear: both;';

        // Insert sentinel and status right after products grid
        if (grid.parentNode) {
            grid.parentNode.insertBefore(statusWrap, pagination);
            grid.parentNode.insertBefore(sentinel, statusWrap);
        }

        function finishCatalog() {
            isDone = true;
            nextPageUrl = null;
            isLoading = false;
            if (observer) {
                try { observer.disconnect(); } catch (e) {}
            }
            if (sentinel && sentinel.parentNode) {
                sentinel.remove();
            }
            setStatusState('done');
        }

        function updateResultCount() {
            const countEl = document.querySelector('.woocommerce-result-count');
            if (!countEl) return;
            const currentTotalShown = grid.querySelectorAll('li.product').length;
            const match = countEl.textContent.match(/of\s+(\d+)\s+results/i);
            if (match && match[1]) {
                const totalCatalog = parseInt(match[1], 10);
                if (currentTotalShown >= totalCatalog) {
                    countEl.textContent = `Showing all ${totalCatalog} results`;
                    finishCatalog();
                } else {
                    countEl.textContent = `Showing 1–${currentTotalShown} of ${totalCatalog} results`;
                }
            }
        }

        function loadNextPage() {
            if (isLoading || isDone || !nextPageUrl) {
                return;
            }

            const countEl = document.querySelector('.woocommerce-result-count');
            if (countEl) {
                const currentTotalShown = grid.querySelectorAll('li.product').length;
                const match = countEl.textContent.match(/of\s+(\d+)\s+results/i);
                if (match && match[1]) {
                    const totalCatalog = parseInt(match[1], 10);
                    if (currentTotalShown >= totalCatalog) {
                        finishCatalog();
                        return;
                    }
                }
            }

            isLoading = true;
            let hasError = false;
            setStatusState('loading');

            fetch(nextPageUrl)
                .then(res => {
                    if (res.status === 404) {
                        finishCatalog();
                        return null;
                    }
                    if (!res.ok) {
                        throw new Error('HTTP ' + res.status);
                    }
                    return res.text();
                })
                .then(html => {
                    if (!html || isDone) return;
                    const parser = new DOMParser();
                    const doc = parser.parseFromString(html, 'text/html');
                    const newProducts = doc.querySelectorAll('ul.products > li.product');

                    if (newProducts && newProducts.length > 0) {
                        newProducts.forEach(li => {
                            grid.appendChild(li);
                        });
                        updateResultCount();
                    } else {
                        finishCatalog();
                        return;
                    }

                    // Check for next page in fetched document
                    const newNextLink = doc.querySelector('nav.woocommerce-pagination a.next, .woocommerce-pagination a.next');
                    if (newNextLink && newNextLink.href) {
                        nextPageUrl = newNextLink.href;
                    } else {
                        finishCatalog();
                    }

                    // Check again if shown count reached total
                    const cEl = document.querySelector('.woocommerce-result-count');
                    if (cEl) {
                        const shown = grid.querySelectorAll('li.product').length;
                        const m = cEl.textContent.match(/of\s+(\d+)\s+results/i);
                        if (m && m[1] && shown >= parseInt(m[1], 10)) {
                            finishCatalog();
                        }
                    }

                    // Update URL state
                    if (window.history && window.history.replaceState) {
                        window.history.replaceState(null, '', nextPageUrl || window.location.href);
                    }

                    // Dispatch events for WooCommerce/theme listeners
                    document.body.dispatchEvent(new CustomEvent('spicyhof_products_appended', {
                        detail: { count: newProducts.length }
                    }));
                    if (window.jQuery) {
                        window.jQuery(document.body).trigger('post-load');
                    }
                })
                .catch(err => {
                    if (isDone) return;
                    hasError = true;
                    console.error('SpicyHOF infinite scroll fetch error:', err);
                    setStatusState('error');
                })
                .finally(() => {
                    isLoading = false;
                    if (!isDone && !hasError) {
                        setStatusState('idle');
                    }
                });
        }

        retryBtn.addEventListener('click', function () {
            loadNextPage();
        });

        // Use IntersectionObserver with 500px pre-trigger margin
        if ('IntersectionObserver' in window) {
            observer = new IntersectionObserver((entries) => {
                entries.forEach(entry => {
                    if (entry.isIntersecting) {
                        loadNextPage();
                    }
                });
            }, {
                root: null,
                rootMargin: '0px 0px 500px 0px',
                threshold: 0
            });

            observer.observe(sentinel);
        } else {
            // Scroll listener fallback
            window.addEventListener('scroll', function () {
                if (isLoading || isDone || !nextPageUrl) return;
                const rect = sentinel.getBoundingClientRect();
                if (rect.top <= window.innerHeight + 500) {
                    loadNextPage();
                }
            }, { passive: true });
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initInfiniteScroll);
    } else {
        initInfiniteScroll();
    }
})();
