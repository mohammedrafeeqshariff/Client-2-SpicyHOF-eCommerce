(() => {
    "use strict";
    const e = window.React,
        t = window.wc.wcBlocksRegistry,
        n = {
            name: "t4a_twint",
            label: (0, e.createElement)(
                "span",
                { class: "wc-block-components-payment-method-label" },
                t4aTwintFrontendBlocks.title + " ",
                (0, e.createElement)("img", { src: t4aTwintFrontendBlocks.icon }),
            ),
            ariaLabel: "Twint for WooCommerce",
            content: (0, e.createElement)("div", null, t4aTwintFrontendBlocks.description),
            edit: (0, e.createElement)("div", null),
            canMakePayment: () => !0,
            paymentMethodId: "t4a_twint",
            supports: { features: ["products"] },
        };
    (0, t.registerPaymentMethod)(n);
})();
