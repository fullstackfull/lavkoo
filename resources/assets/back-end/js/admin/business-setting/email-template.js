'use strict'
// The letter beside the form is written with every key, in the language whose sheet lies open. What is empty shows what is sent instead.
$(document).ready(function () {
    const desk = document.querySelector('.k-letter-desk');
    const pieces = {'mail-title': '.view-mail-title', 'mail-body': '.view-mail-body', 'button-content': '.view-button-content', 'footer-text': '.view-footer-text', 'copyright-text': '.view-copyright-text'};
    const sentInstead = Object.fromEntries(Object.entries(pieces).map(([id, place]) => [id, document.querySelector(place)?.innerHTML ?? '']));
    const openSheet = () => desk.querySelector('.form-system-language-form:not(.d-none)');
    const isEmpty = (markup) => markup.replace(/<[^>]*>|&nbsp;/g, '').trim() === '' && !/<img/i.test(markup);
    let lastTouched = null;

    const show = (field, markup) => {
        const place = document.querySelector(pieces[field.dataset.id]);
        if (!place) return;
        const text = markup ?? field.value;
        if (isEmpty(text)) place.innerHTML = sentInstead[field.dataset.id];
        else if (field.dataset.id === 'mail-body') $(place).html(text);
        else place.textContent = text;
    };
    const showTheOpenSheet = () => openSheet()?.querySelectorAll('[data-id]').forEach((field) => show(field));

    $('.summernote').summernote({
        height: 220,
        toolbar: [['style', ['style', 'bold', 'italic', 'underline', 'clear']], ['para', ['ul', 'ol', 'paragraph']], ['color', ['color']], ['insert', ['link', 'picture', 'video', 'table']], ['font', ['fontname']], ['view', ['fullscreen', 'codeview', 'help']]],
        callbacks: {
            onFocus: function () { lastTouched = this; },
            onChange: function (contents) { if (openSheet()?.contains(this)) show(this, contents); },
        },
    });
    $(desk).on('input', '.form-system-language-form [data-id]', function () { if (this.dataset.id !== 'mail-body') show(this); });
    $(desk).on('focusin', '.form-system-language-form [data-id]', function () { lastTouched = this; });
    $('.form-system-language-tab').on('click', () => setTimeout(showTheOpenSheet));
    $('[data-id="button-link"]').on('input', function () { $('.view-button-link').attr('href', this.value); });

    // A word the letter fills in is put where the writing stopped, else into the text.
    $('[data-k-filled-in]').on('click', function () {
        const sheet = openSheet();
        const field = sheet?.contains(lastTouched) ? lastTouched : sheet?.querySelector('.summernote');
        if (!field) return;
        if (field.matches('.summernote')) { $(field).summernote('focus'); $(field).summernote('editor.insertText', this.dataset.kFilledIn); return; }
        field.setRangeText(this.dataset.kFilledIn, field.selectionStart, field.selectionEnd, 'end');
        field.focus();
        field.dispatchEvent(new Event('input', {bubbles: true}));
    });

    $('input[type="file"][data-image-id]').on('change', function () {
        const picture = document.getElementById(this.dataset.imageId);
        if (picture && this.files[0]) picture.src = URL.createObjectURL(this.files[0]);
    });

    $('.form-check-input').change(function () {
        $('#selected-pages .' + $(this).data('id') + ', #selected-social-media .' + $(this).data('id')).toggleClass('d-none', !this.checked);
    });
    $('.change-status').change(function () {
        $('#' + $(this).data('id')).toggleClass('d-none', !this.checked);
    });
    desk.addEventListener('reset', () => setTimeout(() => {
        $('.summernote').each(function () { $(this).summernote('code', this.defaultValue); });
        showTheOpenSheet();
        $('.form-check-input, .change-status').trigger('change');
    }));
});
