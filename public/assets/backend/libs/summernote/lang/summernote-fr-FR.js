/*! Summernote v0.9.0 | (c) 2013~ Hackerwins and contributors | MIT license. Its French, with every word the editor asks for. */
"use strict";

(function ($) {
    $.summernote.lang["fr-FR"] = {
        font: {
            bold: "Gras", italic: "Italique", underline: "Souligné", strikethrough: "Barré", subscript: "Indice", superscript: "Exposant",
            clear: "Effacer la mise en forme", height: "Interligne", name: "Police", size: "Taille du texte", sizeunit: "Unité de la taille du texte",
        },
        image: {
            image: "Image", insert: "Insérer une image", remove: "Supprimer l'image", original: "Taille d'origine", url: "Lien de l'image",
            resizeFull: "Taille réelle", resizeHalf: "Réduire de moitié", resizeQuarter: "Réduire au quart", resizeNone: "Taille d'origine",
            floatLeft: "À gauche", floatRight: "À droite", floatNone: "Sans alignement",
            shapeRounded: "Forme : coins arrondis", shapeCircle: "Forme : cercle", shapeThumbnail: "Forme : miniature", shapeNone: "Forme : aucune",
            dragImageHere: "Glissez une image ou un texte ici", dropImage: "Déposez l'image ou le texte", selectFromFiles: "Choisir parmi vos fichiers",
            maximumFileSize: "Taille maximale du fichier", maximumFileSizeError: "Le fichier dépasse la taille maximale.",
        },
        video: {
            video: "Vidéo", videoLink: "Lien de la vidéo", insert: "Insérer une vidéo", url: "Lien de la vidéo",
            providers: "(YouTube, Google Drive, Vimeo, Vine, Instagram, DailyMotion, Youku, Peertube)",
        },
        link: {
            link: "Lien", insert: "Insérer un lien", unlink: "Supprimer le lien", edit: "Modifier", textToDisplay: "Texte affiché", url: "Adresse ouverte par le lien",
            openInNewWindow: "Ouvrir dans une nouvelle fenêtre",
        },
        table: {
            table: "Tableau", addRowAbove: "Ajouter une ligne au-dessus", addRowBelow: "Ajouter une ligne en dessous", addColLeft: "Ajouter une colonne à gauche",
            addColRight: "Ajouter une colonne à droite", delRow: "Supprimer la ligne", delCol: "Supprimer la colonne", delTable: "Supprimer le tableau",
        },
        hr: { insert: "Insérer une ligne horizontale" },
        style: {
            style: "Style du texte", p: "Normal", blockquote: "Citation", pre: "Code",
            h1: "Titre 1", h2: "Titre 2", h3: "Titre 3", h4: "Titre 4", h5: "Titre 5", h6: "Titre 6",
        },
        lists: { unordered: "Liste à puces", ordered: "Liste numérotée" },
        options: { help: "Aide", fullscreen: "Plein écran", codeview: "Afficher le code" },
        paragraph: {
            paragraph: "Paragraphe", outdent: "Diminuer le retrait", indent: "Augmenter le retrait",
            left: "Aligner à gauche", center: "Centrer", right: "Aligner à droite", justify: "Justifier",
        },
        color: {
            recent: "Dernière couleur utilisée", more: "Autres couleurs", background: "Couleur du fond", foreground: "Couleur du texte",
            transparent: "Transparent", setTransparent: "Sans couleur", reset: "Rétablir", resetToDefault: "Couleur par défaut", cpSelect: "Choisir",
        },
        shortcut: {
            shortcuts: "Raccourcis clavier", close: "Fermer", action: "Action", extraKeys: "Autres touches",
            textFormatting: "Mise en forme du texte", paragraphFormatting: "Mise en forme du paragraphe", documentStyle: "Style du document",
        },
        help: {
            escape: "Annuler", insertParagraph: "Insérer un paragraphe", undo: "Annuler la dernière action", redo: "Rétablir la dernière action", tab: "Ajouter un retrait", untab: "Supprimer le retrait",
            bold: "Mettre en gras", italic: "Mettre en italique", underline: "Souligner", strikethrough: "Barrer", removeFormat: "Effacer la mise en forme",
            justifyLeft: "Aligner à gauche", justifyCenter: "Centrer", justifyRight: "Aligner à droite", justifyFull: "Justifier",
            insertUnorderedList: "Liste à puces", insertOrderedList: "Liste numérotée", outdent: "Diminuer le retrait du paragraphe", indent: "Augmenter le retrait du paragraphe",
            formatPara: "Changer le paragraphe en texte normal", formatH1: "Changer le paragraphe en titre 1", formatH2: "Changer le paragraphe en titre 2", formatH3: "Changer le paragraphe en titre 3",
            formatH4: "Changer le paragraphe en titre 4", formatH5: "Changer le paragraphe en titre 5", formatH6: "Changer le paragraphe en titre 6",
            insertHorizontalRule: "Insérer une ligne horizontale", "linkDialog.show": "Ouvrir la fenêtre du lien",
        },
        history: { undo: "Annuler", redo: "Rétablir" },
        specialChar: { specialChar: "Caractères spéciaux", select: "Choisir un caractère spécial" },
        output: { noSelection: "Rien n'est sélectionné" },
    };
    $.summernote.options.lang = "fr-FR";
    $.summernote.options.styleTags.find((style) => style.tag === "blockquote").title = $.summernote.lang["fr-FR"].style.blockquote;
})(jQuery);
