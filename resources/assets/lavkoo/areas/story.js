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
        // Story viewer: tap a ring to open the story full screen; arrows, swipe and Escape move on.
        root.querySelectorAll('.ml-story-viewer').forEach(function (viewer) {
            var section = viewer.closest('.tbs') || root;
            var dots = Array.prototype.slice.call(section.querySelectorAll('[data-ml-story]'));
            var slides = Array.prototype.slice.call(viewer.querySelectorAll('[data-ml-story-slide]'));
            if (!dots.length || !slides.length) return;

            var order = slides.map(function (slide) { return slide.dataset.mlStorySlide; });
            var current = 0;

            function paint() {
                slides.forEach(function (slide, i) {
                    slide.hidden = i !== current;
                    var video = slide.querySelector('video');
                    if (!video) return;
                    if (i === current) { video.play().catch(function () {}); } else { video.pause(); }
                });
            }
            function open(key) {
                var index = order.indexOf(String(key));
                current = index < 0 ? 0 : index;
                viewer.hidden = false;
                if (viewer.showPopover) viewer.showPopover();
                document.body.style.overflow = 'hidden';
                paint();
            }
            function close() {
                if (viewer.hidePopover) viewer.hidePopover();
                viewer.hidden = true;
                document.body.style.overflow = '';
                slides.forEach(function (slide) {
                    var video = slide.querySelector('video');
                    if (video) video.pause();
                });
            }
            function move(step) {
                current += step;
                if (current < 0 || current >= slides.length) { close(); return; }
                paint();
            }

            dots.forEach(function (dot) {
                dot.addEventListener('click', function () { open(dot.dataset.mlStory); });
            });
            viewer.querySelector('.ml-story-viewer__close').addEventListener('click', close);
            viewer.addEventListener('click', function (event) {
                if (event.target === viewer) close();
            });
            document.addEventListener('keydown', function (event) {
                if (viewer.hidden) return;
                if (event.key === 'Escape') close();
                if (event.key === 'ArrowRight') move(1);
                if (event.key === 'ArrowLeft') move(-1);
            });

            var storyStartX = null;
            viewer.addEventListener('touchstart', function (e) { storyStartX = e.touches[0].clientX; }, {passive: true});
            viewer.addEventListener('touchend', function (e) {
                if (storyStartX === null) return;
                var delta = e.changedTouches[0].clientX - storyStartX;
                if (Math.abs(delta) > 45) move(delta < 0 ? 1 : -1);
                storyStartX = null;
            });
        });

        // Before / after: the range input IS the handle, so keyboard and pointer both work and the
        // reveal is a single custom property the CSS reads.
        root.querySelectorAll('.ml-ba').forEach(function (figure) {
            var range = figure.querySelector('.ml-ba__range');
            var after = figure.querySelector('.ml-ba__after');
            if (!range || !after) return;

            var paint = function () {
                var value = Math.max(0, Math.min(100, parseFloat(range.value) || 0));
                after.style.width = value + '%';
                figure.style.setProperty('--ml-ba', value + '%');
                // The clipped strip narrows as the handle moves; its photo must not narrow with it.
                figure.style.setProperty('--ml-ba-w', figure.clientWidth + 'px');
            };
            range.addEventListener('input', paint);
            window.addEventListener('resize', paint);
            paint();
        });

        // Tiles with several pictures: crossfade through the frames in place, at the section's own
        // interval. Paused while the tab is hidden — a background tab must not burn the cycle.
        document.querySelectorAll('.ml-tile--frames').forEach(function (tile) {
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
