/** What the sections one takes in the hand do: stories that open, a seam that moves, lamps that light a product. */
document.addEventListener('DOMContentLoaded', function () {
    "use strict";
    document.querySelectorAll('.ml-sections').forEach(function (root) {
        // Stories: one opens over the page and goes on by itself; it is held by a press, by its button, while the page is not looked at, and from the start for whoever asked for less
        // movement. Arrow keys and swipes lead on in the direction the page is read.
        root.querySelectorAll('.ml-story-viewer').forEach(function (viewer) {
            var section = viewer.closest('.tbs') || root;
            var dots = Array.prototype.slice.call(section.querySelectorAll('[data-ml-story]'));
            var slides = Array.prototype.slice.call(viewer.querySelectorAll('[data-ml-story-slide]'));
            if (!dots.length || !slides.length || !viewer.showModal) return;

            var SHOWN_FOR = 6000;
            var lines = viewer.querySelectorAll('.ml-story-viewer__time i');
            var hold = viewer.querySelector('.ml-story-viewer__hold'), back = viewer.querySelector('.is-back'), on = viewer.querySelector('.is-on');
            var forward = getComputedStyle(viewer).direction === 'rtl' ? -1 : 1;
            var current = 0, passed = 0, last = 0, isHeld = false, isPressed = false, frame = 0;

            function film() { return slides[current].querySelector('video'); }
            function setHeld(wanted) {
                isHeld = wanted;
                viewer.classList.toggle('is-held', wanted);
                hold.setAttribute('aria-label', wanted ? hold.dataset.go : hold.dataset.hold);
                var video = film();
                if (video) { if (wanted) { video.pause(); } else { video.play().catch(function () { setHeld(true); }); } }
            }
            function write(share) { lines.forEach(function (line, i) { line.style.setProperty('--lk-at', i < current ? 1 : (i > current ? 0 : share)); }); }
            function show(index) {
                var left = film();
                if (left) left.pause();
                current = index;
                passed = 0;
                slides.forEach(function (slide, i) { slide.hidden = i !== current; });
                dots[current].classList.add('is-seen');
                back.disabled = current === 0;
                write(0);
                var video = film();
                if (video) { video.currentTime = 0; }
                setHeld(isHeld);
            }
            function move(step) {
                var next = current + step;
                if (next >= slides.length) { viewer.close(); return; }
                show(Math.max(0, next));
            }
            function tick(now) {
                var went = Math.min(100, now - last), video = film();
                last = now;
                if (!isHeld && !isPressed && !document.hidden) {
                    if (video) { passed = video.duration ? video.currentTime / video.duration : 0; if (video.ended) passed = 1; } else { passed += went / SHOWN_FOR; }
                    if (passed >= 1) { move(1); } else { write(passed); }
                }
                if (viewer.open) frame = requestAnimationFrame(tick);
            }

            dots.forEach(function (dot, index) {
                dot.addEventListener('click', function () {
                    viewer.showModal();
                    document.documentElement.style.overflow = 'hidden';
                    isHeld = window.lk ? window.lk.still() : false;
                    show(index);
                    hold.focus();
                    last = performance.now();
                    cancelAnimationFrame(frame);
                    frame = requestAnimationFrame(tick);
                });
            });
            viewer.addEventListener('close', function () {
                cancelAnimationFrame(frame);
                document.documentElement.style.overflow = '';
                var video = film();
                if (video) video.pause();
                dots[current].focus();
            });
            viewer.querySelector('.ml-story-viewer__close').addEventListener('click', function () { viewer.close(); });
            hold.addEventListener('click', function () { setHeld(!isHeld); });
            back.addEventListener('click', function () { move(-1); });
            on.addEventListener('click', function () { move(1); });
            viewer.addEventListener('click', function (event) { if (event.target === viewer) viewer.close(); });
            viewer.addEventListener('keydown', function (event) {
                if (event.key === 'ArrowRight') move(forward);
                if (event.key === 'ArrowLeft') move(-forward);
            });

            var stage = viewer.querySelector('.ml-story-viewer__stage'), startX = null, startY = null;
            stage.addEventListener('pointerdown', function (event) {
                if (event.target.closest('a, button')) return;
                startX = event.clientX; startY = event.clientY; isPressed = true;
            });
            stage.addEventListener('dragstart', function (event) { event.preventDefault(); });
            ['pointerup', 'pointercancel'].forEach(function (name) {
                viewer.addEventListener(name, function (event) {
                    isPressed = false;
                    if (startX === null) return;
                    var x = event.clientX - startX, y = event.clientY - startY;
                    startX = null;
                    if (name === 'pointercancel') return;
                    if (y > 90 && Math.abs(y) > Math.abs(x)) { viewer.close(); return; }
                    if (Math.abs(x) > 45) move(x < 0 ? forward : -forward);
                });
            });
        });

        // Before / after: the range IS the handle, so the finger, the pointer and the keys all move the seam, which is one measure the look reads.
        root.querySelectorAll('.ml-ba').forEach(function (figure) {
            var range = figure.querySelector('.ml-ba__range'), before = figure.querySelector('.ml-ba__tag--before'), after = figure.querySelector('.ml-ba__tag--after');
            var isFromTheRight = getComputedStyle(figure).direction === 'rtl';
            var paint = function () {
                var at = parseFloat(range.value) || 0, shown = Math.round(isFromTheRight ? at : 100 - at);
                figure.style.setProperty('--lk-at', at + '%');
                range.setAttribute('aria-valuetext', after.textContent + ' ' + shown + '%');
                after.style.opacity = shown < 18 ? 0 : 1;
                before.style.opacity = shown > 82 ? 0 : 1;
            };
            range.addEventListener('input', paint);
            paint();
        });

        // A lamp on a look puts its product on the plate; without this script it leads to the product.
        root.querySelectorAll('[data-lk-look]').forEach(function (look) {
            var lamps = Array.prototype.slice.call(look.querySelectorAll('[data-lk-lamp]'));
            var light = function (chosen) {
                lamps.forEach(function (lamp) {
                    lamp.setAttribute('aria-expanded', String(lamp === chosen));
                    document.getElementById(lamp.dataset.lkLamp).hidden = lamp !== chosen;
                });
            };
            lamps.forEach(function (lamp) {
                var plate = document.getElementById(lamp.dataset.lkLamp);
                lamp.setAttribute('role', 'button');
                lamp.setAttribute('aria-expanded', 'false');
                lamp.setAttribute('aria-controls', lamp.dataset.lkLamp);
                lamp.addEventListener('click', function (event) {
                    if (event.metaKey || event.ctrlKey) return;
                    event.preventDefault();
                    light(plate.hidden ? lamp : null);
                });
                lamp.addEventListener('keydown', function (event) { if (event.key === ' ') { event.preventDefault(); lamp.click(); } });
                plate.querySelector('button').addEventListener('click', function () { light(null); lamp.focus(); });
            });
            look.addEventListener('keydown', function (event) {
                if (event.key !== 'Escape') return;
                var open = lamps.filter(function (lamp) { return lamp.getAttribute('aria-expanded') === 'true'; })[0];
                if (open) { light(null); open.focus(); }
            });
        });
    });
});
