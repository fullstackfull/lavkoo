{{-- Only what a mail program that reads the head can add: the night, the narrow phone and the shop's own letters. Everything else stands on the parts themselves (LetterLook). --}}
<style>
    @font-face { font-family: 'Tajawal'; font-weight: 400; src: url('{{ dynamicAsset(path: 'public/assets/lavkoo/fonts/tajawal-arabic-400-normal.woff2') }}') format('woff2'); unicode-range: U+0600-06FF, U+FE70-FEFF; }
    @font-face { font-family: 'Tajawal'; font-weight: 700; src: url('{{ dynamicAsset(path: 'public/assets/lavkoo/fonts/tajawal-arabic-700-normal.woff2') }}') format('woff2'); unicode-range: U+0600-06FF, U+FE70-FEFF; }
    @font-face { font-family: 'Tajawal'; font-weight: 400; src: url('{{ dynamicAsset(path: 'public/assets/lavkoo/fonts/tajawal-latin-400-normal.woff2') }}') format('woff2'); unicode-range: U+0000-00FF, U+2000-206F; }
    @font-face { font-family: 'Tajawal'; font-weight: 700; src: url('{{ dynamicAsset(path: 'public/assets/lavkoo/fonts/tajawal-latin-700-normal.woff2') }}') format('woff2'); unicode-range: U+0000-00FF, U+2000-206F; }
</style>
<style>
    @media (max-width: 480px) {
        .lk-mail-around { padding: 0 !important; }
        .lk-mail-sheet { border-radius: 0 !important; }
        .lk-mail-title { font-size: 24px !important; }
        .lk-mail-said { padding: 2px 18px 28px !important; }
        .lk-mail-body { padding: 26px 18px 20px !important; }
        .lk-mail-paper { padding: 18px 14px 10px !important; }
        .lk-mail-press { width: 100% !important; }
        .lk-mail-press-word { display: block !important; padding: 15px 16px !important; }
        .lk-mail-code { font-size: 32px !important; letter-spacing: 6px !important; }
        .lk-mail-sum { font-size: 23px !important; }
    }
    @media (prefers-color-scheme: dark) {
        .lk-mail-page { background-color: #04150e !important; }
        .lk-mail-sheet, .lk-mail-notch { background-color: #0b2a1d !important; }
        .lk-mail-body, .lk-mail-text, .lk-mail-words, .lk-mail-words *, .lk-mail-heading, .lk-mail-goods, .lk-mail-goods-price, .lk-mail-line-says, .lk-mail-sum-name, .lk-mail-sum, .lk-mail-label { color: #f2eedf !important; }
        .lk-mail-quiet, .lk-mail-detail, .lk-mail-line-name, .lk-mail-way { color: #a9bfb2 !important; }
        .lk-mail-link, .lk-mail-words a { color: #e9cd98 !important; }
        .lk-mail-paper { background-color: #123a2a !important; }
        .lk-mail-torn { background-image: url('{{ dynamicAsset(path: 'public/assets/lavkoo/mail/edge-night.png') }}') !important; }
        .lk-mail-ruled { border-color: #3c6552 !important; }
        .lk-mail-note { border-color: #1f4a37 !important; }
    }
</style>
