/*
 | Tells each house the shop advertises with what was looked at, put into the basket and bought, in the words of that house.
 |
 | It is started by consent.js after the scripts of the houses, so it runs only for a visitor who may be measured. Every event carries the id the server tells a
 | sale by, so a house that hears of it twice counts it once.
 */
(function () {
    'use strict';

    var told = window.adEvents || {};
    var serverTells = told.serverTells || [];

    var NAMES = {
        meta: {view: 'ViewContent', cart: 'AddToCart', purchase: 'Purchase'},
        tiktok: {view: 'ViewContent', cart: 'AddToCart', purchase: 'CompletePayment'},
        snapchat: {view: 'VIEW_CONTENT', cart: 'ADD_CART', purchase: 'PURCHASE'},
        pinterest: {view: 'pagevisit', cart: 'addtocart', purchase: 'checkout'},
        google: {view: 'view_item', cart: 'add_to_cart', purchase: 'purchase'}
    };

    function ids(event) {
        return event.items.map(function (item) { return item.id; });
    }

    function pieces(event) {
        return event.items.reduce(function (sum, item) { return sum + item.quantity; }, 0);
    }

    function named(event, key) {
        return event.items.map(function (item) { var one = {quantity: item.quantity}; one[key] = item.id; return one; });
    }

    var houses = {
        meta: function (event, name) {
            if (!window.fbq) return;
            var said = {value: event.value, currency: event.currency, content_type: 'product', content_ids: ids(event), contents: named(event, 'id')};
            if (event.order) said.order_id = event.order;
            window.fbq('track', name, said, {eventID: event.id});
        },
        tiktok: function (event, name) {
            if (!window.ttq) return;
            var said = {value: event.value, currency: event.currency, content_type: 'product', contents: named(event, 'content_id')};
            if (event.order) said.order_id = event.order;
            window.ttq.track(name, said, {event_id: event.id});
        },
        snapchat: function (event, name) {
            if (!window.snaptr) return;
            var said = {price: event.value, currency: event.currency, item_ids: ids(event), number_items: pieces(event), client_dedup_id: event.id};
            if (event.order) said.transaction_id = event.order;
            window.snaptr('track', name, said);
        },
        pinterest: function (event, name) {
            if (!window.pintrk) return;
            var said = {value: event.value, currency: event.currency, order_quantity: pieces(event), event_id: event.id, line_items: named(event, 'product_id')};
            if (event.order) said.order_id = event.order;
            window.pintrk('track', name, said);
        },
        google: function (event, name) {
            var said = {value: event.value, currency: event.currency, items: named(event, 'item_id')};
            if (event.order) said.transaction_id = event.order;
            if (window.gtag && !(event.name === 'purchase' && serverTells.indexOf('google_analytics') !== -1)) window.gtag('event', name, said);
            if (told.tagManager) {
                window.dataLayer.push({ecommerce: null});
                window.dataLayer.push({event: name, event_id: event.id, ecommerce: said});
            }
        }
    };

    function tell(events) {
        (events || []).forEach(function (event) {
            Object.keys(houses).forEach(function (house) {
                try { houses[house](event, NAMES[house][event.name]); } catch (error) { /* one house that fails keeps nothing from the others */ }
            });
        });
    }

    window.adEvents = {tell: tell};
    tell(told.waiting);

    if (window.jQuery) {
        window.jQuery(document).ajaxSuccess(function (event, request) {
            if (request.responseJSON) tell(request.responseJSON.ad_events);
        });
    }
})();
