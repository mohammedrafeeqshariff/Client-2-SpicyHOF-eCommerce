/**
 * SpicyHOF - Quick Quantity Stepper & Single Button Behavior
 * Version 1.1.0
 */
(function () {
    'use strict';

    if (typeof spicyhof_stepper_params === 'undefined') {
        return;
    }

    const config = {
        ajaxUrl: spicyhof_stepper_params.ajax_url,
        nonce: spicyhof_stepper_params.nonce,
        cartItems: spicyhof_stepper_params.cart_items || {}
    };

    // In-memory cart state: productId -> quantity
    const cartState = {};
    for (const [pid, qty] of Object.entries(config.cartItems)) {
        cartState[pid] = parseInt(qty, 10) || 0;
    }

    // Debounce timer per product to batch fast clicks
    const pendingRequests = {};

    function syncWithServer(productId, quantity) {
        if (pendingRequests[productId]) {
            clearTimeout(pendingRequests[productId]);
        }

        const stepper = document.querySelector(`.spicy-qty-stepper[data-product-id="${productId}"]`);
        if (stepper) {
            stepper.classList.add('is-updating');
        }

        pendingRequests[productId] = setTimeout(() => {
            const formData = new FormData();
            formData.append('action', 'spicyhof_set_cart_qty');
            formData.append('nonce', config.nonce);
            formData.append('product_id', productId);
            formData.append('quantity', quantity);

            fetch(config.ajaxUrl, {
                method: 'POST',
                body: formData,
                credentials: 'same-origin'
            })
                .then(res => res.json())
                .then(data => {
                    if (data && data.success && data.data) {
                        const resData = data.data;

                        // Update global cart state
                        if (resData.cart_items) {
                            for (const [p, q] of Object.entries(resData.cart_items)) {
                                cartState[p] = parseInt(q, 10) || 0;
                            }
                        }

                        // Direct DOM replacement of refreshed fragments (mini-cart dropdown, cart-icon badge, etc.)
                        if (resData.fragments) {
                            for (const [selector, html] of Object.entries(resData.fragments)) {
                                const elements = document.querySelectorAll(selector);
                                elements.forEach(el => {
                                    const temp = document.createElement('div');
                                    temp.innerHTML = html.trim();
                                    if (temp.firstElementChild) {
                                        el.replaceWith(temp.firstElementChild);
                                    }
                                });
                            }
                        }

                        // Trigger WooCommerce fragments refresh & storage sync
                        if (window.jQuery && resData.fragments) {
                            window.jQuery(document.body).trigger('wc_fragments_refreshed', [resData.fragments]);
                            window.jQuery(document.body).trigger('added_to_cart', [resData.fragments, resData.cart_hash]);
                            window.jQuery(document.body).trigger('wc_fragments_loaded');
                        }

                        try {
                            if (typeof wc_cart_fragments_params !== 'undefined' && window.sessionStorage && resData.fragments) {
                                sessionStorage.setItem(wc_cart_fragments_params.fragment_name, JSON.stringify(resData.fragments));
                                if (resData.cart_hash) {
                                    sessionStorage.setItem(wc_cart_fragments_params.cart_hash_key, resData.cart_hash);
                                    localStorage.setItem(wc_cart_fragments_params.cart_hash_key, resData.cart_hash);
                                }
                            }
                        } catch (e) {}

                        // Direct update of header count badges
                        if (typeof resData.cart_count !== 'undefined') {
                            document.querySelectorAll('.header-cart .count, .cart-icon .count').forEach(el => {
                                el.textContent = resData.cart_count;
                            });
                        }
                    }
                })
                .catch(err => {
                    console.error('SpicyHOF stepper sync error:', err);
                })
                .finally(() => {
                    const st = document.querySelector(`.spicy-qty-stepper[data-product-id="${productId}"]`);
                    if (st) {
                        st.classList.remove('is-updating');
                    }
                    delete pendingRequests[productId];
                });
        }, 250);
    }

    function createStepperElement(productId, initialQty) {
        const stepper = document.createElement('div');
        stepper.className = 'spicy-qty-stepper';
        stepper.dataset.productId = productId;
        stepper.setAttribute('role', 'group');
        stepper.setAttribute('aria-label', 'Quantity controls');

        const minusBtn = document.createElement('button');
        minusBtn.type = 'button';
        minusBtn.className = 'spicy-qty-btn spicy-qty-minus';
        minusBtn.setAttribute('aria-label', 'Decrease quantity');
        minusBtn.title = 'Decrease';
        minusBtn.innerHTML = '&#8722;'; // − minus sign

        const valSpan = document.createElement('span');
        valSpan.className = 'spicy-qty-val';
        valSpan.setAttribute('aria-live', 'polite');
        valSpan.textContent = initialQty;

        const plusBtn = document.createElement('button');
        plusBtn.type = 'button';
        plusBtn.className = 'spicy-qty-btn spicy-qty-plus';
        plusBtn.setAttribute('aria-label', 'Increase quantity');
        plusBtn.title = 'Increase';
        plusBtn.innerHTML = '&#43;'; // + plus sign

        stepper.appendChild(minusBtn);
        stepper.appendChild(valSpan);
        stepper.appendChild(plusBtn);

        minusBtn.addEventListener('click', function (e) {
            e.preventDefault();
            e.stopPropagation();

            let current = (cartState[productId] || 1) - 1;

            if (current > 0) {
                cartState[productId] = current;
                valSpan.textContent = current;
                syncWithServer(productId, current);
            } else {
                // Remove item and revert to "ADD TO CART" button
                delete cartState[productId];
                const container = stepper.closest('.button-cart_button_two, .wc-block-grid__product-add-to-cart');
                if (container) {
                    container.classList.remove('spicy-has-stepper');
                    const origBtn = container.querySelector('a.button.add_to_cart_button, a.button, a.wp-block-button__link');
                    if (origBtn) {
                        origBtn.classList.remove('added');
                        origBtn.style.removeProperty('display');
                    }
                }
                stepper.remove();
                syncWithServer(productId, 0);
            }
        });

        plusBtn.addEventListener('click', function (e) {
            e.preventDefault();
            e.stopPropagation();

            let current = (cartState[productId] || 0) + 1;
            cartState[productId] = current;
            valSpan.textContent = current;
            syncWithServer(productId, current);
        });

        return stepper;
    }

    function setupProductCard(card) {
        if (!card) return;

        // Skip out of stock cards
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

        container.dataset.spicyStepperSetup = 'true';
        container.dataset.productId = productId;

        // Clean any stray view-cart links
        container.querySelectorAll('a.added_to_cart').forEach(el => el.remove());

        const existingQty = cartState[productId] || 0;
        if (existingQty > 0) {
            container.classList.add('spicy-has-stepper');
            addBtn.style.setProperty('display', 'none', 'important');
            const existingStepper = container.querySelector('.spicy-qty-stepper');
            if (!existingStepper) {
                const stepper = createStepperElement(productId, existingQty);
                container.appendChild(stepper);
            }
        }

        addBtn.addEventListener('click', function (e) {
            e.preventDefault();
            e.stopPropagation();

            container.classList.add('spicy-has-stepper');
            addBtn.style.setProperty('display', 'none', 'important');

            cartState[productId] = 1;
            const stepper = createStepperElement(productId, 1);
            container.appendChild(stepper);

            syncWithServer(productId, 1);
        });
    }

    function scanAllCards(root) {
        const context = root || document;
        const cards = context.querySelectorAll('li.product, .woocommerce ul.products li.product, li.wc-block-grid__product, .wc-block-grid__product');
        cards.forEach(setupProductCard);

        // Remove any theme view-cart links
        document.querySelectorAll('a.added_to_cart').forEach(el => el.remove());
    }

    // Initialize on DOM ready
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () {
            scanAllCards(document);
        });
    } else {
        scanAllCards(document);
    }

    // Support for infinite scroll dynamic append
    window.addEventListener('spicyhof_products_appended', function () {
        scanAllCards(document);
    });

    // Observer for dynamically injected or modified cards
    const observer = new MutationObserver(function (mutations) {
        let shouldScan = false;
        mutations.forEach(function (m) {
            if (m.addedNodes && m.addedNodes.length > 0) {
                for (let i = 0; i < m.addedNodes.length; i++) {
                    const node = m.addedNodes[i];
                    if (node.nodeType === 1) {
                        if (node.classList && (node.classList.contains('product') || node.classList.contains('wc-block-grid__product') || node.querySelector && node.querySelector('li.product, .wc-block-grid__product'))) {
                            shouldScan = true;
                        }
                        if (node.classList && node.classList.contains('added_to_cart')) {
                            node.remove();
                        }
                    }
                }
            }
        });

        if (shouldScan) {
            scanAllCards(document);
        }
    });

    observer.observe(document.body, {
        childList: true,
        subtree: true
    });

    function syncCardSteppersFromCartState(newCartMap) {
        if (!newCartMap) return;
        for (const k of Object.keys(cartState)) {
            if (!(k in newCartMap)) {
                delete cartState[k];
            }
        }
        for (const [pid, qty] of Object.entries(newCartMap)) {
            cartState[pid] = parseInt(qty, 10) || 0;
        }

        const containers = document.querySelectorAll('.button-cart_button_two, .wc-block-grid__product-add-to-cart');
        containers.forEach(container => {
            const pid = container.dataset.productId;
            if (!pid) return;
            const currentQty = cartState[pid] || 0;
            const stepper = container.querySelector('.spicy-qty-stepper');
            const addBtn = container.querySelector('a.button.add_to_cart_button, a.button, a.wp-block-button__link');

            if (currentQty > 0) {
                container.classList.add('spicy-has-stepper');
                if (addBtn) addBtn.style.setProperty('display', 'none', 'important');
                if (stepper) {
                    const valSpan = stepper.querySelector('.spicy-qty-val');
                    if (valSpan) valSpan.textContent = currentQty;
                } else {
                    const newStepper = createStepperElement(pid, currentQty);
                    container.appendChild(newStepper);
                }
            } else {
                container.classList.remove('spicy-has-stepper');
                if (stepper) stepper.remove();
                if (addBtn) {
                    addBtn.classList.remove('added');
                    addBtn.style.removeProperty('display');
                }
            }
        });
    }

    function readAndSyncGlobalCartData() {
        const dataEl = document.getElementById('spicy-cart-data');
        if (dataEl && dataEl.textContent) {
            try {
                const map = JSON.parse(dataEl.textContent);
                syncCardSteppersFromCartState(map);
            } catch (e) {}
        }
    }

    if (window.jQuery) {
        window.jQuery(document.body).on('wc_fragments_loaded wc_fragments_refreshed removed_from_cart', function () {
            readAndSyncGlobalCartData();
        });
    }
})();
