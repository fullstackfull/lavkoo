/** What the sections that tell do. It came out of the page itself as it was; what every composed page does stands in signature.js. */
document.addEventListener('DOMContentLoaded', function () {
    "use strict";
    var calm = window.lk ? window.lk.still() : false;
    document.querySelectorAll('.ml-sections').forEach(function (root) {
        // Parallax strips: transform only, driven by rAF, and skipped entirely for reduced motion.
        var strips = Array.prototype.slice.call(root.querySelectorAll('.ml-strip.is-parallax'));
        if (strips.length && !calm) {
            var ticking = false;
            var move = function () {
                strips.forEach(function (strip) {
                    var box = strip.getBoundingClientRect();
                    if (box.bottom < 0 || box.top > window.innerHeight) return;
                    var progress = (box.top + box.height / 2 - window.innerHeight / 2) / window.innerHeight;
                    var layer = strip.querySelector('.ml-strip__bg');
                    if (layer) layer.style.transform = 'translate3d(0,' + (progress * -28).toFixed(2) + 'px,0)';
                });
                ticking = false;
            };
            window.addEventListener('scroll', function () {
                if (ticking) return;
                ticking = true;
                window.requestAnimationFrame(move);
            }, {passive: true});
            move();
        }
        // Tiles with several pictures: crossfade through the frames in place, at the section's own
        // interval. Paused while the tab is hidden — a background tab must not burn the cycle.
        root.querySelectorAll('.ml-tile--frames').forEach(function (tile) {
            var frames = tile.querySelectorAll('.ml-tile__frame');
            if (frames.length < 2 || calm) return;
            var at = 0;
            setInterval(function () {
                if (document.hidden || tile.closest('.tbs.is-held')) return;
                frames[at].classList.remove('is-on');
                at = (at + 1) % frames.length;
                frames[at].classList.add('is-on');
            }, parseInt(tile.dataset.rotate, 10) || 4000);
        });
    });
});
