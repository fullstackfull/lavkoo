@extends('layouts.admin.app')
@section('title', translate('parts_of_the_panel'))

@push('css_or_js')
    <link rel="stylesheet" href="{{ dynamicAsset(path: 'public/assets/backend/admin/css/component-snippets.css') }}">
    <link href="{{ dynamicAsset(path: 'public/assets/new/back-end/libs/highlight/highlight-default.min.css') }}" rel="stylesheet" />
@endpush

@section('content')
    <x-k.area name="studio" script />

    <x-k.page-header :title="translate('parts_of_the_panel')" :subtitle="translate('every_part_at_work_with_its_code_to_take_away')" />

    {{-- A cabinet with one drawer to a family: one opens a drawer, tries its parts and takes the code along. --}}
    <div class="k-parts" data-k-parts>
        <nav class="k-parts__drawers" aria-label="{{ translate('parts_of_the_panel') }}">
            <a href="#part-dropdown">{{ translate('drop_down_lists') }}</a>
            <a href="#part-inputs">{{ translate('fields_to_fill_in') }}</a>
            <a href="#part-buttons">{{ translate('buttons') }}</a>
            <a href="#part-icon-buttons">{{ translate('round_buttons') }}</a>
            <a href="#part-badge">{{ translate('badges') }}</a>
            <a href="#part-tab-menu">{{ translate('tabs') }}</a>
            <a href="#part-toaster">{{ translate('short_messages') }}</a>
            <a href="#part-tooltip">{{ translate('hints') }}</a>
            <a href="#part-images">{{ translate('images') }}</a>
            <a href="#part-file-upload">{{ translate('places_for_files') }}</a>
            <a href="#part-table">{{ translate('tables') }}</a>
            <a href="#part-modal">{{ translate('windows_over_the_page') }}</a>
            <a href="#part-offcanvas">{{ translate('sheets_beside_the_page') }}</a>
            <a href="#part-notes">{{ translate('notes') }}</a>
        </nav>

        <div class="k-parts__open">
            <section class="k-parts__family" id="part-dropdown">
                <h2>{{ translate('drop_down_lists') }}</h2>
                @include('layouts.admin.components.dropdown')
            </section>
            <section class="k-parts__family" id="part-inputs">
                <h2>{{ translate('fields_to_fill_in') }}</h2>
                @include('layouts.admin.components.inputs')
            </section>
            <section class="k-parts__family" id="part-buttons">
                <h2>{{ translate('buttons') }}</h2>
                @include('layouts.admin.components.buttons')
            </section>
            <section class="k-parts__family" id="part-icon-buttons">
                <h2>{{ translate('round_buttons') }}</h2>
                @include('layouts.admin.components.icon-buttons')
            </section>
            <section class="k-parts__family" id="part-badge">
                <h2>{{ translate('badges') }}</h2>
                @include('layouts.admin.components.badge')
            </section>
            <section class="k-parts__family" id="part-tab-menu">
                <h2>{{ translate('tabs') }}</h2>
                @include('layouts.admin.components.tab-menu')
            </section>
            <section class="k-parts__family" id="part-toaster">
                <h2>{{ translate('short_messages') }}</h2>
                @include('layouts.admin.components.toaster')
            </section>
            <section class="k-parts__family" id="part-tooltip">
                <h2>{{ translate('hints') }}</h2>
                @include('layouts.admin.components.tooltip')
            </section>
            <section class="k-parts__family" id="part-images">
                <h2>{{ translate('images') }}</h2>
                @include('layouts.admin.components.images')
            </section>
            <section class="k-parts__family" id="part-file-upload">
                <h2>{{ translate('places_for_files') }}</h2>
                @include('layouts.admin.components.file-upload')
            </section>
            <section class="k-parts__family" id="part-table">
                <h2>{{ translate('tables') }}</h2>
                @include('layouts.admin.components.table')
            </section>
            <section class="k-parts__family" id="part-modal">
                <h2>{{ translate('windows_over_the_page') }}</h2>
                @include('layouts.admin.components.modal')
            </section>
            <section class="k-parts__family" id="part-offcanvas">
                <h2>{{ translate('sheets_beside_the_page') }}</h2>
                @include('layouts.admin.components.offcanvas')
            </section>
            <section class="k-parts__family" id="part-notes">
                <h2>{{ translate('notes') }}</h2>
                @include('layouts.admin.components.notes')
                @include('layouts.admin.partials._alert-message')
                @include('layouts.partials._standing-notices')
            </section>
        </div>
    </div>
