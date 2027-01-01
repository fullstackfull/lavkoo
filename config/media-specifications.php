<?php

/*
|--------------------------------------------------------------------------
| What fits every field that takes a picture, a film or a file
|--------------------------------------------------------------------------
|
| The one place these figures stand. A form shows them beside its field (<x-media-guide for="product"/>), the field's own `accept` is read
| from them (pictureGuide('product')->accept()), Theme Studio starts from them and the apps read them at api/v1/media-specifications.
|
| for         what the picture is for, a key under resources/lang
| size        the recommended width and height in pixels, at about 1.6 times the largest place it is drawn at
| least       the smallest size that still looks sharp there; a smaller one is warned about, never refused
| largest     what the door takes: 'picture' and 'file' are the installation's own limits (getFileUploadMaxSize), a number is the rule of
|             that door in kilobytes, 'server' a door with no rule of its own. The limit of the server itself always applies on top
| aim         the weight in kilobytes to aim for after saving the picture for the web
| formats     what the door takes AND the storage keeps; the first is the one to prefer
| shape       free where nothing is cut to a shape: evidence, a library
| fit         cover: the place crops what does not fit its shape. contain: the whole picture is shown
| transparent needed, welcome or no
| safe        the middle part, in per cent of the width and the height, that stays in view on every screen
| seconds     for a film, the longest that still opens quickly and is watched to its end
| crop        true where a chosen picture may be cropped beside its field before it is sent
| phone, app  the purpose of the version made for a phone and for the app, where the form has a field for one
|
| tests/Unit/Theme/TheStatedLimitIsTheRuleOfItsDoorTest.php holds every entry against the rule of its door.
|
*/

$photo = ['webp', 'jpg', 'jpeg', 'png'];
$photoOrFilm = [...$photo, 'gif'];
$withoutWebp = ['jpg', 'jpeg', 'png', 'gif'];
$logo = ['webp', 'png', 'jpg', 'jpeg', 'gif'];

