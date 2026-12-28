{{-- The wiring of the one search of the panel (#advanceSearchModal in _modals): opened from its place in the head or by ⌘K, walked with the arrows, opened with Enter. --}}
@push('script')
    <script>
        (function () {
            'use strict';

            let v2Search_currentIndex = -1;
            // Tracks the keyword whose result HTML is currently in #searchResults.
            // Used by v2Search_runQuery to dedupe back-to-back calls for the same
            // keyword (e.g. shown.bs.modal + the delegated focus handler firing
            // together on modal open) and to skip refetching on a re-open when
            // the input hasn't changed. Reset on hidden.bs.modal so a reopened
            // modal that lost its DOM contents will fetch again.
            let v2Search_lastLoadedKw = null;

            function v2Search_getItems() {
                return $('.search-list .search-item-wrapper');
            }

            function v2Search_updateHighlight(index) {
                const items = v2Search_getItems();
                items.removeClass('active-item');
                if (index >= 0 && index < items.length) {
                    const currentItem = $(items[index]);
                    currentItem.addClass('active-item');
                    const link = currentItem.find('.search-list-item')[0];
                    if (link) {
                        const container = document.querySelector('#searchResults');
                        if (!container) return;
                        const itemRect = link.getBoundingClientRect();
                        const containerRect = container.getBoundingClientRect();
                        if (itemRect.top < containerRect.top || itemRect.bottom > containerRect.bottom) {
                            link.scrollIntoView({ behavior: 'auto', block: 'nearest' });
                        }
                    }
                }
            }

            function v2Search_toggleLoader(type) {
                const loader = $('#searchLoaderOverlay');
                if (type === 'show') loader.removeClass('d-none');
                else if (type === 'hide') loader.addClass('d-none');
            }

            $(document).ready(function () {
                // Open modal from the v2 header search button.
                $(document).on('click', '#v2-header-search', function (e) {
                    e.preventDefault();
                    $('#advanceSearchModal').modal('show');
                });

                // The pages of the menu answer at once, from the menu itself: what one may not open does not stand in it.
                const v2Search_pages = [...document.querySelectorAll('#v2-ctxpanel a.v2-nav-item[href], #v2-ctxpanel a.v2-nav-child[href]')]
                    .map(function (place) { return { said: (place.querySelector('.v2-nav-label, .v2-nav-child-label') || place).textContent.trim(), under: place.closest('.v2-ctx-group')?.querySelector('.v2-ctx-group-head')?.textContent.trim() || '', href: place.getAttribute('href') }; })
                    .filter(function (place) { return place.said && place.href && place.href !== '#' && !place.href.startsWith('javascript:'); });
                $(document).on('input', '#advance-search-input-global', function () {
                    const word = this.value.trim().toLowerCase(), shelf = document.getElementById('k-ask-pages');
                    const met = word.length < 2 ? [] : v2Search_pages.filter(function (place, position) {
                        return place.said.toLowerCase().includes(word) && v2Search_pages.findIndex(function (other) { return other.href === place.href; }) === position;
                    }).slice(0, 6);
                    shelf.replaceChildren(...met.map(function (place) { const way = document.createElement('a'); way.href = place.href; way.textContent = place.said; const under = document.createElement('small'); under.textContent = place.under; way.append(under); return way; }));
                    shelf.hidden = met.length === 0;
                });

                // A page the answer lists does not stand above it a second time.
                function v2Search_leaveOutWhatWasFound() {
                    const shelf = document.getElementById('k-ask-pages');
                    const found = new Set([...document.querySelectorAll('#searchResults [name="routeFullUrl"]')].map(function (field) { return field.value; }));
                    shelf.querySelectorAll('a').forEach(function (way) { if (found.has(way.href)) way.remove(); });
                    shelf.hidden = !shelf.firstElementChild;
                }

                // Esc closes it; ⌘K opens it and closes it again.
                $(document).on('keydown', function (event) {
                    if ((event.metaKey || event.ctrlKey) && event.key.toLowerCase() === 'k') {
                        event.preventDefault();
                        $('#advanceSearchModal').modal('toggle');
                    }
                    if (event.key === 'Escape' && $('#advanceSearchModal').hasClass('show')) {
                        $('#advanceSearchModal').modal('hide');
                    }
                });

                let currentRequest = null;
                let debounceTimer = null;

                function v2Search_runQuery(searchKeyword, opts) {
                    const o = opts || {};
                    const kw = (searchKeyword || '').trim();
                    // Skip if results for this exact keyword are already rendered.
                    // shown.bs.modal calls this directly AND input.focus() inside
                    // that handler triggers the delegated focus listener which
                    // also calls this — without the guard each modal open fires
                    // two identical requests, and every reopen refetches data
                    // that hasn't changed.
                    if (v2Search_lastLoadedKw === kw && $('#searchResults').children().length > 0) return;
                    if (currentRequest && currentRequest.readyState !== 4) currentRequest.abort();
                    v2Search_toggleLoader('show');
                    $.ajaxSetup({
                        headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') }
                    });
                    currentRequest = $.ajax({
                        type: 'GET',
                        url: '{{ route('admin.v2.advanced-search') }}',
                        data: kw ? { keyword: kw } : {},
                        success: function (response) {
                            $('#searchResults').empty().html(response.htmlView);
                            v2Search_leaveOutWhatWasFound();
                            v2Search_lastLoadedKw = kw;
                            if (o.highlight) {
                                if (v2Search_currentIndex === -1) v2Search_currentIndex = 0;
                                v2Search_updateHighlight(v2Search_currentIndex);
                            }
                            v2Search_toggleLoader('hide');
                        },
                        error: function (xhr, status) {
                            // An answer that was given up for a newer word says nothing and leaves the sign of the newer one running.
                            if (status === 'abort') return;
                            const quiet = document.createElement('p');
                            quiet.className = 'k-ask__quiet';
                            quiet.textContent = @json(translate('the_search_did_not_answer_try_again'));
                            $('#searchResults').children().not('#searchLoaderOverlay').remove();
                            $('#searchResults').append(quiet);
                            v2Search_lastLoadedKw = null;
                            v2Search_toggleLoader('hide');
                        }
                    });
                }

                $(document).on('input', '#advance-search-input-global', function () {
                    const searchKeyword = $(this).val().trim();
                    clearTimeout(debounceTimer);
                    if (searchKeyword === '') {
                        v2Search_runQuery('', { highlight: false });
                        return;
                    }
                    debounceTimer = setTimeout(function () {
                        v2Search_runQuery(searchKeyword, { highlight: true });
                    }, 300);
                });

                $(document).on('focus', '#advance-search-input-global', function () {
                    const searchKeyword = $(this).val().trim();
                    if (searchKeyword.length > 0) {
                        v2Search_runQuery(searchKeyword, { highlight: true });
                    } else {
                        v2Search_runQuery('', { highlight: false });
                    }
                });

                $(document).on('keydown', function (e) {
                    if (!$('#advanceSearchModal').hasClass('show')) return;
                    const items = v2Search_getItems();
                    if (!items.length) {
                        const page = document.querySelector('#k-ask-pages:not([hidden]) > a');
                        if (e.key === 'Enter' && page) { e.preventDefault(); page.click(); }
                        return;
                    }
                    if (e.key === 'ArrowDown') {
                        e.preventDefault();
                        if (v2Search_currentIndex < items.length - 1) {
                            v2Search_currentIndex++;
                            v2Search_updateHighlight(v2Search_currentIndex);
                        }
                    } else if (e.key === 'ArrowUp') {
                        e.preventDefault();
                        if (v2Search_currentIndex > 0) {
                            v2Search_currentIndex--;
                            v2Search_updateHighlight(v2Search_currentIndex);
                        }
                    } else if (e.key === 'Enter') {
                        e.preventDefault();
                        if (v2Search_currentIndex >= 0 && v2Search_currentIndex < items.length) {
                            const target = $(items[v2Search_currentIndex]).find('.search-list-item')[0];
                            if (target) target.click();
                        }
                    }
                });

                $('#advanceSearchModal').on('shown.bs.modal', function () {
                    v2Search_currentIndex = -1;
                    const input = $('#advance-search-input-global');
                    input.focus();
                    // Always run the query on open. Bootstrap pre-focuses the
                    // modal, so input.focus() above is often a no-op and the
                    // delegated focus handler never fires — calling runQuery
                    // here directly is what makes recent-searches show on
                    // first open (empty kw → server returns the RecentSearch
                    // list) without depending on focus event propagation.
                    const kw = input.val().trim();
                    v2Search_runQuery(kw, { highlight: kw.length > 0 });
                });

                $('#advanceSearchModal').on('hidden.bs.modal', function () {
                    v2Search_currentIndex = -1;
                });

                $(document).on('input focus', '#advance-search-input-global', function () {
                    v2Search_currentIndex = -1;
                });

                // The recent searches are fetched when the pointer comes to the search, so the window opens with them, and not on every page nobody searches from.
                $(document).one('pointerenter focusin', '#v2-header-search', function () {
                    v2Search_runQuery('', { highlight: false });
                });
            });
        })();
    </script>
@endpush
