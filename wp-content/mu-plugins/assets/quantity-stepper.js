/**
 * SpicyHOF - Quick Quantity Stepper & Serialized Optimistic Cart Sync
 * Version 1.2.0
 */
(function () {
    'use strict';

    if (typeof spicyhof_stepper_params === 'undefined') {
        return;
    }

    const config = {
        wcAjaxUrl: spicyhof_stepper_params.wc_ajax_url || '',
        ajaxUrl: spicyhof_stepper_params.ajax_url || '',
        nonce: spicyhof_stepper_params.nonce || '',
        cartItems: spicyhof_stepper_params.cart_items || {}
    };

    // Authoritative in-memory cart state (pid string -> int qty > 0)
    const cartState = {};
    for (const [pid, qty] of Object.entries(config.cartItems)) {
        const parsed = parseInt(qty, 10) || 0;
        if (parsed > 0) {
            cartState[String(pid)] = parsed;
        }
    }

    // Pending batched mutations + strict FIFO queue so responses never race
    let pendingItems = {};
    let pendingRemoveKeys = [];
    let isSyncing = false;
    let flushTimer = null;
    let isSelfUpdating = false;
    let clientSeq = 0;

    function getTotalCartCount() {
        let total = 0;
        for (const qty of Object.values(cartState)) {
            total += parseInt(qty, 10) || 0;
        }
        return total;
    }

    function updateHeaderCartBadges(explicitCount) {
        const total = typeof explicitCount === 'number' ? explicitCount : getTotalCartCount();
        document.querySelectorAll('.header-cart .count, .cart-icon .count, a.icon-cart .count').forEach(el => {
            el.textContent = total;
        });
    }

    function renderProductContainer(container, pid, qty) {
        if (!container) return;
        const stepper = container.querySelector('.spicy-qty-stepper');
        const addBtn = container.querySelector('a.button.add_to_cart_button, a.button, a.wp-block-button__link, button.single_add_to_cart_button');

        if (qty > 0) {
            container.classList.add('spicy-has-stepper');
            if (addBtn) {
                addBtn.style.setProperty('display', 'none', 'important');
            }
            if (stepper) {
                const valSpan = stepper.querySelector('.spicy-qty-val');
                if (valSpan && valSpan.textContent !== String(qty)) {
                    valSpan.textContent = qty;
                }
            } else {
                container.appendChild(createStepperElement(pid, qty));
            }
        } else {
            container.classList.remove('spicy-has-stepper');
            if (stepper) {
                stepper.remove();
            }
            if (addBtn) {
                addBtn.classList.remove('added', 'loading');
                addBtn.style.removeProperty('display');
            }
        }
    }

    // Keeps all instances of the same product across homepage grids in sync
    function syncCardsForProduct(pid, qty) {
        const key = String(pid);
        document.querySelectorAll(`.button-cart_button_two[data-product-id="${key}"], .wc-block-grid__product-add-to-cart[data-product-id="${key}"], form.cart[data-product-id="${key}"]`).forEach(container => {
            renderProductContainer(container, key, qty);
        });
    }

    function syncAllRenderedContainers() {
        document.querySelectorAll('.button-cart_button_two[data-product-id], .wc-block-grid__product-add-to-cart[data-product-id], form.cart[data-product-id]').forEach(container => {
            const pid = container.dataset.productId;
            if (!pid) return;
            renderProductContainer(container, pid, cartState[pid] || 0);
        });
    }

    function applyFragmentsSilently(fragments) {
        if (!fragments) return;
        isSelfUpdating = true;
        try {
            for (const [selector, html] of Object.entries(fragments)) {
                document.querySelectorAll(selector).forEach(el => {
                    const temp = document.createElement('div');
                    temp.innerHTML = String(html).trim();
                    if (temp.firstElementChild) {
                        el.replaceWith(temp.firstElementChild);
                    }
                });
            }

            if (typeof wc_cart_fragments_params !== 'undefined' && window.sessionStorage) {
                sessionStorage.setItem(wc_cart_fragments_params.fragment_name, JSON.stringify(fragments));
            }
        } catch (e) {
        } finally {
            isSelfUpdating = false;
        }
    }

    function enqueueQtyChange(productId, newQty) {
        const pid = String(productId);
        const qty = Math.max(0, parseInt(newQty, 10) || 0);

        clientSeq++;

        if (qty > 0) {
            cartState[pid] = qty;
        } else {
            delete cartState[pid];
        }

        // Optimistic instant updates (< 1ms) on cards & header badge
        syncCardsForProduct(pid, qty);
        updateHeaderCartBadges();

        pendingItems[pid] = qty;

        const stepper = document.querySelector(`.spicy-qty-stepper[data-product-id="${pid}"]`);
        if (stepper) {
            stepper.classList.add('is-updating');
        }

        if (flushTimer) {
            clearTimeout(flushTimer);
        }
        flushTimer = setTimeout(flushPendingQueue, 120);
    }

    function flushPendingQueue() {
        flushTimer = null;
        if (isSyncing) {
            return;
        }

        const keys = Object.keys(pendingItems);
        if (keys.length === 0 && pendingRemoveKeys.length === 0) {
            return;
        }

        isSyncing = true;
        const batch = pendingItems;
        const removeKeysBatch = pendingRemoveKeys.slice();
        pendingItems = {};
        pendingRemoveKeys = [];

        const targetUrl = config.wcAjaxUrl || config.ajaxUrl;
        const formData = new FormData();
        if (!config.wcAjaxUrl) {
            formData.append('action', 'spicyhof_set_cart_qty');
        }
        formData.append('nonce', config.nonce);
        if (keys.length > 0) {
            formData.append('items', JSON.stringify(batch));
        }
        if (removeKeysBatch.length > 0) {
            formData.append('remove_keys', JSON.stringify(removeKeysBatch));
        }

        fetch(targetUrl, {
            method: 'POST',
            body: formData,
            credentials: 'same-origin'
        })
            .then(res => {
                if (!res.ok) throw new Error('HTTP ' + res.status);
                return res.json();
            })
            .then(data => {
                if (!data || !data.success || !data.data) {
                    return;
                }
                const resData = data.data;
                const serverItems = resData.cart_items || {};

                // Reconcile ONLY items not modified again while request was in flight
                for (const pid of Object.keys(cartState)) {
                    if (!(pid in pendingItems) && !(pid in serverItems)) {
                        delete cartState[pid];
                    }
                }
                for (const [pid, qty] of Object.entries(serverItems)) {
                    const key = String(pid);
                    if (!(key in pendingItems)) {
                        const parsed = parseInt(qty, 10) || 0;
                        if (parsed > 0) {
                            cartState[key] = parsed;
                        } else {
                            delete cartState[key];
                        }
                    }
                }

                const hasMorePending = Object.keys(pendingItems).length > 0 || pendingRemoveKeys.length > 0;
                if (!hasMorePending) {
                    applyFragmentsSilently(resData.fragments);
                    syncAllRenderedContainers();
                    updateHeaderCartBadges(typeof resData.cart_count === 'number' ? resData.cart_count : undefined);

                    try {
                        if (typeof wc_cart_fragments_params !== 'undefined' && resData.cart_hash) {
                            sessionStorage.setItem(wc_cart_fragments_params.cart_hash_key, resData.cart_hash);
                            localStorage.setItem(wc_cart_fragments_params.cart_hash_key, resData.cart_hash);
                        }
                    } catch (e) {}
                } else {
                    // Preserve optimistic badge count until final queued batch finishes
                    updateHeaderCartBadges();
                }
            })
            .catch(err => {
                console.error('SpicyHOF cart sync error:', err);
            })
            .finally(() => {
                isSyncing = false;
                for (const pid of Object.keys(batch)) {
                    if (!(pid in pendingItems)) {
                        document.querySelectorAll(`.spicy-qty-stepper[data-product-id="${pid}"]`).forEach(st => {
                            st.classList.remove('is-updating');
                        });
                    }
                }
                if (Object.keys(pendingItems).length > 0 || pendingRemoveKeys.length > 0) {
                    flushPendingQueue();
                }
            });
    }

    function createStepperElement(productId, initialQty) {
        const pid = String(productId);
        const stepper = document.createElement('div');
        stepper.className = 'spicy-qty-stepper';
        stepper.dataset.productId = pid;
        stepper.setAttribute('role', 'group');
        stepper.setAttribute('aria-label', 'Quantity controls');

        const minusBtn = document.createElement('button');
        minusBtn.type = 'button';
        minusBtn.className = 'spicy-qty-btn spicy-qty-minus';
        minusBtn.setAttribute('aria-label', 'Decrease quantity');
        minusBtn.title = 'Decrease';
        minusBtn.innerHTML = '&#8722;';

        const valSpan = document.createElement('span');
        valSpan.className = 'spicy-qty-val';
        valSpan.setAttribute('aria-live', 'polite');
        valSpan.textContent = initialQty;

        const plusBtn = document.createElement('button');
        plusBtn.type = 'button';
        plusBtn.className = 'spicy-qty-btn spicy-qty-plus';
        plusBtn.setAttribute('aria-label', 'Increase quantity');
        plusBtn.title = 'Increase';
        plusBtn.innerHTML = '&#43;';

        stepper.appendChild(minusBtn);
        stepper.appendChild(valSpan);
        stepper.appendChild(plusBtn);

        minusBtn.addEventListener('click', function (e) {
            e.preventDefault();
            e.stopPropagation();
            e.stopImmediatePropagation();
            const nextQty = Math.max(0, (cartState[pid] || 1) - 1);
            enqueueQtyChange(pid, nextQty);
        });

        plusBtn.addEventListener('click', function (e) {
            e.preventDefault();
            e.stopPropagation();
            e.stopImmediatePropagation();
            const nextQty = (cartState[pid] || 0) + 1;
            enqueueQtyChange(pid, nextQty);
        });

        return stepper;
    }

    function setupProductCard(card) {
        if (!card) return;
        if (card.classList.contains('outofstock') || card.querySelector('.out-of-stock-label')) {
            return;
        }

        const container = card.querySelector('.button-cart_button_two, .wc-block-grid__product-add-to-cart');
        if (!container || container.dataset.spicyStepperSetup === 'true') {
            return;
        }

        const addBtn = container.querySelector('a.button.add_to_cart_button, a.button, a.wp-block-button__link');
        if (!addBtn) {
            return;
        }

        let productId = addBtn.getAttribute('data-product_id');
        if (!productId) {
            const href = addBtn.getAttribute('href') || '';
            const match = href.match(/add-to-cart=(\d+)/);
            if (match) {
                productId = match[1];
            }
        }
        if (!productId) {
            return;
        }

        const pid = String(productId);
        container.dataset.spicyStepperSetup = 'true';
        container.dataset.productId = pid;

        // Prevent WooCommerce core add-to-cart.js from firing a competing AJAX call on this button
        addBtn.classList.remove('ajax_add_to_cart');
        container.querySelectorAll('a.added_to_cart').forEach(el => el.remove());

        const existingQty = cartState[pid] || 0;
        if (existingQty > 0) {
            renderProductContainer(container, pid, existingQty);
        }

        addBtn.addEventListener('click', function (e) {
            e.preventDefault();
            e.stopPropagation();
            e.stopImmediatePropagation();
            enqueueQtyChange(pid, 1);
        }, true);
    }

    function setupSingleProductForm(root) {
        const context = root || document;
        const forms = context.querySelectorAll('body.single-product div.product .summary form.cart');
        forms.forEach(form => {
            if (form.dataset.spicyStepperSetup === 'true') return;
            if (form.classList.contains('variations_form') || form.closest('.product-type-grouped') || form.closest('.product-type-external')) {
                return;
            }

            const addBtn = form.querySelector('button.single_add_to_cart_button');
            if (!addBtn) return;

            let productId = addBtn.getAttribute('value');
            if (!productId) {
                const hiddenPid = form.querySelector('input[name="add-to-cart"]');
                productId = hiddenPid ? hiddenPid.value : '';
            }
            if (!productId) return;

            const pid = String(productId);
            form.dataset.spicyStepperSetup = 'true';
            form.dataset.productId = pid;
            form.classList.add('spicy-single-stepper');

            const existingQty = cartState[pid] || 0;
            if (existingQty > 0) {
                renderProductContainer(form, pid, existingQty);
            }

            addBtn.addEventListener('click', function (e) {
                e.preventDefault();
                e.stopPropagation();
                e.stopImmediatePropagation();
                enqueueQtyChange(pid, 1);
            }, true);

            form.addEventListener('submit', function (e) {
                e.preventDefault();
                e.stopPropagation();
                enqueueQtyChange(pid, (cartState[pid] || 0) + 1);
            });
        });
    }

    function scanAllCards(root) {
        const context = root || document;
        const cards = context.querySelectorAll('li.product, .woocommerce ul.products li.product, li.wc-block-grid__product, .wc-block-grid__product');
        cards.forEach(setupProductCard);
        setupSingleProductForm(context);
        document.querySelectorAll('a.added_to_cart').forEach(el => el.remove());
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () {
            scanAllCards(document);
        });
    } else {
        scanAllCards(document);
    }

    window.addEventListener('spicyhof_products_appended', function () {
        scanAllCards(document);
    });

    // Observe only product additions (debounce scan so bulk infinite-scroll appends scan once)
    let scanTimer = null;
    const observer = new MutationObserver(function (mutations) {
        if (isSelfUpdating) return;
        let shouldScan = false;
        for (let mIdx = 0; mIdx < mutations.length; mIdx++) {
            const added = mutations[mIdx].addedNodes;
            if (!added || added.length === 0) continue;
            for (let i = 0; i < added.length; i++) {
                const node = added[i];
                if (node.nodeType !== 1) continue;
                if (node.classList && node.classList.contains('added_to_cart')) {
                    node.remove();
                    continue;
                }
                if (node.classList && (node.classList.contains('product') || node.classList.contains('wc-block-grid__product') || (node.querySelector && node.querySelector('li.product, .wc-block-grid__product')))) {
                    shouldScan = true;
                }
            }
        }
        if (shouldScan && !scanTimer) {
            scanTimer = requestAnimationFrame(function () {
                scanTimer = null;
                scanAllCards(document);
            });
        }
    });

    observer.observe(document.body, {
        childList: true,
        subtree: true
    });

    function syncFromExternalFragments(forceAllowAfterUserAction) {
        if (isSelfUpdating) {
            return;
        }
        // Never allow delayed initial page-load get_refreshed_fragments to clobber user clicks;
        // re-apply optimistic header badge in case wc-cart-fragments replaced a.icon-cart HTML
        if (isSyncing || Object.keys(pendingItems).length > 0 || pendingRemoveKeys.length > 0 || (!forceAllowAfterUserAction && clientSeq > 0)) {
            updateHeaderCartBadges();
            return;
        }

        const dataEl = document.getElementById('spicy-cart-data');
        if (!dataEl || !dataEl.textContent) {
            return;
        }

        try {
            const newCartMap = JSON.parse(dataEl.textContent);
            if (!newCartMap || typeof newCartMap !== 'object') return;

            for (const k of Object.keys(cartState)) {
                delete cartState[k];
            }
            for (const [pid, qty] of Object.entries(newCartMap)) {
                const parsed = parseInt(qty, 10) || 0;
                if (parsed > 0) {
                    cartState[String(pid)] = parsed;
                }
            }
            syncAllRenderedContainers();
            updateHeaderCartBadges();
        } catch (e) {}
    }

    // Instant (0ms) mini-cart preview item removal intercept (prevents WooCommerce's slow remove_from_cart AJAX blocking)
    document.addEventListener('click', function (e) {
        const removeLink = e.target && e.target.closest('.header-cart a.remove_from_cart_button, .widget_shopping_cart_content a.remove_from_cart_button, ul.site-header-cart a.remove_from_cart_button');
        if (!removeLink) return;

        e.preventDefault();
        e.stopPropagation();
        e.stopImmediatePropagation();

        const pid = removeLink.getAttribute('data-product_id') ? String(removeLink.getAttribute('data-product_id')) : '';
        const cartKey = removeLink.getAttribute('data-cart_item_key') || '';
        const li = removeLink.closest('li.mini_cart_item, li');
        const widgetContent = removeLink.closest('.widget_shopping_cart_content');

        // Parse quantity of the removed line before removing row
        let removedQty = 1;
        if (li) {
            const qtyEl = li.querySelector('.quantity');
            const m = qtyEl ? qtyEl.textContent.match(/^\s*(\d+)/) : null;
            if (m && m[1]) {
                removedQty = parseInt(m[1], 10) || 1;
            }
            li.remove();
        }

        // Optimistically update empty state if no items remain
        if (widgetContent) {
            const remainingRows = widgetContent.querySelectorAll('li.mini_cart_item');
            if (remainingRows.length === 0) {
                widgetContent.innerHTML = '<p class="woocommerce-mini-cart__empty-message">No products in the cart.</p>';
            }
        }

        clientSeq++;

        if (pid) {
            const nextPidQty = Math.max(0, (cartState[pid] || removedQty) - removedQty);
            if (nextPidQty > 0) {
                cartState[pid] = nextPidQty;
            } else {
                delete cartState[pid];
            }
            syncCardsForProduct(pid, nextPidQty);
        }

        updateHeaderCartBadges();

        if (cartKey) {
            if (!pendingRemoveKeys.includes(cartKey)) {
                pendingRemoveKeys.push(cartKey);
            }
            if (pid && !cartState[pid]) {
                delete pendingItems[pid];
            }
        } else if (pid) {
            pendingItems[pid] = 0;
        }

        if (flushTimer) {
            clearTimeout(flushTimer);
        }
        flushTimer = setTimeout(flushPendingQueue, 80);
    }, true);

    if (window.jQuery) {
        window.jQuery(document.body).on('wc_fragments_loaded wc_fragments_refreshed', function () {
            syncFromExternalFragments(false);
        });
        // Explicit removal inside mini-cart dropdown ("x" icon) should always update card steppers
        window.jQuery(document.body).on('removed_from_cart', function () {
            syncFromExternalFragments(true);
        });
    }
})();
