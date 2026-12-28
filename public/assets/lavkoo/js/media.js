/* Theme Studio: the pictures and the films of the theme. Choosing one hands its address to whoever asked; the words, the crop, the focal point and the place stay theirs. */
(function () {
    "use strict";
    const app = document.querySelector(".tb-app");
    const source = document.getElementById("ts-data");
    const studio = window.themeBuilder;
    if (!app || !source || !studio) return;

    const data = JSON.parse(source.textContent);
    const words = data.words.media;
    const version = Number(app.dataset.version);
    const find = (id) => document.getElementById(id);
    const dialog = find("tb-media");
    const grid = find("tb-media-grid");
    const body = find("ts-media-body");
    const side = find("ts-media-one");
    const files = find("tb-file");
    const films = find("ts-film-file");
    const filmGuide = find("ts-films-fit").querySelector(".media-guide");
    const weightOf = (guide) => JSON.parse(guide.dataset.mediaSpec).largest_kb * 1024;
    const LARGEST = { picture: weightOf(find("ts-media-fits").querySelector(".media-guide")), film: Math.min(weightOf(filmGuide), data.filmServerKb * 1024) };

    let kind = "picture";   // what the field that opened the manager takes: a picture or a film
    let chosen = null;
    let handTo = null;
    let shownInDraft = "";
    let fits = null;   // what the field that opened the manager asks for
    let page = 1;
    let shelf = "";
    const shelves = find("ts-media-shelves");
    let known = new Map();

    const inMegabytes = (bytes) => `\u2066${+(bytes / 1048576).toFixed(1)} MB\u2069`;
    const say = (text) => { find("ts-media-said").textContent = text || ""; };

    /* ---- what fits the field ---- the guide written beside it, and here that of any picture of a theme where no field asked ----------------------- */
    let shelfGuide = find("ts-media-fits").querySelector(".media-guide");
    const judged = find("ts-media-judged");
    const anyPicture = shelfGuide;

    /* The manager for films is the same one: another shelf, another guide and the words of a film. */
    function become(other) {
        kind = other;
        const isFilm = kind === "film";
        dialog.querySelectorAll("[data-film]").forEach((named) => { named.textContent = isFilm ? named.dataset.film : named.dataset.pictureTitle; });
        const search = find("ts-media-search");
        search.placeholder = search.ariaLabel = isFilm ? search.dataset.forFilms : search.dataset.forPictures;
        find("ts-media-fits").hidden = shelves.hidden = isFilm;
        find("ts-films-fit").hidden = !isFilm;
        if (find("ts-media-read")) find("ts-media-read").hidden = isFilm;
    }

    function fit(guide) {
        if (kind === "film") {
            const shown = (guide || filmGuide).cloneNode(true);
            shown.querySelector(".media-guide__said").replaceChildren();
            find("ts-films-fit").querySelector(".media-guide").replaceWith(shown);
            fits = null;
            judged.replaceChildren(...(guide ? [guide.cloneNode(true)] : []));
            find("ts-crop-fits").hidden = true;
            return;
        }
        const shown = (guide || anyPicture).cloneNode(true);
        shown.querySelector(".media-guide__said").replaceChildren();
        shelfGuide.replaceWith(shown);   // the words and the look of the guides stand beside it, for the whole page
        shelfGuide = shown;
        fits = guide ? JSON.parse(guide.dataset.mediaSpec) : null;
        judged.replaceChildren(...(fits ? [shown.cloneNode(true)] : []));
        const button = find("ts-crop-fits");
        button.hidden = !fits || fits.free_shape;
        if (!button.hidden) {
            button.dataset.shape = String(fits.width / fits.height);
            button.querySelector("bdi").textContent = fits.ratio;
        }
    }

    /* ---- the shelf ------------------------------------------------------------------------------------------------------------------------------- */
    /* The pictures that came with the themes: by the folder they are served from, and their copies among the pictures of this theme by the names those got. */
    const demoFiles = new Set(data.demo.files);
    const nameOf = (address) => address.split(/[?#]/)[0].split("/").pop();

    function draw(items, isMore) {
        if (!isMore) { grid.replaceChildren(); known = new Map(); }
        items.forEach((item) => {
            known.set(String(item.id), item);
            const cell = document.createElement("button");
            cell.type = "button";
            cell.className = "tb-media-item";
            cell.dataset.id = item.id;
            cell.setAttribute("aria-pressed", "false");
            const picture = document.createElement(item.isFilm ? "video" : "img");
            const named = item.label || `${item.type} ${item.size}`;
            if (item.isFilm) {
                Object.assign(picture, { muted: true, preload: "metadata", tabIndex: -1 });
                cell.setAttribute("aria-label", named);
            } else Object.assign(picture, { alt: named, loading: "lazy" });
            picture.src = item.url;
            cell.append(picture);
            if (item.isDemo) {
                demoFiles.add(nameOf(item.url));
                const mark = document.createElement("span");
                mark.className = "ts-demo";
                mark.textContent = words.demonstration_picture;
                cell.append(mark);
            }
            grid.append(cell);
        });
    }

    let asked = 0;
    function load(isMore) {
        page = isMore ? page + 1 : 1;
        const mine = ++asked;
        const sought = find("ts-media-search").value.trim();
        return fetch(data.urls.library + "?" + new URLSearchParams({ version_id: version, search: sought, page, shelf: kind === "film" ? "films" : shelf }), { headers: { "X-Requested-With": "XMLHttpRequest" } })
            .then((answer) => answer.json())
            .then((answer) => {
                if (mine !== asked) return;
                draw(answer.items || [], isMore);
                lookFor();
                find("ts-media-more").hidden = !answer.more;
                say(known.size ? "" : words[kind === "film" ? (sought ? "no_film_matches_your_search" : "no_films_uploaded_yet") : (sought ? "no_picture_matches_your_search" : "no_images_uploaded_yet")]);
            }, () => say(words.could_not_save_try_again));
    }

    function choose(item) {
        endCrop();
        chosen = item;
        side.hidden = !item;
        body.classList.toggle("has-one", !!item);
        grid.querySelectorAll(".tb-media-item").forEach((cell) => cell.setAttribute("aria-pressed", String(!!item && cell.dataset.id === String(item.id))));
        const film = find("ts-media-film");
        film.pause();
        if (!item) { film.removeAttribute("src"); return; }
        find("ts-media-picture").hidden = !!item.isFilm;
        film.hidden = !item.isFilm;
        if (item.isFilm) film.src = item.url;
        else {
            film.removeAttribute("src");
            find("ts-media-picture").src = item.url;
        }
        find("ts-media-picture").alt = item.label || "";
        find("ts-media-facts").textContent = [item.isDemo ? words.demonstration_picture : "", item.type, item.width ? `${item.width} × ${item.height}` : "", item.size].filter(Boolean).join(document.documentElement.dir === "rtl" ? "، " : ", ");
        find("ts-media-use").hidden = !handTo;
        if (find("ts-media-words")) find("ts-media-words").value = item.label || "";
        if (find("ts-media-crop")) {
            find("ts-media-crop").hidden = !item.canCrop;
            find("ts-media-ready").hidden = !item.isReady;
            find("ts-media-own").hidden = find("ts-media-remove").hidden = !!item.isReady;
        }
        ["ts-media-original", "ts-media-cropped"].forEach((id) => { if (find(id)) find(id).hidden = !item.original; });
        if (fits || (kind === "film" && judged.firstElementChild)) window.mediaGuide?.address(judged.firstElementChild, item.url);
        if (find("ts-media-exchange")) find("ts-media-exchange").hidden = !shownNow() || shownNow().id === item.id;
    }

    /* The picture the field showed when the manager was opened, when it is one of this library. */
    let shown = null;
    const shownNow = () => shown;
    const lookFor = () => { shown = [...known.values()].find((item) => item.url === shownInDraft) || shown; };

    function turnTo(name) {
        shelf = name;
        shelves.querySelectorAll("button").forEach((button) => button.setAttribute("aria-pressed", String(button.dataset.shelf === name)));
        return load(false);
    }
    shelves.addEventListener("click", (event) => {
        const button = event.target.closest("[data-shelf]");
        if (button) { choose(null); turnTo(button.dataset.shelf); }
    });

    grid.addEventListener("click", (event) => {
        const cell = event.target.closest(".tb-media-item");
        if (cell) choose(known.get(cell.dataset.id));
    });
    grid.addEventListener("dblclick", () => { if (handTo && chosen) use(); });
    find("ts-media-more").addEventListener("click", () => load(true));
    let typing = null;
    find("ts-media-search").addEventListener("input", () => { clearTimeout(typing); typing = setTimeout(() => load(false), 250); });

    function use() {
        handTo(chosen);
        dialog.classList.remove("is-open");
    }
    find("ts-media-use").addEventListener("click", use);

    /* ---- uploading -------------------------------------------------------------------------------------------------------------------------------- */
    function send(file) {
        const largest = LARGEST[kind];
        if (file.size > largest) return Promise.reject(new Error(words.file_is_over_the_limit.replace(":weight", inMegabytes(file.size)).replace(":largest", inMegabytes(largest))));
        const form = new FormData();
        form.append(kind === "film" ? "film" : "image", file);
        form.append("version_id", version);
        return fetch(data.urls.upload, { method: "POST", headers: { "X-Requested-With": "XMLHttpRequest", "X-CSRF-TOKEN": document.querySelector('meta[name="_token"], meta[name="csrf-token"]')?.content || "" }, body: form })
            .then((answer) => answer.json().catch(() => ({ message: answer.status === 413 ? words.the_server_takes_smaller_files_than_this_film : "" })), () => ({}))
            .then((answer) => {
                if (answer.status !== "success" || !answer.url) throw new Error(answer.message || words.could_not_save_try_again);
                return answer;
            });
    }

    async function sendAll(list, whenOne) {
        const kept = [];
        const refused = [];
        for (const file of list) {
            const text = `${words.Uploading} ${file.name}`;
            say(text);
            studio.setStatus(text, "saving");
            await send(file).then((item) => kept.push(item), (error) => refused.push(`${file.name}: ${error.message}`));
        }
        const text = refused.length ? refused.join(" ") : words.uploaded;
        studio.setStatus(text, refused.length ? "error" : "saved");
        if (whenOne && kept.length) whenOne(kept[0]);
        if (dialog.classList.contains("is-open")) {
            await turnTo("");
            if (kept.length) choose(known.get(String(kept[0].id)) || null);
        }
        say(text);
    }

    let whenUploaded = null;
    if (files) {
        [files, films].forEach((input) => input.addEventListener("change", () => { const list = [...input.files]; const whom = whenUploaded; whenUploaded = null; if (list.length) sendAll(list, whom); }));
        find("ts-media-add").addEventListener("click", () => {
            whenUploaded = null;
            const input = kind === "film" ? films : files;
            input.value = "";
            files.multiple = true;
            input.click();
        });
        ["dragover", "dragleave", "drop"].forEach((name) => body.addEventListener(name, (event) => {
            event.preventDefault();
            body.classList.toggle("is-over", name === "dragover");
            if (name === "drop") sendAll([...event.dataTransfer.files]);
        }));

        /* ---- what may be done to one ---------------------------------------------------------------------------------------------------------------- */
        const ask = (url, sent) => studio.post(url, sent).then((result) => {
            if (!result.ok) say(result.body.message || words.could_not_save_try_again);
            return result;
        });

        find("ts-media-words").addEventListener("change", (event) => {
            const item = chosen;
            ask(data.urls.describe, { id: item.id, label: event.target.value }).then((result) => { if (result.ok) { Object.assign(item, result.body.item); say(words.saved); } });
        });
        find("ts-media-remove").addEventListener("click", () => {
            const item = chosen;
            if (!confirm(words[kind === "film" ? "delete_this_film_from_the_library" : "delete_this_image_from_the_library"])) return;
            ask(data.urls.remove, { id: item.id }).then((result) => { if (result.ok) { choose(null); load(false); } });
        });
        find("ts-media-exchange").addEventListener("click", () => {
            const old = shownNow();
            const item = chosen;
            if (!confirm(words[kind === "film" ? "show_this_film_where_the_draft_shows_the_other" : "show_this_picture_where_the_draft_shows_the_other"])) return;
            ask(data.urls.exchange, { version_id: version, id: old.id, with: item.id }).then((result) => {
                if (!result.ok) return;
                say(result.body.changed ? `${words.shown_in_its_place_in} ${result.body.changed}` : words.the_draft_does_not_show_that_picture);
                shownInDraft = item.url;
                shown = item;
                handTo = null;
                choose(item);
                studio.reopen();
                studio.refreshPreview();
            });
        });
        find("ts-media-adopt").addEventListener("click", () => {
            ask(data.urls.adopt, { version_id: version, id: chosen.id }).then((result) => {
                if (result.ok) turnTo("").then(() => { choose(known.get(String(result.body.item.id)) || result.body.item); say(words.saved); });
            });
        });
        find("ts-media-original").addEventListener("click", () => {
            const original = chosen.original;
            if (!handTo) { choose(known.get(original.id) || null); return; }
            handTo(original);
            dialog.classList.remove("is-open");
        });
        find("ts-media-crop").addEventListener("click", startCrop);
        find("ts-crop-cancel").addEventListener("click", endCrop);
        find("ts-crop-save").addEventListener("click", () => {
            const item = chosen;
            const part = Object.fromEntries(Object.entries(frame).map(([side_, value]) => [side_, Math.round(value * 1000)]));
            part.width = Math.min(part.width, 1000 - part.left);
            part.height = Math.min(part.height, 1000 - part.top);
            ask(data.urls.crop, { id: item.id, ...part }).then((result) => {
                if (!result.ok) return;
                load(false).then(() => { choose(known.get(String(result.body.item.id)) || result.body.item); say(words.picture_cropped_the_first_one_is_still_here); });
            });
        });
    }

    /* ---- the crop: a frame over the picture, in parts of its width and height, whatever size it is shown at --------------------------------------- */
    const box = find("ts-crop");
    const part = find("ts-crop-part");
    const LEAST = 0.05;
    let frame = { left: 0, top: 0, width: 1, height: 1 };
    let shape = 0;

    const clamp = (value, least, most) => Math.min(Math.max(value, least), most);
    const across = () => (shape && chosen ? shape * chosen.height / chosen.width : 0);

    function place(next) {
        const ratio = across();
        let width = clamp(next.width, LEAST, 1);
        let height = ratio ? width / ratio : clamp(next.height, LEAST, 1);
        if (height > 1) { height = 1; width = ratio; }
        frame = { width, height, left: clamp(next.left, 0, 1 - width), top: clamp(next.top, 0, 1 - height) };
        Object.entries(frame).forEach(([name, value]) => { part.style[name] = `${value * 100}%`; });
        part.setAttribute("aria-valuenow", String(Math.round(frame.left * 100)));
        part.setAttribute("aria-valuetext", `${Math.round(width * chosen.width)} × ${Math.round(height * chosen.height)}`);
        const [wide, high] = [Math.round(width * chosen.width), Math.round(height * chosen.height)];
        find("ts-media-facts").textContent = `${wide} × ${high}`;
        const small = find("ts-crop-small");
        small.hidden = !fits || (wide >= fits.least_width && high >= fits.least_height);
        if (!small.hidden) small.textContent = words.picture_is_small.replace(":size", `\u2066${wide} × ${high}\u2069`).replace(":least", `\u2066${fits.least_width} × ${fits.least_height}\u2069`);
    }

    function startCrop() {
        part.hidden = false;
        find("ts-crop-tools").hidden = false;
        find("ts-media-work").hidden = true;
        place({ left: .1, top: .1, width: .8, height: .8 });
        wear(find("ts-crop-fits").hidden ? find("ts-crop-tools").querySelector("[data-shape='']:not([hidden])") : find("ts-crop-fits"));
        part.focus();
    }

    function endCrop() {
        const wasOpen = !part.hidden;
        part.hidden = true;
        find("ts-crop-tools").hidden = true;
        find("ts-crop-small").hidden = true;
        find("ts-media-work").hidden = false;
        if (wasOpen && chosen) choose(chosen);
    }

    find("ts-crop-tools").addEventListener("click", (event) => {
        const button = event.target.closest("[data-shape]");
        if (button) wear(button);
    });

    function wear(button) {
        if (!chosen) return;
        shape = Number(button.dataset.shape);
        button.parentElement.querySelectorAll("button").forEach((other) => other.setAttribute("aria-pressed", String(other === button)));
        place(frame);
    }

    part.addEventListener("pointerdown", (event) => {
        event.preventDefault();
        part.focus();
        part.setPointerCapture(event.pointerId);
        const room = box.getBoundingClientRect();
        const from = { x: event.clientX, y: event.clientY, ...frame };
        const isCorner = event.target !== part;
        const move = (at) => {
            const x = (at.clientX - from.x) / room.width;
            const y = (at.clientY - from.y) / room.height;
            place(isCorner ? { ...from, width: from.width + x, height: from.height + y } : { ...frame, left: from.left + x, top: from.top + y });
        };
        const end = () => { part.removeEventListener("pointermove", move); part.removeEventListener("pointerup", end); part.removeEventListener("pointercancel", end); };
        part.addEventListener("pointermove", move);
        part.addEventListener("pointerup", end);
        part.addEventListener("pointercancel", end);
    });
    part.addEventListener("keydown", (event) => {
        const by = { ArrowLeft: [-.01, 0], ArrowRight: [.01, 0], ArrowUp: [0, -.01], ArrowDown: [0, .01] }[event.key];
        if (!by) return;
        event.preventDefault();
        place(event.shiftKey ? { ...frame, width: frame.width + by[0], height: frame.height + by[1] } : { ...frame, left: frame.left + by[0], top: frame.top + by[1] });
    });

    window.studioMedia = {
        isDemo: (address) => data.demo.folders.some((folder) => address.includes(folder)) || demoFiles.has(nameOf(address)),
        open(whom, showing, guide, asked) {
            handTo = whom;
            become(asked || "picture");
            fit(guide || null);
            shownInDraft = showing || "";
            find("ts-media-search").value = "";
            choose(null);
            dialog.classList.add("is-open");
            shown = null;
            turnTo(shownInDraft.includes("/lavkoo/beauty/") ? "ready" : "").then(() => { if (shown) choose(shown); });
        },
        upload(whom, asked) {
            whenUploaded = whom;
            become(asked || "picture");
            const input = kind === "film" ? films : files;
            input.value = "";
            input.multiple = false;
            input.click();
        },
    };
})();
