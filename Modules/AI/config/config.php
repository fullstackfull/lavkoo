<?php

return [

    /**
     * The display name of the module.
     */
    'name' => 'AI',

    /**
     * The path to the module's thumbnail image.
     *
     * Uses the `getModuleDynamicAsset` helper to generate
     * the correct public URL for the asset.
     */
    'thumbnail' => getModuleDynamicAsset(path: 'public/Modules/AI/module-assets/thumbnail.png'),

    /**
     * Words a person is asked to read twice in a text the assistant wrote: they promise that a product heals. The text is not stopped, and the beginning of
     * a word is enough. In the languages the shops write in, whichever of them the panel speaks.
     */
    'words_to_read_twice' => [
        'cure', 'heals', 'healing', 'treats', 'treatment of', 'prevents', 'relieves', 'diagnos', 'clinically proven', 'medically proven', 'guaranteed results', 'miracle', 'no side effects',
        'يعالج', 'تعالج', 'علاج', 'يشفي', 'تشفي', 'شفاء', 'يقي من', 'تقي من', 'الوقاية من', 'يقضي على', 'تقضي على', 'مثبت طبيا', 'مثبت سريريا', 'بدون آثار جانبية', 'نتائج مضمونة',
        'নিরাময়', 'আরোগ্য', 'রোগ সারায়', 'চিকিৎসা করে', 'প্রতিরোধ করে', 'পার্শ্বপ্রতিক্রিয়া নেই',
        'cura ', 'curar', 'sana ', 'trata ', 'tratamiento de', 'previene', 'alivia', 'clínicamente probado', 'resultados garantizados', 'sin efectos secundarios',
        'इलाज', 'उपचार', 'ठीक करता', 'ठीक करती', 'रोकथाम', 'राहत देता', 'चिकित्सकीय रूप से प्रमाणित', 'कोई दुष्प्रभाव नहीं',
    ],
];
