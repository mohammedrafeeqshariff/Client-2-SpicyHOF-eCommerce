(function () {
    'use strict';

    var cfg = window.spicyhofShippingReminderConfig || { freeThreshold: 75 };
    var FREE_THRESHOLD = Number(cfg.freeThreshold) || 75;
    var lastStateKey = '';

    function getStateFromCart(storeState) {
        if (!storeState || !storeState.totals) {
            return { visible: false, remaining: 0 };
        }

        var totals = storeState.totals;
        var minor = Number.isFinite(Number(totals.currency_minor_unit)) ? Number(totals.currency_minor_unit) : 2;
        var divisor = Math.pow(10, minor);

        var itemsMinor = parseInt(totals.total_items || '0', 10) + parseInt(totals.total_items_tax || '0', 10);
        var discountMinor = parseInt(totals.total_discount || '0', 10) + parseInt(totals.total_discount_tax || '0', 10);
        var feesMinor = parseInt(totals.total_fees || '0', 10) + parseInt(totals.total_fees_tax || '0', 10);
        var subtotal = Math.max(0, (itemsMinor - Math.max(0, discountMinor) + (feesMinor < 0 ? feesMinor : 0)) / divisor);

        var shipMinor = parseInt(totals.total_shipping || '0', 10) + parseInt(totals.total_shipping_tax || '0', 10);
        var shippingCost = shipMinor / divisor;

        var selectedRate = null;
        var pkgs = Array.isArray(storeState.shippingRates) ? storeState.shippingRates : [];
        for (var i = 0; i < pkgs.length; i++) {
            var rates = Array.isArray(pkgs[i].shipping_rates) ? pkgs[i].shipping_rates : [];
            for (var j = 0; j < rates.length; j++) {
                if (rates[j] && rates[j].selected) {
                    selectedRate = rates[j];
                    break;
                }
            }
            if (selectedRate) {
                break;
            }
        }

        var isFreeOrPickup = Boolean(storeState.prefersCollection)
            || (selectedRate && (
                selectedRate.method_id === 'pickup_location'
                || selectedRate.method_id === 'local_pickup'
                || selectedRate.method_id === 'free_shipping'
            ))
            || shippingCost <= 0;

        var remaining = Math.max(0, FREE_THRESHOLD - subtotal);

        if (subtotal <= 0 || isFreeOrPickup || remaining <= 0.004) {
            return { visible: false, remaining: 0 };
        }

        return { visible: true, remaining: remaining };
    }

    function createReminderEl() {
        var box = document.createElement('div');
        box.className = 'spicyhof-free-delivery-reminder';
        box.setAttribute('role', 'status');
        box.setAttribute('aria-live', 'polite');
        box.hidden = true;

        var icon = document.createElement('span');
        icon.className = 'spicyhof-free-delivery-reminder__icon';
        icon.setAttribute('aria-hidden', 'true');
        icon.innerHTML = '<svg viewBox="0 0 20 20" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M2 5h10v8H2z"/><path d="M12 8h3.5l2.5 2.7V13h-6V8z"/><circle cx="5.5" cy="14.5" r="1.5"/><circle cx="15" cy="14.5" r="1.5"/></svg>';

        var text = document.createElement('span');
        text.className = 'spicyhof-free-delivery-reminder__text';

        box.appendChild(icon);
        box.appendChild(text);
        return box;
    }

    function updateText(box, remaining) {
        var amountStr = remaining.toFixed(2) + ' CHF';
        var text = box.querySelector('.spicyhof-free-delivery-reminder__text');
        if (!text) {
            return;
        }
        text.textContent = '';
        text.appendChild(document.createTextNode('Add products worth '));
        var strong = document.createElement('strong');
        strong.className = 'spicyhof-free-delivery-reminder__amount';
        strong.textContent = amountStr;
        text.appendChild(strong);
        text.appendChild(document.createTextNode(' more for a free delivery'));
    }

    var BLOCK_SHIPPING_SELECTORS = '.wp-block-woocommerce-checkout-order-summary-shipping-block, .wp-block-woocommerce-cart-order-summary-shipping-block';

    function syncBlockCheckoutContainers(state) {
        var targets = document.querySelectorAll(BLOCK_SHIPPING_SELECTORS);
        if (!targets.length) {
            targets = document.querySelectorAll('.wc-block-components-totals-shipping');
        }

        for (var i = 0; i < targets.length; i++) {
            var target = targets[i];
            if (!target || !target.parentNode) {
                continue;
            }
            var prev = target.previousElementSibling;
            var box = (prev && prev.classList && prev.classList.contains('spicyhof-free-delivery-reminder')) ? prev : null;

            if (!state.visible) {
                if (box) {
                    box.hidden = true;
                }
                continue;
            }

            if (!box) {
                box = createReminderEl();
                target.parentNode.insertBefore(box, target);
            }
            updateText(box, state.remaining);
            box.hidden = false;
        }
    }

    function syncClassicCheckout(state) {
        var shipRow = document.querySelector('.woocommerce-checkout-review-order-table tr.woocommerce-shipping-totals, .woocommerce-checkout-review-order-table tr.shipping, .cart_totals tr.woocommerce-shipping-totals, .cart_totals tr.shipping');
        if (!shipRow || !shipRow.parentNode) {
            return;
        }
        var prev = shipRow.previousElementSibling;
        var row = (prev && prev.classList && prev.classList.contains('spicyhof-free-delivery-reminder-row')) ? prev : null;

        if (!state.visible) {
            if (row) {
                row.hidden = true;
            }
            return;
        }

        if (!row) {
            row = document.createElement('tr');
            row.className = 'spicyhof-free-delivery-reminder-row';
            var td = document.createElement('td');
            td.colSpan = 2;
            td.appendChild(createReminderEl());
            row.appendChild(td);
            shipRow.parentNode.insertBefore(row, shipRow);
        }
        var box = row.querySelector('.spicyhof-free-delivery-reminder');
        updateText(box, state.remaining);
        box.hidden = false;
        row.hidden = false;
    }

    function readStoreCartData() {
        if (window.wp && window.wp.data && window.wp.data.select) {
            var cartSel = window.wp.data.select('wc/store/cart');
            if (cartSel) {
                var cartData = typeof cartSel.getCartData === 'function' ? cartSel.getCartData() : null;
                var totals = typeof cartSel.getCartTotals === 'function' ? cartSel.getCartTotals() : (cartData ? cartData.totals : null);
                var shippingRates = typeof cartSel.getShippingRates === 'function'
                    ? cartSel.getShippingRates()
                    : (cartData && cartData.shipping_rates ? cartData.shipping_rates : []);
                var checkoutSel = window.wp.data.select('wc/store/checkout');
                var prefersCollection = checkoutSel && typeof checkoutSel.prefersCollection === 'function'
                    ? Boolean(checkoutSel.prefersCollection())
                    : false;

                return {
                    totals: totals,
                    shippingRates: shippingRates,
                    prefersCollection: prefersCollection
                };
            }
        }
        return null;
    }

    function render() {
        var storeState = readStoreCartData();
        var state = getStateFromCart(storeState);
        var stateKey = (state.visible ? '1:' : '0:') + state.remaining.toFixed(2);
        syncBlockCheckoutContainers(state);
        syncClassicCheckout(state);
        lastStateKey = stateKey;
    }

    function init() {
        render();

        if (window.wp && window.wp.data && window.wp.data.subscribe) {
            window.wp.data.subscribe(function () {
                var storeState = readStoreCartData();
                var state = getStateFromCart(storeState);
                var stateKey = (state.visible ? '1:' : '0:') + state.remaining.toFixed(2);
                var targets = document.querySelectorAll(BLOCK_SHIPPING_SELECTORS);
                if (!targets.length) {
                    targets = document.querySelectorAll('.wc-block-components-totals-shipping');
                }
                var missingBox = false;
                if (state.visible && targets.length) {
                    for (var i = 0; i < targets.length; i++) {
                        var p = targets[i].previousElementSibling;
                        if (!p || !p.classList.contains('spicyhof-free-delivery-reminder')) {
                            missingBox = true;
                            break;
                        }
                    }
                }
                if (stateKey !== lastStateKey || missingBox) {
                    render();
                }
            });
        }

        if (typeof MutationObserver !== 'undefined') {
            var root = document.body;
            if (root) {
                var obs = new MutationObserver(function () {
                    var shipBlock = document.querySelector(BLOCK_SHIPPING_SELECTORS) || document.querySelector('.wc-block-components-totals-shipping');
                    if (shipBlock) {
                        var prev = shipBlock.previousElementSibling;
                        if (!prev || !prev.classList.contains('spicyhof-free-delivery-reminder')) {
                            render();
                        }
                    }
                });
                obs.observe(root, { childList: true, subtree: true });
            }
        }

        if (window.jQuery) {
            window.jQuery(document.body).on('updated_checkout updated_cart_totals', render);
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
