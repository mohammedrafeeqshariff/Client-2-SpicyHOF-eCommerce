(function () {
    'use strict';

    if (typeof window.spicyhofLoyaltyConfig === 'undefined') {
        return;
    }

    var cfg = window.spicyhofLoyaltyConfig;
    var COUNT = Math.max(0, parseInt(cfg.count || 0, 10) || 0);
    var TARGET = parseInt(cfg.target || 10, 10) || 10;
    var QUALIFY_MIN = Number(cfg.qualifyMin) || 100;
    var REWARD_MIN = Number(cfg.rewardMin) || 20;
    var REWARD_AMT = Number(cfg.rewardAmt) || 20;
    var lastStateKey = '';

    var TOTALS_SELECTORS = '.wp-block-woocommerce-checkout-order-summary-totals-block, .wp-block-woocommerce-cart-order-summary-totals-block';

    function readClassicDomSubtotal() {
        var priceEl = document.querySelector('.woocommerce-checkout-review-order-table tr.cart-subtotal .woocommerce-Price-amount, .cart_totals tr.cart-subtotal .woocommerce-Price-amount');
        if (!priceEl) {
            return null;
        }
        var raw = (priceEl.textContent || '').replace(/[^\d.,]/g, '');
        if (!raw) {
            return null;
        }
        var parsed = parseFloat(raw.replace(/,(?=\d{2}$)/, '.').replace(/,/g, ''));
        return Number.isFinite(parsed) ? Math.max(0, parsed) : null;
    }

    function readCartSubtotal() {
        if (window.wp && window.wp.data && window.wp.data.select) {
            var sel = window.wp.data.select('wc/store/cart');
            if (sel) {
                var cartData = typeof sel.getCartData === 'function' ? sel.getCartData() : null;
                var totals = typeof sel.getCartTotals === 'function' ? sel.getCartTotals() : (cartData ? cartData.totals : null);
                if (totals && typeof totals.total_items !== 'undefined') {
                    var minor = Number.isFinite(Number(totals.currency_minor_unit)) ? Number(totals.currency_minor_unit) : 2;
                    var divisor = Math.pow(10, minor);
                    var itemsMinor = parseInt(totals.total_items || '0', 10) + parseInt(totals.total_items_tax || '0', 10);
                    var discountMinor = parseInt(totals.total_discount || '0', 10) + parseInt(totals.total_discount_tax || '0', 10);
                    return Math.max(0, (itemsMinor - Math.max(0, discountMinor)) / divisor);
                }
            }
        }
        var classicSub = readClassicDomSubtotal();
        if (classicSub !== null) {
            return classicSub;
        }
        return Math.max(0, Number(cfg.initialSub) || 0);
    }

    function computeState(subtotal) {
        var remaining = Math.max(0, TARGET - COUNT);
        var orderWord = remaining === 1 ? 'order' : 'orders';

        if (COUNT >= TARGET) {
            var leftoverPoints = Math.max(0, COUNT - TARGET);
            if (subtotal >= REWARD_MIN) {
                var qualifiesNext = subtotal >= QUALIFY_MIN;
                var nextLeft = Math.max(0, TARGET - leftoverPoints - (qualifiesNext ? 1 : 0));
                return {
                    unlocked: true,
                    qualifying: qualifiesNext,
                    badge: REWARD_AMT.toFixed(0) + ' CHF OFF',
                    title: REWARD_AMT.toFixed(2) + ' CHF loyalty discount applied to this order!',
                    sub: qualifiesNext
                        ? 'Your current cart (>= ' + QUALIFY_MIN + ' CHF) also counts as 1 valid order — ' + nextLeft + '/' + TARGET + ' left after claiming.'
                        : 'After claiming, ' + Math.max(0, TARGET - leftoverPoints) + ' more valid ' + (Math.max(0, TARGET - leftoverPoints) === 1 ? 'order' : 'orders') + ' (' + QUALIFY_MIN + '+ CHF) unlock your next ' + REWARD_AMT + ' CHF discount.'
                };
            }
            var needForReward = Math.max(0, REWARD_MIN - subtotal).toFixed(2);
            return {
                unlocked: true,
                qualifying: false,
                badge: 'UNLOCKED',
                title: 'Your ' + REWARD_AMT + ' CHF loyalty discount is ready!',
                sub: 'Add ' + needForReward + ' CHF more in products (min. ' + REWARD_MIN.toFixed(2) + ' CHF) to apply it.'
            };
        }

        var title = remaining + ' more valid ' + orderWord + ' (' + QUALIFY_MIN + '+ CHF) to claim the ' + REWARD_AMT + ' CHF discount';
        var sub = '';
        var isQualifying = subtotal >= QUALIFY_MIN;

        if (isQualifying) {
            sub = 'Your current cart (>= ' + QUALIFY_MIN + ' CHF) will count as 1 valid order.';
        } else if (subtotal > 0) {
            sub = 'Add ' + Math.max(0, QUALIFY_MIN - subtotal).toFixed(2) + ' CHF more in products for this order to count.';
        } else {
            sub = 'Orders of ' + QUALIFY_MIN.toFixed(2) + ' CHF or more (excluding shipping) build your streak.';
        }

        return {
            unlocked: false,
            qualifying: isQualifying,
            badge: COUNT + '/' + TARGET,
            title: title,
            sub: sub
        };
    }

    function createReminderEl() {
        var box = document.createElement('div');
        box.className = 'spicyhof-loyalty-reminder';
        box.setAttribute('role', 'status');
        box.setAttribute('aria-live', 'polite');

        var left = document.createElement('div');
        left.className = 'spicyhof-loyalty-reminder__left';

        var icon = document.createElement('span');
        icon.className = 'spicyhof-loyalty-reminder__icon';
        icon.setAttribute('aria-hidden', 'true');
        icon.innerHTML = '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 2l2.9 6.1 6.7.9-4.9 4.7 1.2 6.7L12 17.2 6.1 20.4l1.2-6.7L2.4 9l6.7-.9L12 2z"/></svg>';

        var body = document.createElement('div');
        body.className = 'spicyhof-loyalty-reminder__body';

        var title = document.createElement('p');
        title.className = 'spicyhof-loyalty-reminder__title';

        var sub = document.createElement('p');
        sub.className = 'spicyhof-loyalty-reminder__sub';

        body.appendChild(title);
        body.appendChild(sub);
        left.appendChild(icon);
        left.appendChild(body);

        var badge = document.createElement('span');
        badge.className = 'spicyhof-loyalty-reminder__badge';

        box.appendChild(left);
        box.appendChild(badge);
        return box;
    }

    function updateBox(box, state) {
        box.classList.toggle('is-unlocked', Boolean(state.unlocked));
        var titleEl = box.querySelector('.spicyhof-loyalty-reminder__title');
        var subEl = box.querySelector('.spicyhof-loyalty-reminder__sub');
        var badgeEl = box.querySelector('.spicyhof-loyalty-reminder__badge');

        if (titleEl) titleEl.textContent = state.title;
        if (subEl) {
            subEl.textContent = state.sub;
            subEl.classList.toggle('is-qualifying', Boolean(state.qualifying));
        }
        if (badgeEl) badgeEl.textContent = state.badge;
        box.hidden = false;
    }

    function syncBlockContainers(state) {
        var totalsBlocks = document.querySelectorAll(TOTALS_SELECTORS);
        for (var i = 0; i < totalsBlocks.length; i++) {
            var container = totalsBlocks[i];
            if (!container) continue;
            var first = container.firstElementChild;
            var box = (first && first.classList && first.classList.contains('spicyhof-loyalty-reminder')) ? first : null;
            if (!box) {
                box = container.querySelector(':scope > .spicyhof-loyalty-reminder') || createReminderEl();
                container.insertBefore(box, first);
            }
            updateBox(box, state);
        }
    }

    function syncClassicContainers(state) {
        var rowTarget = document.querySelector('.woocommerce-checkout-review-order-table tr.cart-subtotal, .cart_totals tr.cart-subtotal');
        if (!rowTarget || !rowTarget.parentNode) return;
        var prev = rowTarget.previousElementSibling;
        var row = (prev && prev.classList && prev.classList.contains('spicyhof-loyalty-reminder-row')) ? prev : null;
        if (!row) {
            row = document.createElement('tr');
            row.className = 'spicyhof-loyalty-reminder-row';
            var td = document.createElement('td');
            td.colSpan = 2;
            td.appendChild(createReminderEl());
            row.appendChild(td);
            rowTarget.parentNode.insertBefore(row, rowTarget);
        }
        updateBox(row.querySelector('.spicyhof-loyalty-reminder'), state);
    }

    function render() {
        var subtotal = readCartSubtotal();
        var state = computeState(subtotal);
        lastStateKey = state.title + '|' + state.sub;
        syncBlockContainers(state);
        syncClassicContainers(state);
    }

    function init() {
        render();

        if (window.wp && window.wp.data && window.wp.data.subscribe) {
            window.wp.data.subscribe(function () {
                var subtotal = readCartSubtotal();
                var state = computeState(subtotal);
                var key = state.title + '|' + state.sub;
                var targets = document.querySelectorAll(TOTALS_SELECTORS);
                var missingBox = false;
                for (var i = 0; i < targets.length; i++) {
                    var f = targets[i].firstElementChild;
                    if (!f || !f.classList.contains('spicyhof-loyalty-reminder')) {
                        missingBox = true;
                        break;
                    }
                }
                if (key !== lastStateKey || missingBox) {
                    render();
                }
            });
        }

        if (typeof MutationObserver !== 'undefined') {
            var root = document.body;
            if (root) {
                var obs = new MutationObserver(function () {
                    var totalsEl = document.querySelector(TOTALS_SELECTORS);
                    if (totalsEl) {
                        var first = totalsEl.firstElementChild;
                        if (!first || !first.classList.contains('spicyhof-loyalty-reminder')) {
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