return [
    // The home page and its banners
    'hero_desktop' => ['for' => 'large_picture_at_the_top_of_a_page_on_computers', 'size' => [1920, 720], 'least' => [1200, 450], 'largest' => 5120, 'aim' => 350, 'formats' => $photoOrFilm, 'safe' => [60, 80], 'phone' => 'hero_mobile', 'app' => 'app_slider'],
    'hero_mobile' => ['for' => 'large_picture_at_the_top_of_a_page_on_phones', 'size' => [1080, 1350], 'least' => [780, 975], 'largest' => 5120, 'aim' => 250, 'formats' => $photoOrFilm, 'safe' => [84, 70]],
    'app_slider' => ['for' => 'slide_at_the_top_of_the_app', 'size' => [1080, 720], 'least' => [720, 480], 'largest' => 5120, 'aim' => 200, 'formats' => $photo, 'safe' => [84, 76]],
    'wide_banner' => ['for' => 'banner_that_takes_the_whole_width_of_the_page', 'size' => [1440, 480], 'least' => [1200, 400], 'largest' => 5120, 'aim' => 250, 'formats' => $photoOrFilm, 'safe' => [70, 80]],
    'half_banner' => ['for' => 'banner_that_shares_its_row_with_another', 'size' => [960, 720], 'least' => [600, 450], 'largest' => 5120, 'aim' => 200, 'formats' => $photoOrFilm, 'safe' => [84, 80]],
    'square_banner' => ['for' => 'square_banner_in_a_row_or_a_grid', 'size' => [1080, 1080], 'least' => [600, 600], 'largest' => 5120, 'aim' => 200, 'formats' => $photoOrFilm, 'safe' => [84, 84]],
    'portrait_banner' => ['for' => 'tall_banner_in_a_row_or_a_story', 'size' => [1080, 1350], 'least' => [600, 750], 'largest' => 5120, 'aim' => 250, 'formats' => $photoOrFilm, 'safe' => [84, 76]],
    'theme_picture' => ['for' => 'picture_for_the_sections_of_a_theme', 'size' => [1920, 1080], 'least' => [800, 450], 'largest' => 5120, 'aim' => 350, 'formats' => [...$photoOrFilm, 'svg'], 'transparent' => 'welcome'],

    'theme_film' => ['kind' => 'film', 'for' => 'film_that_plays_across_a_page_without_sound', 'size' => [1920, 1080], 'least' => [1280, 720], 'largest' => 25600, 'aim' => 6144, 'formats' => ['mp4', 'webm'], 'safe' => [50, 76], 'seconds' => 20],
    'story_film' => ['kind' => 'film', 'for' => 'film_of_a_story_that_opens_over_the_page', 'size' => [1080, 1920], 'least' => [720, 1280], 'largest' => 25600, 'aim' => 5120, 'formats' => ['mp4', 'webm'], 'safe' => [84, 76], 'seconds' => 15],

    // The banners of Banner Setup, one for every place a banner can take
    'main_banner' => ['for' => 'slideshow_at_the_top_of_the_home_page', 'size' => [1920, 800], 'least' => [1200, 500], 'largest' => 'picture', 'aim' => 300, 'formats' => $photo, 'safe' => [70, 80], 'phone' => 'main_banner_phone', 'crop' => true],
    'section_banner' => ['for' => 'wide_strip_between_the_sections_of_a_page', 'size' => [1920, 480], 'least' => [1200, 300], 'largest' => 'picture', 'aim' => 250, 'formats' => $photo, 'safe' => [76, 80], 'phone' => 'banner_phone', 'crop' => true],
    'footer_banner' => ['for' => 'banner_above_the_footer_of_the_home_page', 'size' => [1440, 720], 'least' => [800, 400], 'largest' => 'picture', 'aim' => 250, 'formats' => $photo, 'safe' => [84, 80], 'phone' => 'banner_phone', 'crop' => true],
    'popup_banner' => ['for' => 'window_that_opens_over_the_home_page_on_the_first_visit', 'size' => [1200, 1200], 'least' => [800, 800], 'largest' => 'picture', 'aim' => 250, 'formats' => $photo, 'fit' => 'contain', 'phone' => 'banner_phone', 'crop' => true],
    'page_top_banner' => ['for' => 'banner_at_the_top_of_a_category_or_brand_page', 'size' => [1800, 600], 'least' => [1200, 400], 'largest' => 'picture', 'aim' => 250, 'formats' => $photo, 'safe' => [76, 80], 'phone' => 'banner_phone', 'crop' => true],
    'free_banner' => ['for' => 'banner_whose_shape_its_theme_section_decides', 'size' => [1920, 720], 'least' => [960, 360], 'largest' => 'picture', 'aim' => 300, 'formats' => $photo, 'safe' => [60, 80], 'phone' => 'banner_phone', 'crop' => true],
    'main_banner_phone' => ['for' => 'the_version_of_a_banner_shown_on_phones', 'size' => [1080, 980], 'least' => [720, 653], 'largest' => 'picture', 'aim' => 200, 'formats' => $photo, 'safe' => [84, 80], 'crop' => true],
    'banner_phone' => ['for' => 'the_version_of_a_banner_shown_on_phones', 'size' => [1100, 500], 'least' => [720, 327], 'largest' => 'picture', 'aim' => 200, 'formats' => $photo, 'safe' => [84, 76], 'crop' => true],
    'deal_banner' => ['for' => 'picture_of_a_deal_on_the_home_page_and_in_the_app', 'size' => [1500, 300], 'least' => [1000, 200], 'largest' => 'picture', 'aim' => 250, 'formats' => $withoutWebp, 'safe' => [76, 80], 'crop' => true],
    'most_demanded' => ['for' => 'picture_beside_the_most_wanted_product', 'size' => [1600, 400], 'least' => [1000, 250], 'largest' => 'picture', 'aim' => 250, 'formats' => $photoOrFilm, 'safe' => [76, 80], 'crop' => true],
    'app_carousel' => ['for' => 'slides_of_the_app_uploaded_together', 'size' => [1080, 720], 'least' => [720, 480], 'largest' => 5120, 'aim' => 200, 'formats' => $photo, 'safe' => [84, 76]],

    // The catalogue
    'product' => ['for' => 'product_in_lists_and_on_its_own_page', 'size' => [1200, 1200], 'least' => [800, 800], 'largest' => 'picture', 'aim' => 200, 'formats' => $photoOrFilm, 'fit' => 'contain', 'safe' => [90, 90], 'crop' => true],
    'product_color' => ['for' => 'product_in_one_of_its_colours', 'size' => [1200, 1200], 'least' => [800, 800], 'largest' => 'picture', 'aim' => 200, 'formats' => $photoOrFilm, 'fit' => 'contain', 'safe' => [90, 90], 'crop' => true],
    'category' => ['for' => 'category_in_menus_rows_and_the_app', 'size' => [800, 800], 'least' => [400, 400], 'largest' => 'picture', 'aim' => 120, 'formats' => $photoOrFilm, 'transparent' => 'welcome', 'safe' => [70, 70], 'phone' => 'category_phone', 'crop' => true],
    'category_phone' => ['for' => 'the_version_of_a_category_picture_shown_on_phones', 'size' => [600, 600], 'least' => [300, 300], 'largest' => 'picture', 'aim' => 80, 'formats' => $photo, 'transparent' => 'welcome', 'safe' => [70, 70], 'crop' => true],
    'brand_logo' => ['for' => 'logo_of_a_brand_in_lists_and_on_its_page', 'size' => [600, 300], 'least' => [300, 150], 'largest' => 'picture', 'aim' => 60, 'formats' => ['png', 'webp', 'jpg', 'jpeg'], 'fit' => 'contain', 'transparent' => 'welcome', 'safe' => [84, 76], 'phone' => 'brand_logo_phone', 'crop' => true],
    'brand_logo_phone' => ['for' => 'the_version_of_a_brand_logo_shown_on_phones', 'size' => [600, 300], 'least' => [300, 150], 'largest' => 'picture', 'aim' => 60, 'formats' => ['png', 'webp', 'jpg', 'jpeg'], 'fit' => 'contain', 'transparent' => 'welcome', 'safe' => [84, 76], 'crop' => true],
    'picture_to_describe' => ['for' => 'picture_the_assistant_reads_to_write_the_words', 'size' => [1200, 1200], 'least' => [400, 400], 'largest' => 1024, 'aim' => 300, 'formats' => $withoutWebp, 'fit' => 'contain'],
    'blog_picture_to_describe' => ['for' => 'picture_the_assistant_reads_to_write_the_words', 'size' => [1200, 800], 'least' => [400, 266], 'largest' => 'picture', 'aim' => 300, 'formats' => $photoOrFilm, 'fit' => 'contain'],

    // Sharing
    'social_sharing' => ['for' => 'picture_shown_when_the_page_is_shared', 'size' => [1200, 630], 'least' => [600, 315], 'largest' => 'picture', 'aim' => 200, 'formats' => ['jpg', 'jpeg', 'png', 'webp'], 'safe' => [80, 80]],
    'page_sharing' => ['for' => 'picture_shown_when_the_page_is_shared', 'size' => [1200, 630], 'least' => [600, 315], 'largest' => 'picture', 'aim' => 200, 'formats' => $withoutWebp, 'safe' => [80, 80]],

    // Shops and people
    'vendor_avatar' => ['for' => 'logo_of_a_shop_on_its_page_and_beside_its_products', 'size' => [800, 800], 'least' => [300, 300], 'largest' => 'picture', 'aim' => 120, 'formats' => $photo, 'transparent' => 'welcome', 'safe' => [70, 70]],
    'vendor_cover' => ['for' => 'cover_across_the_top_of_a_shop', 'size' => [1600, 600], 'least' => [1200, 450], 'largest' => 'picture', 'aim' => 300, 'formats' => $photo, 'safe' => [70, 66]],
    'person' => ['for' => 'photo_of_a_person_in_a_small_circle', 'size' => [800, 800], 'least' => [200, 200], 'largest' => 'picture', 'aim' => 100, 'formats' => $photo, 'safe' => [70, 70]],
    'profile_portrait' => ['for' => 'picture_of_the_card', 'size' => [1080, 1350], 'least' => [600, 750], 'largest' => 'picture', 'aim' => 200, 'formats' => $photo, 'safe' => [70, 70]],
    'beside_product' => ['for' => 'picture_or_film_beside_a_product_of_a_list', 'size' => [1080, 1350], 'least' => [600, 750], 'largest' => 'picture', 'aim' => 300, 'formats' => [...$photo, 'mp4', 'webm'], 'safe' => [80, 80]],
    'profile_shared' => ['for' => 'picture_shown_when_the_page_is_shared', 'size' => [1200, 630], 'least' => [600, 315], 'largest' => 'picture', 'aim' => 200, 'formats' => $photo, 'safe' => [80, 80]],
    'profile_cover' => ['for' => 'wide_picture', 'size' => [1920, 1080], 'least' => [960, 540], 'largest' => 'picture', 'aim' => 300, 'formats' => $photo, 'safe' => [70, 70]],

    // The brand of the platform
    'website_logo' => ['for' => 'logo_in_the_header_of_the_website', 'size' => [1000, 308], 'least' => [325, 100], 'largest' => 'picture', 'aim' => 60, 'formats' => $logo, 'fit' => 'contain', 'transparent' => 'needed', 'phone' => 'phone_logo'],
    'phone_logo' => ['for' => 'logo_in_the_header_on_phones_and_in_the_app', 'size' => [1000, 308], 'least' => [325, 100], 'largest' => 'picture', 'aim' => 60, 'formats' => $logo, 'fit' => 'contain', 'transparent' => 'needed'],
    'footer_logo' => ['for' => 'logo_in_the_dark_footer_of_the_website', 'size' => [1000, 308], 'least' => [325, 100], 'largest' => 'picture', 'aim' => 60, 'formats' => $logo, 'fit' => 'contain', 'transparent' => 'needed'],
    'favicon' => ['for' => 'small_icon_in_the_browser_tab', 'size' => [512, 512], 'least' => [180, 180], 'largest' => 'picture', 'aim' => 40, 'formats' => ['png', 'webp', 'jpg', 'jpeg', 'gif'], 'fit' => 'contain', 'transparent' => 'welcome', 'safe' => [80, 80]],
    'loader' => ['for' => 'small_animation_shown_while_a_page_loads', 'size' => [200, 200], 'least' => [80, 80], 'largest' => 'picture', 'aim' => 100, 'formats' => ['gif', 'webp', 'png', 'jpg', 'jpeg'], 'fit' => 'contain', 'transparent' => 'welcome'],
    'app_icon' => ['for' => 'master_of_the_app_icon', 'size' => [1024, 1024], 'least' => [1024, 1024], 'largest' => 5120, 'aim' => 400, 'formats' => ['png'], 'fit' => 'contain', 'transparent' => 'no', 'safe' => [66, 66]],
    'invoice_logo' => ['for' => 'logo_printed_on_an_invoice', 'size' => [1000, 308], 'least' => [325, 100], 'largest' => 1024, 'aim' => 60, 'formats' => ['png', 'jpg', 'jpeg', 'gif'], 'fit' => 'contain', 'transparent' => 'welcome'],
    'payment_logo' => ['for' => 'logo_of_a_way_to_pay', 'size' => [600, 200], 'least' => [200, 66], 'largest' => 'server', 'aim' => 40, 'formats' => $logo, 'fit' => 'contain', 'transparent' => 'welcome'],

    // Letters and pages
    'email_icon' => ['for' => 'icon_at_the_top_of_an_email', 'size' => [300, 300], 'least' => [100, 100], 'largest' => 1024, 'aim' => 40, 'formats' => ['png', 'jpg', 'jpeg'], 'fit' => 'contain', 'transparent' => 'welcome'],
    'email_logo' => ['for' => 'logo_in_an_email', 'size' => [600, 200], 'least' => [240, 80], 'largest' => 1024, 'aim' => 60, 'formats' => ['png', 'jpg', 'jpeg'], 'fit' => 'contain', 'transparent' => 'welcome'],
    'email_banner' => ['for' => 'wide_picture_in_an_email', 'size' => [1200, 400], 'least' => [600, 200], 'largest' => 'picture', 'aim' => 150, 'formats' => ['jpg', 'jpeg', 'png']],
    'notification' => ['for' => 'picture_in_a_message_sent_to_phones', 'size' => [1024, 512], 'least' => [512, 256], 'largest' => 'picture', 'aim' => 120, 'formats' => $photo, 'safe' => [80, 80]],
    'page_banner' => ['for' => 'banner_across_the_top_of_a_page_of_text', 'size' => [1680, 240], 'least' => [1190, 170], 'largest' => 'picture', 'aim' => 200, 'formats' => $photo, 'safe' => [70, 70]],
    'promise_icon' => ['for' => 'small_icon_beside_a_promise_to_customers', 'size' => [200, 200], 'least' => [64, 64], 'largest' => 'picture', 'aim' => 30, 'formats' => ['png', 'webp', 'jpg', 'jpeg', 'gif'], 'fit' => 'contain', 'transparent' => 'welcome'],
    'join_picture' => ['for' => 'picture_on_the_page_that_invites_vendors', 'size' => [930, 720], 'least' => [465, 360], 'largest' => 'picture', 'aim' => 150, 'formats' => $photo, 'fit' => 'contain', 'transparent' => 'welcome'],
    'join_step' => ['for' => 'small_picture_beside_a_step_of_joining', 'size' => [400, 400], 'least' => [160, 160], 'largest' => 'picture', 'aim' => 60, 'formats' => $photo, 'fit' => 'contain', 'transparent' => 'welcome'],
    'blog_cover' => ['for' => 'cover_of_an_article', 'size' => [1600, 900], 'least' => [960, 540], 'largest' => 2048, 'aim' => 250, 'formats' => $withoutWebp, 'safe' => [80, 80]],
    'blog_cover_changed' => ['for' => 'cover_of_an_article', 'size' => [1600, 900], 'least' => [960, 540], 'largest' => 10000, 'aim' => 250, 'formats' => $photoOrFilm, 'safe' => [80, 80]],
    'blog_app_icon' => ['for' => 'icon_of_the_app_beside_an_article', 'size' => [512, 512], 'least' => [128, 128], 'largest' => 'picture', 'aim' => 60, 'formats' => ['png', 'webp', 'jpg', 'jpeg', 'gif'], 'fit' => 'contain', 'transparent' => 'welcome'],
    'blog_app_background' => ['for' => 'picture_behind_the_invitation_to_the_app', 'size' => [1200, 1200], 'least' => [600, 600], 'largest' => 'picture', 'aim' => 200, 'formats' => $photoOrFilm, 'safe' => [80, 80]],
    'any_picture' => ['for' => 'pictures_kept_in_the_file_manager', 'size' => [1920, 1080], 'least' => [400, 225], 'largest' => 'picture', 'aim' => 350, 'formats' => $photoOrFilm, 'transparent' => 'welcome', 'shape' => 'free'],

    // Auctions
    'auction_film' => ['kind' => 'film', 'for' => 'short_film_of_an_auction', 'size' => [1280, 720], 'least' => [640, 360], 'largest' => 'file', 'aim' => 8192, 'formats' => ['mp4', 'webm']],

    // What a customer or a vendor shows as evidence: a clear photo is enough, whatever its shape
    'review_photo' => ['for' => 'photo_that_goes_with_a_review', 'size' => [1200, 1200], 'least' => [600, 600], 'largest' => 'picture', 'aim' => 300, 'formats' => $photoOrFilm, 'fit' => 'contain', 'shape' => 'free'],
    'refund_photo' => ['for' => 'photo_that_shows_what_is_wrong_with_the_product', 'size' => [1200, 1200], 'least' => [600, 600], 'largest' => 'picture', 'aim' => 300, 'formats' => $photoOrFilm, 'fit' => 'contain', 'shape' => 'free'],
    'ticket_photo' => ['for' => 'photo_that_explains_a_question_to_support', 'size' => [1200, 1200], 'least' => [600, 600], 'largest' => 6000, 'aim' => 300, 'formats' => $withoutWebp, 'fit' => 'contain', 'shape' => 'free'],
    'ticket_reply' => ['for' => 'photo_that_explains_a_question_to_support', 'size' => [1200, 1200], 'least' => [600, 600], 'largest' => 6000, 'aim' => 300, 'formats' => $photoOrFilm, 'fit' => 'contain', 'shape' => 'free'],
    'chat_media' => ['for' => 'photo_or_film_in_a_conversation', 'size' => [1200, 1200], 'least' => [320, 320], 'largest' => 'picture', 'aim' => 300, 'formats' => [...$photoOrFilm, 'mp4', 'webm', 'mov', 'mkv', 'avi', 'wmv', 'flv', 'mpeg', 'mpg', 'm4v', '3gp', 'ogv'], 'fit' => 'contain', 'shape' => 'free'],
    'identity_photo' => ['for' => 'photo_of_an_identity_document', 'size' => [1600, 1000], 'least' => [1000, 625], 'largest' => 'picture', 'aim' => 500, 'formats' => $photo, 'fit' => 'contain', 'shape' => 'free'],

    // Files that are not pictures
    'chat_file' => ['kind' => 'file', 'for' => 'document_in_a_conversation', 'largest' => 'picture', 'formats' => ['pdf', 'doc', 'docx', 'txt', 'csv', 'xls', 'xlsx', 'rar', 'tar', 'targz', 'zip']],
    'tax_certificate' => ['kind' => 'file', 'for' => 'certificate_of_the_tax_number', 'largest' => 5120, 'formats' => ['pdf', 'doc', 'docx', 'jpg']],
    'vendor_document' => ['kind' => 'file', 'for' => 'document_that_proves_who_a_vendor_is', 'largest' => 5120, 'formats' => ['pdf', 'jpg', 'jpeg', 'png']],
    'brand_document' => ['kind' => 'file', 'for' => 'document_that_proves_the_right_to_a_brand', 'largest' => 10240, 'formats' => ['pdf', 'jpg', 'jpeg', 'png']],
    'digital_product' => ['kind' => 'file', 'for' => 'file_the_customer_receives', 'largest' => 'file', 'formats' => ['jpg', 'jpeg', 'png', 'gif', 'zip', 'pdf']],
    'digital_preview' => ['kind' => 'file', 'for' => 'part_a_customer_may_see_before_buying', 'largest' => 'file', 'formats' => ['pdf', 'mp3', 'mp4']],
    'products_sheet' => ['kind' => 'file', 'for' => 'sheet_of_products_to_bring_in', 'largest' => 'file', 'formats' => ['xlsx', 'xls']],
    'gateway_statement' => ['kind' => 'file', 'for' => 'statement_a_payment_gateway_gives_of_what_it_took', 'largest' => 5120, 'formats' => ['csv']],
    'supplier_bill' => ['kind' => 'file', 'for' => 'bill_a_supplier_sends', 'largest' => 10240, 'formats' => ['pdf', 'jpg', 'jpeg', 'png', 'csv']],
    'courier_statement' => ['kind' => 'file', 'for' => 'sheet_a_courier_sends_of_the_cash_it_took', 'largest' => 5120, 'formats' => ['csv', 'xlsx']],
    'places_a_company_sends' => ['kind' => 'file', 'for' => 'list_of_places_a_shipping_company_sends', 'largest' => 5120, 'formats' => ['csv']],
    'parcels_by_hand' => ['kind' => 'file', 'for' => 'numbers_or_states_of_parcels_carried_by_hand', 'largest' => 5120, 'formats' => ['csv', 'xlsx']],
    'places_file' => ['kind' => 'file', 'for' => 'table_of_places_for_the_directory', 'largest' => 65536, 'formats' => ['csv', 'tsv', 'txt', 'json', 'ndjson', 'xlsx', 'zip', 'gz']],
    'carrier_places_file' => ['kind' => 'file', 'for' => 'list_of_places_a_shipping_company_sends', 'largest' => 65536, 'formats' => ['csv', 'tsv', 'txt', 'json', 'ndjson', 'xlsx', 'zip', 'gz']],
    'channel_statement' => ['kind' => 'file', 'for' => 'statement_of_a_marketplace_a_gateway_or_a_carrier', 'largest' => 5120, 'formats' => ['csv', 'xlsx']],
    'bank_statement' => ['kind' => 'file', 'for' => 'lines_a_bank_gives_of_one_account', 'largest' => 5120, 'formats' => ['csv', 'xlsx']],
    'expense_paper' => ['kind' => 'file', 'for' => 'bill_or_receipt_of_an_expense', 'largest' => 10240, 'formats' => ['jpg', 'jpeg', 'png', 'webp', 'pdf']],
    'expense_sheet' => ['kind' => 'file', 'for' => 'sheet_of_expenses_to_bring_in', 'largest' => 2048, 'formats' => ['csv']],
    'wholesale_sheet' => ['kind' => 'file', 'for' => 'sheet_of_the_prices_of_a_wholesale_group', 'largest' => 5120, 'formats' => ['csv', 'xlsx']],
    'theme_file' => ['kind' => 'file', 'for' => 'design_saved_from_another_store', 'largest' => 2048, 'formats' => ['json']],
    'profile_settings_file' => ['kind' => 'file', 'for' => 'settings_of_the_profiles_saved_from_another_store', 'largest' => 512, 'formats' => ['json']],
    'sitemap_file' => ['kind' => 'file', 'for' => 'map_of_the_website_for_search_engines', 'largest' => 'file', 'formats' => ['xml']],
    'archive' => ['kind' => 'file', 'for' => 'folder_of_files_in_one_archive', 'largest' => 'file', 'formats' => ['zip']],
    'software_archive' => ['kind' => 'file', 'for' => 'archive_of_a_new_version_or_an_addon', 'largest' => 'server', 'formats' => ['zip']],
    'apple_key' => ['kind' => 'file', 'for' => 'key_file_from_the_apple_developer_account', 'largest' => 'server', 'formats' => ['p8']],
];