@endsection

@push('script')
    <script src="{{ dynamicAsset(path: 'public/assets/new/back-end/libs/highlight/highlight.min.js') }}"></script>
    <script>
        document.addEventListener("DOMContentLoaded", () => {
            // The code is coloured when it comes into sight: all of it at once stands the page still for half a minute.
            const inSight = new IntersectionObserver((entries) => entries.filter((entry) => entry.isIntersecting).forEach((entry) => {
                inSight.unobserve(entry.target);
                hljs.highlightBlock(entry.target);
            }));
            document.querySelectorAll(".component-snippets-code-container code").forEach((block) => {
                block.textContent = block.innerHTML.trim();
                block.classList.add('language-html');
                inSight.observe(block);
            });

            // Add copy functionality
            document.querySelectorAll('.copy-button').forEach(button => {
                button.addEventListener('click', () => {
                    const codeBlock = button.closest('.component-snippets-container').querySelector('.tab-pane.active code');
                    navigator.clipboard.writeText(codeBlock.textContent).then(() => {
                        // Change icon temporarily to show success
                        const icon = button.querySelector('i');
                        icon.classList.remove('fi-rr-copy');
                        icon.classList.add('fi-rr-check');

                        setTimeout(() => {
                            icon.classList.remove('fi-rr-check');
                            icon.classList.add('fi-rr-copy');
                        }, 1000);
                    });
                });
            });


            // Offcanvas Swiper Slider Activate
            var swiper = new Swiper(".mySwiper", {
                navigation: {
                    nextEl: ".swiper-button-next1",
                    prevEl: ".swiper-button-prev1",
                },
                pagination: {
                    el: ".swiper-pagination1",
                },
            });


            var swiper2 = new Swiper(".mySwiper2", {
                navigation: {
                    nextEl: ".swiper-button-next2",
                    prevEl: ".swiper-button-prev2",
                },
                pagination: {
                    el: ".swiper-pagination2",
                    type: "fraction",
                },
            });

            // New offcanvas slider combined above two
            document.querySelectorAll('.collapse').forEach((collapse) => {
                collapse.addEventListener('shown.bs.collapse', function () {
                    if (!collapse.classList.contains('swiper-initialized')) {
                        const swiperContainer = collapse.querySelector('.myOffcanvasSwiper');
                        const fractionEl = collapse.querySelector('.swiper-pagination-fraction');
                        const bulletsEl = collapse.querySelector('.swiper-pagination-bullets');
                        const nextBtns = collapse.querySelectorAll('.swiper-button-next-offcanvas, .bullet-next');
                        const prevBtns = collapse.querySelectorAll('.swiper-button-prev-offcanvas, .bullet-prev');

                        if (!swiperContainer) return;

                        const swiper = new Swiper(swiperContainer, {
                            centeredSlides: true,
                            navigation: {
                                nextEl: Array.from(nextBtns),
                                prevEl: Array.from(prevBtns),
                            },
                            pagination: {
                                el: bulletsEl,
                                type: "bullets",
                                clickable: true,
                            },
                            on: {
                                init: function () {
                                    updateFraction(this);
                                },
                                slideChange: function () {
                                    updateFraction(this);
                                }
                            }
                        });

                        function updateFraction(swiperInstance) {
                            if (fractionEl) {
                                const current = swiperInstance.realIndex + 1;
                                const total = swiperInstance.slides.length;
                                fractionEl.textContent = `${current} / ${total}`;
                            } else {
                                console.warn("Fraction element not found");
                            }
                        }

                        collapse.classList.add('swiper-initialized');
                    }
                });
            });


        });
    </script>
@endpush

