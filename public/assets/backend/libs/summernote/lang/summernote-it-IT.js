/*! Summernote v0.9.0 | (c) 2013~ Hackerwins and contributors | MIT license. Its Italian, with every word the editor asks for. */
"use strict";

(function ($) {
    $.summernote.lang["it-IT"] = {
        font: {
            bold: "Grassetto", italic: "Corsivo", underline: "Sottolineato", strikethrough: "Barrato", subscript: "Pedice", superscript: "Apice",
            clear: "Cancella formattazione", height: "Interlinea", name: "Carattere", size: "Dimensione del testo", sizeunit: "Unità della dimensione del testo",
        },
        image: {
            image: "Immagine", insert: "Inserisci immagine", remove: "Elimina immagine", original: "Dimensione originale", url: "Link dell'immagine",
            resizeFull: "Dimensione intera", resizeHalf: "Riduci a metà", resizeQuarter: "Riduci a un quarto", resizeNone: "Dimensione originale",
            floatLeft: "A sinistra", floatRight: "A destra", floatNone: "Senza allineamento",
            shapeRounded: "Forma: angoli arrotondati", shapeCircle: "Forma: cerchio", shapeThumbnail: "Forma: miniatura", shapeNone: "Forma: nessuna",
            dragImageHere: "Trascina qui un'immagine o un testo", dropImage: "Rilascia l'immagine o il testo", selectFromFiles: "Scegli dai tuoi file",
            maximumFileSize: "Dimensione massima del file", maximumFileSizeError: "Il file supera la dimensione massima.",
        },
        video: {
            video: "Video", videoLink: "Link del video", insert: "Inserisci video", url: "Link del video",
            providers: "(YouTube, Google Drive, Vimeo, Vine, Instagram, DailyMotion, Youku, Peertube)",
        },
        link: {
            link: "Link", insert: "Inserisci link", unlink: "Rimuovi link", edit: "Modifica", textToDisplay: "Testo visualizzato", url: "Indirizzo aperto dal link",
            openInNewWindow: "Apri in una nuova finestra",
        },
        table: {
            table: "Tabella", addRowAbove: "Aggiungi riga sopra", addRowBelow: "Aggiungi riga sotto", addColLeft: "Aggiungi colonna a sinistra",
            addColRight: "Aggiungi colonna a destra", delRow: "Elimina riga", delCol: "Elimina colonna", delTable: "Elimina tabella",
        },
        hr: { insert: "Inserisci linea orizzontale" },
        style: {
            style: "Stile del testo", p: "Normale", blockquote: "Citazione", pre: "Codice",
            h1: "Titolo 1", h2: "Titolo 2", h3: "Titolo 3", h4: "Titolo 4", h5: "Titolo 5", h6: "Titolo 6",
        },
        lists: { unordered: "Elenco puntato", ordered: "Elenco numerato" },
        options: { help: "Aiuto", fullscreen: "Schermo intero", codeview: "Mostra codice" },
        paragraph: {
            paragraph: "Paragrafo", outdent: "Riduci rientro", indent: "Aumenta rientro",
            left: "Allinea a sinistra", center: "Centra", right: "Allinea a destra", justify: "Giustifica",
        },
        color: {
            recent: "Ultimo colore usato", more: "Altri colori", background: "Colore di sfondo", foreground: "Colore del testo",
            transparent: "Trasparente", setTransparent: "Nessun colore", reset: "Ripristina", resetToDefault: "Colore predefinito", cpSelect: "Scegli",
        },
        shortcut: {
            shortcuts: "Scorciatoie da tastiera", close: "Chiudi", action: "Azione", extraKeys: "Altri tasti",
            textFormatting: "Formattazione del testo", paragraphFormatting: "Formattazione del paragrafo", documentStyle: "Stile del documento",
        },
        help: {
            escape: "Annulla", insertParagraph: "Inserisci paragrafo", undo: "Annulla l'ultima azione", redo: "Ripeti l'ultima azione", tab: "Aggiungi rientro", untab: "Rimuovi rientro",
            bold: "Rendi il testo grassetto", italic: "Rendi il testo corsivo", underline: "Sottolinea il testo", strikethrough: "Barra il testo", removeFormat: "Cancella formattazione",
            justifyLeft: "Allinea a sinistra", justifyCenter: "Centra", justifyRight: "Allinea a destra", justifyFull: "Giustifica",
            insertUnorderedList: "Elenco puntato", insertOrderedList: "Elenco numerato", outdent: "Riduci il rientro del paragrafo", indent: "Aumenta il rientro del paragrafo",
            formatPara: "Trasforma il paragrafo in testo normale", formatH1: "Trasforma il paragrafo in titolo 1", formatH2: "Trasforma il paragrafo in titolo 2", formatH3: "Trasforma il paragrafo in titolo 3",
            formatH4: "Trasforma il paragrafo in titolo 4", formatH5: "Trasforma il paragrafo in titolo 5", formatH6: "Trasforma il paragrafo in titolo 6",
            insertHorizontalRule: "Inserisci linea orizzontale", "linkDialog.show": "Apri la finestra del link",
        },
        history: { undo: "Annulla", redo: "Ripeti" },
        specialChar: { specialChar: "Caratteri speciali", select: "Scegli un carattere speciale" },
        output: { noSelection: "Nessuna selezione" },
    };
    $.summernote.options.lang = "it-IT";
    $.summernote.options.styleTags.find((style) => style.tag === "blockquote").title = $.summernote.lang["it-IT"].style.blockquote;
})(jQuery);
