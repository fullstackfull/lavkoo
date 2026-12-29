/*! Summernote v0.9.0 | (c) 2013~ Hackerwins and contributors | MIT license. Its Arabic, with every word the editor asks for and in the words of the platform. */
"use strict";

(function ($) {
    $.summernote.lang["ar-AR"] = {
        font: {
            bold: "عريض", italic: "مائل", underline: "تحته خط", strikethrough: "يتوسطه خط", subscript: "نص سفلي", superscript: "نص علوي",
            clear: "مسح التنسيق", height: "ارتفاع السطر", name: "نوع الخط", size: "حجم الخط", sizeunit: "وحدة حجم الخط",
        },
        image: {
            image: "صورة", insert: "إدراج صورة", remove: "حذف الصورة", original: "الأصل", url: "رابط الصورة",
            resizeFull: "الحجم الكامل", resizeHalf: "نصف الحجم", resizeQuarter: "ربع الحجم", resizeNone: "الحجم الأصلي",
            floatLeft: "إلى اليسار", floatRight: "إلى اليمين", floatNone: "بلا محاذاة",
            shapeRounded: "الشكل: زوايا مستديرة", shapeCircle: "الشكل: دائرة", shapeThumbnail: "الشكل: صورة مصغّرة", shapeNone: "الشكل: بلا إطار",
            dragImageHere: "اسحب صورة أو نصًا إلى هنا", dropImage: "أفلت الصورة أو النص", selectFromFiles: "اختر من الملفات",
            maximumFileSize: "الحد الأقصى لحجم الملف", maximumFileSizeError: "تجاوز الملف الحد الأقصى للحجم.",
        },
        video: {
            video: "فيديو", videoLink: "رابط الفيديو", insert: "إدراج فيديو", url: "رابط الفيديو",
            providers: "(YouTube، Google Drive، Vimeo، Vine، Instagram، DailyMotion، Youku، Peertube)",
        },
        link: {
            link: "رابط", insert: "إدراج رابط", unlink: "إزالة الرابط", edit: "تعديل", textToDisplay: "النص الظاهر", url: "العنوان الذي يفتحه الرابط",
            openInNewWindow: "فتح في نافذة جديدة",
        },
        table: {
            table: "جدول", addRowAbove: "إضافة صف أعلاه", addRowBelow: "إضافة صف أسفله", addColLeft: "إضافة عمود إلى اليسار", addColRight: "إضافة عمود إلى اليمين",
            delRow: "حذف الصف", delCol: "حذف العمود", delTable: "حذف الجدول",
        },
        hr: { insert: "إدراج خط أفقي" },
        style: {
            style: "نمط النص", p: "عادي", blockquote: "اقتباس", pre: "شيفرة",
            h1: "عنوان 1", h2: "عنوان 2", h3: "عنوان 3", h4: "عنوان 4", h5: "عنوان 5", h6: "عنوان 6",
        },
        lists: { unordered: "قائمة نقطية", ordered: "قائمة مرقمة" },
        options: { help: "مساعدة", fullscreen: "ملء الشاشة", codeview: "عرض الشيفرة" },
        paragraph: {
            paragraph: "فقرة", outdent: "إنقاص المسافة البادئة", indent: "زيادة المسافة البادئة",
            left: "محاذاة إلى اليسار", center: "توسيط", right: "محاذاة إلى اليمين", justify: "ضبط السطر",
        },
        color: {
            recent: "آخر لون مستخدم", more: "ألوان أخرى", background: "لون الخلفية", foreground: "لون النص",
            transparent: "شفاف", setTransparent: "بلا لون", reset: "إعادة", resetToDefault: "اللون الافتراضي", cpSelect: "اختيار",
        },
        shortcut: {
            shortcuts: "اختصارات لوحة المفاتيح", close: "إغلاق", action: "الإجراء", extraKeys: "مفاتيح إضافية",
            textFormatting: "تنسيق النص", paragraphFormatting: "تنسيق الفقرة", documentStyle: "نمط المستند",
        },
        help: {
            escape: "إلغاء", insertParagraph: "إدراج فقرة", undo: "التراجع عن آخر أمر", redo: "إعادة آخر أمر", tab: "إضافة مسافة بادئة", untab: "إزالة المسافة البادئة",
            bold: "جعل النص عريضًا", italic: "جعل النص مائلًا", underline: "وضع خط تحت النص", strikethrough: "وضع خط وسط النص", removeFormat: "مسح التنسيق",
            justifyLeft: "محاذاة إلى اليسار", justifyCenter: "توسيط", justifyRight: "محاذاة إلى اليمين", justifyFull: "ضبط السطر",
            insertUnorderedList: "قائمة نقطية", insertOrderedList: "قائمة مرقمة", outdent: "إنقاص المسافة البادئة للفقرة", indent: "زيادة المسافة البادئة للفقرة",
            formatPara: "تحويل الفقرة إلى نص عادي", formatH1: "تحويل الفقرة إلى عنوان 1", formatH2: "تحويل الفقرة إلى عنوان 2", formatH3: "تحويل الفقرة إلى عنوان 3",
            formatH4: "تحويل الفقرة إلى عنوان 4", formatH5: "تحويل الفقرة إلى عنوان 5", formatH6: "تحويل الفقرة إلى عنوان 6",
            insertHorizontalRule: "إدراج خط أفقي", "linkDialog.show": "إظهار نافذة الرابط",
        },
        history: { undo: "تراجع", redo: "إعادة" },
        specialChar: { specialChar: "رموز خاصة", select: "اختيار رمز خاص" },
        output: { noSelection: "لم يُحدَّد شيء" },
    };
    $.summernote.options.lang = "ar-AR";
    $.summernote.options.styleTags.find((style) => style.tag === "blockquote").title = $.summernote.lang["ar-AR"].style.blockquote;
})(jQuery);
