// The magazine: its contents are counted anew when a switch was turned, and what is written is shown as the shop prints it.
(() => {
    'use strict';

    const { onStart } = window.lavkooPanels;

    const contents = (list) => {
        window.jQuery(document).ajaxSuccess((event, answer, asked) => {
            if (!list.isConnected || !/\/blog\/.*status/.test(asked.url)) return;
            fetch(window.location.href).then((page) => page.text()).then((page) => {
                const counted = new DOMParser().parseFromString(page, 'text/html').querySelector('.k-mag__contents');
                if (counted) list.replaceChildren(...counted.children);
            });
        });
    };

    onStart('.k-mag__contents', contents);
})();
