<?php

namespace Tests\Unit\Architecture;

use Tests\Support\FeaturePreservation;
use Tests\Support\PageInventory;
use Tests\Support\RouteInventory;
use Tests\TestCase;

/**
 * The redesign of the panels and the shop moves controls and loses none.
 *
 * The owner's instruction is that no button, menu, field, filter, setting, report, tab or action goes without their word, not even an old
 * one and not one that the demo data leaves empty. A page can only be looked at in the state it happens to be in, so what stood on every
 * page before the first change is committed as a baseline and compared here with the templates in hand ({@see PageInventory} says what is
 * read and what cannot be). The routes are compared with the middleware they are declared with: a panel address that lost its permission
 * still answers, and nothing else would say so.
 *
 * When this fails, put the control back. If the owner agreed that it goes, or it was replaced by another that does the same, write the
 * line it names below with the reason.
 */
final class TheRedesignLosesNoFunctionTest extends TestCase
{
    private const GUARDS_ADDED_SINCE = 'tests/Fixtures/feature-preservation/guards-added-since.php';

    private const A_NAME_IS_A_LINK_AND_NOT_A_SCRIPT = 'the name is a real link to the same page now, which also opens in a new tab and without a script';

    private const THE_NAME_OF_THE_PAGE_NEEDS_NO_PICTURE_BEHIND_IT = 'a decoration behind the heading that said nothing; the page begins with its own things';

    private const A_FIELD_ONE_SEARCHES_WITH_IS_SENT_BY_ITS_FORM = 'no script read the mark; the button sends the form it stands in';

    private const ONE_HEAD_FOR_THE_PAGES_OF_DOORS = 'products/partials/_doors-head writes the form and its field for departments, brands and shops, with the address and the name each page gives it; EveryPageOfDoorsIsSearchedAndOrderedTest reads them on the page';

    private const WHAT_NARROWS_A_LIST_IS_ONE_NATIVE_WINDOW = 'the column of a wide screen and the sheet of a phone are one dialog, #lk-filter, opened by data-lk-open and shut by data-lk-shut, by Escape and beside it';

    private const THE_ADDRESS_SAYS_WHAT_IS_CHOSEN_IN_A_LIST = 'a hidden mark repeated what was chosen, and fell behind it; areas/browse.js reads and changes the address itself, so the way back and a copied link agree';

    private const A_LIST_IS_ASKED_FOR_BY_GET = 'the form is sent by GET to the same address, so a list that was narrowed can be sent to somebody, and it works without a script';

    private const WHAT_THE_ADDRESS_SAID_IS_KEPT_BY_ONE_LINE = 'the hidden fields are written by one line for each name the address carries, and none when it carries nothing';

    private const THE_SAME_SETTING_AND_WHETHER_THERE_IS_ANY = 'the setting is still asked, together with whether there is any brand to name';

    private const ONE_FORM_OF_THE_ORDER = 'the order of a list is one field with one drawing, on every screen';

    private const ONE_QUESTION_WHETHER_A_SHOP_IS_SHUT = 'the same two questions, asked once with the kind of the shop as a value, and once for the sign and for the button';

    private const ANSWERS_A_FEW_TIMES_A_MINUTE = 'the same address, name and guards; one place may ask it ten times a minute';

    private const ASKED_BY_POST = 'it changes data, and a GET does that for whoever opens the link; the same address, name and guards are asked by POST with the token of the page';

    private const A_FILTER_NOBODY_READ = 'the page held five invented rows and read none of its filters; it filters by country, customer, payment method, period and two days '
        . 'now, under the names of the reports beside it. The ledger does not keep whether a bonus was fixed or a share, so that choice became the payment method';

    private const A_DRAFT_NOBODY_COULD_OPEN = 'a drawing with invented figures that no controller ever returned; the report itself is the page of Modules/TaxModule under the same menu';

    private const THE_MONITORING_IS_A_HOUSE_OF_ROOMS = 'no controller returned this page any more: the machine house (admin-views/monitoring) stands at its address, and its script read an answer the pulse has not given since';

    private const THE_OLD_SCRIPT_OF_THE_MONITORING_WENT = 'the box still stands in the page; kohl/js/monitoring.js, which no page loaded any more, was the only script that asked for it';

    private const A_SAMPLE_LEFT_IN_THE_HELP = 'the help of the page ended with a sample of the design kit, a "New Slider" of dummy Latin text and two demonstration pictures';

    private const A_PANEL_NOTHING_OPENED = 'a side panel "share product" with nine invented products lay in the page of the messages; no button opened it and no address took what it chose';

    private const THE_NUMBER_OF_THE_MARKET = 'MarketSupportTelephone reads the same setting and shows it, or the number written for the market being visited';

    private const A_RING_THAT_ALWAYS_SAID_87 = 'a script set the ring of the automatic translation to 87 % one second after the page opened; the ring follows the answers of the server now, by .translating-modal-success-bar';

    private const A_WINDOW_THAT_WAS_NEVER_WRITTEN = 'the switch that has to stay on opened #currency-modal, which no page held; that window stands there now and names the way to pay that needs this currency';

    private const ONE_LINE_FOR_EVERY_HOUSE_TO_SIGN_IN_WITH = 'Google, Facebook and Apple are drawn by one line, which names its field and its id after the house and says of each whether it is linked; TheWaysToSignInTest reads all three on the page';

    private const A_FIELD_WHOSE_NAME_IS_MADE_IN_A_LINE_FOR_EACH = 'the same field stands once for every phone, app or company, written by one line that puts its name together; ThePagesOfTheBackRoomKeepEveryFieldTest renders them and reads every name, and the slides of a window nothing opened went with it';

    private const A_BLOCK_NOBODY_COULD_SEE = 'three forms of the technicians that stood in a block hidden from every reader since the page was written; their addresses still answer, and none of them was ever offered by the panel';

    private const THE_WORDS_ARE_CHOSEN_IN_THE_PART = 'The question still stands there, now where the part takes its words, or as a value.';

    private const TWO_MORE_RIGHTS_ANSWER_HERE = 'the same address, name and guards; whoever holds the right to the commissions of people or to marketing finds what waits for them here as well';

    private const A_NUMBER_THE_SHOP_TYPED = 'the shop typed between which two numbers the page would say people are looking at a product; the number is counted now, or not said';

    private const A_BAR_THAT_NEVER_MOVED = 'The drawers of the file room had a bar for the way up that no script ever moved, the form is sent by the browser.';

    private const ONE_SWITCH_FOR_ALL_THE_SHEETS = 'custom.js opens the sheet of a language by the id of its tab; the second way did the same once more.';

    private const THE_SCRIPT_OF_THE_ROADS_ASKS_THE_FORM_ITSELF = 'the field still stands where it stood; the script of the moved addresses asks the form for it by its name (areas/system.js), so nothing looks the id or the mark up any more';

    private const THE_SCRIPT_OF_THE_CODES_STANDS_IN_ITS_AREA = 'the field or the box still stands in the page under this id; the script that shows only the fields its way needs and sends the trial is in resources/assets/lavkoo-panels/areas/campaigns.js now and finds it there by the same id';

    private const THE_WORDS_OF_A_PATTERN_ARE_COUNTED_BY_THE_FORM = 'the field is there under its name; the counting script finds it by the form it stands in (areas/system.js), not by an id';

    private const THE_SCRIPT_OF_THE_MANUAL_STANDS_IN_ITS_AREA = 'the script that stood in the page is in resources/assets/lavkoo-panels/areas/system.js now: it reads the fields of the console by their names, opens the languages of a sample (data-k-tongues) and copies with the copy button of the kit';

    private const THE_KEY_IS_SHOWN_ONLY_WHERE_IT_IS_A_HEADER = 'the condition still stands, narrower: what is copied is a line of a request, so a session or a secret that is agreed on elsewhere is told in words and not in a box of code';

    private const THE_FILTERS_OF_THE_ERRORS_ARE_WRITTEN_BY_A_LINE_FOR_EACH = 'the lists of severity, part and release and the hidden fields that carry the rest are written by one line for each of them, and the states stand over the list as links with ?status=; every field of the address is still kept from one choice to the next';

    private const A_VERSION_IS_CHOSEN_ON_ITS_OWN_LAMPS = 'the field of lamps of a version is the link that narrows the page to it, with the same ?version= and ?range= a list was sent with before';

    private const THE_ROOM_ASKS_IT_IN_OTHER_WORDS = 'the same state is still told apart and said; the condition is written once at the head of the page, as a match, or in the part that draws what is missing';

    private const THE_PULSE_IS_DRAWN_BY_THE_PAGE = 'the minutes of the window are drawn by the page itself as a line, where a script drew a chart into an empty box';

    private const HOW_MANY_BELLS_MAY_RING_IS_SAID_BESIDE_THE_BELLS = 'How many rules may ring stands on the page of the bells, which the page of the incidents leads to; there the count is said to be unread when it is';

    private const THE_STRIP_IS_CHOSEN_ON_ITS_THREADS = 'The kind of event is chosen by a press on its thread and how it was by a press on its light: links that carry the time and the other choice, as the form did; what each thread counts in the time stands beside its name';

    private const A_RING_SAYS_WHAT_IS_KEPT = 'A state this shop does not write is drawn as a ring of an unknown metal and its own word, in one expression instead of two branches';

    private const A_STATE_IS_NAMED_IN_ONE_EXPRESSION = 'Which word a kept state gets is decided in one expression at the head of the view instead of a branch at every place it stands; the line of the old drawing became the drawing of the page itself';

    private const ONLY_ANSWERED_POST = 'the address has always answered POST alone, and the form says so now, so it also works where its script does not send it';

    private const THE_CODE_OF_EVERY_RIDERS_ORDER = 'the code is shown under the same setting for a delivered order and now for a till order a rider carries too, whom the riders\' app asks for it';

    private const THE_MARK_OF_AN_ORDER = 'components/k/state.blade.php chooses the mark of the state, and one expression writes its word, for every state there is';

    private const A_PICTURE_FOR_EACH_KIND_OF_FILE = 'One sheet of paper carries the ending of the file itself, so there is no picture of its own for each kind any more.';

    private const A_CLASS_OF_THE_OLD_LOOK = 'a class of the old look that no script of the page reads';

    private const THE_WINDOW_DRAWS_THE_SWITCH_ITSELF = 'the window that asks before a switch is turned draws the switch, so no script reads the address of a picture, and the word on its button is the one it says by itself';

    private const THE_PLACE_OF_A_PICTURE = 'components/k/drop.blade.php carries the class the script of the pictures looks for';

    private const ONE_FILTER_OF_BOTH_BOOKS = 'partials/offcanvas/_ledger-filter.blade.php is the same form for the wallets and the points, and is told the address it asks';

    private const THE_BENCH_READS_IT = 'the part is still there under this name; what hides it and what writes in it is said on the part itself, for forms.js, and no script looks for the name any more';

    private const THE_STATES_ARE_LINKS = 'the four states stand beside each other as links to the same address with ?approved=, which a script sent from a select before; the search stays with them';

    private const THE_ANSWER_STANDS_ON_THE_CHEQUE = 'the same form with the same two fields stands on the page itself, beside the cheque, where a window had to be opened for it';

    private const WHO_IT_IS_FOR_IS_SAID_ONCE = 'the two answers (vendor, customer while auctions are offered) are gathered at the head of each paper and written as one line; with neither, the paper says it is offered to nobody';

    private const WORDS_OF_A_HANDLER_NOT_BOUND_HERE = 'the default is switched by the shared form (no-reload-form), which says the words the server answers; the handler that read these had no control of its class on the page';

    private const THE_CERTIFICATE_IS_A_PAPER = 'the file is chosen, dropped, looked at, exchanged and taken away on the paper itself (data-k-certificate in shops.js); the script that drew a thumbnail with English words beside it is not loaded any more, and the size is judged by the shared validation of the form';

    private const A_CLASS_NOBODY_READ = 'no script of this panel read it; what is wrong with a password is said under it (data-k-rules in shops.js)';

    private const LAID_DOWN_FROM_A_TEMPLATE = 'a new line is a copy of the same partial, kept in a <template> of the page; the words and the numbers a script once needed to write it are not asked for any more, and shops.js counts is_required[] anew';

    private const A_NAME_THE_LIST_NEVER_READ = 'neither a controller nor a script of these pages reads this name';

    private const THE_DRAWER_CLOSES_ITSELF = 'the panel these marks slid in and out was replaced by the drawer it stood in long ago; the drawer has its own way to close, and the crosses inside it did nothing';

    private const THE_REQUESTS_ARE_CHOSEN_BY_LINKS = 'the four states stand over the envelopes as links to the same page with ?status=, which keep the search and lead the file along; the address the list was asked from still answers';

    private const NO_SCRIPT_ASKS_FOR_THESE_WORDS = 'the words and the picture belonged to the script of an older picker with the id coba, which these pages no longer have; the picker they do have carries its words on itself';

    private const THE_PAPERS_LIE_ON_ONE_DESK = 'the papers of a person lie side by side on one desk and are all seen, so nothing slides';

    private const THE_KEY_SAYS_WHETHER_THEY_ARE_ALIKE = 'the key under the two passwords says at once which rule is still missing and whether they were written alike, so this line has nothing left to say';

    private const THE_ROLE_IS_READ_BY_ONE_SERVICE = 'what a role opens is read by DoorsOfTheRoles, which answers for a role that keeps nothing and for a key nobody knows; the page asks what it answered';

    private const THE_CHOICES_STAND_OPEN = 'the states and the two ways of the payment stand over the list as ticks that are all seen, in the same #status and #payment the script reads; there is no list to unfold and no leaf to turn';

    private const THE_KEY_SAYS_THE_RULES = 'the rules of the password stand under it all the time and turn as each is kept, so no hint has to be opened to read them';

    private const A_COPY_NOBODY_MADE = 'the page of a rider was written after the page of a product; no address asks it for a copy of a rider, and no controller read these names';

    private const THE_FILE_IS_ONE_PRESS = 'there is one kind of file, so its link stands in the head and no list has to be opened first';

    private const THE_SEARCH_IS_WRITTEN_IN_THE_PAGE = 'the page writes its own search, which asks the same address by GET for the same words and keeps what else was chosen';

    private const THE_CASH_IS_TAKEN_ON_ITS_OWN_PAGE = 'the window named no address and no button opened it; the cash a rider holds has a button that leads to the page where it is counted and taken';

    private const A_WINDOW_THAT_SENT_NOTHING = 'its form named no address and no button opened it; the window #take-cash stands there now and sends the counted sum where the page of the hand-over does';

    private const THE_SEARCH_OF_A_LIST = 'components/k/data-view.blade.php asks the same address by GET, and keeps the other filters with it';

    /** @var array<string, string> "page :: what is gone" => why, and what does its work now */
    private const THE_SCRIPT_OF_EVERY_PAGE = 'account-order-details.js, which every page of the shop loads, holds the same lines; written twice, the second copy stopped with an error';

    private const THE_PAGES_OF_A_LETTER = 'partials-design/footer.blade.php writes the four pages from one list and hides those not chosen, so choosing one again in the panel shows it at once';

    private const THE_LOGO_OF_A_LETTER = 'LetterBrand reads the same setting and sends the official mark where that logo is an SVG, which mail programs do not draw, or has no file';

    private const THE_GUARD_OF_THE_API = 'the address named a guard that answered every signed-in customer with a server error; it asks for the same sign-in through the guard the other addresses use';

    private const THE_LOGO_OF_A_PAPER = 'PaperLogo reads the same invoice settings for every printed document, and prints the official mark where the chosen logo has no file or no drawable one';

    private const THE_FOOT_OF_A_PAPER = 'components/paper/foot-table.blade.php prints the same address, telephone and e-mail at the foot of every page of every document';

    private const THE_LINES_OF_A_PAPER = 'the document hands the same facts and figures to components/paper, which writes them; the choice between them is made where they are handed over';

    private const STEPS_THAT_ARE_ALL_SEEN = 'the three steps to the file stand beside each other in the same window, so nothing has to be turned over to read them';

    private const THE_NAME_ITS_LIBRARY_READS = 'the control opens as before; the attribute now has the name the library of this panel listens for, data-bs-*, where the old name opened nothing';

    private const A_LANGUAGE_OPENED_BY_ITS_SCRIPT = 'the languages of the page are opened by its own script (action-for-lang-tab-offcanvas, lang-link); a second handler for the same press opened nothing';

    private const THE_ACCOUNT_OF_THE_REQUEST = 'VendorWithdrawMethodInfo::namedIn() asks the same question and also finds the account of a request that names its method';

    private const SPEAKS_THE_LANGUAGE_ASKED_FOR = 'the same guards, and the answer is written in the language that was asked for';

    private const THE_SALES_ARE_THE_STAGE = 'the sales are drawn by assets/lavkoo-panels/dashboard.js from admin/dashboard/sales, for the same periods and with the period before beside them; '
        . 'the shop of the platform and the vendors are chosen from the list beside the figure, and the same days stand in a table';

    private const WHAT_WAS_EARNED_PART_BY_PART = 'what the platform sold itself, its commission and all else it earned are read from admin/dashboard/earnings and drawn part by part up to the total, for the '
        . 'period of the page; the sales of the vendors stand in the chart of the sales';

    private const THE_PEOPLE_ARE_TOTALS = 'customers, stores and delivery men are figures of the strip of totals, each a link to its own list, where the drawing gave three shares that add up to nothing';

    private const THE_WORDS_OF_A_SCRIPT = 'a word for a script that is no longer loaded; the page hands its script every word in one list';

    private const ONE_CHOICE_OF_THE_PERIOD = 'the period is chosen once, at the head of the page, in a row that shows every period there is, and also between two days; the old address still answers and remembers it';

    private const THE_SEARCH_CARRIES_WHAT_WAS_ASKED = 'the search of the list surface sends along everything the page is narrowed to, these three among it, as often as they were asked for';

    private const THE_TWO_DAYS_STAND_OPEN = 'the two days of the filter stand open in the drawer, so no list has to be turned to "custom" before they are seen';

    private const THE_REVIEW_IS_READ_AND_ANSWERED_WHERE_IT_STANDS = 'the page prints the whole of a review, its photographs, its order and the answer of the shop, and the answer is written in a fold under it that posts to the same address, so no window repeats them';

    private const THE_WORDS_STAND_THERE_WHOLE = 'the whole text is shown, or opened in the drawer or fold beside it, so no script has to cut it and give it back';

    private const ONLY_AN_OLD_LOOK = 'a class of the old look of the same tab or line; the tabs are the languages of the panel now and scroll by themselves';

    private const THE_PHOTOGRAPHS_ARE_TURNED_BY_SHELF_JS = 'every photograph is there: on the page of a product areas/shelf.js turns them in the niche, in the gallery they lie side by side, and a press opens each large';

    private const THE_PHOTOGRAPHS_OF_A_SHOP_LIE_SIDE_BY_SIDE = 'every photograph is there: on the page of a shop\'s product areas/shop-goods.js changes the one in the arch, in its gallery they lie side by side, and a press opens each large';

    private const NO_SCRIPT_CUTS_THE_WORDS_ANY_MORE = 'the words of the product stand under this class as before; the script of the shop\'s product pages that cut them at so many lines is gone, and nothing else looked for the name';

    private const THE_LANGUAGES_ARE_OPENED_BY_THE_AREA = 'the name and the words of the product change together by data-k-tongue, read by areas/shop-goods.js; every language is there as before';

    private const THE_DAYS_ARE_ASKED_AS_DAYS = 'the first and the last day are two fields that stand open, under the same names, so there is no choice of a kind of period that hides and shows them';

    private const A_REPORT_ASKS_ITSELF = 'the form of a report names its own address, and every choice of it is asked for as soon as it is made: there is no button to press any more';

    private const A_LINE_IS_A_TEMPLATE = 'the script lays down a line of the page itself, kept in a template beside the form, so it carries no words and no classes of its own; the box "required" bears the place of its line';

    private const BOTH_ACCOUNTS_ARE_DRAWN_BY_ONE_FILE = 'the test account and the live one are drawn by partials/_account-keys, which names its fields after the account (test_api_key, live_api_key …) and says for both of them whether a key is saved and what the last connection test answered';

    private const ASKED_ONCE_BY_NAME = 'the same question stands once at the head of the list of payments (is in doubt, is stranded, may be applied again) and is asked by that name for the button and for its window';

    private const ASKED_OF_THE_STATUS_ITSELF = 'the same question, asked of the status itself instead of its word';

    private const THE_HELP_IS_READ_IN_ONE = 'the three slides of the help are four steps under one another in the same window, read without turning a page';

    private const THE_TWO_ADDRESSES_ARE_ONE_PART = 'both drawers are written by one part that is given their names; PanelOrderDisplayTest reads every one of them on the page';

    private const THE_ROAD_OF_THE_ORDER = 'where the order stands, and when it came to each place, is read by App\\Services\\Orders\\FileOfAnOrder and drawn as the road at the head of the page and as the story of the order';

    private const A_HOOK_OF_THE_TILL = 'a hook of the script of the till, which no page that shows this window loads; what the window refuses is said by order-edit.js';

    private const CHOSEN_FROM_WHAT_IS_SEEN = 'the answers stand on the page as words to press; the list behind them has its old name and values';

    private const A_PART_NOBODY_ASKED_FOR = 'no page and no controller named this part any more: the home page and the reports draw who sold, bought and delivered most themselves';

    private const A_PART_OF_THE_SELLER_CENTRE_NOBODY_USED = 'no page ever drew this part of the seller centre, also not before the redesign';

    private const A_DRAWING_WITHOUT_ITS_LIBRARY = 'the frame of the bought drawing library: every report draws its own lines now, so no page includes it';

    private const NO_SCRIPT_LOOKS_FOR_THIS_TABLE = 'only the script of a part nobody included looked for a table by this name; the list is searched, sorted and exported by its own page';

    private const THE_QUESTION_OF_A_SWITCH_DRAWS_ITSELF = 'the window draws the lamp that goes on or out and says on or off on its button by itself (components/k/turn-question.blade.php), so the page does not name the two words; the title and the message of the question stand where they stood';

    private const THE_NAME_THE_CONFIRM_WINDOW_READS = 'the word on the button of the window that asks once more: it now stands in data-on-confirm-text and data-off-confirm-text, the only names custom-modal-plugin.js reads, and before the button said OK whatever the page had written';

    private const THE_STEPS_STAND_UNDER_EACH_OTHER = 'the four slides of the way to set the mail server up stand under each other in one window, so nothing slides and nothing has to be turned';

    private const GOOGLE_IS_ASKED_ONLY_WITH_A_KEY = 'the map is tried only when it is on and has a key; without one Google was asked with an empty key and answered with an error window';

    private const ONE_DRAWING_FOR_EVERY_SIGN_IN_HOUSE = 'Google, Facebook and Apple are drawn by one file, social-login/_house, which posts to the same two addresses and opens the same windows by the name of the house';

    private const THE_CARD_SAYS_IT_ONCE = 'every card is drawn by one file, theme-sections/partials/product-card, which asks isSoldOut() for it and gives its stars a name a reader hears instead of a balloon of the old library';

    private const MOVED_BY_THE_SCRIPT_OF_ITS_AREA = 'the mark, or data-lk-count in its place, stands there still: it is read by resources/assets/lavkoo/areas/home.js and signature.js now, which this list does not look into, and no longer by a script in the page';

    private const THE_LETTERS_COME_WITH_THE_SHOP = 'the letters of the shop lie in public/assets/lavkoo/fonts; asking Google for others told it every visit and drew nothing';

    private const THE_ADDRESS_WAS_A_PICTURE_BEHIND_THE_WORDS = 'the address of a picture that was written into a style stands in an image of its own now, asked for when it is near; the ways to the products are where they were';

    private const THE_HOME_ASKS_IT_IN_OTHER_WORDS = 'the condition stands there still, written once in a variable or in the query beside it: the add-on of auctions, the state of a seller, the points of the shop, one banner or several, the recommended product';

    private const THE_SHELF_DRAWS_THE_CARD_OF_THE_THEME = 'the home of a shop without a theme draws its products with theme-sections/partials/product-card, which links by itself, says the discount and what is sold out, and writes money with the decimals of its market';

    private const NO_SCRIPT_ASKS_FOR_IT_ANY_MORE = 'it stands there still where it is of use; the scripts that looked for it, a second copy of the ones the pages load, are gone';

    private const THE_PANEL_SAYS_IT = 'the layout of the seller\'s panel holds this sentence for every page; the page held it a second time under the same id';

    private const ONE_BENCH_OF_THE_SHOP = 'no page included it: the add and the change of a shop\'s product are one form, vendor-views/product/making, and the kinds are drawn by admin-views/product/making/_matrix';

    private const ONE_FORM_MAKES_AND_CHANGES = 'the add and the change of a product are one form now, admin-views/product/making, which holds every field of the old part';

    private const THE_PICTURES_LIE_SIDE_BY_SIDE = 'the pictures of a product lie on one sheet and are all seen, so nothing slides';

    private const THE_BENCH_RUNS_THE_PICKER = 'the picker of what goes with a product is run by areas/making.js under its own marks; it asks the same address and sends the same field';

    private const THE_KINDS_OF_A_FILE_ARE_READ_ONCE = 'the kinds of a file are read into one list at the head of the part, an empty one where there are none, and everything asks that list';

    private const THE_PLATFORM_REMOVES_ITS_OWN_PICTURE = 'the form of the platform removes a picture through admin.products.delete-image; the address of the seller asks for a seller who is signed in';

    private const THE_FIELD_STANDS_BESIDE_THE_SWITCH = 'one line for every house that counts visits: its number stands beside its switch, so nothing has to be unfolded first';

    private const ONE_DRAWING_FOR_EVERY_HOUSE_THAT_COUNTS = 'the eight equal forms are drawn by one file, analytics/_tool, which posts to the same address and opens the same window by the name of the house';

    private const ONE_WORD_FOR_EVERY_WAY_TO_SIGN_IN = 'the two branches differed by a picture only; the words and the way out are the same for all';

    private const THE_PHONE_IS_CHOSEN_BY_A_WAY = 'Android and iOS are two pages side by side; the form carries which one is open, and the only kind of app there was needs no list';

    private const THE_PHOTOGRAPHS_OPEN_IN_ONE_GALLERY = 'components/k/gallery.blade.php shows the same pictures and films at full size, turned by its buttons, the arrow keys and a swipe, with the same way to keep each file';

    private const THE_CARD_A_SHOP_ANSWERS_ON = 'the card (_reply.blade.php) says what was answered and by whom, the story under it every answer before it, and the window of an answer how often it can still be given';

    private const THE_ROAD_OF_A_RETURN = 'where the return stands, and when it came to each place, is read by App\\Services\\Refund\\RoadOfRefunds and drawn as the road at the head of the page';

    private const ASKED_BEFORE_THE_PAGE = 'the page is only opened for a request that was found, so nothing on it has to ask again whether there is one';

    private const THE_OTHER_HALF_OF_THE_SAME_QUESTION = 'the page asks whether the product is still there, and does what it did when it is not';

    private const A_LINE_OF_THE_RECEIPT = 'the lines of the sum are gathered in one list at the head of the part, where the same question is asked in the same words';

    private const THE_CHOICE_IS_FOLLOWED_BY_THE_KIT = 'which logo is meant is followed by data-k-when of the kit, which shows and hides the same two parts';

    private const ONE_LINE_WRITTEN_ONCE = 'partials/supply/_order-line.blade.php writes the same field of every line, the first and the added ones, with the place of the line in its name';

    private const THE_DOOR_OF_A_SHOP = 'ShopsByTheirDoor says whether a shop closed itself or is on its holiday, for the list and for its file, and knows a holiday without an end';

    private const NO_SCRIPT_DRAWS_THIS_PAPER = 'the tax paper is taken home by its link as before; the marks and the reader of PDF files were loaded for a part the page never had';

    private const A_WINDOW_NOBODY_COULD_OPEN = 'a window of the panel of the vendor, copied here with an invented product; no button opened it, and it posted to an address an operator is turned away from';

    private const THE_FORM_OF_THE_BOOK = 'the form names its own address and is sent by its button, without a script that writes the address together';

    private const THE_OTHER_HALF_OF_THE_SAME_CLEARANCE = 'the page asks once whether there is a clearance and what kind it is; every figure carries its own percent or its own currency beside it';

    private const A_FILTER_NOTHING_OPENED = 'a drawer of the list of products lay in the page of the orders; no button opened it, and nothing it asked for was read by a controller';

    private const A_CATEGORY_IS_MADE_ABOVE_THE_LIST = 'a new category is made in the form that unfolds at the head of its own list, with the same fields and the same address; the drawer had been drawn for all three heights at once and asked which one it was';

    private const A_CATEGORY_IS_CHANGED_ON_ITS_OWN_PAGE = 'the pencil opens the page of the category, which now asks for everything the drawer asked for; the list had carried one drawer for every category it showed';

    private const ONE_WINDOW_DELETES_A_CATEGORY = 'one window (data-k-leaving) says what leaves and how many products move where, and sends to the same address what the old messages and their hooks sent';

    private const THE_NAME_COMES_FROM_THE_SWITCH = 'the switch is written once for the home page and for its auctions, so its name stands in a variable: auction_home_status is still sent, to the same address and under the same condition';

    private const A_BRAND_IS_MADE_AND_CHANGED_ON_ITS_OWN_PAGE = 'a brand is added and changed on brand/add-new and brand/edit with every field the drawers of the list held; the list opens those pages';

    private const ONE_WINDOW_DELETES_A_BRAND = 'brand/partials/_leaving.blade.php is one window for every brand: it says how many products move, lets another brand be picked among all of them and posts to the same address';

    private const ONE_DRAWER_READS_A_BRAND = 'one drawer is filled with the brand that was pressed (brand/partials/_about.blade.php) and holds what the drawer of each brand held, with the ways to change and delete it';

    private const THE_SEARCH_STANDS_IN_THE_HEAD_OF_THE_LIST = 'the search asks the same address by GET under the same name (searchValue); nothing else narrows this list, so nothing else is carried';

    private const THE_LANGUAGES_STAND_BESIDE_EACH_OTHER = 'the name of an attribute is written in every language beside each other (attribute/partials/_names.blade.php), so no tab hides one; the same fields go to the same address';

    private const ONE_WINDOW_DELETES_AN_ATTRIBUTE = 'one window names the attribute and the products it is chosen on, and posts its id to the same address';

    private const THE_LIST_STANDS_OPEN = 'the products that can come in stand open on the page, with their search over them, so no button has to open a list first';

    private const THE_SHOPS_STAND_IN_A_LINE = 'the shops were chosen in a list whose own field nothing read; they stand in a line now that is put in order by hand, and `vendor_priorities_id[]` sends it as before';

    private const THE_NUMBER_THAT_WAS_ALWAYS_ONE = 'the row of every chosen product said the number 1, which nothing read; the field that is sent carries the number of the product';

    private const A_CHOICE_IS_A_LINK = 'the payment methods stand on the page as links to the same address, each with its count, so there is no form and no script left to ask by';

    private const THE_ANSWER_IS_ONE_PART = 'components/k/answer.blade.php is the same form for every conversation: it sends the words, the pictures and the files to the same address, shows them before they go, and areas/talk.js says how far they are';

    private const A_CHOICE_OF_THE_QUEUE_IS_A_LINK = 'the state and the priority stand at the head of the list as links to the same address, each with its count, so there is no list to open and no script to ask by';

    private const THE_PEOPLE_ARE_READ_BY_TALK_JS = 'areas/talk.js finds the people of the list, their unread messages and the address of a conversation on the list itself (data-k-people, data-user-id), so none of the hooks of the old script is looked for';

    private const ASKED_ONCE_AT_THE_HEAD = 'the page asks once, at its head, whose messages it shows, and every part of it reads that answer';

    private const THE_LETTERS_ARE_CHOSEN_BY_LINKS = 'answered or not stands over the letters as links with counts, which keep what was searched for; two switches and a script that forgot the search asked the same before, and the address they asked still answers';

    private const THE_SALE_IS_READ_ON_ITS_RECEIPT = 'the page asks once, at its head, how the sale stands and which word and colour that has; the money, what was paid and the change are read on the receipt that lies on the counter, and the rider is chosen in the window every order chooses one in';

    private const THE_MAP_NOBODY_OPENED = 'no button of the page opened this window and nothing drew the map in it';

    private const ONE_RECEIPT_AT_EVERY_COUNTER = 'the till of a shop prints the receipt of the platform\'s till, which asks the same in its own words: the choice of a product, the tax, and the money of a sale at the counter';

    private const THE_INVOICE_ASKS_AT_ITS_HEAD = 'the paper asks the same once at its head, or in x-paper.party and x-paper.issuer, and prints every line it printed; .main-content was a width for the old sheet';

    private const THE_COUNTER_ASKS_ONCE = 'the part is drawn once, at the head of its template or by a part of the design system, and the same question is answered there: which goods, which kind, which price, whose book; the mark itself was read by no script';

    private const THE_WINDOW_NOBODY_OPENED = 'no button of the till opened this window; a new customer is written in the drawer, which the button of the page opens, and the receipt of a sale is shown and printed in the other one, both with every field and key they had';

    private const ONLY_THIS_RECEIPT_IS_EMPTIED = 'the button asked and emptied in one press, every held sale with it; now it asks, and empties the receipt that lies on the counter';

    private const A_CITY_IS_FOUND_AND_CHOSEN = 'a city or a product is found by its name in components/k/pick.blade.php and chosen from the list; areas/supply.js reads the same addresses, puts the number into the same field and lets a pair be sent when both are chosen, so no hook of the old script is looked for';

    private const THE_FOUR_PLACES_STAND_OPEN = 'the page has four places and the server takes each once; all four stand in the form with their name, so no button has to add one';

    private const THE_NEXT_STEP_OF_A_CAMPAIGN = 'CampaignCalendar::stateOf() says which of five states a campaign is in, and _campaign.blade.php offers every status the rules allow';

    private const A_CARD_IS_WRITTEN_WHERE_IT_STANDS = 'a new card is a copy of a <template> of the page and is written in the row it will stand in (areas/pages.js); it sends the same three fields, and its picture is dropped on components/k/drop';

    private const THE_PROMISES_THEMSELVES_ARE_DRAWN = 'the page draws the four promises as customers see them, with the words and the count in place, where a drawer showed one fixed picture of another shop';

    private const A_QUESTION_IS_CHANGED_WHERE_IT_STANDS = 'the question opens on the page and is changed there, by partials/_question and _words, with the same fields to the same address; one window for each asks before it leaves';

    private const A_MARK_OPENS_ITS_OWN_FORM = 'a mark at the foot of the shop opens the form of its link under it (social-media/partials/_link), with the same fields to the same addresses and the same window before it is deleted';

    private const A_PAGE_NOT_SHOWN_SAYS_SO = 'a page customers do not see says so in words and has no link to look at it, where a grey eye led to "#"';

    private const THE_WORDS_OF_A_PART_ARE_WRITTEN_ONCE = 'vendor-registration-setting/partial/_words.blade.php writes the heading and the lines of every part of the page that invites shops, under the same names; ThePagesOfTheShopKeepWhatWasWrittenTest reads the names on it';

    private const BOTH_STORES_ARE_ONE_LINE = 'Google Play and the App Store are drawn by one line of the page, which puts the name of the house into download_…_app and download_…_app_status';

    private const THE_PAGE_IN_SMALL = 'the five parts are links of the page drawn in small (partial/inline-menu.blade.php) and are all seen, so there is no row of tabs to be pushed';

    private const NO_SCRIPT_READ_THESE_COUNTS = 'no script of the panel read these words and counts, and one of them was how many customers the whole platform has, which is nobody\'s business in a shop';

    private const THE_EARNINGS_ARE_ONE_DRAWING = 'areas/shop-day.js draws one currency at a time from data-k-earned, which carries the same income and commission, their words and the names of the days in the reader\'s language';

    private const A_THING_ONE_CAN_HOLD_IS_NOT_SAID_BY_A_LORRY = 'a lorry said of nearly every product that it is a thing one can hold; a digital product is named in words under the buttons and among its kinds';

    private const ASKED_ONCE_BY_THE_PART_OF_THE_PAGE_AND_THE_BAR = 'the page, the bar at its foot and the window over a list draw their kinds and buttons with the same parts (_kinds, _take), which ask this of the product they are given';

    /** The question is asked once for all rows, before the reasons are read in one query: App\Services\Catalog\WhyItCameBack. */
    private const THE_REASONS_ARE_READ_TOGETHER = 'the reasons of a list are read together by WhyItCameBack, which asks for the table itself';

    private const THE_ROAD_OF_AN_ORDER = 'OrderOnItsRoad reads the stations, their times and what ended the way from the same history; orders/_state writes the state with its mark and orders/_road draws it';

    private const THE_SHARED_PRICE_KNOWS_BOTH = 'getProductPriceByType(type: \'discount\') writes a percentage as a percentage and an amount as money, for a running clearance as well, and the small cards of a shop ask it like every other card';
    private const WHAT_IT_WAS_BOUGHT_FOR = 'beside a bought piece stood what the product is reduced by today; the file of an order says the price and the discount it was bought at (orders/_things, _piece, _back)';

    private const ASKED_BY_ONE_FORM_FOR_A_GUEST = 'order/_ask is the one form with the same two fields and the same name on its button; what was wrong is written beside it and not in a box one closes, and the road opens #order-details by its first button';

    private const THE_FILE_OF_AN_ORDER_ASKS_ONCE = 'asked once at the head of the part that draws it (orders/_open, _receipt, _transfer, seller-info), in the same words or as two halves of one question';

    private const THE_ARTICLE_STANDS_ON_ONE_SHEET = 'the article is written on one sheet that three pages share (partials/_sheet, _seo-section, _proof); the control stands there or in the window that asks first';

    private const THE_SERVER_SAYS_IT_IN_ONE_PART = 'the note and the way to repair it are asked for together and drawn by x-mon.server-says';

    private const THE_COUPON_GOES_WITHOUT_A_NEW_PAGE = 'a coupon is taken out by a button (data-lk-uncoupon) that calls the same address and draws the sums anew, where a link loaded the whole page';

    private const THE_BASKET_SAYS_IT_IN_THE_PAGE = 'why something cannot be ordered yet is written in the basket itself, where it stood in a small window over a sign';

    private const THE_BASKET_IS_ONE_LIST = 'the basket was written twice, as a table and for a phone; one list serves both and asks each question once, with every part of it';

    private const THE_VAN_IS_ONE_DRAWING = 'how far a basket is from free delivery is drawn by partials/_way-to-free-delivery for the drawer and the page, which asks the same of $status';

    private const THE_LABELS_STAND_OPEN = 'the saved addresses are labels that lie on the page and are pressed; they stood behind a button that opened a list';

    private const SHIPPING_JS_HOLDS_THE_ACCOUNT = 'the tick and the two fields of an account from the order are held by shipping.js, where a script written into the page held them';

    private const WHAT_A_WAY_TO_PAY_NEEDS_UNFOLDS_UNDER_IT = 'the wallet and the payment by hand are forms under their own plate and are sent by the button of the page, where each opened a window over it';

    private const THE_REST_IS_PAID_IN_ONE_FILE = 'the ways to pay the rest of an order are drawn by one file for a looked-up order and for the customer\'s own (order/partials/_choose-payment-method-modal), which is told what is switched on; the field for the change has an id for each order, so that a button unfolds its own; a wallet that is too small says so in words instead of a hint that needs a pointer';

    private const THE_ORDER_IS_PLACED_IN_ONE_FILE = 'the number of a placed order is copied by the shop\'s one copy button, and the window that says it closes by data-dismiss like every other; the same file says it to a guest, to a customer and as a page';

    private const EVERY_WAY_TO_PAY_ASKS_FOR_ITSELF = 'each way to pay asks for itself whether it is offered, with the same question; what asked for several at once only drew a heading or a frame around them';

    private const ASKED_TOGETHER_WITH_THE_COUPON = 'who is signed in is asked in one breath with whether a coupon was taken: the field stands for the one, the torn-in ticket for the other';

    private const THE_WAY_OF_THE_SHOP_READ_FOUR_SETTINGS_FOR_NOTHING = 'the way between the pages of the shop read four settings and asked nothing of them; other-setup, which asks them, still reads them';

    private const THE_SHOP_SAYS_IT_IN_WORDS = 'what a little i told when it was pointed at stands in words on the page, where a thumb can read it too';

    private const THE_DAY_IS_A_DAY_FIELD_OF_THE_PANEL = 'the last day of the tax paper is a date field, which forms.js writes in the language of the reader; the picker of the old template and its picture went with it';

    private const THE_CARD_CARRIES_ITS_KEYS = 'the menu of three dots is gone: what can be done with a card stands under it as buttons; the drawers and the fields of a card are in shop/partials/_payment-information-modals and shop/dynamic-payment-information';

    private const THE_LINE_ABOUT_DECORATION_SPOKE_OF_ANOTHER_PAGE = 'a sentence about decorating the shop and adding a product stood over the payment cards by mistake; the menu leads to the new product';

    private const THE_REQUESTS_SAY_NO_FIGURE_OF_ONE_PAGE = 'the figure beside the chosen state counted the rows of the page that was open and not the requests of that state; the hints are drawn by the panel\'s own data-k-tip';

    private const THE_CARD_OF_THE_BANK_SAYS_IT_ALOUD = 'What the bubble beside the title said stands under the card, the way to change it is a button with words, and the label of the bank and of the branch each name their own field (both were called name).';

    private const MY_CARD_FOLLOWS_WHAT_IS_WRITTEN = 'The picture is laid down in the shared field, which shows it on the card at once; what the bubbles said stands under the fields; the rules of the password are the teeth of its key, which says itself what is missing.';

    private const THE_FOUR_PLACES_OF_THE_CENTRE_ALWAYS_HAVE_AN_ADDRESS = 'The four pages the windows lead to are routes of this repository itself; whether a paper is missing decides at the head of the page if the window is lit, and the state of the last payout is written in words there.';

    private const THE_NEW_PASSWORD_IS_SENT_ONCE = 'The button sent the form and a script sent it a second time; the second found the key already used and said so after the password was changed. The form goes out once.';

    private const A_REQUEST_ASKS_ONLY_WHETHER_THERE_IS_ANY = 'the goods of the flash sale are no longer fetched for every page: whether there are any is asked by has_flash_deal_products, and the same link stands under the same question';

    private const EACH_CATEGORY_IS_A_BOUGH = 'marketplace/partials/_bough draws each category with its rules, and what it asks of a product is ticked by name instead of written with commas';

    private const WHAT_A_RULE_IS_FOR_IS_FOUND_BY_ITS_NAME = 'the product, the shop and the category are found by name; marketplace/partials/_what-a-rule-is-for draws the field with the name the page gives it, and the number is sent as before';

    private const GONE_ON_PURPOSE = [
        'resources/views/admin-views/business-settings/product-settings.blade.php :: field product_live_viewers_max' => self::A_NUMBER_THE_SHOP_TYPED,
        'resources/views/admin-views/business-settings/product-settings.blade.php :: field product_live_viewers_min' => self::A_NUMBER_THE_SHOP_TYPED,
        'resources/views/admin-views/business-settings/product-settings.blade.php :: setting product_live_viewers_max' => self::A_NUMBER_THE_SHOP_TYPED,
        'resources/views/admin-views/business-settings/product-settings.blade.php :: setting product_live_viewers_min' => self::A_NUMBER_THE_SHOP_TYPED,
        'resources/themes/default/auction/layouts/auction-app.blade.php :: when $web_config[\'flash_deals\'] && count($web_config[\'flash_deals_products\']) > 0' => self::A_REQUEST_ASKS_ONLY_WHETHER_THERE_IS_ANY,
        'resources/themes/default/layouts/front-end/app.blade.php :: when $web_config[\'flash_deals\'] && count($web_config[\'flash_deals_products\']) > 0' => self::A_REQUEST_ASKS_ONLY_WHETHER_THERE_IS_ANY,
        'resources/views/admin-views/marketplace/category-governance.blade.php :: field required_attributes' => self::EACH_CATEGORY_IS_A_BOUGH,
        'resources/views/admin-views/marketplace/commission-rules.blade.php :: field preview_category_id' => self::WHAT_A_RULE_IS_FOR_IS_FOUND_BY_ITS_NAME,
        'resources/views/admin-views/marketplace/commission-rules.blade.php :: field preview_product_id' => self::WHAT_A_RULE_IS_FOR_IS_FOUND_BY_ITS_NAME,
        'resources/views/admin-views/marketplace/commission-rules.blade.php :: field preview_seller_id' => self::WHAT_A_RULE_IS_FOR_IS_FOUND_BY_ITS_NAME,
        'resources/views/admin-views/marketplace/commission-rules.blade.php :: field scope_id' => self::WHAT_A_RULE_IS_FOR_IS_FOUND_BY_ITS_NAME,
        'resources/views/file-exports/order-export.blade.php :: when $data[\'date_type\'] == \'custom_date\'' => 'the days stand at the head of the sheet for a span one chose oneself, as before; the facts at the top of the page ask it with ===',
        'resources/views/file-exports/order-export.blade.php :: when $data[\'order_status\'] != \'all\'' => 'the one status a sheet was asked for stands at its head, as before; the facts at the top of the page ask it the other way round',
        'resources/views/admin-views/monitoring/index.blade.php :: #monitoring-root' => self::THE_OLD_SCRIPT_OF_THE_MONITORING_WENT,
        'resources/views/admin-views/monitoring/index.blade.php :: .mon-rail' => self::THE_OLD_SCRIPT_OF_THE_MONITORING_WENT,
        'resources/views/admin-views/monitoring/sections/integrations.blade.php :: form GET the page itself' => self::A_STATE_IS_NAMED_IN_ONE_EXPRESSION,
        'resources/views/admin-views/monitoring/sections/integrations.blade.php :: when $dependency[\'enabled\'] === false' => self::A_STATE_IS_NAMED_IN_ONE_EXPRESSION,
        'resources/views/admin-views/monitoring/sections/integrations.blade.php :: when $dependency[\'enabled\'] === true' => self::A_STATE_IS_NAMED_IN_ONE_EXPRESSION,
        'resources/views/admin-views/monitoring/sections/integrations.blade.php :: when $dependency[\'enabled_detail\']' => self::A_STATE_IS_NAMED_IN_ONE_EXPRESSION,
        'resources/views/admin-views/monitoring/sections/integrations.blade.php :: when $dependency[\'enabled_source\']' => self::A_STATE_IS_NAMED_IN_ONE_EXPRESSION,
        'resources/views/admin-views/monitoring/sections/inventory.blade.php :: form GET the page itself' => self::A_STATE_IS_NAMED_IN_ONE_EXPRESSION,
        'resources/views/admin-views/monitoring/sections/inventory.blade.php :: when $type[\'known\']' => self::A_STATE_IS_NAMED_IN_ONE_EXPRESSION,
        'resources/views/admin-views/monitoring/sections/orders.blade.php :: form GET the page itself' => self::A_STATE_IS_NAMED_IN_ONE_EXPRESSION,
        'resources/views/admin-views/monitoring/sections/payments.blade.php :: when !empty($gateways[\'test_active\'])' => self::A_STATE_IS_NAMED_IN_ONE_EXPRESSION,
        'resources/views/vendor-views/auth/forgot-password/reset-password-view.blade.php :: .forget-password-form' => self::THE_NEW_PASSWORD_IS_SENT_ONCE,
        'resources/views/admin-views/monitoring/sections/security.blade.php :: when !empty($coverage[\'modules\'])' => self::A_STATE_IS_NAMED_IN_ONE_EXPRESSION,
        'resources/views/admin-views/monitoring/sections/security.blade.php :: when $row[\'actor_type\']' => self::A_STATE_IS_NAMED_IN_ONE_EXPRESSION,
        'resources/views/admin-views/monitoring/sections/security.blade.php :: when $row[\'module\']' => self::A_STATE_IS_NAMED_IN_ONE_EXPRESSION,
        'resources/views/admin-views/monitoring/sections/security.blade.php :: when $row[\'status\'] !== null' => self::A_STATE_IS_NAMED_IN_ONE_EXPRESSION,
        'resources/views/admin-views/monitoring/sections/security.blade.php :: when $type[\'share_pct\'] !== null' => self::A_STATE_IS_NAMED_IN_ONE_EXPRESSION,
        'resources/views/admin-views/monitoring/sections/security.blade.php :: when ($status[\'share_pct\'] ?? 0) > 0' => self::A_STATE_IS_NAMED_IN_ONE_EXPRESSION,
        'resources/views/admin-views/monitoring/sections/synthetics.blade.php :: data-mon-chart' => self::A_STATE_IS_NAMED_IN_ONE_EXPRESSION,
        'resources/views/admin-views/monitoring/sections/synthetics.blade.php :: when $journey[\'expect_status\']' => self::A_STATE_IS_NAMED_IN_ONE_EXPRESSION,
        'resources/views/admin-views/monitoring/sections/synthetics.blade.php :: when $journey[\'last_status\']' => self::A_STATE_IS_NAMED_IN_ONE_EXPRESSION,
        'resources/views/admin-views/monitoring/sections/backups.blade.php :: data-mon-chart' => self::A_STATE_IS_NAMED_IN_ONE_EXPRESSION,
        'resources/views/admin-views/monitoring/sections/backups.blade.php :: when $backup[\'status_known\']' => self::A_STATE_IS_NAMED_IN_ONE_EXPRESSION,
        'resources/views/admin-views/monitoring/sections/backups.blade.php :: when $check[\'status_known\']' => self::A_STATE_IS_NAMED_IN_ONE_EXPRESSION,
        'resources/views/admin-views/monitoring/sections/backups.blade.php :: when $freshness[\'newest\'][\'status_known\']' => self::A_STATE_IS_NAMED_IN_ONE_EXPRESSION,
        'resources/views/admin-views/monitoring/sections/backups.blade.php :: when in_array($status, [\'ok\', \'degraded\', \'failing\', \'unknown\', \'not_configured\', \'not_supported\'], true)' => self::A_STATE_IS_NAMED_IN_ONE_EXPRESSION,
        'resources/views/vendor-views/marketplace/seller-center.blade.php :: when $f[\'recent_payout_status\']' => self::THE_FOUR_PLACES_OF_THE_CENTRE_ALWAYS_HAVE_AN_ADDRESS,
        'resources/views/vendor-views/marketplace/seller-center.blade.php :: when $v[\'required_for_payout\'] && !in_array($v[\'status\'], [\'verified\', \'not_required\'])' => self::THE_FOUR_PLACES_OF_THE_CENTRE_ALWAYS_HAVE_AN_ADDRESS,
        'resources/views/vendor-views/marketplace/seller-center.blade.php :: when Route::has(\'vendor.business-settings.payouts.index\')' => self::THE_FOUR_PLACES_OF_THE_CENTRE_ALWAYS_HAVE_AN_ADDRESS,
        'resources/views/vendor-views/marketplace/seller-center.blade.php :: when Route::has(\'vendor.business-settings.seller-scorecard.index\')' => self::THE_FOUR_PLACES_OF_THE_CENTRE_ALWAYS_HAVE_AN_ADDRESS,
        'resources/views/vendor-views/marketplace/seller-center.blade.php :: when Route::has(\'vendor.business-settings.seller-verification.index\')' => self::THE_FOUR_PLACES_OF_THE_CENTRE_ALWAYS_HAVE_AN_ADDRESS,
        'resources/views/vendor-views/profile/update-view.blade.php :: #general-div' => self::MY_CARD_FOLLOWS_WHAT_IS_WRITTEN,
        'resources/views/vendor-views/profile/update-view.blade.php :: #viewer' => self::MY_CARD_FOLLOWS_WHAT_IS_WRITTEN,
        'resources/views/vendor-views/profile/update-view.blade.php :: .confirm-password-error' => self::MY_CARD_FOLLOWS_WHAT_IS_WRITTEN,
        'resources/views/vendor-views/profile/update-view.blade.php :: .image-input' => self::MY_CARD_FOLLOWS_WHAT_IS_WRITTEN,
        'resources/views/vendor-views/profile/update-view.blade.php :: .password-error' => self::MY_CARD_FOLLOWS_WHAT_IS_WRITTEN,
        'resources/views/vendor-views/profile/update-view.blade.php :: data-image-id' => self::MY_CARD_FOLLOWS_WHAT_IS_WRITTEN,
        'resources/views/vendor-views/profile/update-view.blade.php :: data-placement' => self::MY_CARD_FOLLOWS_WHAT_IS_WRITTEN,
        'resources/views/vendor-views/profile/update-view.blade.php :: data-toggle' => self::MY_CARD_FOLLOWS_WHAT_IS_WRITTEN,
        'resources/views/vendor-views/profile/index.blade.php :: .edit-btn' => self::THE_CARD_OF_THE_BANK_SAYS_IT_ALOUD,
        'resources/views/vendor-views/profile/index.blade.php :: data-placement' => self::THE_CARD_OF_THE_BANK_SAYS_IT_ALOUD,
        'resources/views/vendor-views/profile/index.blade.php :: data-title' => self::THE_CARD_OF_THE_BANK_SAYS_IT_ALOUD,
        'resources/views/vendor-views/profile/index.blade.php :: data-toggle' => self::THE_CARD_OF_THE_BANK_SAYS_IT_ALOUD,
        'resources/views/vendor-views/profile/bank-info-update-view.blade.php :: #name' => self::THE_CARD_OF_THE_BANK_SAYS_IT_ALOUD,
        'resources/views/admin-views/monitoring/sections/deployments.blade.php :: when $release[\'status_known\']' => self::A_RING_SAYS_WHAT_IS_KEPT,
        'resources/views/admin-views/monitoring/sections/timeline.blade.php :: field range' => self::THE_STRIP_IS_CHOSEN_ON_ITS_THREADS,
        'resources/views/admin-views/monitoring/sections/timeline.blade.php :: field type' => self::THE_STRIP_IS_CHOSEN_ON_ITS_THREADS,
        'resources/views/admin-views/monitoring/sections/timeline.blade.php :: form GET the page itself' => self::THE_STRIP_IS_CHOSEN_ON_ITS_THREADS,
        'resources/views/admin-views/monitoring/sections/timeline.blade.php :: when !empty($legend[\'foreign_types\'])' => self::THE_STRIP_IS_CHOSEN_ON_ITS_THREADS,
        'resources/views/admin-views/monitoring/sections/timeline.blade.php :: when $filters[\'type\']' => self::THE_STRIP_IS_CHOSEN_ON_ITS_THREADS,
        'resources/views/admin-views/monitoring/sections/timeline.blade.php :: when $type[\'in_window_known\']' => self::THE_STRIP_IS_CHOSEN_ON_ITS_THREADS,
        'resources/views/admin-views/monitoring/sections/timeline.blade.php :: when $type[\'produced\']' => self::THE_STRIP_IS_CHOSEN_ON_ITS_THREADS,
        'resources/views/admin-views/monitoring/sections/timeline.blade.php :: when $type[\'remedy\']' => self::THE_STRIP_IS_CHOSEN_ON_ITS_THREADS,
        'resources/views/admin-views/monitoring/sections/timeline.blade.php :: when $type[\'selected\']' => self::THE_STRIP_IS_CHOSEN_ON_ITS_THREADS,
        'resources/views/admin-views/monitoring/sections/incidents.blade.php :: when $detector[\'rules_enabled\'] === null' => self::HOW_MANY_BELLS_MAY_RING_IS_SAID_BESIDE_THE_BELLS,
        'resources/themes/default/web-views/maintenance-mode.blade.php :: .title' => 'the words of the closed shop are the heading of the page that stands alone (x-lk.lone)',
        'resources/themes/default/web-views/seller-view/auth/register.blade.php :: .confirm-password-error' => 'what is wrong is said beside the field by areas/forms.js',
        'resources/themes/default/web-views/seller-view/auth/register.blade.php :: .doc-upload-wrapper' => 'the certificate is one line that names the file chosen and takes it away again (areas/join.js), without the two libraries that drew its first page',
        'resources/themes/default/web-views/seller-view/auth/register.blade.php :: .document-file-assets' => 'the certificate is one line that names the file chosen and takes it away again (areas/join.js), without the two libraries that drew its first page',
        'resources/themes/default/web-views/seller-view/auth/register.blade.php :: .document-upload-container' => 'the certificate is one line that names the file chosen and takes it away again (areas/join.js), without the two libraries that drew its first page',
        'resources/themes/default/web-views/seller-view/auth/register.blade.php :: .document-upload-wrapper' => 'the certificate is one line that names the file chosen and takes it away again (areas/join.js), without the two libraries that drew its first page',
        'resources/themes/default/web-views/seller-view/auth/register.blade.php :: .icon-absolute-on-right' => 'the date is the date field of the browser, which a phone shows as its own calendar',
        'resources/themes/default/web-views/seller-view/auth/register.blade.php :: .js-daterangepicker_single-date-with-placeholder' => 'the date is the date field of the browser, which a phone shows as its own calendar',
        'resources/themes/default/web-views/seller-view/auth/register.blade.php :: .password-error' => 'what is wrong is said beside the field by areas/forms.js',
        'resources/themes/default/web-views/seller-view/auth/register.blade.php :: .text' => 'the heading of the form needs no class for a script',
        'resources/themes/default/web-views/seller-view/auth/register.blade.php :: data-blank-thumbnail' => 'the certificate is one line that names the file chosen and takes it away again (areas/join.js), without the two libraries that drew its first page',
        'resources/themes/default/web-views/seller-view/auth/register.blade.php :: data-dismiss' => 'the end of the request is a part of the page that stays and says where the answer goes, not a window that left after two seconds',
        'resources/themes/default/web-views/seller-view/auth/register.blade.php :: data-document-icon' => 'the certificate is one line that names the file chosen and takes it away again (areas/join.js), without the two libraries that drew its first page',
        'resources/themes/default/web-views/seller-view/auth/register.blade.php :: data-picture-icon' => 'the certificate is one line that names the file chosen and takes it away again (areas/join.js), without the two libraries that drew its first page',
        'resources/themes/default/web-views/seller-view/auth/register.blade.php :: field banner' => 'the three pictures are drawn by one loop that writes their names, required now as the shop asks for them',
        'resources/themes/default/web-views/seller-view/auth/register.blade.php :: field image' => 'the three pictures are drawn by one loop that writes their names, required now as the shop asks for them',
        'resources/themes/default/web-views/seller-view/auth/register.blade.php :: field logo' => 'the three pictures are drawn by one loop that writes their names, required now as the shop asks for them',
        'resources/themes/default/web-views/seller-view/auth/register.blade.php :: file banner' => 'the three pictures are drawn by one loop that writes their names, required now as the shop asks for them',
        'resources/themes/default/web-views/seller-view/auth/register.blade.php :: file image' => 'the three pictures are drawn by one loop that writes their names, required now as the shop asks for them',
        'resources/themes/default/web-views/seller-view/auth/register.blade.php :: file logo' => 'the three pictures are drawn by one loop that writes their names, required now as the shop asks for them',
        'resources/themes/default/web-views/seller-view/auth/register.blade.php :: when $helpTopicStatus' => 'the questions are shown as before and only when there are any',
        'Modules/Blog/resources/views/index.blade.php :: the whole page' => 'the page the add-on was generated with; no address ever showed it',
        'Modules/Blog/resources/views/layouts/master.blade.php :: the whole page' => 'the page the add-on was generated with; no address ever showed it',
        'resources/themes/default/web-views/blogs/details.blade.php :: .close-icon' => 'the contents open and close by themselves (details)',
        'resources/themes/default/web-views/blogs/details.blade.php :: data-route' => 'the title of a story is its link and covers the whole of it, with no script',
        'resources/themes/default/web-views/blogs/details.blade.php :: route app.blog.details' => 'the addresses are named by FrontendBlogService::platformViewData, for the website and for the app, and written with those names',
        'resources/themes/default/web-views/blogs/details.blade.php :: route app.blog.index' => 'the addresses are named by FrontendBlogService::platformViewData, for the website and for the app, and written with those names',
        'resources/themes/default/web-views/blogs/details.blade.php :: route app.blog.popular-blog' => 'the addresses are named by FrontendBlogService::platformViewData, for the website and for the app, and written with those names',
        'resources/themes/default/web-views/blogs/details.blade.php :: route frontend.blog.index' => 'the addresses are named by FrontendBlogService::platformViewData, for the website and for the app, and written with those names',
        'resources/themes/default/web-views/blogs/details.blade.php :: route frontend.blog.popular-blog' => 'the addresses are named by FrontendBlogService::platformViewData, for the website and for the app, and written with those names',
        'resources/themes/default/web-views/blogs/details.blade.php :: when isset($blogPlatform) && $blogPlatform == \'web\' && ($appTitleData && $downloadAppStatus)' => 'the card of the app asks the same of the settings itself (partials/_download-app-card)',
        'resources/themes/default/web-views/blogs/index-popular.blade.php :: data-route' => 'the title of a story is its link and covers the whole of it, with no script',
        'resources/themes/default/web-views/blogs/index-popular.blade.php :: form GET {{ isset($blogPlatform) && $blogPlatform == \'app\' ? route(\'app.blog.popular-blog\', [\'locale\' => request(\'locale\'), \'theme\' => request(\'them…' => 'the addresses are named by FrontendBlogService::platformViewData, for the website and for the app, and written with those names',
        'resources/themes/default/web-views/blogs/index-popular.blade.php :: route app.blog.details' => 'the addresses are named by FrontendBlogService::platformViewData, for the website and for the app, and written with those names',
        'resources/themes/default/web-views/blogs/index-popular.blade.php :: route app.blog.index' => 'the addresses are named by FrontendBlogService::platformViewData, for the website and for the app, and written with those names',
        'resources/themes/default/web-views/blogs/index-popular.blade.php :: route app.blog.popular-blog' => 'the addresses are named by FrontendBlogService::platformViewData, for the website and for the app, and written with those names',
        'resources/themes/default/web-views/blogs/index-popular.blade.php :: route frontend.blog.details' => 'the addresses are named by FrontendBlogService::platformViewData, for the website and for the app, and written with those names',
        'resources/themes/default/web-views/blogs/index-popular.blade.php :: route frontend.blog.index' => 'the addresses are named by FrontendBlogService::platformViewData, for the website and for the app, and written with those names',
        'resources/themes/default/web-views/blogs/index-popular.blade.php :: route frontend.blog.popular-blog' => 'the addresses are named by FrontendBlogService::platformViewData, for the website and for the app, and written with those names',
        'resources/themes/default/web-views/blogs/index.blade.php :: #search' => 'the search is one part of both lists (partials/_subjects), which is told its name',
        'resources/themes/default/web-views/blogs/index.blade.php :: #search-form' => 'the search is one part of both lists (partials/_subjects), which is told its name',
        'resources/themes/default/web-views/blogs/index.blade.php :: data-route' => 'the title of a story is its link and covers the whole of it, with no script',
        'resources/themes/default/web-views/blogs/index.blade.php :: form GET {{ isset($blogPlatform) && $blogPlatform == \'app\' ? route(\'app.blog.index\', [\'locale\' => request(\'locale\'), \'theme\' => request(\'theme\')]) :…' => 'the addresses are named by FrontendBlogService::platformViewData, for the website and for the app, and written with those names',
        'resources/themes/default/web-views/blogs/index.blade.php :: route app.blog.details' => 'the addresses are named by FrontendBlogService::platformViewData, for the website and for the app, and written with those names',
        'resources/themes/default/web-views/blogs/index.blade.php :: route app.blog.index' => 'the addresses are named by FrontendBlogService::platformViewData, for the website and for the app, and written with those names',
        'resources/themes/default/web-views/blogs/index.blade.php :: route frontend.blog.details' => 'the addresses are named by FrontendBlogService::platformViewData, for the website and for the app, and written with those names',
        'resources/themes/default/web-views/blogs/index.blade.php :: route frontend.blog.index' => 'the addresses are named by FrontendBlogService::platformViewData, for the website and for the app, and written with those names',
        'resources/themes/default/web-views/blogs/index.blade.php :: when $appTitleData && $downloadAppStatus' => 'the card of the app asks the same of the settings itself (partials/_download-app-card)',
        'resources/themes/default/web-views/cart/_cart-details.blade.php :: when auth(\'customer\')->check()' => self::ASKED_TOGETHER_WITH_THE_COUPON,
        'resources/themes/default/web-views/checkout/payment.blade.php :: when auth(\'customer\')->check()' => self::ASKED_TOGETHER_WITH_THE_COUPON,
        'resources/themes/default/web-views/cart/_cart-details.blade.php :: .get-view-by-onclick' => self::THE_COUPON_GOES_WITHOUT_A_NEW_PAGE,
        'resources/themes/default/web-views/checkout/payment.blade.php :: data-dismiss' => self::WHAT_A_WAY_TO_PAY_NEEDS_UNFOLDS_UNDER_IT,
        'resources/themes/default/web-views/checkout/payment.blade.php :: data-target' => self::WHAT_A_WAY_TO_PAY_NEEDS_UNFOLDS_UNDER_IT,
        'resources/themes/default/web-views/checkout/payment.blade.php :: opens #wallet_submit_button' => self::WHAT_A_WAY_TO_PAY_NEEDS_UNFOLDS_UNDER_IT,
        'resources/themes/default/web-views/checkout/payment.blade.php :: when !$activeMinimumMethods' => self::EVERY_WAY_TO_PAY_ASKS_FOR_ITSELF,
        'resources/themes/default/web-views/checkout/payment.blade.php :: when $payment_gateway->additional_data && json_decode($payment_gateway->additional_data)->gateway_title != null' => self::EVERY_WAY_TO_PAY_ASKS_FOR_ITSELF,
        'resources/themes/default/web-views/checkout/payment.blade.php :: when ($cashOnDeliveryBtnShow && $cash_on_delivery[\'status\']) || $digital_payment[\'status\'] == 1 || (auth(\'customer\')->check() && $wallet_status …' => self::EVERY_WAY_TO_PAY_ASKS_FOR_ITSELF,
        'resources/themes/default/web-views/checkout/payment.blade.php :: when ($cashOnDeliveryBtnShow && $cash_on_delivery[\'status\']) || (auth(\'customer\')->check() && $wallet_status == 1)' => self::EVERY_WAY_TO_PAY_ASKS_FOR_ITSELF,
        'resources/themes/default/web-views/checkout/payment.blade.php :: when ($digital_payment[\'status\'] == 1 && count($payment_gateways_list) > 0) || (isset($offline_payment) && $offline_payment[\'status\'] && count($…' => self::EVERY_WAY_TO_PAY_ASKS_FOR_ITSELF,
        'resources/themes/default/web-views/checkout/payment.blade.php :: when isset($offline_payment) && $offline_payment[\'status\']' => self::WHAT_A_WAY_TO_PAY_NEEDS_UNFOLDS_UNDER_IT,
        'resources/themes/default/web-views/checkout/payment.blade.php :: .get-view-by-onclick' => self::THE_COUPON_GOES_WITHOUT_A_NEW_PAGE,
        'resources/themes/default/web-views/checkout/shipping.blade.php :: .get-view-by-onclick' => self::THE_COUPON_GOES_WITHOUT_A_NEW_PAGE,
        'resources/themes/default/web-views/checkout/shipping.blade.php :: #is_check_create_account' => self::SHIPPING_JS_HOLDS_THE_ACCOUNT,
        'resources/themes/default/web-views/checkout/shipping.blade.php :: .is_check_create_account_password_group' => self::SHIPPING_JS_HOLDS_THE_ACCOUNT,
        'resources/themes/default/web-views/home.blade.php :: .close-quick-view-modal' => self::THE_ORDER_IS_PLACED_IN_ONE_FILE,
        'resources/themes/default/web-views/home.blade.php :: .copy-order-id' => self::THE_ORDER_IS_PLACED_IN_ONE_FILE,
        'resources/themes/default/web-views/home.blade.php :: .order-id-text' => self::THE_ORDER_IS_PLACED_IN_ONE_FILE,
        'resources/themes/default/web-views/partials/_order-edit-pay-due-bill-modal.blade.php :: the whole page' => 'no page ever opened this window; what is still to pay on an order is paid in partials/_choose-payment-method-order-details and order/partials/_choose-payment-method-modal, to the same address',
        'resources/themes/default/web-views/checkout/shipping.blade.php :: data-toggle' => self::THE_LABELS_STAND_OPEN,
        'resources/themes/default/web-views/cart/_cart-details.blade.php :: data-placement' => self::THE_BASKET_SAYS_IT_IN_THE_PAGE,
        'resources/themes/default/web-views/cart/_cart-details.blade.php :: data-title' => self::THE_BASKET_SAYS_IT_IN_THE_PAGE,
        'resources/themes/default/web-views/cart/_cart-details.blade.php :: data-toggle' => self::THE_BASKET_SAYS_IT_IN_THE_PAGE,
        'resources/themes/default/web-views/cart/_cart-details.blade.php :: when $cartItem?->product && $checkProductStatus' => self::THE_BASKET_IS_ONE_LIST,
        'resources/themes/default/web-views/cart/_cart-details.blade.php :: when $shipping_type != \'order_wise\'' => self::THE_BASKET_IS_ONE_LIST,
        'resources/themes/default/web-views/cart/_cart-details.blade.php :: when $free_delivery_status[\'amount_need\'] <= 0' => self::THE_VAN_IS_ONE_DRAWING,
        'resources/views/vendor-views/withdraw/index.blade.php :: data-placement' => self::THE_REQUESTS_SAY_NO_FIGURE_OF_ONE_PAGE,
        'resources/views/vendor-views/withdraw/index.blade.php :: data-title' => self::THE_REQUESTS_SAY_NO_FIGURE_OF_ONE_PAGE,
        'resources/views/vendor-views/withdraw/index.blade.php :: when $activeStatus === \'all\' && $count > 0' => self::THE_REQUESTS_SAY_NO_FIGURE_OF_ONE_PAGE,
        'resources/views/vendor-views/withdraw/index.blade.php :: when $activeStatus === \'approved\' && $count > 0' => self::THE_REQUESTS_SAY_NO_FIGURE_OF_ONE_PAGE,
        'resources/views/vendor-views/withdraw/index.blade.php :: when $activeStatus === \'denied\' && $count > 0' => self::THE_REQUESTS_SAY_NO_FIGURE_OF_ONE_PAGE,
        'resources/views/vendor-views/withdraw/index.blade.php :: when $activeStatus === \'pending\' && $count > 0' => self::THE_REQUESTS_SAY_NO_FIGURE_OF_ONE_PAGE,
        'resources/views/vendor-views/shop/payment-information.blade.php :: route vendor.products.add' => self::THE_LINE_ABOUT_DECORATION_SPOKE_OF_ANOTHER_PAGE,
        'resources/views/vendor-views/shop/payment-information.blade.php :: .dynamic_dropdown' => self::THE_CARD_CARRIES_ITS_KEYS,
        'resources/views/vendor-views/shop/payment-information.blade.php :: .dynamic_dropdown_btn' => self::THE_CARD_CARRIES_ITS_KEYS,
        'resources/views/vendor-views/shop/payment-information.blade.php :: .dynamic_dropdown_menu' => self::THE_CARD_CARRIES_ITS_KEYS,
        'resources/views/vendor-views/shop/payment-information.blade.php :: .edit-payment-offcanvas' => self::THE_CARD_CARRIES_ITS_KEYS,
        'resources/views/vendor-views/shop/payment-information.blade.php :: field method_info[{{ $methodFields[\'input_name\'] }}]' => self::THE_CARD_CARRIES_ITS_KEYS,
        'resources/themes/default/layouts/front-end/partials/_digital-product-order-otp-verify-failed.blade.php :: .title' => self::A_CLASS_OF_THE_OLD_LOOK,
        'resources/themes/default/layouts/front-end/partials/_digital-product-order-otp-verify.blade.php :: .title' => self::A_CLASS_OF_THE_OLD_LOOK,
        'resources/themes/default/web-views/order/digital-product-download.blade.php :: data-toggle' => self::ASKED_BY_ONE_FORM_FOR_A_GUEST,
        'resources/themes/default/web-views/order/digital-product-download.blade.php :: when $productDetails[\'digital_product_type\'] == \'ready_after_sell\'' => self::THE_FILE_OF_AN_ORDER_ASKS_ONCE,
        'resources/themes/default/web-views/order/digital-product-download.blade.php :: when $productDetails[\'digital_product_type\'] == \'ready_product\'' => self::THE_FILE_OF_AN_ORDER_ASKS_ONCE,
        'resources/themes/default/web-views/order/tracking-page.blade.php :: data-dismiss' => self::ASKED_BY_ONE_FORM_FOR_A_GUEST,
        'resources/themes/default/web-views/order/tracking-page.blade.php :: field trackOrder' => self::ASKED_BY_ONE_FORM_FOR_A_GUEST,
        'resources/themes/default/web-views/order/tracking.blade.php :: field trackOrder' => self::ASKED_BY_ONE_FORM_FOR_A_GUEST,
        'resources/themes/default/web-views/order/tracking.blade.php :: form GET {{route(\'track-order.result\')}}' => self::ASKED_BY_ONE_FORM_FOR_A_GUEST,
        'resources/themes/default/web-views/order/tracking.blade.php :: opens #order-details' => self::ASKED_BY_ONE_FORM_FOR_A_GUEST,
        'resources/themes/default/web-views/order/tracking.blade.php :: when !$isTerminalStatus || !$statusData[\'status\']' => self::THE_ROAD_OF_AN_ORDER,
        'resources/themes/default/web-views/order/tracking.blade.php :: when $isTerminalStatus && $statusData[\'status\']' => self::THE_ROAD_OF_AN_ORDER,
        'resources/themes/default/web-views/order/tracking.blade.php :: when $orderDetails->edited_status == 1 && $orderDetails->edit_due_amount > 0 && $orderDetails?->latestEditHistory?->order_due_payment_method != …' => self::THE_FILE_OF_AN_ORDER_ASKS_ONCE,
        'resources/themes/default/web-views/order/tracking.blade.php :: when $orderDetails->edited_status == 1 && $orderDetails?->latestEditHistory?->order_return_payment_status == "returned"' => self::THE_FILE_OF_AN_ORDER_ASKS_ONCE,
        'resources/themes/default/web-views/order/tracking.blade.php :: when $orderDetails[\'order_type\'] == \'POS\'' => self::THE_FILE_OF_AN_ORDER_ASKS_ONCE,
        'resources/themes/default/web-views/order/tracking.blade.php :: when $orderDetails[\'order_type\'] == \'default_type\' && $orderDetails[\'is_shipping_free\'] != 1' => self::THE_FILE_OF_AN_ORDER_ASKS_ONCE,
        'resources/themes/default/web-views/order/tracking.blade.php :: when $orderDetails[\'payment_status\']=="paid"' => self::THE_FILE_OF_AN_ORDER_ASKS_ONCE,
        'resources/themes/default/web-views/order/tracking.blade.php :: when $payment_gateway->additional_data && json_decode($payment_gateway->additional_data)->gateway_title != null' => self::THE_FILE_OF_AN_ORDER_ASKS_ONCE,
        'resources/themes/default/web-views/order/tracking.blade.php :: when $statusData[\'date_time\']' => self::THE_ROAD_OF_AN_ORDER,
        'resources/themes/default/web-views/order/tracking.blade.php :: when $statusData[\'status\']' => self::THE_ROAD_OF_AN_ORDER,
        'resources/themes/default/web-views/order/tracking.blade.php :: when $statusKey === \'order_canceled\'' => self::THE_ROAD_OF_AN_ORDER,
        'resources/themes/default/web-views/order/tracking.blade.php :: when $statusKey === \'order_failed\'' => self::THE_ROAD_OF_AN_ORDER,
        'resources/themes/default/web-views/order/tracking.blade.php :: when $statusKey === \'order_is_on_the_way\' && $statusData[\'status\'] && !$trackOrderArray[\'is_digital_order\']' => self::THE_ROAD_OF_AN_ORDER,
        'resources/themes/default/web-views/order/tracking.blade.php :: when $statusKey === \'order_returned\'' => self::THE_ROAD_OF_AN_ORDER,
        'resources/themes/default/web-views/pages/business_page.blade.php :: data-bg-img' => 'the picture of the page is a picture now, not the ground a script lays under its title',
        'resources/views/vendor-views/shop/other-setup.blade.php :: .icon-absolute-on-right' => self::THE_DAY_IS_A_DAY_FIELD_OF_THE_PANEL,
        'resources/views/vendor-views/shop/other-setup.blade.php :: .js-daterangepicker_single-date-with-placeholder' => self::THE_DAY_IS_A_DAY_FIELD_OF_THE_PANEL,
        'resources/themes/default/web-views/users-profile/account-details/delivery-man-info.blade.php :: when $order[\'order_status\'] == \'confirmed\' || $order[\'order_status\'] == \'delivered\' || $order[\'order_status\'] == \'processing\' ? \'badge-soft-succ…' => self::THE_ROAD_OF_AN_ORDER,
        'resources/themes/default/web-views/users-profile/account-details/delivery-man-info.blade.php :: when $order[\'order_status\'] == \'failed\' || $order[\'order_status\'] == \'canceled\' || $order[\'order_status\'] == \'returned\' ? \'badge-soft-danger\':\'\'' => self::THE_ROAD_OF_AN_ORDER,
        'resources/themes/default/web-views/users-profile/account-details/delivery-man-info.blade.php :: when $order[\'order_status\'] == \'pending\' || $order[\'order_status\'] == \'out_for_delivery\' ? \'badge-soft-primary\':\'\'' => self::THE_ROAD_OF_AN_ORDER,
        'resources/themes/default/web-views/users-profile/account-details/delivery-man-info.blade.php :: when $order_details?->productAllStatus->discount > 0' => self::WHAT_IT_WAS_BOUGHT_FOR,
        'resources/themes/default/web-views/users-profile/account-details/delivery-man-info.blade.php :: when $order_details?->productAllStatus->discount_type == \'percent\'' => self::WHAT_IT_WAS_BOUGHT_FOR,
        'resources/themes/default/web-views/users-profile/account-details/delivery-man-info.blade.php :: when $order_details?->productAllStatus->discount_type ==\'flat\'' => self::WHAT_IT_WAS_BOUGHT_FOR,
        'resources/themes/default/web-views/users-profile/account-details/delivery-man-info.blade.php :: when isset($order_details?->productAllStatus)' => self::WHAT_IT_WAS_BOUGHT_FOR,
        'resources/themes/default/web-views/users-profile/account-details/reviews.blade.php :: when $order[\'order_status\'] == \'confirmed\' || $order[\'order_status\'] == \'delivered\' || $order[\'order_status\'] == \'processing\' ? \'badge-soft-succ…' => self::THE_ROAD_OF_AN_ORDER,
        'resources/themes/default/web-views/users-profile/account-details/reviews.blade.php :: when $order[\'order_status\'] == \'failed\' || $order[\'order_status\'] == \'canceled\' || $order[\'order_status\'] == \'returned\' ? \'badge-soft-danger\':\'\'' => self::THE_ROAD_OF_AN_ORDER,
        'resources/themes/default/web-views/users-profile/account-details/reviews.blade.php :: when $order[\'order_status\'] == \'pending\' || $order[\'order_status\'] == \'out_for_delivery\' ? \'badge-soft-primary\':\'\'' => self::THE_ROAD_OF_AN_ORDER,
        'resources/themes/default/web-views/users-profile/account-details/reviews.blade.php :: when $order_details?->product?->discount_type == \'percent\'' => self::WHAT_IT_WAS_BOUGHT_FOR,
        'resources/themes/default/web-views/users-profile/account-details/reviews.blade.php :: when $order_details?->product?->discount_type ==\'flat\'' => self::WHAT_IT_WAS_BOUGHT_FOR,
        'resources/themes/default/web-views/users-profile/account-details/reviews.blade.php :: when $order_details?->productAllStatus->discount > 0' => self::WHAT_IT_WAS_BOUGHT_FOR,
        'resources/themes/default/web-views/users-profile/account-details/reviews.blade.php :: when $order_details?->productAllStatus->discount_type == \'percent\'' => self::WHAT_IT_WAS_BOUGHT_FOR,
        'resources/themes/default/web-views/users-profile/account-details/reviews.blade.php :: when $order_details?->productAllStatus->discount_type ==\'flat\'' => self::WHAT_IT_WAS_BOUGHT_FOR,
        'resources/themes/default/web-views/users-profile/account-details/reviews.blade.php :: when isset($order_details?->productAllStatus)' => self::WHAT_IT_WAS_BOUGHT_FOR,
        'resources/themes/default/web-views/users-profile/account-details/seller-info.blade.php :: when $order[\'order_status\'] == \'confirmed\' || $order[\'order_status\'] == \'delivered\' || $order[\'order_status\'] == \'processing\' ? \'badge-soft-succ…' => self::THE_ROAD_OF_AN_ORDER,
        'resources/themes/default/web-views/users-profile/account-details/seller-info.blade.php :: when $order[\'order_status\'] == \'failed\' || $order[\'order_status\'] == \'canceled\' || $order[\'order_status\'] == \'returned\' ? \'badge-soft-danger\':\'\'' => self::THE_ROAD_OF_AN_ORDER,
        'resources/themes/default/web-views/users-profile/account-details/seller-info.blade.php :: when $order[\'order_status\'] == \'pending\' || $order[\'order_status\'] == \'out_for_delivery\' ? \'badge-soft-primary\':\'\'' => self::THE_ROAD_OF_AN_ORDER,
        'resources/themes/default/web-views/users-profile/account-details/seller-info.blade.php :: when $order_details?->productAllStatus->discount > 0' => self::WHAT_IT_WAS_BOUGHT_FOR,
        'resources/themes/default/web-views/users-profile/account-details/seller-info.blade.php :: when $order_details?->productAllStatus->discount_type == \'percent\'' => self::WHAT_IT_WAS_BOUGHT_FOR,
        'resources/themes/default/web-views/users-profile/account-details/seller-info.blade.php :: when $order_details?->productAllStatus->discount_type ==\'flat\'' => self::WHAT_IT_WAS_BOUGHT_FOR,
        'resources/themes/default/web-views/users-profile/account-details/seller-info.blade.php :: when checkVendorAbility(type: \'inhouse\', status: \'temporary_close\')' => self::THE_FILE_OF_AN_ORDER_ASKS_ONCE,
        'resources/themes/default/web-views/users-profile/account-details/seller-info.blade.php :: when checkVendorAbility(type: \'inhouse\', status: \'vacation_status\')' => self::THE_FILE_OF_AN_ORDER_ASKS_ONCE,
        'resources/themes/default/web-views/users-profile/account-details/seller-info.blade.php :: when checkVendorAbility(type: \'vendor\', status: \'temporary_close\', vendor: $order?->seller?->shop)' => self::THE_FILE_OF_AN_ORDER_ASKS_ONCE,
        'resources/themes/default/web-views/users-profile/account-details/seller-info.blade.php :: when checkVendorAbility(type: \'vendor\', status: \'vacation_status\', vendor: $order?->seller?->shop)' => self::THE_FILE_OF_AN_ORDER_ASKS_ONCE,
        'resources/themes/default/web-views/users-profile/account-details/seller-info.blade.php :: when isset($order_details?->productAllStatus)' => self::WHAT_IT_WAS_BOUGHT_FOR,
        'resources/themes/default/web-views/users-profile/account-details/track-order.blade.php :: when $isTerminal && $isActive' => self::THE_ROAD_OF_AN_ORDER,
        'resources/themes/default/web-views/users-profile/account-details/track-order.blade.php :: when $isTerminalStatus && $statusData[\'status\']' => self::THE_ROAD_OF_AN_ORDER,
        'resources/themes/default/web-views/users-profile/account-details/track-order.blade.php :: when $order[\'order_status\'] == \'confirmed\' || $order[\'order_status\'] == \'delivered\' || $order[\'order_status\'] == \'processing\' ? \'badge-soft-succ…' => self::THE_ROAD_OF_AN_ORDER,
        'resources/themes/default/web-views/users-profile/account-details/track-order.blade.php :: when $order[\'order_status\'] == \'failed\' || $order[\'order_status\'] == \'canceled\' || $order[\'order_status\'] == \'returned\' ? \'badge-soft-danger\':\'\'' => self::THE_ROAD_OF_AN_ORDER,
        'resources/themes/default/web-views/users-profile/account-details/track-order.blade.php :: when $order[\'order_status\'] == \'pending\' || $order[\'order_status\'] == \'out_for_delivery\' ? \'badge-soft-primary\':\'\'' => self::THE_ROAD_OF_AN_ORDER,
        'resources/themes/default/web-views/users-profile/account-details/track-order.blade.php :: when $order_details?->productAllStatus->discount > 0' => self::WHAT_IT_WAS_BOUGHT_FOR,
        'resources/themes/default/web-views/users-profile/account-details/track-order.blade.php :: when $order_details?->productAllStatus->discount_type == \'percent\'' => self::WHAT_IT_WAS_BOUGHT_FOR,
        'resources/themes/default/web-views/users-profile/account-details/track-order.blade.php :: when $order_details?->productAllStatus->discount_type ==\'flat\'' => self::WHAT_IT_WAS_BOUGHT_FOR,
        'resources/themes/default/web-views/users-profile/account-details/track-order.blade.php :: when $statusData[\'date_time\']' => self::THE_ROAD_OF_AN_ORDER,
        'resources/themes/default/web-views/users-profile/account-details/track-order.blade.php :: when $statusData[\'status\']' => self::THE_ROAD_OF_AN_ORDER,
        'resources/themes/default/web-views/users-profile/account-details/track-order.blade.php :: when $statusKey === \'order_canceled\'' => self::THE_ROAD_OF_AN_ORDER,
        'resources/themes/default/web-views/users-profile/account-details/track-order.blade.php :: when $statusKey === \'order_failed\'' => self::THE_ROAD_OF_AN_ORDER,
        'resources/themes/default/web-views/users-profile/account-details/track-order.blade.php :: when $statusKey === \'order_is_on_the_way\' && $isActive' => self::THE_ROAD_OF_AN_ORDER,
        'resources/themes/default/web-views/users-profile/account-details/track-order.blade.php :: when $statusKey === \'order_is_on_the_way\' && $isActive && !$trackOrderArray[\'is_digital_order\']' => self::THE_ROAD_OF_AN_ORDER,
        'resources/themes/default/web-views/users-profile/account-details/track-order.blade.php :: when $statusKey === \'order_is_on_the_way\' && $statusData[\'status\'] && !$trackOrderArray[\'is_digital_order\']' => self::THE_ROAD_OF_AN_ORDER,
        'resources/themes/default/web-views/users-profile/account-details/track-order.blade.php :: when $statusKey === \'order_returned\'' => self::THE_ROAD_OF_AN_ORDER,
        'resources/themes/default/web-views/users-profile/account-details/track-order.blade.php :: when isset($order_details?->productAllStatus)' => self::WHAT_IT_WAS_BOUGHT_FOR,
        'resources/themes/default/web-views/order/tracking.blade.php :: opens #bring_change_amount' => self::THE_REST_IS_PAID_IN_ONE_FILE,
        'resources/themes/default/web-views/users-profile/account-order-details.blade.php :: data-placement' => self::THE_REST_IS_PAID_IN_ONE_FILE,
        'resources/themes/default/web-views/users-profile/account-order-details.blade.php :: opens #bring_change_amount' => self::THE_REST_IS_PAID_IN_ONE_FILE,
        'resources/themes/default/web-views/users-profile/account-order-details.blade.php :: when $payment_gateway->additional_data && json_decode($payment_gateway->additional_data)->gateway_title != null' => self::THE_REST_IS_PAID_IN_ONE_FILE,
        'resources/themes/default/web-views/users-profile/account-order-details.blade.php :: when getWebConfig(name: \'digital_payment\')[\'status\'] ?? false' => self::THE_REST_IS_PAID_IN_ONE_FILE,
        'resources/themes/default/web-views/users-profile/account-order-details.blade.php :: when getWebConfig(name: \'wallet_status\') == 1' => self::THE_REST_IS_PAID_IN_ONE_FILE,
        'resources/themes/default/web-views/users-profile/account-orders.blade.php :: data-placement' => self::THE_REST_IS_PAID_IN_ONE_FILE,
        'resources/themes/default/web-views/users-profile/account-orders.blade.php :: opens #bring_change_amount' => self::THE_REST_IS_PAID_IN_ONE_FILE,
        'resources/themes/default/web-views/users-profile/account-orders.blade.php :: when $payment_gateway->additional_data && json_decode($payment_gateway->additional_data)->gateway_title != null' => self::THE_REST_IS_PAID_IN_ONE_FILE,
        'resources/themes/default/web-views/users-profile/account-orders.blade.php :: when getWebConfig(name: \'digital_payment\')[\'status\'] ?? false' => self::THE_REST_IS_PAID_IN_ONE_FILE,
        'resources/themes/default/web-views/users-profile/account-orders.blade.php :: when getWebConfig(name: \'wallet_status\') == 1' => self::THE_REST_IS_PAID_IN_ONE_FILE,
        'resources/themes/default/web-views/users-profile/account-order-details.blade.php :: .product-qty' => self::A_CLASS_OF_THE_OLD_LOOK,
        'resources/themes/default/web-views/users-profile/account-order-details.blade.php :: data-title' => self::A_CLASS_OF_THE_OLD_LOOK,
        'resources/themes/default/web-views/users-profile/account-order-details.blade.php :: when $order->edited_status == 1 && $order->edit_due_amount > 0 && $order?->latestEditHistory?->order_due_payment_method != "cash_on_delivery" &&…' => self::THE_FILE_OF_AN_ORDER_ASKS_ONCE,
        'resources/themes/default/web-views/users-profile/account-order-details.blade.php :: when $order->edited_status == 1 && $order?->latestEditHistory?->order_return_payment_status == "returned"' => self::THE_FILE_OF_AN_ORDER_ASKS_ONCE,
        'resources/themes/default/web-views/users-profile/account-order-details.blade.php :: when $order->order_status==\'delivered\'' => self::THE_FILE_OF_AN_ORDER_ASKS_ONCE,
        'resources/themes/default/web-views/users-profile/account-order-details.blade.php :: when $order->order_type != \'default_type\'' => self::THE_FILE_OF_AN_ORDER_ASKS_ONCE,
        'resources/themes/default/web-views/users-profile/account-order-details.blade.php :: when $order->order_type == \'POS\'' => self::THE_FILE_OF_AN_ORDER_ASKS_ONCE,
        'resources/themes/default/web-views/users-profile/account-order-details.blade.php :: when $order[\'order_status\'] == \'confirmed\' || $order[\'order_status\'] == \'delivered\' || $order[\'order_status\'] == \'processing\' ? \'badge-soft-succ…' => self::THE_ROAD_OF_AN_ORDER,
        'resources/themes/default/web-views/users-profile/account-order-details.blade.php :: when $order[\'order_status\'] == \'failed\' || $order[\'order_status\'] == \'canceled\' || $order[\'order_status\'] == \'returned\' ? \'badge-soft-danger\':\'\'' => self::THE_ROAD_OF_AN_ORDER,
        'resources/themes/default/web-views/users-profile/account-order-details.blade.php :: when $order[\'order_status\'] == \'pending\' || $order[\'order_status\'] == \'out_for_delivery\' ? \'badge-soft-primary\':\'\'' => self::THE_ROAD_OF_AN_ORDER,
        'resources/themes/default/web-views/users-profile/account-order-details.blade.php :: when $order[\'payment_method\'] != "cash_on_delivery"' => self::THE_FILE_OF_AN_ORDER_ASKS_ONCE,
        'resources/themes/default/web-views/users-profile/account-order-details.blade.php :: when $order[\'payment_method\'] == "cash_on_delivery"' => self::THE_FILE_OF_AN_ORDER_ASKS_ONCE,
        'resources/themes/default/web-views/users-profile/account-order-details.blade.php :: when $order_details?->productAllStatus->discount > 0' => self::WHAT_IT_WAS_BOUGHT_FOR,
        'resources/themes/default/web-views/users-profile/account-order-details.blade.php :: when $order_details?->productAllStatus->discount_type == \'percent\'' => self::WHAT_IT_WAS_BOUGHT_FOR,
        'resources/themes/default/web-views/users-profile/account-order-details.blade.php :: when $order_details?->productAllStatus->discount_type ==\'flat\'' => self::WHAT_IT_WAS_BOUGHT_FOR,
        'resources/themes/default/web-views/users-profile/account-order-details.blade.php :: when getProductPriceByType(product: $product, type: \'discount\', result: \'value\') > 0' => self::WHAT_IT_WAS_BOUGHT_FOR,
        'resources/themes/default/web-views/users-profile/account-order-details.blade.php :: when isset($order_details?->productAllStatus)' => self::WHAT_IT_WAS_BOUGHT_FOR,
        'resources/themes/default/web-views/users-profile/account-orders.blade.php :: .close-quick-view-modal' => self::A_CLASS_OF_THE_OLD_LOOK,
        'resources/themes/default/web-views/users-profile/account-orders.blade.php :: data-title' => self::A_CLASS_OF_THE_OLD_LOOK,
        'resources/themes/default/web-views/users-profile/refund-details.blade.php :: .get-view-by-onclick' => self::A_CLASS_OF_THE_OLD_LOOK,
        'resources/themes/default/web-views/users-profile/refund-details.blade.php :: data-link' => self::A_CLASS_OF_THE_OLD_LOOK,
        'resources/themes/default/web-views/users-profile/refund-details.blade.php :: when $product->discount_type == \'percent\'' => self::WHAT_IT_WAS_BOUGHT_FOR,
        'resources/themes/default/web-views/users-profile/refund-details.blade.php :: when $product->discount_type ==\'flat\'' => self::WHAT_IT_WAS_BOUGHT_FOR,
        'resources/themes/default/web-views/users-profile/refund-details.blade.php :: when isset($refund->product)' => self::THE_FILE_OF_AN_ORDER_ASKS_ONCE,
        'resources/themes/default/web-views/users-profile/refund-request.blade.php :: .coba' => self::A_CLASS_OF_THE_OLD_LOOK,
        'resources/themes/default/web-views/users-profile/submit-review.blade.php :: .coba' => self::A_CLASS_OF_THE_OLD_LOOK,
        'resources/themes/default/web-views/customer-views/auth/_otp-login-verify.blade.php :: form POST {{ route(\'customer.auth.login.verify-account.submit\') }}' => 'the addresses are chosen once above the page, by the same three cases',
        'resources/themes/default/web-views/customer-views/auth/_otp-login-verify.blade.php :: when isset($otpFromType) && base64_decode($otpFromType) == \'password-reset\'' => 'the addresses are chosen once above the page, by the same three cases',
        'resources/themes/default/web-views/customer-views/auth/_otp-login-verify.blade.php :: when isset($otpFromType) && base64_decode($otpFromType) == \'social-login-verify\'' => 'the addresses are chosen once above the page, by the same three cases',
        'resources/themes/default/web-views/customer-views/auth/_otp-update-info.blade.php :: form POST {{ route(\'customer.auth.social-login-confirmation.update\') }}' => 'the address is chosen in one line between the same two places',
        'resources/themes/default/web-views/customer-views/auth/login.blade.php :: .or-sign-in-with' => 'a script turned this line and measured it against the columns; the ways of signing in stand one under the other now',
        'resources/themes/default/web-views/customer-views/auth/login.blade.php :: when $web_config[\'firebase_otp_verification_status\']' => 'it guarded only the script that measured the line between the columns',
        'resources/themes/default/web-views/customer-views/auth/register.blade.php :: .password-error' => 'the shop\'s answer is written beside its field by areas/doors.js; no script wrote into this mark on this page',
        'resources/themes/default/web-views/customer-views/auth/verify.blade.php :: when base64_decode(request(\'type\')) == \'email_verification\'' => 'the sentence is chosen by a match above the page, by the same types',
        'resources/themes/default/web-views/customer-views/auth/verify.blade.php :: when base64_decode(request(\'type\')) == \'phone_verification\'' => 'the sentence is chosen by a match above the page, by the same types',
        'resources/themes/default/web-views/customer-views/auth/verify-otp.blade.php :: form POST {{route(\'customer.auth.otp-verification\')}}' => 'the same address, written with spaces',
        'resources/views/vendor-views/shop/index.blade.php :: data-placement' => self::THE_SHOP_SAYS_IT_IN_WORDS,
        'resources/views/vendor-views/shop/index.blade.php :: data-title' => self::THE_SHOP_SAYS_IT_IN_WORDS,
        'resources/views/vendor-views/shop/index.blade.php :: setting free_delivery_responsibility' => self::THE_WAY_OF_THE_SHOP_READ_FOUR_SETTINGS_FOR_NOTHING,
        'resources/views/vendor-views/shop/index.blade.php :: setting free_delivery_status' => self::THE_WAY_OF_THE_SHOP_READ_FOUR_SETTINGS_FOR_NOTHING,
        'resources/views/vendor-views/shop/index.blade.php :: setting minimum_order_amount_by_seller' => self::THE_WAY_OF_THE_SHOP_READ_FOUR_SETTINGS_FOR_NOTHING,
        'resources/views/vendor-views/shop/index.blade.php :: setting minimum_order_amount_status' => self::THE_WAY_OF_THE_SHOP_READ_FOUR_SETTINGS_FOR_NOTHING,
        'resources/views/vendor-views/shop/payment-information.blade.php :: setting free_delivery_responsibility' => self::THE_WAY_OF_THE_SHOP_READ_FOUR_SETTINGS_FOR_NOTHING,
        'resources/views/vendor-views/shop/payment-information.blade.php :: setting free_delivery_status' => self::THE_WAY_OF_THE_SHOP_READ_FOUR_SETTINGS_FOR_NOTHING,
        'resources/views/vendor-views/shop/payment-information.blade.php :: setting minimum_order_amount_by_seller' => self::THE_WAY_OF_THE_SHOP_READ_FOUR_SETTINGS_FOR_NOTHING,
        'resources/views/vendor-views/shop/payment-information.blade.php :: setting minimum_order_amount_status' => self::THE_WAY_OF_THE_SHOP_READ_FOUR_SETTINGS_FOR_NOTHING,
        'resources/views/admin-views/monitoring/sections/live.blade.php :: data-mon-chart' => self::THE_PULSE_IS_DRAWN_BY_THE_PAGE,
        'resources/views/admin-views/monitoring/sections/apis.blade.php :: when $row[\'auth_required\'] === null' => self::THE_ROOM_ASKS_IT_IN_OTHER_WORDS,
        'resources/views/admin-views/monitoring/sections/errors.blade.php :: when !empty($options[\'statuses\'])' => self::THE_ROOM_ASKS_IT_IN_OTHER_WORDS,
        'resources/views/admin-views/monitoring/sections/errors.blade.php :: when ($capture[\'collection_enabled\'] ?? true) === false' => self::THE_ROOM_ASKS_IT_IN_OTHER_WORDS,
        'resources/views/admin-views/monitoring/sections/errors.blade.php :: when isset($options[\'statuses\'][$status])' => self::THE_ROOM_ASKS_IT_IN_OTHER_WORDS,
        'resources/views/admin-views/monitoring/sections/live.blade.php :: when !empty($statuses[\'remedy\'])' => self::THE_ROOM_ASKS_IT_IN_OTHER_WORDS,
        'resources/views/admin-views/monitoring/sections/live.blade.php :: when $measured($statuses)' => self::THE_ROOM_ASKS_IT_IN_OTHER_WORDS,
        'resources/views/admin-views/monitoring/sections/logs.blade.php :: when $channel[\'state\'] === \'not_supported\' || $file[\'state\'] === \'permission_denied\' || $files[\'state\'] === \'permission_denied\'' => self::THE_ROOM_ASKS_IT_IN_OTHER_WORDS,
        'resources/views/admin-views/monitoring/sections/logs.blade.php :: when $entries[\'state\'] === \'permission_denied\'' => self::THE_ROOM_ASKS_IT_IN_OTHER_WORDS,
        'resources/views/admin-views/monitoring/sections/scheduler.blade.php :: when $task[\'last_status\'] && $task[\'last_status\'] !== $task[\'status\']' => self::THE_ROOM_ASKS_IT_IN_OTHER_WORDS,
        'resources/views/admin-views/monitoring/sections/traces.blade.php :: when $trace[\'status\'] === null' => self::THE_ROOM_ASKS_IT_IN_OTHER_WORDS,
        'resources/views/admin-views/monitoring/sections/traces.blade.php :: when ($capture[\'collection_enabled\'] ?? true) === false || ($capture[\'tracing_enabled\'] ?? true) === false' => self::THE_ROOM_ASKS_IT_IN_OTHER_WORDS,
        'Modules/Blog/resources/views/admin-views/blog/app-download-setup.blade.php :: data-off-button-text' => 'custom-modal-plugin.js writes the same two words, turn on and turn off, by itself',
        'Modules/Blog/resources/views/admin-views/blog/app-download-setup.blade.php :: data-on-button-text' => 'custom-modal-plugin.js writes the same two words, turn on and turn off, by itself',
        'Modules/Blog/resources/views/admin-views/blog/create.blade.php :: .pre-meta-image-viewer' => self::THE_ARTICLE_STANDS_ON_ONE_SHEET,
        'Modules/Blog/resources/views/admin-views/blog/draft-edit.blade.php :: .category-sidebar-toggle' => self::THE_ARTICLE_STANDS_ON_ONE_SHEET,
        'Modules/Blog/resources/views/admin-views/blog/draft-edit.blade.php :: .reset-form' => self::THE_ARTICLE_STANDS_ON_ONE_SHEET,
        'Modules/Blog/resources/views/admin-views/blog/draft-edit.blade.php :: data-placement' => self::THE_ARTICLE_STANDS_ON_ONE_SHEET,
        'Modules/Blog/resources/views/admin-views/blog/edit.blade.php :: data-placement' => self::THE_ARTICLE_STANDS_ON_ONE_SHEET,
        'resources/views/admin-views/monitoring/sections/webserver.blade.php :: when !empty($statusMix[\'note\'])' => self::THE_SERVER_SAYS_IT_IN_ONE_PART,
        'resources/views/admin-views/monitoring/sections/webserver.blade.php :: when !empty($statusMix[\'remedy\'])' => self::THE_SERVER_SAYS_IT_IN_ONE_PART,
        'resources/views/admin-views/monitoring/sections/apis.blade.php :: field range' => self::A_VERSION_IS_CHOSEN_ON_ITS_OWN_LAMPS,
        'resources/views/admin-views/monitoring/sections/apis.blade.php :: field version' => self::A_VERSION_IS_CHOSEN_ON_ITS_OWN_LAMPS,
        'resources/views/admin-views/monitoring/sections/apis.blade.php :: form GET the page itself' => self::A_VERSION_IS_CHOSEN_ON_ITS_OWN_LAMPS,
        'resources/views/admin-views/monitoring/sections/errors.blade.php :: field channel' => self::THE_FILTERS_OF_THE_ERRORS_ARE_WRITTEN_BY_A_LINE_FOR_EACH,
        'resources/views/admin-views/monitoring/sections/errors.blade.php :: field range' => self::THE_FILTERS_OF_THE_ERRORS_ARE_WRITTEN_BY_A_LINE_FOR_EACH,
        'resources/views/admin-views/monitoring/sections/errors.blade.php :: field release' => self::THE_FILTERS_OF_THE_ERRORS_ARE_WRITTEN_BY_A_LINE_FOR_EACH,
        'resources/views/admin-views/monitoring/sections/errors.blade.php :: field route' => self::THE_FILTERS_OF_THE_ERRORS_ARE_WRITTEN_BY_A_LINE_FOR_EACH,
        'resources/views/admin-views/monitoring/sections/errors.blade.php :: field severity' => self::THE_FILTERS_OF_THE_ERRORS_ARE_WRITTEN_BY_A_LINE_FOR_EACH,
        'resources/views/admin-views/monitoring/sections/errors.blade.php :: field status' => self::THE_FILTERS_OF_THE_ERRORS_ARE_WRITTEN_BY_A_LINE_FOR_EACH,
        'resources/views/vendor-views/product/add-new.blade.php :: .js-example-responsive' => self::A_CLASS_OF_THE_OLD_LOOK,
        'resources/views/vendor-views/product/add-new.blade.php :: data-placement' => self::A_CLASS_OF_THE_OLD_LOOK,
        'resources/views/vendor-views/product/add-new.blade.php :: .imageSlide_next' => self::THE_PICTURES_LIE_SIDE_BY_SIDE,
        'resources/views/vendor-views/product/add-new.blade.php :: .imageSlide_prev' => self::THE_PICTURES_LIE_SIDE_BY_SIDE,
        'resources/views/vendor-views/product/add-new.blade.php :: .pre-meta-image-viewer' => self::THE_BENCH_READS_IT,
        'resources/views/vendor-views/product/edit.blade.php :: #image-path-of-product-upload-icon-two' => self::NO_SCRIPT_ASKS_FOR_IT_ANY_MORE,
        'resources/views/vendor-views/product/edit.blade.php :: #message-are-you-sure' => self::THE_PANEL_SAYS_IT,
        'resources/views/vendor-views/product/edit.blade.php :: #message-no-word' => self::THE_PANEL_SAYS_IT,
        'resources/views/vendor-views/product/edit.blade.php :: #message-yes-word' => self::THE_PANEL_SAYS_IT,
        'resources/views/vendor-views/product/edit.blade.php :: .additional-image-column-section' => self::A_CLASS_OF_THE_OLD_LOOK,
        'resources/views/vendor-views/product/edit.blade.php :: .js-example-responsive' => self::A_CLASS_OF_THE_OLD_LOOK,
        'resources/views/vendor-views/product/edit.blade.php :: data-placement' => self::A_CLASS_OF_THE_OLD_LOOK,
        'resources/views/vendor-views/product/edit.blade.php :: .imageSlide_next' => self::THE_PICTURES_LIE_SIDE_BY_SIDE,
        'resources/views/vendor-views/product/edit.blade.php :: .imageSlide_prev' => self::THE_PICTURES_LIE_SIDE_BY_SIDE,
        'resources/views/vendor-views/product/edit.blade.php :: .pre-meta-image-viewer' => self::THE_BENCH_READS_IT,
        'resources/views/vendor-views/product/add-new.blade.php :: .js-select2-custom' => self::A_CLASS_OF_THE_OLD_LOOK,
        'resources/views/vendor-views/product/edit.blade.php :: #color_image' => self::NO_SCRIPT_ASKS_FOR_IT_ANY_MORE,
        'resources/views/vendor-views/product/edit.blade.php :: #images' => self::NO_SCRIPT_ASKS_FOR_IT_ANY_MORE,
        'resources/views/vendor-views/product/edit.blade.php :: .call-update-sku' => self::NO_SCRIPT_ASKS_FOR_IT_ANY_MORE,
        'resources/views/vendor-views/product/edit.blade.php :: address /vendor/products/get-categories?parent_id=' => 'the same address, asked for by the name of its route',
        'resources/views/vendor-views/product/edit.blade.php :: data-img' => self::A_CLASS_OF_THE_OLD_LOOK,
        'resources/views/vendor-views/product/edit.blade.php :: data-section-remove-id' => self::A_CLASS_OF_THE_OLD_LOOK,
        'resources/views/vendor-views/product/edit.blade.php :: when $product->digital_product_extensions && isset($product->digital_product_extensions[$digitalProductFileTypes])' => self::THE_KINDS_OF_A_FILE_ARE_READ_ONCE,
        'resources/views/vendor-views/product/edit.blade.php :: when $product->digital_product_file_types' => self::THE_KINDS_OF_A_FILE_ARE_READ_ONCE,
        'resources/views/vendor-views/product/edit.blade.php :: when $product->digital_product_file_types && count($product->digital_product_file_types) > 0' => self::THE_KINDS_OF_A_FILE_ARE_READ_ONCE,
        'resources/views/vendor-views/product/edit.blade.php :: when $product->product_type == \'digital\' && ($product->digital_product_file_types && count($product->digital_product_file_types) > 0)' => self::THE_KINDS_OF_A_FILE_ARE_READ_ONCE,
        'resources/views/vendor-views/product/add/_digital-ready-product-file.blade.php :: the whole page' => self::ONE_BENCH_OF_THE_SHOP,
        'resources/views/vendor-views/product/update/_digital-ready-product-file.blade.php :: the whole page' => self::ONE_BENCH_OF_THE_SHOP,
        'resources/views/vendor-views/product/partials/_sku-combinations.blade.php :: the whole page' => self::ONE_BENCH_OF_THE_SHOP,
        'resources/views/layouts/admin/component.blade.php :: form POST http://localhost/Backend-6Valley-eCommerce-CMS/admin/category/status' => 'a switch in a sample table: its form sent to the computer of whoever once built the kit, and now goes nowhere',
        'resources/views/layouts/admin/component.blade.php :: #deleteModal' => 'the window stands on the page of examples as it stood; the script of the blog categories no longer closes one of that name',
        'resources/themes/default/web-views/partials/_quick-view-data.blade.php :: data-placement' => self::A_THING_ONE_CAN_HOLD_IS_NOT_SAID_BY_A_LORRY,
        'resources/themes/default/web-views/partials/_quick-view-data.blade.php :: when $product->product_type == "physical"' => self::A_THING_ONE_CAN_HOLD_IS_NOT_SAID_BY_A_LORRY,
        'resources/themes/default/web-views/partials/_quick-view-data.blade.php :: when ($product->added_by == \'admin\' && (checkVendorAbility(type: \'inhouse\', status: \'temporary_close\') || checkVendorAbility(type: \'inhouse\', st…' => self::ASKED_ONCE_BY_THE_PART_OF_THE_PAGE_AND_THE_BAR,
        'resources/themes/default/web-views/products/details.blade.php :: data-placement' => self::A_THING_ONE_CAN_HOLD_IS_NOT_SAID_BY_A_LORRY,
        'resources/themes/default/web-views/products/details.blade.php :: when $product->discount_type == \'percent\'' => self::THE_SHARED_PRICE_KNOWS_BOTH,
        'resources/themes/default/web-views/products/details.blade.php :: when $product->discount_type ==\'flat\'' => self::THE_SHARED_PRICE_KNOWS_BOTH,
        'resources/themes/default/web-views/products/details.blade.php :: when $product->product_type == "physical"' => self::A_THING_ONE_CAN_HOLD_IS_NOT_SAID_BY_A_LORRY,
        'resources/themes/default/web-views/products/details.blade.php :: when $productDetails[\'product_type\'] == \'digital\' && $productDetails[\'digital_product_file_types\'] && count($productDetails[\'digital_product_fil…' => self::ASKED_ONCE_BY_THE_PART_OF_THE_PAGE_AND_THE_BAR,
        'resources/themes/default/web-views/products/details.blade.php :: when ($productDetails[\'product_type\'] == \'physical\')' => self::ASKED_ONCE_BY_THE_PART_OF_THE_PAGE_AND_THE_BAR,
        'resources/views/vendor-views/product/list.blade.php :: when $product->request_status == 2 && \Illuminate\Support\Facades\Schema::hasTable(\'product_moderation_events\')' => self::THE_REASONS_ARE_READ_TOGETHER,
        'resources/views/vendor-views/order/list.blade.php :: data-placement' => 'the sentence of a hint beside the title; it stands with the figure it belongs to',
        'resources/views/vendor-views/order/list.blade.php :: data-title' => 'the same hint',
        'resources/views/vendor-views/dashboard/index.blade.php :: #brand-text' => self::NO_SCRIPT_READ_THESE_COUNTS,
        'resources/views/vendor-views/dashboard/index.blade.php :: #brands-text' => self::NO_SCRIPT_READ_THESE_COUNTS,
        'resources/views/vendor-views/dashboard/index.blade.php :: #business-text' => self::NO_SCRIPT_READ_THESE_COUNTS,
        'resources/views/vendor-views/dashboard/index.blade.php :: #customer-text' => self::NO_SCRIPT_READ_THESE_COUNTS,
        'resources/views/vendor-views/dashboard/index.blade.php :: #customers-text' => self::NO_SCRIPT_READ_THESE_COUNTS,
        'resources/views/vendor-views/dashboard/index.blade.php :: #order-text' => self::NO_SCRIPT_READ_THESE_COUNTS,
        'resources/views/vendor-views/dashboard/index.blade.php :: #orders-text' => self::NO_SCRIPT_READ_THESE_COUNTS,
        'resources/views/vendor-views/dashboard/index.blade.php :: #product-text' => self::NO_SCRIPT_READ_THESE_COUNTS,
        'resources/views/vendor-views/dashboard/index.blade.php :: #products-text' => self::NO_SCRIPT_READ_THESE_COUNTS,
        'resources/views/vendor-views/dashboard/index.blade.php :: #store-text' => self::NO_SCRIPT_READ_THESE_COUNTS,
        'resources/views/vendor-views/dashboard/index.blade.php :: data-text' => self::NO_SCRIPT_READ_THESE_COUNTS,
        'resources/views/vendor-views/dashboard/index.blade.php :: #withdraw-method-url' => 'the fields of a way to be paid are asked for by the choice itself (data-route); the script that read this address looked for a field no page has',
        'resources/views/vendor-views/dashboard/index.blade.php :: route vendor.dashboard.method-list' => 'the fields of a way to be paid are asked for by the choice itself (data-route); the script that read this address looked for a field no page has',
        'resources/views/vendor-views/dashboard/index.blade.php :: #earn-statistics-data' => self::THE_EARNINGS_ARE_ONE_DRAWING,
        'resources/views/vendor-views/dashboard/index.blade.php :: data-commission-text' => self::THE_EARNINGS_ARE_ONE_DRAWING,
        'resources/views/vendor-views/dashboard/index.blade.php :: data-label' => self::THE_EARNINGS_ARE_ONE_DRAWING,
        'resources/views/vendor-views/dashboard/index.blade.php :: data-vendor-earn' => self::THE_EARNINGS_ARE_ONE_DRAWING,
        'resources/views/vendor-views/dashboard/index.blade.php :: data-vendor-text' => self::THE_EARNINGS_ARE_ONE_DRAWING,
        'resources/views/vendor-views/dashboard/index.blade.php :: field earn_statistics_label_count' => self::THE_EARNINGS_ARE_ONE_DRAWING,
        'resources/views/vendor-views/dashboard/index.blade.php :: .custom-select' => 'a class or a mark of the old field; the field stands there under the same name',
        'resources/views/vendor-views/dashboard/index.blade.php :: data-placement' => 'a class or a mark of the old field; the field stands there under the same name',
        'resources/views/vendor-views/dashboard/index.blade.php :: data-title' => 'a class or a mark of the old field; the field stands there under the same name',
        'resources/views/theme-sections/types/before_after.blade.php :: .ml-ba__after' => 'the photograph is still there under this name; the script moves the seam (--lk-at on the figure) and the sheet cuts the photograph at it',
        'resources/views/admin-views/order/invoice.blade.php :: .main-content' => self::THE_INVOICE_ASKS_AT_ITS_HEAD,
        'resources/views/admin-views/order/invoice.blade.php :: when $billingAddress->address_type ?? null' => self::THE_INVOICE_ASKS_AT_ITS_HEAD,
        'resources/views/admin-views/order/invoice.blade.php :: when $order->edited_status == 1 && $order?->latestEditHistory?->order_return_payment_status == "returned"' => self::THE_INVOICE_ASKS_AT_ITS_HEAD,
        'resources/views/admin-views/order/invoice.blade.php :: when $order->offlinePayments' => self::THE_INVOICE_ASKS_AT_ITS_HEAD,
        'resources/views/admin-views/order/invoice.blade.php :: when $order->order_type != \'default_type\'' => self::THE_INVOICE_ASKS_AT_ITS_HEAD,
        'resources/views/admin-views/order/invoice.blade.php :: when $order->order_type == \'POS\' || $order->order_type == \'pos\'' => self::THE_INVOICE_ASKS_AT_ITS_HEAD,
        'resources/views/admin-views/order/invoice.blade.php :: when $order->order_type == \'default_type\' && $order?->is_shipping_free != 1' => self::THE_INVOICE_ASKS_AT_ITS_HEAD,
        'resources/views/admin-views/order/invoice.blade.php :: when $order?->latestEditHistory?->order_due_payment_status == \'paid\'' => self::THE_INVOICE_ASKS_AT_ITS_HEAD,
        'resources/views/admin-views/order/invoice.blade.php :: when $order?->latestEditHistory?->order_return_payment_status == \'returned\'' => self::THE_INVOICE_ASKS_AT_ITS_HEAD,
        'resources/views/admin-views/order/invoice.blade.php :: when $order[\'edited_status\'] == 1 && $order?->latestEditHistory' => self::THE_INVOICE_ASKS_AT_ITS_HEAD,
        'resources/views/admin-views/order/invoice.blade.php :: when $order[\'edited_status\'] == 1 && ($order?->latestEditHistory?->order_due_payment_status == "paid" || $order?->latestEditHistory?->order_due_…' => self::THE_INVOICE_ASKS_AT_ITS_HEAD,
        'resources/views/admin-views/order/invoice.blade.php :: when $order[\'payment_method\'] == \'cash_on_delivery\' && $order[\'bring_change_amount\'] > 0' => self::THE_INVOICE_ASKS_AT_ITS_HEAD,
        'resources/views/admin-views/order/invoice.blade.php :: when $shipping->address_type ?? null' => self::THE_INVOICE_ASKS_AT_ITS_HEAD,
        'resources/views/admin-views/order/invoice.blade.php :: when isset($invoiceSettings[\'business_identity_status\']) && $invoiceSettings[\'business_identity_status\']' => self::THE_INVOICE_ASKS_AT_ITS_HEAD,
        'resources/views/admin-views/order/invoice.blade.php :: when isset($invoiceSettings[\'terms_and_condition\'])' => self::THE_INVOICE_ASKS_AT_ITS_HEAD,
        'resources/views/vendor-views/order/invoice.blade.php :: .main-content' => self::THE_INVOICE_ASKS_AT_ITS_HEAD,
        'resources/views/vendor-views/order/invoice.blade.php :: when $billingAddress->address_type ?? null' => self::THE_INVOICE_ASKS_AT_ITS_HEAD,
        'resources/views/vendor-views/order/invoice.blade.php :: when $order->edited_status == 1 && $order?->latestEditHistory?->order_return_payment_status == "returned"' => self::THE_INVOICE_ASKS_AT_ITS_HEAD,
        'resources/views/vendor-views/order/invoice.blade.php :: when $order->offlinePayments' => self::THE_INVOICE_ASKS_AT_ITS_HEAD,
        'resources/views/vendor-views/order/invoice.blade.php :: when $order->order_type != \'default_type\'' => self::THE_INVOICE_ASKS_AT_ITS_HEAD,
        'resources/views/vendor-views/order/invoice.blade.php :: when $order->order_type == \'POS\' || $order->order_type == \'pos\'' => self::THE_INVOICE_ASKS_AT_ITS_HEAD,
        'resources/views/vendor-views/order/invoice.blade.php :: when $order->order_type == \'default_type\' && $order?->is_shipping_free != 1' => self::THE_INVOICE_ASKS_AT_ITS_HEAD,
        'resources/views/vendor-views/order/invoice.blade.php :: when $order?->latestEditHistory?->order_due_payment_status == \'paid\'' => self::THE_INVOICE_ASKS_AT_ITS_HEAD,
        'resources/views/vendor-views/order/invoice.blade.php :: when $order?->latestEditHistory?->order_return_payment_status == \'returned\'' => self::THE_INVOICE_ASKS_AT_ITS_HEAD,
        'resources/views/vendor-views/order/invoice.blade.php :: when $order[\'edited_status\'] == 1 && $order?->latestEditHistory' => self::THE_INVOICE_ASKS_AT_ITS_HEAD,
        'resources/views/vendor-views/order/invoice.blade.php :: when $order[\'edited_status\'] == 1 && ($order?->latestEditHistory?->order_due_payment_status == "paid" || $order?->latestEditHistory?->order_due_…' => self::THE_INVOICE_ASKS_AT_ITS_HEAD,
        'resources/views/vendor-views/order/invoice.blade.php :: when $order[\'payment_method\'] == \'cash_on_delivery\' && $order[\'bring_change_amount\'] > 0' => self::THE_INVOICE_ASKS_AT_ITS_HEAD,
        'resources/views/vendor-views/order/invoice.blade.php :: when $shipping->address_type ?? null' => self::THE_INVOICE_ASKS_AT_ITS_HEAD,
        'resources/views/vendor-views/order/invoice.blade.php :: when isset($invoiceSettings[\'business_identity_status\']) && $invoiceSettings[\'business_identity_status\']' => self::THE_INVOICE_ASKS_AT_ITS_HEAD,
        'resources/views/vendor-views/order/invoice.blade.php :: when isset($invoiceSettings[\'terms_and_condition\'])' => self::THE_INVOICE_ASKS_AT_ITS_HEAD,
        'resources/themes/default/web-views/order/invoice.blade.php :: .main-content' => self::THE_INVOICE_ASKS_AT_ITS_HEAD,
        'resources/themes/default/web-views/order/invoice.blade.php :: when $order->edited_status == 1 && $order?->latestEditHistory?->order_return_payment_status == "returned"' => self::THE_INVOICE_ASKS_AT_ITS_HEAD,
        'resources/themes/default/web-views/order/invoice.blade.php :: when $order->offlinePayments' => self::THE_INVOICE_ASKS_AT_ITS_HEAD,
        'resources/themes/default/web-views/order/invoice.blade.php :: when $order->order_type != \'default_type\'' => self::THE_INVOICE_ASKS_AT_ITS_HEAD,
        'resources/themes/default/web-views/order/invoice.blade.php :: when $order->order_type == \'POS\' || $order->order_type == \'pos\'' => self::THE_INVOICE_ASKS_AT_ITS_HEAD,
        'resources/themes/default/web-views/order/invoice.blade.php :: when $order->order_type == \'default_type\' && $order?->is_shipping_free != 1' => self::THE_INVOICE_ASKS_AT_ITS_HEAD,
        'resources/themes/default/web-views/order/invoice.blade.php :: when $order?->latestEditHistory?->order_due_payment_status == \'paid\'' => self::THE_INVOICE_ASKS_AT_ITS_HEAD,
        'resources/themes/default/web-views/order/invoice.blade.php :: when $order?->latestEditHistory?->order_return_payment_status == \'returned\'' => self::THE_INVOICE_ASKS_AT_ITS_HEAD,
        'resources/themes/default/web-views/order/invoice.blade.php :: when $order[\'edited_status\'] == 1 && $order?->latestEditHistory' => self::THE_INVOICE_ASKS_AT_ITS_HEAD,
        'resources/themes/default/web-views/order/invoice.blade.php :: when $order[\'edited_status\'] == 1 && ($order?->latestEditHistory?->order_due_payment_status == "paid" || $order?->latestEditHistory?->order_due_…' => self::THE_INVOICE_ASKS_AT_ITS_HEAD,
        'resources/themes/default/web-views/order/invoice.blade.php :: when $order[\'payment_method\'] == \'cash_on_delivery\' && $order[\'bring_change_amount\'] > 0' => self::THE_INVOICE_ASKS_AT_ITS_HEAD,
        'resources/themes/default/web-views/order/invoice.blade.php :: when isset($invoiceSettings[\'business_identity_status\']) && $invoiceSettings[\'business_identity_status\']' => self::THE_INVOICE_ASKS_AT_ITS_HEAD,
        'resources/themes/default/web-views/order/invoice.blade.php :: when isset($invoiceSettings[\'terms_and_condition\'])' => self::THE_INVOICE_ASKS_AT_ITS_HEAD,
        'resources/views/admin-views/pos/order/order-details.blade.php :: #location_map_canvas' => self::THE_MAP_NOBODY_OPENED,
        'resources/views/admin-views/pos/order/order-details.blade.php :: .custom-select' => self::THE_SALE_IS_READ_ON_ITS_RECEIPT,
        'resources/views/admin-views/pos/order/order-details.blade.php :: data-placeholder' => self::THE_SALE_IS_READ_ON_ITS_RECEIPT,
        'resources/views/admin-views/pos/order/order-details.blade.php :: opens #fileUploadModal-{{ $detail[\'id\'] ?? \'\' }}' => self::THE_SALE_IS_READ_ON_ITS_RECEIPT,
        'resources/views/admin-views/pos/order/order-details.blade.php :: when $order->delivery_type != \'third_party_delivery\'' => self::THE_SALE_IS_READ_ON_ITS_RECEIPT,
        'resources/views/admin-views/pos/order/order-details.blade.php :: when $order->order_type == \'pos\' || $order->order_type == \'POS\'' => self::THE_SALE_IS_READ_ON_ITS_RECEIPT,
        'resources/views/admin-views/pos/order/order-details.blade.php :: when $productDetails && (($productDetails[\'product_type\'] ?? \'\') == \'digital\')' => self::THE_SALE_IS_READ_ON_ITS_RECEIPT,
        'resources/views/admin-views/pos/order/order-details.blade.php :: when ($order[\'order_status\'] ?? \'\')==\'delivered\' || ($order[\'order_status\'] ?? \'\')==\'confirmed\'' => self::THE_SALE_IS_READ_ON_ITS_RECEIPT,
        'resources/views/admin-views/pos/order/order-details.blade.php :: when ($order[\'order_status\'] ?? \'\')==\'failed\'' => self::THE_SALE_IS_READ_ON_ITS_RECEIPT,
        'resources/views/admin-views/pos/order/order-details.blade.php :: when ($order[\'order_status\'] ?? \'\')==\'pending\'' => self::THE_SALE_IS_READ_ON_ITS_RECEIPT,
        'resources/views/admin-views/pos/order/order-details.blade.php :: when ($order[\'order_status\'] ?? \'\')==\'processing\' || ($order[\'order_status\'] ?? \'\')==\'out_for_delivery\'' => self::THE_SALE_IS_READ_ON_ITS_RECEIPT,
        'resources/views/admin-views/pos/order/order-details.blade.php :: when ($order[\'order_type\'] ?? \'\') == \'POS\'' => self::THE_SALE_IS_READ_ON_ITS_RECEIPT,
        'resources/views/admin-views/pos/order/order-details.blade.php :: when ($order[\'payment_status\'] ?? \'\')==\'paid\'' => self::THE_SALE_IS_READ_ON_ITS_RECEIPT,
        'resources/views/admin-views/pos/order/order-details.blade.php :: when ($productDetails[\'digital_product_type\'] ?? \'\') == \'ready_after_sell\'' => self::THE_SALE_IS_READ_ON_ITS_RECEIPT,
        'resources/views/admin-views/pos/order/order-details.blade.php :: when isset($order[\'transaction_ref\']) && (($order[\'payment_method\'] ?? \'\') != \'cash_on_delivery\') && (($order[\'payment_method\'] ?? \'\') != \'pay_b…' => self::THE_SALE_IS_READ_ON_ITS_RECEIPT,
        'resources/views/admin-views/pos/order/order-details.blade.php :: when isset($productDetails[\'digital_product_type\']) && ($productDetails[\'digital_product_type\'] ?? \'\') == \'ready_after_sell\'' => self::THE_SALE_IS_READ_ON_ITS_RECEIPT,
        'resources/views/admin-views/telemetry/developer-endpoint.blade.php :: when $endpoint[\'auth\'][\'header\']' => self::THE_KEY_IS_SHOWN_ONLY_WHERE_IT_IS_A_HEADER,
        'resources/views/admin-views/telemetry/developer/customer_app.blade.php :: when $endpoint[\'auth\'][\'optional_auth\'] ?? false' => self::THE_WORDS_ARE_CHOSEN_IN_THE_PART,
        'resources/views/admin-views/telemetry/developer/customer_app.blade.php :: when $endpoint[\'auth\'][\'required\']' => self::THE_WORDS_ARE_CHOSEN_IN_THE_PART,
        'resources/views/admin-views/telemetry/developer/delivery_app.blade.php :: when $endpoint[\'auth\'][\'optional_auth\'] ?? false' => self::THE_WORDS_ARE_CHOSEN_IN_THE_PART,
        'resources/views/admin-views/telemetry/developer/delivery_app.blade.php :: when $endpoint[\'auth\'][\'required\']' => self::THE_WORDS_ARE_CHOSEN_IN_THE_PART,
        'resources/views/admin-views/telemetry/developer/deprecations.blade.php :: when $endpoint[\'auth\'][\'optional_auth\'] ?? false' => self::THE_WORDS_ARE_CHOSEN_IN_THE_PART,
        'resources/views/admin-views/telemetry/developer/deprecations.blade.php :: when $endpoint[\'auth\'][\'required\']' => self::THE_WORDS_ARE_CHOSEN_IN_THE_PART,
        'resources/views/admin-views/telemetry/developer/explorer.blade.php :: when $endpoint[\'auth\'][\'optional_auth\'] ?? false' => self::THE_WORDS_ARE_CHOSEN_IN_THE_PART,
        'resources/views/admin-views/telemetry/developer/explorer.blade.php :: when $endpoint[\'auth\'][\'required\']' => self::THE_WORDS_ARE_CHOSEN_IN_THE_PART,
        'resources/views/admin-views/telemetry/developer/pagination.blade.php :: when $endpoint[\'auth\'][\'optional_auth\'] ?? false' => self::THE_WORDS_ARE_CHOSEN_IN_THE_PART,
        'resources/views/admin-views/telemetry/developer/pagination.blade.php :: when $endpoint[\'auth\'][\'required\']' => self::THE_WORDS_ARE_CHOSEN_IN_THE_PART,
        'resources/views/admin-views/telemetry/developer/partner.blade.php :: when $endpoint[\'auth\'][\'optional_auth\'] ?? false' => self::THE_WORDS_ARE_CHOSEN_IN_THE_PART,
        'resources/views/admin-views/telemetry/developer/partner.blade.php :: when $endpoint[\'auth\'][\'required\']' => self::THE_WORDS_ARE_CHOSEN_IN_THE_PART,
        'resources/views/admin-views/telemetry/developer/uploads.blade.php :: when $endpoint[\'auth\'][\'optional_auth\'] ?? false' => self::THE_WORDS_ARE_CHOSEN_IN_THE_PART,
        'resources/views/admin-views/telemetry/developer/uploads.blade.php :: when $endpoint[\'auth\'][\'required\']' => self::THE_WORDS_ARE_CHOSEN_IN_THE_PART,
        'resources/views/admin-views/telemetry/developer/uploads.blade.php :: when ($field[\'type\'] ?? null) === \'file\'' => self::THE_WORDS_ARE_CHOSEN_IN_THE_PART,
        'resources/views/admin-views/telemetry/developer/vendor_app.blade.php :: when $endpoint[\'auth\'][\'optional_auth\'] ?? false' => self::THE_WORDS_ARE_CHOSEN_IN_THE_PART,
        'resources/views/admin-views/telemetry/developer/vendor_app.blade.php :: when $endpoint[\'auth\'][\'required\']' => self::THE_WORDS_ARE_CHOSEN_IN_THE_PART,
        'resources/views/admin-views/telemetry/developer-endpoint.blade.php :: data-console-field' => self::THE_SCRIPT_OF_THE_MANUAL_STANDS_IN_ITS_AREA,
        'resources/views/admin-views/telemetry/developer-endpoint.blade.php :: data-console-path' => self::THE_SCRIPT_OF_THE_MANUAL_STANDS_IN_ITS_AREA,
        'resources/views/admin-views/telemetry/developer-endpoint.blade.php :: data-copy-target' => self::THE_SCRIPT_OF_THE_MANUAL_STANDS_IN_ITS_AREA,
        'resources/views/admin-views/telemetry/developer-endpoint.blade.php :: data-panel' => self::THE_SCRIPT_OF_THE_MANUAL_STANDS_IN_ITS_AREA,
        'resources/views/admin-views/telemetry/developer-endpoint.blade.php :: data-tab' => self::THE_SCRIPT_OF_THE_MANUAL_STANDS_IN_ITS_AREA,
        'resources/views/admin-views/seo-settings/templates.blade.php :: #description_template' => self::THE_WORDS_OF_A_PATTERN_ARE_COUNTED_BY_THE_FORM,
        'resources/views/admin-views/seo-settings/templates.blade.php :: #title_template' => self::THE_WORDS_OF_A_PATTERN_ARE_COUNTED_BY_THE_FORM,
        'resources/views/admin-views/seo-settings/robots-meta-content-view.blade.php :: .title' => self::A_CLASS_OF_THE_OLD_LOOK,
        'resources/views/admin-views/seo-settings/robots-meta-content.blade.php :: .custom-select' => self::A_CLASS_OF_THE_OLD_LOOK,
        'resources/views/admin-views/seo-settings/robots-meta-content.blade.php :: .title' => self::A_CLASS_OF_THE_OLD_LOOK,
        'resources/views/admin-views/seo-settings/sitemap.blade.php :: .custom_upload_input' => self::A_CLASS_OF_THE_OLD_LOOK,
        'resources/views/admin-views/seo-settings/sitemap.blade.php :: .placeholder-image' => self::A_CLASS_OF_THE_OLD_LOOK,
        'resources/views/admin-views/marketplace/product-moderation.blade.php :: #note' => self::THE_SCRIPT_OF_THE_ROADS_ASKS_THE_FORM_ITSELF,
        'resources/views/admin-views/seo-settings/redirects.blade.php :: #from_path' => self::THE_SCRIPT_OF_THE_ROADS_ASKS_THE_FORM_ITSELF,
        'resources/views/admin-views/seo-settings/redirects.blade.php :: #match_type' => self::THE_SCRIPT_OF_THE_ROADS_ASKS_THE_FORM_ITSELF,
        'resources/views/admin-views/seo-settings/redirects.blade.php :: #note' => self::THE_SCRIPT_OF_THE_ROADS_ASKS_THE_FORM_ITSELF,
        'resources/views/admin-views/seo-settings/redirects.blade.php :: #redirect-cancel-edit' => self::THE_SCRIPT_OF_THE_ROADS_ASKS_THE_FORM_ITSELF,
        'resources/views/admin-views/seo-settings/redirects.blade.php :: #redirect-form' => self::THE_SCRIPT_OF_THE_ROADS_ASKS_THE_FORM_ITSELF,
        'resources/views/admin-views/seo-settings/redirects.blade.php :: #status_code' => self::THE_SCRIPT_OF_THE_ROADS_ASKS_THE_FORM_ITSELF,
        'resources/views/admin-views/seo-settings/redirects.blade.php :: #to_path' => self::THE_SCRIPT_OF_THE_ROADS_ASKS_THE_FORM_ITSELF,
        'resources/views/admin-views/seo-settings/redirects.blade.php :: data-active' => self::THE_SCRIPT_OF_THE_ROADS_ASKS_THE_FORM_ITSELF,
        'resources/views/admin-views/seo-settings/redirects.blade.php :: data-match' => self::THE_SCRIPT_OF_THE_ROADS_ASKS_THE_FORM_ITSELF,
        'resources/views/admin-views/seo-settings/redirects.blade.php :: data-note' => self::THE_SCRIPT_OF_THE_ROADS_ASKS_THE_FORM_ITSELF,
        'resources/views/admin-views/seo-settings/web-master-tool.blade.php :: field baidu_webmaster_code' => self::A_FIELD_WHOSE_NAME_IS_MADE_IN_A_LINE_FOR_EACH,
        'resources/views/admin-views/seo-settings/web-master-tool.blade.php :: field bing_webmaster_code' => self::A_FIELD_WHOSE_NAME_IS_MADE_IN_A_LINE_FOR_EACH,
        'resources/views/admin-views/seo-settings/web-master-tool.blade.php :: field google_search_console_code' => self::A_FIELD_WHOSE_NAME_IS_MADE_IN_A_LINE_FOR_EACH,
        'resources/views/admin-views/seo-settings/web-master-tool.blade.php :: field yandex_webmaster_code' => self::A_FIELD_WHOSE_NAME_IS_MADE_IN_A_LINE_FOR_EACH,
        'resources/views/admin-views/integrations/otpsettings.blade.php :: #device-settings' => self::THE_SCRIPT_OF_THE_CODES_STANDS_IN_ITS_AREA,
        'resources/views/admin-views/integrations/otpsettings.blade.php :: #gateway-settings' => self::THE_SCRIPT_OF_THE_CODES_STANDS_IN_ITS_AREA,
        'resources/views/admin-views/integrations/otpsettings.blade.php :: #sms-settings' => self::THE_SCRIPT_OF_THE_CODES_STANDS_IN_ITS_AREA,
        'resources/views/admin-views/integrations/otpsettings.blade.php :: #sms_mode' => self::THE_SCRIPT_OF_THE_CODES_STANDS_IN_ITS_AREA,
        'resources/views/admin-views/integrations/otpsettings.blade.php :: #whatsapp-settings' => self::THE_SCRIPT_OF_THE_CODES_STANDS_IN_ITS_AREA,
        'resources/views/admin-views/integrations/otpsettings.blade.php :: #zender-test-alert' => self::THE_SCRIPT_OF_THE_CODES_STANDS_IN_ITS_AREA,
        'resources/views/admin-views/integrations/otpsettings.blade.php :: #zender_test_button' => self::THE_SCRIPT_OF_THE_CODES_STANDS_IN_ITS_AREA,
        'resources/views/admin-views/integrations/otpsettings.blade.php :: #zender_test_phone' => self::THE_SCRIPT_OF_THE_CODES_STANDS_IN_ITS_AREA,
        'resources/views/admin-views/integrations/otpsettings.blade.php :: #zender_type' => self::THE_SCRIPT_OF_THE_CODES_STANDS_IN_ITS_AREA,
        'resources/views/admin-views/commerce/campaigns.blade.php :: #cp-add-override' => self::THE_FOUR_PLACES_STAND_OPEN,
        'resources/views/admin-views/commerce/campaigns.blade.php :: when $campaign->status === \'scheduled\'' => self::THE_NEXT_STEP_OF_A_CAMPAIGN,
        'resources/views/admin-views/pos/index.blade.php :: #product_form' => self::THE_WINDOW_NOBODY_OPENED,
        'resources/views/admin-views/pos/index.blade.php :: .action-clear-cart' => self::ONLY_THIS_RECEIPT_IS_EMPTIED,
        'resources/views/admin-views/pos/index.blade.php :: form GET {{ route(\'admin.pos.clear-cart-ids\') }}' => self::ONLY_THIS_RECEIPT_IS_EMPTIED,
        'resources/views/admin-views/pos/index.blade.php :: .js-form-search' => self::THE_COUNTER_ASKS_ONCE,
        'resources/views/admin-views/pos/index.blade.php :: .nav--tab' => self::THE_COUNTER_ASKS_ONCE,
        'resources/views/admin-views/pos/index.blade.php :: .search-with-icon' => self::THE_COUNTER_ASKS_ONCE,
        'resources/views/admin-views/pos/index.blade.php :: form POST {{route(\'admin.customer.add\') }}' => self::THE_WINDOW_NOBODY_OPENED,
        'resources/views/admin-views/pos/index.blade.php :: when !empty(request(\'filter_sort_by\')) || !empty(request(\'filter_product_types\')) || !empty(request(\'product_status\')) || !empty(request(\'filter…' => self::THE_COUNTER_ASKS_ONCE,
        'resources/views/vendor-views/pos/index.blade.php :: when ($detail->product->product_type ?? \'\') == \'physical\' && $detailVariationCount > 0' => self::ONE_RECEIPT_AT_EVERY_COUNTER,
        'resources/views/vendor-views/pos/index.blade.php :: when ($systemTaxConfig[\'SystemTaxVat\'][\'is_active\'] ?? false) && !($systemTaxConfig[\'is_included\'] ?? false)' => self::ONE_RECEIPT_AT_EVERY_COUNTER,
        'resources/views/vendor-views/pos/index.blade.php :: when getProductPriceByType(product: $product, type: \'discount\', result: \'value\') > 0' => self::THE_COUNTER_ASKS_ONCE,
        'resources/views/vendor-views/pos/index.blade.php :: when in_array(strtolower($order->order_type ?? \'\'), [\'pos\'])' => self::ONE_RECEIPT_AT_EVERY_COUNTER,
        'resources/views/vendor-views/pos/index.blade.php :: when request()->query(\'product_type\') && request()->query(\'product_type\') == \'digital\'' => self::THE_COUNTER_ASKS_ONCE,
        'resources/views/vendor-views/pos/partials/_quick-view.blade.php :: .alert--message' => self::THE_COUNTER_ASKS_ONCE,
        'resources/views/vendor-views/pos/partials/_quick-view.blade.php :: data-placement' => self::THE_COUNTER_ASKS_ONCE,
        'resources/views/vendor-views/pos/partials/_quick-view.blade.php :: data-toggle' => self::THE_COUNTER_ASKS_ONCE,
        'resources/views/vendor-views/pos/partials/_quick-view.blade.php :: when !empty($selectedAuthorNames)' => self::THE_COUNTER_ASKS_ONCE,
        'resources/views/vendor-views/pos/partials/_quick-view.blade.php :: when !empty($selectedPublisherNames)' => self::THE_COUNTER_ASKS_ONCE,
        'resources/views/vendor-views/pos/partials/_quick-view.blade.php :: when $product->discount_type === \'percent\'' => self::THE_COUNTER_ASKS_ONCE,
        'resources/views/vendor-views/pos/partials/_quick-view.blade.php :: when $product->product_type == \'digital\'' => self::THE_COUNTER_ASKS_ONCE,
        'resources/views/vendor-views/pos/partials/_quick-view.blade.php :: when $product->product_type == \'physical\' && $product?->brand' => self::THE_COUNTER_ASKS_ONCE,
        'resources/views/vendor-views/pos/partials/_quick-view.blade.php :: when $product->product_type === \'physical\'' => self::THE_COUNTER_ASKS_ONCE,
        'resources/views/vendor-views/pos/partials/_quick-view.blade.php :: when $product[\'product_type\'] == \'digital\' && $product[\'digital_product_file_types\'] && count($product[\'digital_product_file_types\']) > 0 && $pr…' => self::THE_COUNTER_ASKS_ONCE,
        'resources/views/vendor-views/pos/partials/_search-product.blade.php :: .product-id' => self::THE_COUNTER_ASKS_ONCE,
        'resources/views/vendor-views/pos/partials/modals/_print-invoice.blade.php :: the whole page' => self::THE_WINDOW_NOBODY_OPENED,
        'resources/views/admin-views/pos/index.blade.php :: when $detail->product->product_type == \'physical\' && $detailVariationCount > 0' => self::THE_COUNTER_ASKS_ONCE,
        'resources/views/admin-views/pos/index.blade.php :: when $order->order_type == \'pos\' || $order->order_type == \'POS\'' => self::THE_COUNTER_ASKS_ONCE,
        'resources/views/admin-views/pos/index.blade.php :: when $product->product_type === \'physical\' && max(0, $product->current_stock) > 0' => self::THE_COUNTER_ASKS_ONCE,
        'resources/views/admin-views/pos/index.blade.php :: when getProductPriceByType(product: $product, type: \'discount\', result: \'value\') > 0' => self::THE_COUNTER_ASKS_ONCE,
        'resources/views/admin-views/pos/index.blade.php :: when request()->query(\'product_type\') && request()->query(\'product_type\') == \'digital\'' => self::THE_COUNTER_ASKS_ONCE,
        'resources/views/admin-views/pos/partials/_quick-view.blade.php :: .alert--message' => self::THE_COUNTER_ASKS_ONCE,
        'resources/views/admin-views/pos/partials/_quick-view.blade.php :: when !empty($selectedAuthorNames)' => self::THE_COUNTER_ASKS_ONCE,
        'resources/views/admin-views/pos/partials/_quick-view.blade.php :: when !empty($selectedPublisherNames)' => self::THE_COUNTER_ASKS_ONCE,
        'resources/views/admin-views/pos/partials/_quick-view.blade.php :: when $product->discount_type === \'percent\'' => self::THE_COUNTER_ASKS_ONCE,
        'resources/views/admin-views/pos/partials/_quick-view.blade.php :: when $product->product_type == \'digital\'' => self::THE_COUNTER_ASKS_ONCE,
        'resources/views/admin-views/pos/partials/_quick-view.blade.php :: when $product->product_type == \'physical\' && $product?->brand' => self::THE_COUNTER_ASKS_ONCE,
        'resources/views/admin-views/pos/partials/_quick-view.blade.php :: when $product->product_type === \'physical\'' => self::THE_COUNTER_ASKS_ONCE,
        'resources/views/admin-views/pos/partials/_quick-view.blade.php :: when $product[\'product_type\'] == \'digital\' && $product[\'digital_product_file_types\'] && count($product[\'digital_product_file_types\']) > 0 && $pr…' => self::THE_COUNTER_ASKS_ONCE,
        'resources/views/admin-views/pos/partials/_search-product.blade.php :: .product-id' => self::THE_COUNTER_ASKS_ONCE,
        'resources/views/admin-views/pos/partials/modals/_print-invoice.blade.php :: the whole page' => self::THE_WINDOW_NOBODY_OPENED,
        'resources/views/admin-views/pos/index.blade.php :: #offcanvasAddNewCustomer' => self::THE_WINDOW_NOBODY_OPENED,
        'resources/views/vendor-views/pos/index.blade.php :: #offcanvasAddNewCustomer' => self::THE_WINDOW_NOBODY_OPENED,
        'resources/views/vendor-views/pos/index.blade.php :: .offcanvasAddNewCustomer' => self::THE_WINDOW_NOBODY_OPENED,
        'resources/views/vendor-views/pos/index.blade.php :: .action-clear-cart' => self::ONLY_THIS_RECEIPT_IS_EMPTIED,
        'resources/views/vendor-views/pos/index.blade.php :: form GET {{ route(\'vendor.pos.clear-cart-ids\') }}' => self::ONLY_THIS_RECEIPT_IS_EMPTIED,
        'resources/views/vendor-views/pos/index.blade.php :: .js-form-search' => self::THE_COUNTER_ASKS_ONCE,
        'resources/views/vendor-views/pos/index.blade.php :: .nav--tab' => self::THE_COUNTER_ASKS_ONCE,
        'resources/views/vendor-views/pos/index.blade.php :: .phone-input-with-country-picker' => self::THE_COUNTER_ASKS_ONCE,
        'resources/views/vendor-views/pos/index.blade.php :: .search-with-icon' => self::THE_COUNTER_ASKS_ONCE,
        'resources/views/vendor-views/pos/index.blade.php :: data-title' => self::THE_COUNTER_ASKS_ONCE,
        'resources/views/vendor-views/pos/index.blade.php :: when !empty(request(\'filter_sort_by\')) || !empty(request(\'product_status\')) || !empty(request(\'filter_shop_ids\')) || !empty(request(\'filter_bran…' => self::THE_COUNTER_ASKS_ONCE,
        'resources/views/vendor-views/pos/index.blade.php :: when $product->product_type === \'physical\' && max(0, $product->current_stock) > 0' => self::THE_COUNTER_ASKS_ONCE,
        'resources/views/admin-views/business-settings/email-template/index.blade.php :: opens #{{ $lang }}-form' => self::ONE_SWITCH_FOR_ALL_THE_SHEETS,
        'resources/views/admin-views/business-settings/email-template/index.blade.php :: field pages[cancellation_policy]' => self::A_FIELD_WHOSE_NAME_IS_MADE_IN_A_LINE_FOR_EACH,
        'resources/views/admin-views/business-settings/email-template/index.blade.php :: field pages[contact_us]' => self::A_FIELD_WHOSE_NAME_IS_MADE_IN_A_LINE_FOR_EACH,
        'resources/views/admin-views/business-settings/email-template/index.blade.php :: field pages[privacy_policy]' => self::A_FIELD_WHOSE_NAME_IS_MADE_IN_A_LINE_FOR_EACH,
        'resources/views/admin-views/business-settings/email-template/index.blade.php :: field pages[refund_policy]' => self::A_FIELD_WHOSE_NAME_IS_MADE_IN_A_LINE_FOR_EACH,
        'resources/views/admin-views/business-settings/email-template/index.blade.php :: .instruction-carousel' => self::A_WINDOW_NOBODY_COULD_OPEN,
        'resources/views/admin-views/business-settings/email-template/index.blade.php :: .instruction-pagination' => self::A_WINDOW_NOBODY_COULD_OPEN,
        'resources/views/admin-views/business-settings/email-template/index.blade.php :: .instruction-pagination-custom' => self::A_WINDOW_NOBODY_COULD_OPEN,
        'resources/views/admin-views/business-settings/email-template/index.blade.php :: .swiper-button-next' => self::A_WINDOW_NOBODY_COULD_OPEN,
        'resources/views/admin-views/business-settings/email-template/index.blade.php :: .swiper-button-prev' => self::A_WINDOW_NOBODY_COULD_OPEN,
        'resources/views/admin-views/business-settings/email-template/index.blade.php :: .swiper-slide' => self::A_WINDOW_NOBODY_COULD_OPEN,
        'resources/themes/default/web-views/home.blade.php :: .get-view-by-onclick' => self::THE_SHELF_DRAWS_THE_CARD_OF_THE_THEME,
        'resources/themes/default/web-views/home.blade.php :: .title' => self::THE_SHELF_DRAWS_THE_CARD_OF_THE_THEME,
        'resources/themes/default/web-views/home.blade.php :: data-bg-img' => self::THE_SHELF_DRAWS_THE_CARD_OF_THE_THEME,
        'resources/themes/default/web-views/home.blade.php :: data-link' => self::THE_SHELF_DRAWS_THE_CARD_OF_THE_THEME,
        'resources/themes/default/web-views/home.blade.php :: setting decimal_point_settings' => self::THE_SHELF_DRAWS_THE_CARD_OF_THE_THEME,
        'resources/themes/default/web-views/home.blade.php :: when $product->product_type == \'digital\'' => self::THE_SHELF_DRAWS_THE_CARD_OF_THE_THEME,
        'resources/themes/default/web-views/home.blade.php :: when $product->product_type == \'physical\' && $product->current_stock <= 0' => self::THE_SHELF_DRAWS_THE_CARD_OF_THE_THEME,
        'resources/themes/default/web-views/home.blade.php :: when $recommendedProduct->discount_type == \'percent\'' => self::THE_HOME_ASKS_IT_IN_OTHER_WORDS,
        'resources/themes/default/web-views/home.blade.php :: when $recommendedProduct->discount_type ==\'flat\'' => self::THE_HOME_ASKS_IT_IN_OTHER_WORDS,
        'resources/themes/default/web-views/home.blade.php :: when $value[\'status\'] == 1 && !empty($value[\'title\'])' => self::THE_HOME_ASKS_IT_IN_OTHER_WORDS,
        'resources/themes/default/web-views/home.blade.php :: when checkVendorAbility(type: \'vendor\', status: \'temporary_close\', vendor: $vendorData)' => self::THE_HOME_ASKS_IT_IN_OTHER_WORDS,
        'resources/themes/default/web-views/home.blade.php :: when checkVendorAbility(type: \'vendor\', status: \'vacation_status\', vendor: $vendorData)' => self::THE_HOME_ASKS_IT_IN_OTHER_WORDS,
        'resources/themes/default/web-views/home.blade.php :: when count($bannerTypeFooterBanner) > 0 && count($bannerTypeFooterBanner) == 1' => self::THE_HOME_ASKS_IT_IN_OTHER_WORDS,
        'resources/themes/default/web-views/home.blade.php :: when count($bannerTypeFooterBanner) > 1' => self::THE_HOME_ASKS_IT_IN_OTHER_WORDS,
        'resources/themes/default/web-views/home.blade.php :: when function_exists(\'getCheckAddonPublishedStatus\') && getCheckAddonPublishedStatus(moduleName: \'Auction\') && getWebConfig(name: \'auction_featu…' => self::THE_HOME_ASKS_IT_IN_OTHER_WORDS,
        'resources/themes/default/web-views/home.blade.php :: when getProductPriceByType(product: $bestSellItem, type: \'discount\', result: \'value\') > 0' => self::THE_SHELF_DRAWS_THE_CARD_OF_THE_THEME,
        'resources/themes/default/web-views/home.blade.php :: when getProductPriceByType(product: $dealOfTheDay?->product, type: \'discount\', result: \'value\') > 0' => self::THE_SHELF_DRAWS_THE_CARD_OF_THE_THEME,
        'resources/themes/default/web-views/home.blade.php :: when getProductPriceByType(product: $product, type: \'discount\', result: \'value\') > 0' => self::THE_SHELF_DRAWS_THE_CARD_OF_THE_THEME,
        'resources/themes/default/web-views/home.blade.php :: when isset($recommendedProduct->discount_type)' => self::THE_HOME_ASKS_IT_IN_OTHER_WORDS,
        'resources/views/admin-views/file-manager/index.blade.php :: .progress-bar-container' => self::A_BAR_THAT_NEVER_MOVED,
        'resources/views/admin-views/file-manager/index.blade.php :: .upload-progress-bar' => self::A_BAR_THAT_NEVER_MOVED,
        'resources/views/admin-views/file-manager/index.blade.php :: .upload-progress-label' => self::A_BAR_THAT_NEVER_MOVED,
        'resources/views/admin-views/file-manager/index.blade.php :: when $singleItem[\'type\'] == \'Folder\' || $singleItem[\'type\'] == \'folder\'' => self::A_PICTURE_FOR_EACH_KIND_OF_FILE,
        'resources/views/admin-views/system-setup/addons/index.blade.php :: when $addonData[\'is_published\']' => self::THE_WORDS_ARE_CHOSEN_IN_THE_PART,
        'resources/views/admin-views/system-setup/addons/index.blade.php :: when $addonData[\'is_published\'] == 1' => self::THE_WORDS_ARE_CHOSEN_IN_THE_PART,
        'resources/views/admin-views/system-setup/addons/index.blade.php :: when isset($addonData[\'module_name\'])' => self::THE_WORDS_ARE_CHOSEN_IN_THE_PART,
        'resources/views/admin-views/file-manager/index.blade.php :: .shortname' => self::A_CLASS_OF_THE_OLD_LOOK,
        'resources/views/admin-views/file-manager/index.blade.php :: .text' => self::A_CLASS_OF_THE_OLD_LOOK,
        'resources/views/admin-views/file-manager/index.blade.php :: .upload-file-textbox' => self::A_CLASS_OF_THE_OLD_LOOK,
        'resources/views/admin-views/file-manager/index.blade.php :: .view-img-wrap' => self::A_CLASS_OF_THE_OLD_LOOK,
        'resources/views/admin-views/system-setup/addons/addon-activation.blade.php :: .view-btn' => self::A_CLASS_OF_THE_OLD_LOOK,
        'resources/views/admin-views/system-setup/addons/addon-activation.blade.php :: .view-details' => self::A_CLASS_OF_THE_OLD_LOOK,
        'resources/views/admin-views/system-setup/addons/addon-activation.blade.php :: .view-details-container' => self::A_CLASS_OF_THE_OLD_LOOK,
        'resources/views/admin-views/file-manager/index.blade.php :: when $fileItem[\'type\'] == \'application\' && $fileItem[\'extension\'] == \'docx\'' => self::A_PICTURE_FOR_EACH_KIND_OF_FILE,
        'resources/views/admin-views/file-manager/index.blade.php :: when $fileItem[\'type\'] == \'application\' && $fileItem[\'extension\'] == \'pdf\'' => self::A_PICTURE_FOR_EACH_KIND_OF_FILE,
        'resources/views/admin-views/file-manager/index.blade.php :: when $fileItem[\'type\'] == \'application\' && $fileItem[\'extension\'] == \'xlsx\'' => self::A_PICTURE_FOR_EACH_KIND_OF_FILE,
        'resources/views/admin-views/file-manager/index.blade.php :: when $fileItem[\'type\'] == \'application\' && $fileItem[\'extension\'] == \'zip\'' => self::A_PICTURE_FOR_EACH_KIND_OF_FILE,
        'resources/views/admin-views/file-manager/index.blade.php :: when $fileItem[\'type\'] == \'application\' && ($fileItem[\'extension\'] == \'pptx\' || $fileItem[\'extension\'] == \'ppt\')' => self::A_PICTURE_FOR_EACH_KIND_OF_FILE,
        'resources/views/admin-views/file-manager/index.blade.php :: when $fileItem[\'type\'] == \'audio\'' => self::A_PICTURE_FOR_EACH_KIND_OF_FILE,
        'resources/views/admin-views/file-manager/index.blade.php :: when $fileItem[\'type\'] == \'text\'' => self::A_PICTURE_FOR_EACH_KIND_OF_FILE,
        'resources/views/admin-views/file-manager/index.blade.php :: when $fileItem[\'type\'] == \'video\'' => self::A_PICTURE_FOR_EACH_KIND_OF_FILE,
        'resources/views/admin-views/file-manager/index.blade.php :: when $recentFile[\'type\'] == \'application\' && $recentFile[\'extension\'] == \'docx\'' => self::A_PICTURE_FOR_EACH_KIND_OF_FILE,
        'resources/views/admin-views/file-manager/index.blade.php :: when $recentFile[\'type\'] == \'application\' && $recentFile[\'extension\'] == \'pdf\'' => self::A_PICTURE_FOR_EACH_KIND_OF_FILE,
        'resources/views/admin-views/file-manager/index.blade.php :: when $recentFile[\'type\'] == \'application\' && $recentFile[\'extension\'] == \'xlsx\'' => self::A_PICTURE_FOR_EACH_KIND_OF_FILE,
        'resources/views/admin-views/file-manager/index.blade.php :: when $recentFile[\'type\'] == \'application\' && $recentFile[\'extension\'] == \'zip\'' => self::A_PICTURE_FOR_EACH_KIND_OF_FILE,
        'resources/views/admin-views/file-manager/index.blade.php :: when $recentFile[\'type\'] == \'application\' && ($recentFile[\'extension\'] == \'pptx\' || $recentFile[\'extension\'] == \'ppt\')' => self::A_PICTURE_FOR_EACH_KIND_OF_FILE,
        'resources/views/admin-views/file-manager/index.blade.php :: when $recentFile[\'type\'] == \'audio\'' => self::A_PICTURE_FOR_EACH_KIND_OF_FILE,
        'resources/views/admin-views/file-manager/index.blade.php :: when $recentFile[\'type\'] == \'text\'' => self::A_PICTURE_FOR_EACH_KIND_OF_FILE,
        'resources/views/admin-views/file-manager/index.blade.php :: when $recentFile[\'type\'] == \'video\'' => self::A_PICTURE_FOR_EACH_KIND_OF_FILE,
        'resources/views/admin-views/system-setup/environment-index.blade.php :: field app_name' => self::A_FIELD_WHOSE_NAME_IS_MADE_IN_A_LINE_FOR_EACH,
        'resources/views/admin-views/system-setup/environment-index.blade.php :: field app_url' => self::A_FIELD_WHOSE_NAME_IS_MADE_IN_A_LINE_FOR_EACH,
        'resources/views/admin-views/system-setup/environment-index.blade.php :: field db_connection' => self::A_FIELD_WHOSE_NAME_IS_MADE_IN_A_LINE_FOR_EACH,
        'resources/views/admin-views/system-setup/environment-index.blade.php :: field db_database' => self::A_FIELD_WHOSE_NAME_IS_MADE_IN_A_LINE_FOR_EACH,
        'resources/views/admin-views/system-setup/environment-index.blade.php :: field db_host' => self::A_FIELD_WHOSE_NAME_IS_MADE_IN_A_LINE_FOR_EACH,
        'resources/views/admin-views/system-setup/environment-index.blade.php :: field db_password' => self::A_FIELD_WHOSE_NAME_IS_MADE_IN_A_LINE_FOR_EACH,
        'resources/views/admin-views/system-setup/environment-index.blade.php :: field db_port' => self::A_FIELD_WHOSE_NAME_IS_MADE_IN_A_LINE_FOR_EACH,
        'resources/views/admin-views/system-setup/environment-index.blade.php :: field db_username' => self::A_FIELD_WHOSE_NAME_IS_MADE_IN_A_LINE_FOR_EACH,
        'resources/views/admin-views/system-setup/environment-index.blade.php :: .custom-select' => self::A_BLOCK_NOBODY_COULD_SEE,
        'resources/views/admin-views/system-setup/environment-index.blade.php :: data-placeholder' => self::A_BLOCK_NOBODY_COULD_SEE,
        'resources/views/admin-views/system-setup/environment-index.blade.php :: field force_https' => self::A_BLOCK_NOBODY_COULD_SEE,
        'resources/views/admin-views/system-setup/environment-index.blade.php :: field optimize_type' => self::A_BLOCK_NOBODY_COULD_SEE,
        'resources/views/admin-views/system-setup/environment-index.blade.php :: field status' => self::A_BLOCK_NOBODY_COULD_SEE,
        'resources/views/admin-views/system-setup/environment-index.blade.php :: form POST {{ route(\'admin.system-setup.optimize-system\') }}' => self::A_BLOCK_NOBODY_COULD_SEE,
        'resources/views/admin-views/system-setup/environment-index.blade.php :: form POST {{route(\'admin.system-setup.environment-https-setup\') }}' => self::A_BLOCK_NOBODY_COULD_SEE,
        'resources/views/admin-views/system-setup/environment-index.blade.php :: form POST {{route(\'admin.system-setup.install-passport\') }}' => self::A_BLOCK_NOBODY_COULD_SEE,
        'resources/views/admin-views/system-setup/environment-index.blade.php :: route admin.system-setup.environment-https-setup' => self::A_BLOCK_NOBODY_COULD_SEE,
        'resources/views/admin-views/system-setup/environment-index.blade.php :: route admin.system-setup.install-passport' => self::A_BLOCK_NOBODY_COULD_SEE,
        'resources/views/admin-views/system-setup/environment-index.blade.php :: route admin.system-setup.optimize-system' => self::A_BLOCK_NOBODY_COULD_SEE,
        'resources/views/admin-views/system-setup/environment-index.blade.php :: when (config(\'app.mode\') != \'demo\' && config(\'app.mode\') == \'dev\')' => self::A_BLOCK_NOBODY_COULD_SEE,
        'resources/views/admin-views/address/cities.blade.php :: #city-search' => 'the search of our own cities is a plain field of its form; a script of the page of Torod Point looked for the same id, and is gone',
        'resources/views/admin-views/address/city-form.blade.php :: .key' => 'a class of the old lines of facts, which are a list of terms now',
        'resources/views/admin-views/address/index.blade.php :: .key' => 'a class of the old lines of facts, which are a list of terms now',
        'resources/views/admin-views/storefronts/legal-texts.blade.php :: when $text->status === StorefrontLegalDocument::STATUS_APPROVED' => 'the same question is asked where the hint of the field is given: _legal-version.blade.php warns that editing an approved text voids its approval',
        'resources/views/admin-views/sales-channels/taxonomy.blade.php :: when $typeChoices === []' => 'it only drew the star of a field that has to be filled; the shared field draws it from the same question (:required) and the field itself still asks it (@required)',
        'resources/views/admin-views/fulfillment/index.blade.php :: .key' => 'a class of the old lines of facts, which are a list of terms now',
        'resources/views/admin-views/fulfillment/torod-matching.blade.php :: #city-results' => self::A_CITY_IS_FOUND_AND_CHOSEN,
        'resources/views/admin-views/fulfillment/torod-matching.blade.php :: #city-search' => self::A_CITY_IS_FOUND_AND_CHOSEN,
        'resources/views/admin-views/fulfillment/torod-matching.blade.php :: #manual-city-id' => self::A_CITY_IS_FOUND_AND_CHOSEN,
        'resources/views/admin-views/fulfillment/torod-matching.blade.php :: #manual-city-match' => self::A_CITY_IS_FOUND_AND_CHOSEN,
        'resources/views/admin-views/fulfillment/torod-matching.blade.php :: #manual-city-submit' => self::A_CITY_IS_FOUND_AND_CHOSEN,
        'resources/views/admin-views/fulfillment/torod-matching.blade.php :: #manual-provider-city-id' => self::A_CITY_IS_FOUND_AND_CHOSEN,
        'resources/views/admin-views/fulfillment/torod-matching.blade.php :: data-error' => self::A_CITY_IS_FOUND_AND_CHOSEN,
        'resources/views/admin-views/fulfillment/torod-matching.blade.php :: data-url' => self::A_CITY_IS_FOUND_AND_CHOSEN,
        'resources/views/admin-views/system-setup/apps-settings.blade.php :: .instruction-carousel' => self::A_FIELD_WHOSE_NAME_IS_MADE_IN_A_LINE_FOR_EACH,
        'resources/views/admin-views/system-setup/apps-settings.blade.php :: .instruction-pagination-custom' => self::A_FIELD_WHOSE_NAME_IS_MADE_IN_A_LINE_FOR_EACH,
        'resources/views/admin-views/system-setup/apps-settings.blade.php :: .swiper-slide' => self::A_FIELD_WHOSE_NAME_IS_MADE_IN_A_LINE_FOR_EACH,
        'resources/views/admin-views/system-setup/apps-settings.blade.php :: field for_android[link]' => self::A_FIELD_WHOSE_NAME_IS_MADE_IN_A_LINE_FOR_EACH,
        'resources/views/admin-views/system-setup/apps-settings.blade.php :: field for_android[status]' => self::A_FIELD_WHOSE_NAME_IS_MADE_IN_A_LINE_FOR_EACH,
        'resources/views/admin-views/system-setup/apps-settings.blade.php :: field for_android[version]' => self::A_FIELD_WHOSE_NAME_IS_MADE_IN_A_LINE_FOR_EACH,
        'resources/views/admin-views/system-setup/apps-settings.blade.php :: field for_ios[link]' => self::A_FIELD_WHOSE_NAME_IS_MADE_IN_A_LINE_FOR_EACH,
        'resources/views/admin-views/system-setup/apps-settings.blade.php :: field for_ios[status]' => self::A_FIELD_WHOSE_NAME_IS_MADE_IN_A_LINE_FOR_EACH,
        'resources/views/admin-views/system-setup/apps-settings.blade.php :: field for_ios[version]' => self::A_FIELD_WHOSE_NAME_IS_MADE_IN_A_LINE_FOR_EACH,
        'resources/views/admin-views/system-setup/login-settings/customer-login-setup.blade.php :: #apple_login' => self::ONE_LINE_FOR_EVERY_HOUSE_TO_SIGN_IN_WITH,
        'resources/views/admin-views/system-setup/login-settings/customer-login-setup.blade.php :: #facebook_login' => self::ONE_LINE_FOR_EVERY_HOUSE_TO_SIGN_IN_WITH,
        'resources/views/admin-views/system-setup/login-settings/customer-login-setup.blade.php :: #google_login' => self::ONE_LINE_FOR_EVERY_HOUSE_TO_SIGN_IN_WITH,
        'resources/views/admin-views/system-setup/login-settings/customer-login-setup.blade.php :: field apple_login' => self::ONE_LINE_FOR_EVERY_HOUSE_TO_SIGN_IN_WITH,
        'resources/views/admin-views/system-setup/login-settings/customer-login-setup.blade.php :: field facebook_login' => self::ONE_LINE_FOR_EVERY_HOUSE_TO_SIGN_IN_WITH,
        'resources/views/admin-views/system-setup/login-settings/customer-login-setup.blade.php :: field google_login' => self::ONE_LINE_FOR_EVERY_HOUSE_TO_SIGN_IN_WITH,
        'resources/views/admin-views/system-setup/login-settings/customer-login-setup.blade.php :: when !$configStatus[\'apple\']' => self::ONE_LINE_FOR_EVERY_HOUSE_TO_SIGN_IN_WITH,
        'resources/views/admin-views/system-setup/login-settings/customer-login-setup.blade.php :: when !$configStatus[\'facebook\']' => self::ONE_LINE_FOR_EVERY_HOUSE_TO_SIGN_IN_WITH,
        'resources/views/admin-views/system-setup/login-settings/customer-login-setup.blade.php :: when !$configStatus[\'google\']' => self::ONE_LINE_FOR_EVERY_HOUSE_TO_SIGN_IN_WITH,
        'resources/views/admin-views/product/update/index.blade.php :: #color_image' => self::NO_SCRIPT_ASKS_FOR_IT_ANY_MORE,
        'resources/views/admin-views/product/update/index.blade.php :: #images' => self::NO_SCRIPT_ASKS_FOR_IT_ANY_MORE,
        'resources/views/admin-views/product/update/index.blade.php :: .call-update-sku' => self::NO_SCRIPT_ASKS_FOR_IT_ANY_MORE,
        'resources/views/admin-views/product/view.blade.php :: data-section-remove-id' => self::A_CLASS_OF_THE_OLD_LOOK,
        'resources/themes/default/web-views/blogs/details.blade.php :: .rich-editor-html-content' => self::NO_SCRIPT_CUTS_THE_WORDS_ANY_MORE,
        'resources/themes/default/web-views/products/details.blade.php :: .rich-editor-html-content' => self::NO_SCRIPT_CUTS_THE_WORDS_ANY_MORE,
        'resources/views/admin-views/product/product-gallery.blade.php :: .rich-editor-html-content' => self::NO_SCRIPT_CUTS_THE_WORDS_ANY_MORE,
        'resources/views/admin-views/product/view.blade.php :: .rich-editor-html-content' => self::NO_SCRIPT_CUTS_THE_WORDS_ANY_MORE,
        'resources/views/vendor-views/product/product-gallery.blade.php :: .rich-editor-html-content' => self::NO_SCRIPT_CUTS_THE_WORDS_ANY_MORE,
        'resources/views/vendor-views/product/view.blade.php :: .rich-editor-html-content' => self::NO_SCRIPT_CUTS_THE_WORDS_ANY_MORE,
        'resources/views/admin-views/product/product-gallery.blade.php :: .product-gallery-item' => 'the picture still carries it; the script of the shop\'s gallery, which alone looked for it, is gone',
        'resources/views/vendor-views/product/product-gallery.blade.php :: .collapse-tag-count' => self::THE_WORDS_STAND_THERE_WHOLE,
        'resources/views/vendor-views/product/product-gallery.blade.php :: .collapse-tag-div' => self::THE_WORDS_STAND_THERE_WHOLE,
        'resources/views/vendor-views/product/product-gallery.blade.php :: .expandable-btn' => self::THE_WORDS_STAND_THERE_WHOLE,
        'resources/views/vendor-views/product/product-gallery.blade.php :: .extra-tag' => self::THE_WORDS_STAND_THERE_WHOLE,
        'resources/views/vendor-views/product/product-gallery.blade.php :: .less' => self::THE_WORDS_STAND_THERE_WHOLE,
        'resources/views/vendor-views/product/product-gallery.blade.php :: .more' => self::THE_WORDS_STAND_THERE_WHOLE,
        'resources/views/vendor-views/product/product-gallery.blade.php :: .view--more' => self::THE_WORDS_STAND_THERE_WHOLE,
        'resources/views/vendor-views/product/product-gallery.blade.php :: .easyzoom' => self::THE_PHOTOGRAPHS_OF_A_SHOP_LIE_SIDE_BY_SIDE,
        'resources/views/vendor-views/product/product-gallery.blade.php :: .product-gallery-item' => self::THE_PHOTOGRAPHS_OF_A_SHOP_LIE_SIDE_BY_SIDE,
        'resources/views/vendor-views/product/product-gallery.blade.php :: .quickviewSlider2' => self::THE_PHOTOGRAPHS_OF_A_SHOP_LIE_SIDE_BY_SIDE,
        'resources/views/vendor-views/product/product-gallery.blade.php :: .quickviewSliderThumb2' => self::THE_PHOTOGRAPHS_OF_A_SHOP_LIE_SIDE_BY_SIDE,
        'resources/views/vendor-views/product/product-gallery.blade.php :: .swiper-button-next' => self::THE_PHOTOGRAPHS_OF_A_SHOP_LIE_SIDE_BY_SIDE,
        'resources/views/vendor-views/product/product-gallery.blade.php :: .swiper-button-prev' => self::THE_PHOTOGRAPHS_OF_A_SHOP_LIE_SIDE_BY_SIDE,
        'resources/views/vendor-views/product/product-gallery.blade.php :: .swiper-slide' => self::THE_PHOTOGRAPHS_OF_A_SHOP_LIE_SIDE_BY_SIDE,
        'resources/views/vendor-views/product/product-gallery.blade.php :: field brand_id' => self::THE_SEARCH_CARRIES_WHAT_WAS_ASKED,
        'resources/views/vendor-views/product/product-gallery.blade.php :: field category_id' => self::THE_SEARCH_CARRIES_WHAT_WAS_ASKED,
        'resources/views/vendor-views/product/product-gallery.blade.php :: field vendor_id' => self::THE_SEARCH_CARRIES_WHAT_WAS_ASKED,
        'resources/views/vendor-views/product/product-gallery.blade.php :: form GET {{url()->current()}}' => self::THE_SEARCH_CARRIES_WHAT_WAS_ASKED,
        'resources/views/vendor-views/product/product-gallery.blade.php :: when !empty(request(\'filter_sort_by\')) || !empty(request(\'filter_product_types\')) || !empty(request(\'product_status\')) || !empty(request(\'filter…' => 'the button says how many filters are in force, counted from the same names',
        'resources/views/vendor-views/product/request-restock-list.blade.php :: .custom-date-div' => self::THE_DAYS_ARE_ASKED_AS_DAYS,
        'resources/views/vendor-views/product/request-restock-list.blade.php :: .date-filter-wrapper' => self::THE_DAYS_ARE_ASKED_AS_DAYS,
        'resources/views/vendor-views/product/request-restock-list.blade.php :: .date-type-select' => self::THE_DAYS_ARE_ASKED_AS_DAYS,
        'resources/views/vendor-views/product/stock-limit-list.blade.php :: data-onerror' => self::A_CLASS_OF_THE_OLD_LOOK,
        'resources/views/vendor-views/product/stock-limit-list.blade.php :: when $product->request_status == 1' => 'nearly every product of the rack is approved, so only one that waits or was denied is marked',
        'resources/views/vendor-views/product/view.blade.php :: .quickviewSlider2' => self::THE_PHOTOGRAPHS_OF_A_SHOP_LIE_SIDE_BY_SIDE,
        'resources/views/vendor-views/product/view.blade.php :: .quickviewSliderThumb2' => self::THE_PHOTOGRAPHS_OF_A_SHOP_LIE_SIDE_BY_SIDE,
        'resources/views/vendor-views/product/view.blade.php :: .swiper-button-next' => self::THE_PHOTOGRAPHS_OF_A_SHOP_LIE_SIDE_BY_SIDE,
        'resources/views/vendor-views/product/view.blade.php :: .swiper-button-prev' => self::THE_PHOTOGRAPHS_OF_A_SHOP_LIE_SIDE_BY_SIDE,
        'resources/views/vendor-views/product/view.blade.php :: .swiper-quickview-button-next' => self::THE_PHOTOGRAPHS_OF_A_SHOP_LIE_SIDE_BY_SIDE,
        'resources/views/vendor-views/product/view.blade.php :: .swiper-quickview-button-prev' => self::THE_PHOTOGRAPHS_OF_A_SHOP_LIE_SIDE_BY_SIDE,
        'resources/views/vendor-views/product/view.blade.php :: .swiper-slide' => self::THE_PHOTOGRAPHS_OF_A_SHOP_LIE_SIDE_BY_SIDE,
        'resources/views/vendor-views/product/view.blade.php :: .blurry-div' => self::THE_WORDS_STAND_THERE_WHOLE,
        'resources/views/vendor-views/product/view.blade.php :: .see_more_btn' => self::THE_WORDS_STAND_THERE_WHOLE,
        'resources/views/vendor-views/product/view.blade.php :: .short_text' => self::THE_WORDS_STAND_THERE_WHOLE,
        'resources/views/vendor-views/product/view.blade.php :: .short_text_wrapper' => self::THE_WORDS_STAND_THERE_WHOLE,
        'resources/views/vendor-views/product/view.blade.php :: .text_editor_wrapper' => self::THE_WORDS_STAND_THERE_WHOLE,
        'resources/views/vendor-views/product/view.blade.php :: data-maxlength' => self::THE_WORDS_STAND_THERE_WHOLE,
        'resources/views/vendor-views/product/view.blade.php :: data-see-less-text' => self::THE_WORDS_STAND_THERE_WHOLE,
        'resources/views/vendor-views/product/view.blade.php :: data-see-more-text' => self::THE_WORDS_STAND_THERE_WHOLE,
        'resources/views/vendor-views/product/view.blade.php :: data-name' => self::THE_LANGUAGES_ARE_OPENED_BY_THE_AREA,
        'resources/views/vendor-views/product/view.blade.php :: data-name-field' => self::THE_LANGUAGES_ARE_OPENED_BY_THE_AREA,
        'resources/views/vendor-views/product/view.blade.php :: data-target-group' => self::THE_LANGUAGES_ARE_OPENED_BY_THE_AREA,
        'resources/views/vendor-views/product/view.blade.php :: data-target-tab' => self::THE_LANGUAGES_ARE_OPENED_BY_THE_AREA,
        'resources/views/vendor-views/product/view.blade.php :: .key' => self::ONLY_AN_OLD_LOOK,
        'resources/views/vendor-views/product/view.blade.php :: data-placement' => self::A_CLASS_OF_THE_OLD_LOOK,
        'resources/views/vendor-views/product/view.blade.php :: when $product[\'added_by\'] == \'seller\' && $product[\'request_status\'] == 2' => self::THE_REASONS_ARE_READ_TOGETHER,
        'resources/views/vendor-views/product/view.blade.php :: data-section-remove-id' => self::A_CLASS_OF_THE_OLD_LOOK,
        'resources/views/vendor-views/product/add-new.blade.php :: #image-path-of-product-upload-icon-two' => self::NO_SCRIPT_ASKS_FOR_IT_ANY_MORE,
        'resources/views/vendor-views/product/add-new.blade.php :: #message-are-you-sure' => self::THE_PANEL_SAYS_IT,
        'resources/views/vendor-views/product/add-new.blade.php :: #message-no-word' => self::THE_PANEL_SAYS_IT,
        'resources/views/vendor-views/product/add-new.blade.php :: #message-yes-word' => self::THE_PANEL_SAYS_IT,
        'resources/views/vendor-views/product/add-new.blade.php :: .additional-image-column-section' => self::A_CLASS_OF_THE_OLD_LOOK,
        'resources/views/admin-views/product/add/_digital-ready-product-file.blade.php :: the whole page' => self::ONE_FORM_MAKES_AND_CHANGES,
        'resources/views/admin-views/product/add/_product-images.blade.php :: the whole page' => self::ONE_FORM_MAKES_AND_CHANGES,
        'resources/views/admin-views/product/edit.blade.php :: the whole page' => self::ONE_FORM_MAKES_AND_CHANGES,
        'resources/views/admin-views/product/partials/_digital-variation-combination-update.blade.php :: the whole page' => self::ONE_FORM_MAKES_AND_CHANGES,
        'resources/views/admin-views/product/update/_product-images.blade.php :: the whole page' => self::ONE_FORM_MAKES_AND_CHANGES,
        'resources/views/admin-views/product/add/index.blade.php :: .additional-image-column-section' => self::A_CLASS_OF_THE_OLD_LOOK,
        'resources/views/admin-views/product/add/index.blade.php :: .bt-picker' => self::THE_BENCH_RUNS_THE_PICKER,
        'resources/views/admin-views/product/add/index.blade.php :: .bt-picker__chips' => self::THE_BENCH_RUNS_THE_PICKER,
        'resources/views/admin-views/product/add/index.blade.php :: .bt-picker__results' => self::THE_BENCH_RUNS_THE_PICKER,
        'resources/views/admin-views/product/add/index.blade.php :: .bt-picker__search' => self::THE_BENCH_RUNS_THE_PICKER,
        'resources/views/admin-views/product/add/index.blade.php :: .bt-picker__value' => self::THE_BENCH_RUNS_THE_PICKER,
        'resources/views/admin-views/product/add/index.blade.php :: .imageSlide_next' => self::THE_PICTURES_LIE_SIDE_BY_SIDE,
        'resources/views/admin-views/product/add/index.blade.php :: .imageSlide_prev' => self::THE_PICTURES_LIE_SIDE_BY_SIDE,
        'resources/views/admin-views/product/add/index.blade.php :: .pre-meta-image-viewer' => self::THE_BENCH_READS_IT,
        'resources/views/admin-views/product/update/index.blade.php :: .additional-image-column-section' => self::A_CLASS_OF_THE_OLD_LOOK,
        'resources/views/admin-views/product/update/index.blade.php :: .bt-picker' => self::THE_BENCH_RUNS_THE_PICKER,
        'resources/views/admin-views/product/update/index.blade.php :: .bt-picker__chips' => self::THE_BENCH_RUNS_THE_PICKER,
        'resources/views/admin-views/product/update/index.blade.php :: .bt-picker__results' => self::THE_BENCH_RUNS_THE_PICKER,
        'resources/views/admin-views/product/update/index.blade.php :: .bt-picker__search' => self::THE_BENCH_RUNS_THE_PICKER,
        'resources/views/admin-views/product/update/index.blade.php :: .bt-picker__value' => self::THE_BENCH_RUNS_THE_PICKER,
        'resources/views/admin-views/product/update/index.blade.php :: .imageSlide_next' => self::THE_PICTURES_LIE_SIDE_BY_SIDE,
        'resources/views/admin-views/product/update/index.blade.php :: .imageSlide_prev' => self::THE_PICTURES_LIE_SIDE_BY_SIDE,
        'resources/views/admin-views/product/update/index.blade.php :: .pre-meta-image-viewer' => self::THE_BENCH_READS_IT,
        'resources/views/admin-views/product/update/index.blade.php :: data-img' => self::A_CLASS_OF_THE_OLD_LOOK,
        'resources/views/admin-views/product/update/index.blade.php :: data-section-remove-id' => self::A_CLASS_OF_THE_OLD_LOOK,
        'resources/views/admin-views/product/update/index.blade.php :: route vendor.products.delete-image' => self::THE_PLATFORM_REMOVES_ITS_OWN_PICTURE,
        'resources/views/admin-views/product/add/index.blade.php :: opens #{{ $lang }}-form' => self::ONE_FORM_MAKES_AND_CHANGES,
        'resources/views/admin-views/product/update/index.blade.php :: when $product->digital_product_extensions && isset($product->digital_product_extensions[$digitalProductFileTypes])' => self::THE_KINDS_OF_A_FILE_ARE_READ_ONCE,
        'resources/views/admin-views/product/update/index.blade.php :: when $product->digital_product_file_types' => self::THE_KINDS_OF_A_FILE_ARE_READ_ONCE,
        'resources/views/admin-views/product/update/index.blade.php :: when $product->digital_product_file_types && count($product->digital_product_file_types) > 0' => self::THE_KINDS_OF_A_FILE_ARE_READ_ONCE,
        'resources/views/admin-views/product/update/index.blade.php :: when $product->product_type == \'digital\' && ($product->digital_product_file_types && count($product->digital_product_file_types) > 0)' => self::THE_KINDS_OF_A_FILE_ARE_READ_ONCE,
        'resources/views/layouts/admin/app.blade.php :: #get-root-path-for-toggle-modal-image' => self::THE_WINDOW_DRAWS_THE_SWITCH_ITSELF,
        'resources/views/layouts/admin/app.blade.php :: data-path' => self::THE_WINDOW_DRAWS_THE_SWITCH_ITSELF,
        'resources/views/layouts/vendor/app.blade.php :: #get-root-path-for-toggle-modal-image' => self::THE_WINDOW_DRAWS_THE_SWITCH_ITSELF,
        'resources/views/layouts/vendor/app.blade.php :: data-path' => self::THE_WINDOW_DRAWS_THE_SWITCH_ITSELF,
        'resources/views/layouts/admin/app.blade.php :: #get-extension-text-message' => self::THE_WORDS_OF_A_SCRIPT,
        'resources/views/layouts/vendor/app.blade.php :: #get-extension-text-message' => self::THE_WORDS_OF_A_SCRIPT,
        'resources/views/admin-views/marketplace/purchase-order-create.blade.php :: field items[0][description]' => self::ONE_LINE_WRITTEN_ONCE,
        'resources/views/admin-views/marketplace/purchase-order-create.blade.php :: field items[0][product_id]' => self::ONE_LINE_WRITTEN_ONCE,
        'resources/views/admin-views/marketplace/purchase-order-create.blade.php :: field items[0][qty_ordered]' => self::ONE_LINE_WRITTEN_ONCE,
        'resources/views/admin-views/marketplace/purchase-order-create.blade.php :: field items[0][sku]' => self::ONE_LINE_WRITTEN_ONCE,
        'resources/views/admin-views/marketplace/purchase-order-create.blade.php :: field items[0][unit_cost]' => self::ONE_LINE_WRITTEN_ONCE,
        'resources/views/admin-views/vendor/partials/offcanvas/_filter-product-offcanvas.blade.php :: the whole page' => self::A_FILTER_NOTHING_OPENED,
        'resources/views/admin-views/vendor/partials/offcanvas/_withdraw-request-preview.blade.php :: the whole page' => self::A_PART_NOBODY_ASKED_FOR,
        'resources/views/admin-views/vendor/withdraw-view.blade.php :: .custom-select' => self::A_CLASS_OF_THE_OLD_LOOK,
        'resources/views/admin-views/vendor/withdraw-view.blade.php :: opens #exampleModal' => self::THE_ANSWER_STANDS_ON_THE_CHEQUE,
        'resources/views/admin-views/vendor/withdraw-methods-create.blade.php :: #free-delivery-responsibility' => self::A_CLASS_OF_THE_OLD_LOOK,
        'resources/views/admin-views/vendor/withdraw-methods-create.blade.php :: #get-add-filed-text' => self::LAID_DOWN_FROM_A_TEMPLATE,
        'resources/views/admin-views/vendor/withdraw-methods-create.blade.php :: .custom-select' => self::A_CLASS_OF_THE_OLD_LOOK,
        'resources/views/admin-views/vendor/withdraw-methods-create.blade.php :: .page-title' => self::A_CLASS_OF_THE_OLD_LOOK,
        'resources/views/admin-views/vendor/withdraw-methods-create.blade.php :: data-confirm' => self::LAID_DOWN_FROM_A_TEMPLATE,
        'resources/views/admin-views/vendor/withdraw-methods-create.blade.php :: data-date' => self::LAID_DOWN_FROM_A_TEMPLATE,
        'resources/views/admin-views/vendor/withdraw-methods-create.blade.php :: data-default' => self::LAID_DOWN_FROM_A_TEMPLATE,
        'resources/views/admin-views/vendor/withdraw-methods-create.blade.php :: data-email' => self::LAID_DOWN_FROM_A_TEMPLATE,
        'resources/views/admin-views/vendor/withdraw-methods-create.blade.php :: data-field-name' => self::LAID_DOWN_FROM_A_TEMPLATE,
        'resources/views/admin-views/vendor/withdraw-methods-create.blade.php :: data-input-filed' => self::LAID_DOWN_FROM_A_TEMPLATE,
        'resources/views/admin-views/vendor/withdraw-methods-create.blade.php :: data-number' => self::LAID_DOWN_FROM_A_TEMPLATE,
        'resources/views/admin-views/vendor/withdraw-methods-create.blade.php :: data-password' => self::LAID_DOWN_FROM_A_TEMPLATE,
        'resources/views/admin-views/vendor/withdraw-methods-create.blade.php :: data-phone' => self::LAID_DOWN_FROM_A_TEMPLATE,
        'resources/views/admin-views/vendor/withdraw-methods-create.blade.php :: data-placeholder-text' => self::LAID_DOWN_FROM_A_TEMPLATE,
        'resources/views/admin-views/vendor/withdraw-methods-create.blade.php :: data-reached-maximum' => self::LAID_DOWN_FROM_A_TEMPLATE,
        'resources/views/admin-views/vendor/withdraw-methods-create.blade.php :: data-remove' => self::LAID_DOWN_FROM_A_TEMPLATE,
        'resources/views/admin-views/vendor/withdraw-methods-create.blade.php :: data-required' => self::LAID_DOWN_FROM_A_TEMPLATE,
        'resources/views/admin-views/vendor/withdraw-methods-create.blade.php :: data-string' => self::LAID_DOWN_FROM_A_TEMPLATE,
        'resources/views/admin-views/vendor/withdraw-methods-create.blade.php :: field is_required[0]' => self::LAID_DOWN_FROM_A_TEMPLATE,
        'resources/views/admin-views/vendor/withdraw-methods-edit.blade.php :: #free-delivery-responsibility' => self::A_CLASS_OF_THE_OLD_LOOK,
        'resources/views/admin-views/vendor/withdraw-methods-edit.blade.php :: #get-add-filed-text' => self::LAID_DOWN_FROM_A_TEMPLATE,
        'resources/views/admin-views/vendor/withdraw-methods-edit.blade.php :: .custom-select' => self::A_CLASS_OF_THE_OLD_LOOK,
        'resources/views/admin-views/vendor/withdraw-methods-edit.blade.php :: .page-title' => self::A_CLASS_OF_THE_OLD_LOOK,
        'resources/views/admin-views/vendor/withdraw-methods-edit.blade.php :: data-confirm' => self::LAID_DOWN_FROM_A_TEMPLATE,
        'resources/views/admin-views/vendor/withdraw-methods-edit.blade.php :: data-date' => self::LAID_DOWN_FROM_A_TEMPLATE,
        'resources/views/admin-views/vendor/withdraw-methods-edit.blade.php :: data-default' => self::LAID_DOWN_FROM_A_TEMPLATE,
        'resources/views/admin-views/vendor/withdraw-methods-edit.blade.php :: data-email' => self::LAID_DOWN_FROM_A_TEMPLATE,
        'resources/views/admin-views/vendor/withdraw-methods-edit.blade.php :: data-field-name' => self::LAID_DOWN_FROM_A_TEMPLATE,
        'resources/views/admin-views/vendor/withdraw-methods-edit.blade.php :: data-input-filed' => self::LAID_DOWN_FROM_A_TEMPLATE,
        'resources/views/admin-views/vendor/withdraw-methods-edit.blade.php :: data-key' => self::LAID_DOWN_FROM_A_TEMPLATE,
        'resources/views/admin-views/vendor/withdraw-methods-edit.blade.php :: data-number' => self::LAID_DOWN_FROM_A_TEMPLATE,
        'resources/views/admin-views/vendor/withdraw-methods-edit.blade.php :: data-password' => self::LAID_DOWN_FROM_A_TEMPLATE,
        'resources/views/admin-views/vendor/withdraw-methods-edit.blade.php :: data-phone' => self::LAID_DOWN_FROM_A_TEMPLATE,
        'resources/views/admin-views/vendor/withdraw-methods-edit.blade.php :: data-placeholder-text' => self::LAID_DOWN_FROM_A_TEMPLATE,
        'resources/views/admin-views/vendor/withdraw-methods-edit.blade.php :: data-reached-maximum' => self::LAID_DOWN_FROM_A_TEMPLATE,
        'resources/views/admin-views/vendor/withdraw-methods-edit.blade.php :: data-remove' => self::LAID_DOWN_FROM_A_TEMPLATE,
        'resources/views/admin-views/vendor/withdraw-methods-edit.blade.php :: data-required' => self::LAID_DOWN_FROM_A_TEMPLATE,
        'resources/views/admin-views/vendor/withdraw-methods-edit.blade.php :: data-string' => self::LAID_DOWN_FROM_A_TEMPLATE,
        'resources/views/admin-views/vendor/withdraw-methods-edit.blade.php :: field is_required[0]' => self::LAID_DOWN_FROM_A_TEMPLATE,
        'resources/views/admin-views/vendor/withdraw-methods-edit.blade.php :: field is_required[{{$key}}]' => self::LAID_DOWN_FROM_A_TEMPLATE,
        'resources/views/admin-views/vendor/withdraw-methods-list.blade.php :: #get-withdrawal-method-default-text' => self::WORDS_OF_A_HANDLER_NOT_BOUND_HERE,
        'resources/views/admin-views/vendor/withdraw-methods-list.blade.php :: data-error' => self::WORDS_OF_A_HANDLER_NOT_BOUND_HERE,
        'resources/views/admin-views/vendor/withdraw-methods-list.blade.php :: data-success' => self::WORDS_OF_A_HANDLER_NOT_BOUND_HERE,
        'resources/views/admin-views/vendor/withdraw-methods-list.blade.php :: field {{ $key }}' => self::THE_SEARCH_OF_A_LIST,
        'resources/views/admin-views/vendor/withdraw-methods-list.blade.php :: field {{ $searchName }}' => self::THE_SEARCH_OF_A_LIST,
        'resources/views/admin-views/vendor/withdraw-methods-list.blade.php :: form GET the page itself' => self::THE_SEARCH_OF_A_LIST,
        'resources/views/admin-views/vendor/withdraw-methods-list.blade.php :: when !$withdrawalMethod[\'vendor_status\'] && (!$withdrawalMethod[\'customer_status\'] || !getWebConfig(name: \'auction_feature_status\'))' => self::WHO_IT_IS_FOR_IS_SAID_ONCE,
        'resources/views/admin-views/vendor/withdraw-methods-list.blade.php :: when $withdrawalMethod[\'customer_status\'] && getWebConfig(name: \'auction_feature_status\')' => self::WHO_IT_IS_FOR_IS_SAID_ONCE,
        'resources/views/admin-views/vendor/withdraw-methods-list.blade.php :: when $withdrawalMethod[\'vendor_status\']' => self::WHO_IT_IS_FOR_IS_SAID_ONCE,
        'resources/views/admin-views/vendor/withdraw-methods-list.blade.php :: when $withdrawalMethod[\'vendor_status\'] && $withdrawalMethod[\'customer_status\']' => self::WHO_IT_IS_FOR_IS_SAID_ONCE,
        'resources/views/admin-views/vendor/add-new-vendor.blade.php :: .doc-upload-wrapper' => self::THE_CERTIFICATE_IS_A_PAPER,
        'resources/views/admin-views/vendor/add-new-vendor.blade.php :: .doc_edit_btn' => self::THE_CERTIFICATE_IS_A_PAPER,
        'resources/views/admin-views/vendor/add-new-vendor.blade.php :: .document-existing-file' => self::THE_CERTIFICATE_IS_A_PAPER,
        'resources/views/admin-views/vendor/add-new-vendor.blade.php :: .document-file-assets' => self::THE_CERTIFICATE_IS_A_PAPER,
        'resources/views/admin-views/vendor/add-new-vendor.blade.php :: .document-upload-container' => self::THE_CERTIFICATE_IS_A_PAPER,
        'resources/views/admin-views/vendor/add-new-vendor.blade.php :: .document-upload-wrapper' => self::THE_CERTIFICATE_IS_A_PAPER,
        'resources/views/admin-views/vendor/add-new-vendor.blade.php :: .document_input' => self::THE_CERTIFICATE_IS_A_PAPER,
        'resources/views/admin-views/vendor/add-new-vendor.blade.php :: .icon-absolute-on-right' => self::A_CLASS_OF_THE_OLD_LOOK,
        'resources/views/admin-views/vendor/add-new-vendor.blade.php :: .password-error' => self::A_CLASS_NOBODY_READ,
        'resources/views/admin-views/vendor/add-new-vendor.blade.php :: data-blank-thumbnail' => self::THE_CERTIFICATE_IS_A_PAPER,
        'resources/views/admin-views/vendor/add-new-vendor.blade.php :: data-document-icon' => self::THE_CERTIFICATE_IS_A_PAPER,
        'resources/views/admin-views/vendor/add-new-vendor.blade.php :: data-file-name' => self::THE_CERTIFICATE_IS_A_PAPER,
        'resources/views/admin-views/vendor/add-new-vendor.blade.php :: data-file-type' => self::THE_CERTIFICATE_IS_A_PAPER,
        'resources/views/admin-views/vendor/add-new-vendor.blade.php :: data-file-url' => self::THE_CERTIFICATE_IS_A_PAPER,
        'resources/views/admin-views/vendor/add-new-vendor.blade.php :: data-picture-icon' => self::THE_CERTIFICATE_IS_A_PAPER,
        'resources/views/admin-views/vendor/add-new-vendor.blade.php :: data-validation-error-msg' => self::THE_CERTIFICATE_IS_A_PAPER,
        'resources/views/admin-views/vendor/withdraw.blade.php :: .withdraw-status-filter' => self::THE_STATES_ARE_LINKS,
        'resources/views/admin-views/vendor/withdraw.blade.php :: data-action' => self::THE_STATES_ARE_LINKS,
        'resources/views/admin-views/vendor/withdraw.blade.php :: field withdraw_status_filter' => self::THE_STATES_ARE_LINKS,
        'resources/views/admin-views/vendor/withdraw.blade.php :: field {{ $key }}' => self::THE_STATES_ARE_LINKS,
        'resources/views/admin-views/vendor/withdraw.blade.php :: field {{ $searchName }}' => self::THE_STATES_ARE_LINKS,
        'resources/views/admin-views/vendor/withdraw.blade.php :: form GET the page itself' => self::THE_STATES_ARE_LINKS,
        'resources/views/admin-views/vendor/view/clearance_sale.blade.php :: #discount-symbol' => self::A_WINDOW_NOBODY_COULD_OPEN,
        'resources/views/admin-views/vendor/view/clearance_sale.blade.php :: #discount-update-modal' => self::A_WINDOW_NOBODY_COULD_OPEN,
        'resources/views/admin-views/vendor/view/clearance_sale.blade.php :: #discount_type' => self::A_WINDOW_NOBODY_COULD_OPEN,
        'resources/views/admin-views/vendor/view/clearance_sale.blade.php :: .discount-amount-submit' => self::A_WINDOW_NOBODY_COULD_OPEN,
        'resources/views/admin-views/vendor/view/clearance_sale.blade.php :: .discount-amount-update' => self::A_WINDOW_NOBODY_COULD_OPEN,
        'resources/views/admin-views/vendor/view/clearance_sale.blade.php :: .js-select2-custom' => self::A_WINDOW_NOBODY_COULD_OPEN,
        'resources/views/admin-views/vendor/view/clearance_sale.blade.php :: field discount_amount' => self::A_WINDOW_NOBODY_COULD_OPEN,
        'resources/views/admin-views/vendor/view/clearance_sale.blade.php :: field discount_type' => self::A_WINDOW_NOBODY_COULD_OPEN,
        'resources/views/admin-views/vendor/view/clearance_sale.blade.php :: field product_id' => self::A_WINDOW_NOBODY_COULD_OPEN,
        'resources/views/admin-views/vendor/view/clearance_sale.blade.php :: form POST {{route(\'vendor.clearance-sale.update-discount\')}}' => self::A_WINDOW_NOBODY_COULD_OPEN,
        'resources/views/admin-views/vendor/view/clearance_sale.blade.php :: route vendor.clearance-sale.update-discount' => self::A_WINDOW_NOBODY_COULD_OPEN,
        'resources/views/admin-views/vendor/view/clearance_sale.blade.php :: .key' => self::A_CLASS_OF_THE_OLD_LOOK,
        'resources/views/admin-views/vendor/view/clearance_sale.blade.php :: field searchValue' => self::THE_SEARCH_OF_A_LIST,
        'resources/views/admin-views/vendor/view/clearance_sale.blade.php :: form GET {{ url()->current() }}' => self::THE_SEARCH_OF_A_LIST,
        'resources/views/admin-views/vendor/view/clearance_sale.blade.php :: when $clearanceConfig' => self::THE_OTHER_HALF_OF_THE_SAME_CLEARANCE,
        'resources/views/admin-views/vendor/view/clearance_sale.blade.php :: when $clearanceProduct?->discount_type == \'flat\'' => self::THE_OTHER_HALF_OF_THE_SAME_CLEARANCE,
        'resources/views/admin-views/vendor/view/clearance_sale.blade.php :: when count($stockClearanceProduct) < 1 && $clearanceConfig' => self::THE_OTHER_HALF_OF_THE_SAME_CLEARANCE,
        'resources/views/admin-views/vendor/view/clearance_sale.blade.php :: when isset($clearanceConfig->discount_type) && $clearanceConfig->discount_type == \'product_wise\'' => self::THE_OTHER_HALF_OF_THE_SAME_CLEARANCE,
        'resources/views/admin-views/vendor/view/order.blade.php :: #end-date-time' => self::A_FILTER_NOTHING_OPENED,
        'resources/views/admin-views/vendor/view/order.blade.php :: #max_price' => self::A_FILTER_NOTHING_OPENED,
        'resources/views/admin-views/vendor/view/order.blade.php :: #min_price' => self::A_FILTER_NOTHING_OPENED,
        'resources/views/admin-views/vendor/view/order.blade.php :: #price_range_slider' => self::A_FILTER_NOTHING_OPENED,
        'resources/views/admin-views/vendor/view/order.blade.php :: #start-date-time' => self::A_FILTER_NOTHING_OPENED,
        'resources/views/admin-views/vendor/view/order.blade.php :: #thumb_max' => self::A_FILTER_NOTHING_OPENED,
        'resources/views/admin-views/vendor/view/order.blade.php :: #thumb_min' => self::A_FILTER_NOTHING_OPENED,
        'resources/views/admin-views/vendor/view/order.blade.php :: .custom-date-div' => self::A_FILTER_NOTHING_OPENED,
        'resources/views/admin-views/vendor/view/order.blade.php :: .date-filter-wrapper' => self::A_FILTER_NOTHING_OPENED,
        'resources/views/admin-views/vendor/view/order.blade.php :: .date-type-select' => self::A_FILTER_NOTHING_OPENED,
        'resources/views/admin-views/vendor/view/order.blade.php :: .slider-range' => self::A_FILTER_NOTHING_OPENED,
        'resources/views/admin-views/vendor/view/order.blade.php :: data-max-value' => self::A_FILTER_NOTHING_OPENED,
        'resources/views/admin-views/vendor/view/order.blade.php :: data-min-value' => self::A_FILTER_NOTHING_OPENED,
        'resources/views/admin-views/vendor/view/order.blade.php :: field choose_first' => self::A_FILTER_NOTHING_OPENED,
        'resources/views/admin-views/vendor/view/order.blade.php :: field customer_joining_date' => self::A_FILTER_NOTHING_OPENED,
        'resources/views/admin-views/vendor/view/order.blade.php :: field filter_active_status[]' => self::A_FILTER_NOTHING_OPENED,
        'resources/views/admin-views/vendor/view/order.blade.php :: field filter_feature_status[]' => self::A_FILTER_NOTHING_OPENED,
        'resources/views/admin-views/vendor/view/order.blade.php :: field filter_product_status[]' => self::A_FILTER_NOTHING_OPENED,
        'resources/views/admin-views/vendor/view/order.blade.php :: field filter_product_type[]' => self::A_FILTER_NOTHING_OPENED,
        'resources/views/admin-views/vendor/view/order.blade.php :: field from' => self::A_FILTER_NOTHING_OPENED,
        'resources/views/admin-views/vendor/view/order.blade.php :: field is_active' => self::A_FILTER_NOTHING_OPENED,
        'resources/views/admin-views/vendor/view/order.blade.php :: field max_price' => self::A_FILTER_NOTHING_OPENED,
        'resources/views/admin-views/vendor/view/order.blade.php :: field min_price' => self::A_FILTER_NOTHING_OPENED,
        'resources/views/admin-views/vendor/view/order.blade.php :: field order_date' => self::A_FILTER_NOTHING_OPENED,
        'resources/views/admin-views/vendor/view/order.blade.php :: field sort_by' => self::A_FILTER_NOTHING_OPENED,
        'resources/views/admin-views/vendor/view/order.blade.php :: field to' => self::A_FILTER_NOTHING_OPENED,
        'resources/views/admin-views/vendor/view/order.blade.php :: form GET ' => self::A_FILTER_NOTHING_OPENED,
        'resources/views/admin-views/vendor/view/order.blade.php :: field searchValue' => self::THE_SEARCH_OF_A_LIST,
        'resources/views/admin-views/vendor/view/order.blade.php :: form GET {{ url()->current() }}' => self::THE_SEARCH_OF_A_LIST,
        'resources/views/admin-views/vendor/view/product.blade.php :: when $product->request_status == 1' => self::THE_OTHER_HALF_OF_THE_SAME_QUESTION,
        'resources/views/admin-views/vendor/view/review.blade.php :: field searchValue' => self::THE_SEARCH_OF_A_LIST,
        'resources/views/admin-views/vendor/view/review.blade.php :: form GET {{ url()->current() }}' => self::THE_SEARCH_OF_A_LIST,
        'resources/views/admin-views/vendor/view/transaction.blade.php :: #formUrlChange' => self::THE_FORM_OF_THE_BOOK,
        'resources/views/admin-views/vendor/view/transaction.blade.php :: data-action' => self::THE_FORM_OF_THE_BOOK,
        'resources/views/admin-views/vendor/view.blade.php :: #file-assets' => self::NO_SCRIPT_DRAWS_THIS_PAPER,
        'resources/views/admin-views/vendor/view.blade.php :: .key' => self::NO_SCRIPT_DRAWS_THIS_PAPER,
        'resources/views/admin-views/vendor/view.blade.php :: data-blank-thumbnail' => self::NO_SCRIPT_DRAWS_THIS_PAPER,
        'resources/views/admin-views/vendor/view.blade.php :: data-document-icon' => self::NO_SCRIPT_DRAWS_THIS_PAPER,
        'resources/views/admin-views/vendor/view.blade.php :: data-picture-icon' => self::NO_SCRIPT_DRAWS_THIS_PAPER,
        'resources/views/admin-views/vendor/view.blade.php :: when $seller->shop?->vacation_status && $current_date >= date(\'Y-m-d\', strtotime($seller->shop?->vacation_start_date)) && $current_date <= date(…' => self::THE_DOOR_OF_A_SHOP,
        'resources/views/admin-views/vendor/view.blade.php :: when $seller?->shop?->temporary_close || ($seller?->shop?->vacation_status && $current_date >= date(\'Y-m-d\', strtotime($seller?->shop->vacation_…' => self::THE_DOOR_OF_A_SHOP,
        'resources/views/admin-views/contacts/list.blade.php :: #get-filter-route' => self::THE_LETTERS_ARE_CHOSEN_BY_LINKS,
        'resources/views/admin-views/contacts/list.blade.php :: #row-count' => self::THE_LETTERS_ARE_CHOSEN_BY_LINKS,
        'resources/views/admin-views/contacts/list.blade.php :: #status-wise-view' => self::THE_LETTERS_ARE_CHOSEN_BY_LINKS,
        'resources/views/admin-views/contacts/list.blade.php :: .status-filter' => self::THE_LETTERS_ARE_CHOSEN_BY_LINKS,
        'resources/views/admin-views/contacts/list.blade.php :: .switcher_input' => self::THE_LETTERS_ARE_CHOSEN_BY_LINKS,
        'resources/views/admin-views/contacts/list.blade.php :: field reply_status' => self::THE_LETTERS_ARE_CHOSEN_BY_LINKS,
        'resources/views/admin-views/contacts/list.blade.php :: route admin.contact.filter' => self::THE_LETTERS_ARE_CHOSEN_BY_LINKS,
        'resources/views/admin-views/chatting/index.blade.php :: when request(\'type\') == \'delivery-man\'' => self::ASKED_ONCE_AT_THE_HEAD,
        'resources/views/admin-views/chatting/index.blade.php :: .nav--tab' => self::A_CLASS_OF_THE_OLD_LOOK,
        'resources/views/admin-views/chatting/index.blade.php :: #chatting-post-url' => self::THE_PEOPLE_ARE_READ_BY_TALK_JS,
        'resources/views/admin-views/chatting/index.blade.php :: #profile_image' => self::THE_PEOPLE_ARE_READ_BY_TALK_JS,
        'resources/views/admin-views/chatting/index.blade.php :: .chat_ib' => self::THE_PEOPLE_ARE_READ_BY_TALK_JS,
        'resources/views/admin-views/chatting/index.blade.php :: .empty-state-for-chatting-msg' => self::THE_PEOPLE_ARE_READ_BY_TALK_JS,
        'resources/views/admin-views/chatting/index.blade.php :: .get-ajax-message-view' => self::THE_PEOPLE_ARE_READ_BY_TALK_JS,
        'resources/views/admin-views/chatting/index.blade.php :: .list_filter' => self::THE_PEOPLE_ARE_READ_BY_TALK_JS,
        'resources/views/admin-views/chatting/index.blade.php :: .notify-alert-' => self::THE_PEOPLE_ARE_READ_BY_TALK_JS,
        'resources/views/admin-views/chatting/index.blade.php :: data-name' => self::THE_PEOPLE_ARE_READ_BY_TALK_JS,
        'resources/views/admin-views/chatting/index.blade.php :: data-phone' => self::THE_PEOPLE_ARE_READ_BY_TALK_JS,
        'resources/views/admin-views/chatting/index.blade.php :: data-url' => self::THE_PEOPLE_ARE_READ_BY_TALK_JS,
        'resources/views/admin-views/chatting/index.blade.php :: #bar' => self::THE_ANSWER_IS_ONE_PART,
        'resources/views/admin-views/chatting/index.blade.php :: #get-file-icon' => self::THE_ANSWER_IS_ONE_PART,
        'resources/views/admin-views/chatting/index.blade.php :: #message-media-error' => self::THE_ANSWER_IS_ONE_PART,
        'resources/views/admin-views/chatting/index.blade.php :: #selected-files-container' => self::THE_ANSWER_IS_ONE_PART,
        'resources/views/admin-views/chatting/index.blade.php :: #selected-media-container' => self::THE_ANSWER_IS_ONE_PART,
        'resources/views/admin-views/chatting/index.blade.php :: .chatting-messages-ajax-form' => self::THE_ANSWER_IS_ONE_PART,
        'resources/views/admin-views/chatting/index.blade.php :: .circle-progress' => self::THE_ANSWER_IS_ONE_PART,
        'resources/views/admin-views/chatting/index.blade.php :: .file-array' => self::THE_ANSWER_IS_ONE_PART,
        'resources/views/admin-views/chatting/index.blade.php :: .image-array' => self::THE_ANSWER_IS_ONE_PART,
        'resources/views/admin-views/chatting/index.blade.php :: .pdf-file-name' => self::THE_ANSWER_IS_ONE_PART,
        'resources/views/admin-views/chatting/index.blade.php :: .text' => self::THE_ANSWER_IS_ONE_PART,
        'resources/views/admin-views/chatting/index.blade.php :: .uploaded-file-item' => self::THE_ANSWER_IS_ONE_PART,
        'resources/views/admin-views/chatting/index.blade.php :: data-ajax' => self::THE_ANSWER_IS_ONE_PART,
        'resources/views/admin-views/chatting/index.blade.php :: data-default-icon' => self::THE_ANSWER_IS_ONE_PART,
        'resources/views/admin-views/chatting/index.blade.php :: data-required-msg' => self::THE_ANSWER_IS_ONE_PART,
        'resources/views/admin-views/chatting/index.blade.php :: data-text' => self::THE_ANSWER_IS_ONE_PART,
        'resources/views/admin-views/chatting/index.blade.php :: data-word-icon' => self::THE_ANSWER_IS_ONE_PART,
        'resources/views/admin-views/chatting/index.blade.php :: field message' => self::THE_ANSWER_IS_ONE_PART,
        'resources/views/admin-views/chatting/index.blade.php :: file select-file' => self::THE_ANSWER_IS_ONE_PART,
        'resources/views/admin-views/chatting/index.blade.php :: file select-media' => self::THE_ANSWER_IS_ONE_PART,
        'resources/views/admin-views/chatting/index.blade.php :: #get-video-preview-icon' => self::THE_PHOTOGRAPHS_OPEN_IN_ONE_GALLERY,
        'resources/views/admin-views/chatting/index.blade.php :: .image' => self::THE_PHOTOGRAPHS_OPEN_IN_ONE_GALLERY,
        'resources/views/admin-views/chatting/index.blade.php :: .imgView-item' => self::THE_PHOTOGRAPHS_OPEN_IN_ONE_GALLERY,
        'resources/views/admin-views/chatting/index.blade.php :: .imgView-owl-next' => self::THE_PHOTOGRAPHS_OPEN_IN_ONE_GALLERY,
        'resources/views/admin-views/chatting/index.blade.php :: .imgView-owl-prev' => self::THE_PHOTOGRAPHS_OPEN_IN_ONE_GALLERY,
        'resources/views/admin-views/chatting/index.blade.php :: .imgView-slider' => self::THE_PHOTOGRAPHS_OPEN_IN_ONE_GALLERY,
        'resources/views/admin-views/chatting/index.blade.php :: .imgViewModal' => self::THE_PHOTOGRAPHS_OPEN_IN_ONE_GALLERY,
        'resources/views/admin-views/chatting/index.blade.php :: .modal_video-play-btn' => self::THE_PHOTOGRAPHS_OPEN_IN_ONE_GALLERY,
        'resources/views/admin-views/chatting/index.blade.php :: .zip-images' => self::THE_PHOTOGRAPHS_OPEN_IN_ONE_GALLERY,
        'resources/views/admin-views/chatting/index.blade.php :: .zip-wrapper' => self::THE_PHOTOGRAPHS_OPEN_IN_ONE_GALLERY,
        'resources/views/admin-views/chatting/index.blade.php :: data-icon' => self::THE_PHOTOGRAPHS_OPEN_IN_ONE_GALLERY,
        'resources/views/admin-views/chatting/index.blade.php :: data-type' => self::THE_PHOTOGRAPHS_OPEN_IN_ONE_GALLERY,
        'resources/views/admin-views/chatting/index.blade.php :: opens #imgViewModal{{ $message->id }}' => self::THE_PHOTOGRAPHS_OPEN_IN_ONE_GALLERY,
        'resources/views/admin-views/support-ticket/view.blade.php :: .filter-tickets' => self::A_CHOICE_OF_THE_QUEUE_IS_A_LINK,
        'resources/views/admin-views/support-ticket/view.blade.php :: data-value' => self::A_CHOICE_OF_THE_QUEUE_IS_A_LINK,
        'resources/views/admin-views/support-ticket/singleView.blade.php :: #bar' => self::THE_ANSWER_IS_ONE_PART,
        'resources/views/admin-views/support-ticket/singleView.blade.php :: #selected-media-container' => self::THE_ANSWER_IS_ONE_PART,
        'resources/views/admin-views/support-ticket/singleView.blade.php :: .circle-progress' => self::THE_ANSWER_IS_ONE_PART,
        'resources/views/admin-views/support-ticket/singleView.blade.php :: .image-array' => self::THE_ANSWER_IS_ONE_PART,
        'resources/views/admin-views/support-ticket/singleView.blade.php :: .text' => self::THE_ANSWER_IS_ONE_PART,
        'resources/views/admin-views/support-ticket/singleView.blade.php :: data-required-msg' => self::THE_ANSWER_IS_ONE_PART,
        'resources/views/admin-views/support-ticket/singleView.blade.php :: field replay' => self::THE_ANSWER_IS_ONE_PART,
        'resources/views/admin-views/support-ticket/singleView.blade.php :: file select-media' => self::THE_ANSWER_IS_ONE_PART,
        'resources/views/admin-views/support-ticket/singleView.blade.php :: form POST the page itself' => self::THE_ANSWER_IS_ONE_PART,
        'resources/views/admin-views/support-ticket/singleView.blade.php :: .image' => self::THE_PHOTOGRAPHS_OPEN_IN_ONE_GALLERY,
        'resources/views/admin-views/support-ticket/singleView.blade.php :: .imgView-item' => self::THE_PHOTOGRAPHS_OPEN_IN_ONE_GALLERY,
        'resources/views/admin-views/support-ticket/singleView.blade.php :: .imgView-owl-next' => self::THE_PHOTOGRAPHS_OPEN_IN_ONE_GALLERY,
        'resources/views/admin-views/support-ticket/singleView.blade.php :: .imgView-owl-prev' => self::THE_PHOTOGRAPHS_OPEN_IN_ONE_GALLERY,
        'resources/views/admin-views/support-ticket/singleView.blade.php :: .imgView-slider' => self::THE_PHOTOGRAPHS_OPEN_IN_ONE_GALLERY,
        'resources/views/admin-views/support-ticket/singleView.blade.php :: .imgViewModal' => self::THE_PHOTOGRAPHS_OPEN_IN_ONE_GALLERY,
        'resources/views/admin-views/support-ticket/singleView.blade.php :: data-type' => self::THE_PHOTOGRAPHS_OPEN_IN_ONE_GALLERY,
        'resources/views/admin-views/support-ticket/singleView.blade.php :: opens #imgViewModal{{ $message->id }}' => self::THE_PHOTOGRAPHS_OPEN_IN_ONE_GALLERY,
        'resources/views/admin-views/support-ticket/singleView.blade.php :: opens #imgViewModal{{ $ticket->id }}' => self::THE_PHOTOGRAPHS_OPEN_IN_ONE_GALLERY,
        'resources/views/admin-views/refund-transaction/list.blade.php :: #form-data' => self::A_CHOICE_IS_A_LINK,
        'resources/views/admin-views/refund-transaction/list.blade.php :: #formUrlChange' => self::A_CHOICE_IS_A_LINK,
        'resources/views/admin-views/refund-transaction/list.blade.php :: #payment_method' => self::A_CHOICE_IS_A_LINK,
        'resources/views/admin-views/refund-transaction/list.blade.php :: data-action' => self::A_CHOICE_IS_A_LINK,
        'resources/views/admin-views/refund-transaction/list.blade.php :: field payment_method' => self::A_CHOICE_IS_A_LINK,
        'resources/views/admin-views/refund-transaction/list.blade.php :: form GET #' => self::A_CHOICE_IS_A_LINK,
        'resources/views/admin-views/system-setup/currency/view.blade.php :: data-modal-id' => self::A_WINDOW_THAT_WAS_NEVER_WRITTEN,
        'resources/views/admin-views/system-setup/currency/view.blade.php :: data-toggle-id' => self::A_WINDOW_THAT_WAS_NEVER_WRITTEN,
        'resources/views/admin-views/system-setup/language/translate.blade.php :: .progress-circle' => self::A_RING_THAT_ALWAYS_SAID_87,
        'resources/views/admin-views/system-setup/language/translate.blade.php :: .text' => self::A_CLASS_OF_THE_OLD_LOOK,
        'resources/views/admin-views/refund/details.blade.php :: .image' => self::THE_PHOTOGRAPHS_OPEN_IN_ONE_GALLERY,
        'resources/views/admin-views/refund/details.blade.php :: .imgView-item' => self::THE_PHOTOGRAPHS_OPEN_IN_ONE_GALLERY,
        'resources/views/admin-views/refund/details.blade.php :: .imgView-owl-next' => self::THE_PHOTOGRAPHS_OPEN_IN_ONE_GALLERY,
        'resources/views/admin-views/refund/details.blade.php :: .imgView-owl-prev' => self::THE_PHOTOGRAPHS_OPEN_IN_ONE_GALLERY,
        'resources/views/admin-views/refund/details.blade.php :: .imgView-slider' => self::THE_PHOTOGRAPHS_OPEN_IN_ONE_GALLERY,
        'resources/views/admin-views/refund/details.blade.php :: .imgViewModal' => self::THE_PHOTOGRAPHS_OPEN_IN_ONE_GALLERY,
        'resources/views/admin-views/refund/details.blade.php :: .nav--tab__next' => self::THE_PHOTOGRAPHS_OPEN_IN_ONE_GALLERY,
        'resources/views/admin-views/refund/details.blade.php :: .nav--tab__prev' => self::THE_PHOTOGRAPHS_OPEN_IN_ONE_GALLERY,
        'resources/views/admin-views/refund/details.blade.php :: .next_btn' => self::THE_PHOTOGRAPHS_OPEN_IN_ONE_GALLERY,
        'resources/views/admin-views/refund/details.blade.php :: .onerror-image' => self::THE_PHOTOGRAPHS_OPEN_IN_ONE_GALLERY,
        'resources/views/admin-views/refund/details.blade.php :: .prev_btn' => self::THE_PHOTOGRAPHS_OPEN_IN_ONE_GALLERY,
        'resources/views/admin-views/refund/details.blade.php :: .refund-image-wrapper' => self::THE_PHOTOGRAPHS_OPEN_IN_ONE_GALLERY,
        'resources/views/admin-views/refund/details.blade.php :: when count($refund->images_full_url) > 1' => self::THE_PHOTOGRAPHS_OPEN_IN_ONE_GALLERY,
        'resources/views/admin-views/refund/details.blade.php :: opens #note-modal-{{ $status[\'id\'] }}' => self::THE_WORDS_STAND_THERE_WHOLE,
        'resources/views/admin-views/refund/details.blade.php :: opens #refund-reason-modal' => self::THE_WORDS_STAND_THERE_WHOLE,
        'resources/views/admin-views/refund/details.blade.php :: when Str::length($refund->refund_reason) > 100' => self::THE_WORDS_STAND_THERE_WHOLE,
        'resources/views/admin-views/refund/details.blade.php :: when Str::length($status->message) > 100' => self::THE_WORDS_STAND_THERE_WHOLE,
        'resources/views/admin-views/refund/details.blade.php :: when $refund[\'status\'] == \'approved\'' => self::THE_ROAD_OF_A_RETURN,
        'resources/views/admin-views/refund/details.blade.php :: when $refund[\'status\'] == \'pending\'' => self::THE_ROAD_OF_A_RETURN,
        'resources/views/admin-views/refund/details.blade.php :: when $refund[\'status\'] == \'refunded\'' => self::THE_ROAD_OF_A_RETURN,
        'resources/views/admin-views/refund/details.blade.php :: when $refund[\'status\'] == \'rejected\'' => self::THE_ROAD_OF_A_RETURN,
        'resources/views/admin-views/refund/details.blade.php :: when isset($refundLogTones[$status[\'status\']])' => self::THE_ROAD_OF_A_RETURN,
        'resources/views/admin-views/refund/details.blade.php :: when $refund' => self::ASKED_BEFORE_THE_PAGE,
        'resources/views/admin-views/refund/details.blade.php :: when is_null($refund->product)' => self::THE_OTHER_HALF_OF_THE_SAME_QUESTION,
        'resources/views/admin-views/refund/details.blade.php :: when $refundDetailsSummery[\'cashier_discount\'] != 0' => self::A_LINE_OF_THE_RECEIPT,
        // The clearance of a shop, drawn as its window.
        'resources/views/vendor-views/promotion/clearance-sale/index.blade.php :: .icon-absolute-on-right' => self::A_CLASS_OF_THE_OLD_LOOK,
        'resources/views/vendor-views/promotion/clearance-sale/index.blade.php :: .js-daterangepicker-time-only' => 'the two days and the two hours are chosen in fields of their own, and deals.js writes them into the one field each that the server reads',
        'resources/views/vendor-views/promotion/clearance-sale/index.blade.php :: .js-daterangepicker-times-sec' => 'the two days and the two hours are chosen in fields of their own, and deals.js writes them into the one field each that the server reads',
        'resources/views/vendor-views/promotion/clearance-sale/index.blade.php :: when $clearanceConfig?->duration_start_date && $clearanceConfig?->duration_end_date' => 'TheLastPieces::writtenInItsForm() answers with an empty field while the sale has no days',
        'resources/views/vendor-views/promotion/clearance-sale/index.blade.php :: when $clearanceConfig?->offer_active_range_start && $clearanceConfig?->offer_active_range_end' => 'TheLastPieces::writtenInItsForm() answers with an empty field while the sale has no hours',
        'resources/views/vendor-views/promotion/clearance-sale/index.blade.php :: .modal-product-shop' => 'every piece here is of the shop that reads the page, so the window does not name it',
        'resources/views/vendor-views/promotion/clearance-sale/index.blade.php :: data-shop-name' => 'every piece here is of the shop that reads the page, so the window does not name it',
        'resources/views/vendor-views/promotion/clearance-sale/index.blade.php :: .product_id' => 'the page took the empty list of the chosen goods from the platform\'s deals; it now takes the shop\'s own, which the server also answers with',
        'resources/views/vendor-views/promotion/clearance-sale/index.blade.php :: .remove-selected-product' => 'the page took the empty list of the chosen goods from the platform\'s deals; it now takes the shop\'s own, which the server also answers with',
        'resources/views/vendor-views/promotion/clearance-sale/index.blade.php :: field product_id[]' => 'the page took the empty list of the chosen goods from the platform\'s deals; it now takes the shop\'s own, which the server also answers with',
        'resources/views/vendor-views/promotion/clearance-sale/index.blade.php :: data-placement' => 'the refusal of a discount larger than the price is written under the price instead of in a tooltip',
        'resources/views/vendor-views/promotion/clearance-sale/index.blade.php :: field searchValue' => self::THE_SEARCH_OF_A_LIST,
        'resources/views/vendor-views/promotion/clearance-sale/index.blade.php :: form GET {{ url()->current() }}' => self::THE_SEARCH_OF_A_LIST,
        'resources/views/vendor-views/promotion/clearance-sale/index.blade.php :: when $clearanceProduct?->product->product_type != \'digital\'' => 'a digital product says that it is one where the others say how many are left',
        'resources/views/vendor-views/promotion/clearance-sale/index.blade.php :: when $clearanceProduct?->product?->product_type !== \'digital\'' => 'the brand is read where the goods are chosen and in the window of the discount',
        'resources/views/vendor-views/promotion/clearance-sale/partials/_select-product.blade.php :: .product-id' => self::THE_NUMBER_THAT_WAS_ALWAYS_ONE,
        'resources/views/vendor-views/promotion/clearance-sale/partials/_select-product.blade.php :: data-id' => self::THE_NUMBER_THAT_WAS_ALWAYS_ONE,
        'resources/views/admin-views/deal/clearance-sale/priority-setup.blade.php :: #type-shop-name-text' => self::THE_SHOPS_STAND_IN_A_LINE,
        'resources/views/admin-views/deal/clearance-sale/priority-setup.blade.php :: .close-icon' => self::THE_SHOPS_STAND_IN_A_LINE,
        'resources/views/admin-views/deal/clearance-sale/priority-setup.blade.php :: .custom-select' => self::THE_SHOPS_STAND_IN_A_LINE,
        'resources/views/admin-views/deal/clearance-sale/priority-setup.blade.php :: .multiple-select2' => self::THE_SHOPS_STAND_IN_A_LINE,
        'resources/views/admin-views/deal/clearance-sale/priority-setup.blade.php :: .multiple-tags-with-image' => self::THE_SHOPS_STAND_IN_A_LINE,
        'resources/views/admin-views/deal/clearance-sale/priority-setup.blade.php :: .name' => self::THE_SHOPS_STAND_IN_A_LINE,
        'resources/views/admin-views/deal/clearance-sale/priority-setup.blade.php :: .show-tags' => self::THE_SHOPS_STAND_IN_A_LINE,
        'resources/views/admin-views/deal/clearance-sale/priority-setup.blade.php :: data-id' => self::THE_SHOPS_STAND_IN_A_LINE,
        'resources/views/admin-views/deal/clearance-sale/priority-setup.blade.php :: data-image' => self::THE_SHOPS_STAND_IN_A_LINE,
        'resources/views/admin-views/deal/clearance-sale/priority-setup.blade.php :: data-text' => self::THE_SHOPS_STAND_IN_A_LINE,
        'resources/views/admin-views/deal/clearance-sale/priority-setup.blade.php :: data-value' => self::THE_SHOPS_STAND_IN_A_LINE,
        'resources/views/admin-views/deal/clearance-sale/priority-setup.blade.php :: field vendor_priorities[]' => self::THE_SHOPS_STAND_IN_A_LINE,
        'resources/views/admin-views/deal/clearance-sale/index.blade.php :: .icon-absolute-on-right' => self::A_CLASS_OF_THE_OLD_LOOK,
        'resources/views/admin-views/deal/clearance-sale/index.blade.php :: .pre-meta-image-viewer' => self::THE_PLACE_OF_A_PICTURE,
        'resources/views/admin-views/deal/clearance-sale/index.blade.php :: .select-product-button' => self::THE_LIST_STANDS_OPEN,
        'resources/views/admin-views/deal/clearance-sale/index.blade.php :: field searchValue' => self::THE_SEARCH_OF_A_LIST,
        'resources/views/admin-views/deal/clearance-sale/index.blade.php :: form GET {{ url()->current() }}' => self::THE_SEARCH_OF_A_LIST,
        'resources/views/admin-views/deal/clearance-sale/partials/_select-product.blade.php :: .product-id' => self::THE_NUMBER_THAT_WAS_ALWAYS_ONE,
        'resources/views/admin-views/deal/clearance-sale/partials/_select-product.blade.php :: data-id' => self::THE_NUMBER_THAT_WAS_ALWAYS_ONE,
        'resources/views/admin-views/deal/add-product.blade.php :: .select-product-button' => self::THE_LIST_STANDS_OPEN,
        'resources/views/admin-views/deal/day-index.blade.php :: .select-product-button' => self::THE_LIST_STANDS_OPEN,
        'resources/views/admin-views/deal/day-update.blade.php :: .select-product-button' => self::THE_LIST_STANDS_OPEN,
        'resources/views/admin-views/product/product-gallery.blade.php :: .collapse-tag-count' => self::THE_WORDS_STAND_THERE_WHOLE,
        'resources/views/admin-views/product/product-gallery.blade.php :: .collapse-tag-div' => self::THE_WORDS_STAND_THERE_WHOLE,
        'resources/views/admin-views/product/product-gallery.blade.php :: .easyzoom' => self::THE_PHOTOGRAPHS_ARE_TURNED_BY_SHELF_JS,
        'resources/views/admin-views/product/product-gallery.blade.php :: .expandable-btn' => self::THE_WORDS_STAND_THERE_WHOLE,
        'resources/views/admin-views/product/product-gallery.blade.php :: .extra-tag' => self::THE_WORDS_STAND_THERE_WHOLE,
        'resources/views/admin-views/product/product-gallery.blade.php :: .less' => self::THE_WORDS_STAND_THERE_WHOLE,
        'resources/views/admin-views/product/product-gallery.blade.php :: .more' => self::THE_WORDS_STAND_THERE_WHOLE,
        'resources/views/admin-views/product/product-gallery.blade.php :: .quickviewSlider2' => self::THE_PHOTOGRAPHS_ARE_TURNED_BY_SHELF_JS,
        'resources/views/admin-views/product/product-gallery.blade.php :: .quickviewSliderThumb2' => self::THE_PHOTOGRAPHS_ARE_TURNED_BY_SHELF_JS,
        'resources/views/admin-views/product/product-gallery.blade.php :: .swiper-button-next' => self::THE_PHOTOGRAPHS_ARE_TURNED_BY_SHELF_JS,
        'resources/views/admin-views/product/product-gallery.blade.php :: .swiper-button-prev' => self::THE_PHOTOGRAPHS_ARE_TURNED_BY_SHELF_JS,
        'resources/views/admin-views/product/product-gallery.blade.php :: .swiper-slide' => self::THE_PHOTOGRAPHS_ARE_TURNED_BY_SHELF_JS,
        'resources/views/admin-views/product/product-gallery.blade.php :: .view--more' => self::THE_WORDS_STAND_THERE_WHOLE,
        'resources/views/admin-views/product/product-gallery.blade.php :: field brand_id' => self::THE_SEARCH_CARRIES_WHAT_WAS_ASKED,
        'resources/views/admin-views/product/product-gallery.blade.php :: field category_id' => self::THE_SEARCH_CARRIES_WHAT_WAS_ASKED,
        'resources/views/admin-views/product/product-gallery.blade.php :: field vendor_id' => self::THE_SEARCH_CARRIES_WHAT_WAS_ASKED,
        'resources/views/admin-views/product/view.blade.php :: .blurry-div' => self::THE_WORDS_STAND_THERE_WHOLE,
        'resources/views/admin-views/product/view.blade.php :: .image' => self::THE_PHOTOGRAPHS_ARE_TURNED_BY_SHELF_JS,
        'resources/views/admin-views/product/view.blade.php :: .imgView-item' => self::THE_PHOTOGRAPHS_ARE_TURNED_BY_SHELF_JS,
        'resources/views/admin-views/product/view.blade.php :: .imgView-slider' => self::THE_PHOTOGRAPHS_ARE_TURNED_BY_SHELF_JS,
        'resources/views/admin-views/product/view.blade.php :: .key' => self::ONLY_AN_OLD_LOOK,
        'resources/views/admin-views/product/view.blade.php :: .quickviewSlider2' => self::THE_PHOTOGRAPHS_ARE_TURNED_BY_SHELF_JS,
        'resources/views/admin-views/product/view.blade.php :: .quickviewSliderThumb2' => self::THE_PHOTOGRAPHS_ARE_TURNED_BY_SHELF_JS,
        'resources/views/admin-views/product/view.blade.php :: .see_more_btn' => self::THE_WORDS_STAND_THERE_WHOLE,
        'resources/views/admin-views/product/view.blade.php :: .short_text' => self::THE_WORDS_STAND_THERE_WHOLE,
        'resources/views/admin-views/product/view.blade.php :: .short_text_wrapper' => self::THE_WORDS_STAND_THERE_WHOLE,
        'resources/views/admin-views/product/view.blade.php :: .swiper-button-next' => self::THE_PHOTOGRAPHS_ARE_TURNED_BY_SHELF_JS,
        'resources/views/admin-views/product/view.blade.php :: .swiper-button-prev' => self::THE_PHOTOGRAPHS_ARE_TURNED_BY_SHELF_JS,
        'resources/views/admin-views/product/view.blade.php :: .swiper-quickview-button-next' => self::THE_PHOTOGRAPHS_ARE_TURNED_BY_SHELF_JS,
        'resources/views/admin-views/product/view.blade.php :: .swiper-quickview-button-prev' => self::THE_PHOTOGRAPHS_ARE_TURNED_BY_SHELF_JS,
        'resources/views/admin-views/product/view.blade.php :: .swiper-slide' => self::THE_PHOTOGRAPHS_ARE_TURNED_BY_SHELF_JS,
        'resources/views/admin-views/product/view.blade.php :: .text_editor_wrapper' => self::THE_WORDS_STAND_THERE_WHOLE,
        'resources/views/admin-views/product/view.blade.php :: data-see-less-text' => self::THE_WORDS_STAND_THERE_WHOLE,
        'resources/views/admin-views/product/view.blade.php :: data-see-more-text' => self::THE_WORDS_STAND_THERE_WHOLE,
        'resources/views/admin-views/product/view.blade.php :: when $product?->clearanceSale?->discount_type == \'percentage\' ? \'-\' : \'\'' => 'the condition stood around nothing; the discount is written as before, with the market of the product',
        'resources/views/admin-views/reviews/list.blade.php :: .js-form-search' => self::ONLY_AN_OLD_LOOK,
        'resources/views/admin-views/reviews/list.blade.php :: .search-bar-input' => self::ONLY_AN_OLD_LOOK,
        'resources/views/admin-views/reviews/list.blade.php :: .see_more_btn' => self::THE_WORDS_STAND_THERE_WHOLE,
        'resources/views/admin-views/reviews/list.blade.php :: .short_text' => self::THE_WORDS_STAND_THERE_WHOLE,
        'resources/views/admin-views/reviews/list.blade.php :: .short_text_wrapper' => self::THE_WORDS_STAND_THERE_WHOLE,
        'resources/views/admin-views/reviews/list.blade.php :: data-see-less-text' => self::THE_WORDS_STAND_THERE_WHOLE,
        'resources/views/admin-views/reviews/list.blade.php :: data-see-more-text' => self::THE_WORDS_STAND_THERE_WHOLE,
        'resources/views/admin-views/vendor/view/review.blade.php :: .see_more_btn' => self::THE_WORDS_STAND_THERE_WHOLE,
        'resources/views/admin-views/vendor/view/review.blade.php :: .short_text' => self::THE_WORDS_STAND_THERE_WHOLE,
        'resources/views/admin-views/vendor/view/review.blade.php :: .short_text_wrapper' => self::THE_WORDS_STAND_THERE_WHOLE,
        'resources/views/admin-views/vendor/view/review.blade.php :: data-see-less-text' => self::THE_WORDS_STAND_THERE_WHOLE,
        'resources/views/admin-views/vendor/view/review.blade.php :: data-see-more-text' => self::THE_WORDS_STAND_THERE_WHOLE,
        'resources/views/admin-views/third-party/payment-method/myfatoorah.blade.php :: field live_api_key' => self::BOTH_ACCOUNTS_ARE_DRAWN_BY_ONE_FILE,
        'resources/views/admin-views/third-party/payment-method/myfatoorah.blade.php :: field live_webhook_secret' => self::BOTH_ACCOUNTS_ARE_DRAWN_BY_ONE_FILE,
        'resources/views/admin-views/third-party/payment-method/myfatoorah.blade.php :: field test_api_key' => self::BOTH_ACCOUNTS_ARE_DRAWN_BY_ONE_FILE,
        'resources/views/admin-views/third-party/payment-method/myfatoorah.blade.php :: field test_webhook_secret' => self::BOTH_ACCOUNTS_ARE_DRAWN_BY_ONE_FILE,
        'resources/views/admin-views/third-party/payment-method/myfatoorah.blade.php :: when $attempt->status === \'created\' && $attempt->payment_url === null && $attempt->live_slot !== null' => self::ASKED_ONCE_BY_NAME,
        'resources/views/admin-views/third-party/payment-method/myfatoorah.blade.php :: when $attempt->status === \'paid\' && $attempt->hook_completed_at === null' => self::ASKED_ONCE_BY_NAME,
        'resources/views/admin-views/third-party/payment-method/myfatoorah.blade.php :: when $attempt->status === \'paid\' && $attempt->hook_completed_at === null && $attempt->hook_started_at !== null' => self::ASKED_ONCE_BY_NAME,
        'resources/views/admin-views/third-party/payment-method/myfatoorah.blade.php :: when $availability[\'status\']->value === \'disabled_in_admin\'' => self::ASKED_OF_THE_STATUS_ITSELF,
        'resources/views/admin-views/third-party/payment-method/myfatoorah.blade.php :: when $config[\'has_api_key\'] && $config[\'mode\'] === \'live\'' => self::BOTH_ACCOUNTS_ARE_DRAWN_BY_ONE_FILE,
        'resources/views/admin-views/third-party/payment-method/myfatoorah.blade.php :: when $config[\'has_api_key\'] && $config[\'mode\'] === \'test\'' => self::BOTH_ACCOUNTS_ARE_DRAWN_BY_ONE_FILE,
        'resources/views/admin-views/third-party/payment-method/myfatoorah.blade.php :: when $config[\'has_webhook_secret\']' => self::BOTH_ACCOUNTS_ARE_DRAWN_BY_ONE_FILE,
        'resources/views/admin-views/third-party/payment-method/myfatoorah.blade.php :: when $config[\'last_test_message\']' => self::BOTH_ACCOUNTS_ARE_DRAWN_BY_ONE_FILE,
        'resources/views/admin-views/third-party/payment-method/myfatoorah.blade.php :: when $config[\'last_test_result\']' => self::BOTH_ACCOUNTS_ARE_DRAWN_BY_ONE_FILE,
        'resources/views/admin-views/third-party/offline-payment-method/add-view.blade.php :: .delete' => self::A_LINE_IS_A_TEMPLATE,
        'resources/views/admin-views/third-party/offline-payment-method/add-view.blade.php :: .instruction-carousel' => self::THE_HELP_IS_READ_IN_ONE,
        'resources/views/admin-views/third-party/offline-payment-method/add-view.blade.php :: .instruction-pagination-custom' => self::THE_HELP_IS_READ_IN_ONE,
        'resources/views/admin-views/third-party/offline-payment-method/add-view.blade.php :: .swiper-slide' => self::THE_HELP_IS_READ_IN_ONE,
        'resources/views/admin-views/third-party/offline-payment-method/add-view.blade.php :: .text' => self::A_LINE_IS_A_TEMPLATE,
        'resources/views/admin-views/third-party/offline-payment-method/add-view.blade.php :: data-delete-text' => self::A_LINE_IS_A_TEMPLATE,
        'resources/views/admin-views/third-party/offline-payment-method/add-view.blade.php :: data-input-data' => self::A_LINE_IS_A_TEMPLATE,
        'resources/views/admin-views/third-party/offline-payment-method/add-view.blade.php :: data-input-data-placeholder' => self::A_LINE_IS_A_TEMPLATE,
        'resources/views/admin-views/third-party/offline-payment-method/add-view.blade.php :: data-input-field-name' => self::A_LINE_IS_A_TEMPLATE,
        'resources/views/admin-views/third-party/offline-payment-method/add-view.blade.php :: data-input-field-name-placeholder' => self::A_LINE_IS_A_TEMPLATE,
        'resources/views/admin-views/third-party/offline-payment-method/add-view.blade.php :: data-input-placeholder' => self::A_LINE_IS_A_TEMPLATE,
        'resources/views/admin-views/third-party/offline-payment-method/add-view.blade.php :: data-input-placeholder-placeholder' => self::A_LINE_IS_A_TEMPLATE,
        'resources/views/admin-views/third-party/offline-payment-method/add-view.blade.php :: data-require-text' => self::A_LINE_IS_A_TEMPLATE,
        'resources/views/admin-views/third-party/offline-payment-method/add-view.blade.php :: field is_required[0]' => self::A_LINE_IS_A_TEMPLATE,
        'resources/views/admin-views/third-party/offline-payment-method/update-view.blade.php :: .delete' => self::A_LINE_IS_A_TEMPLATE,
        'resources/views/admin-views/third-party/offline-payment-method/update-view.blade.php :: .text' => self::A_LINE_IS_A_TEMPLATE,
        'resources/views/admin-views/third-party/offline-payment-method/update-view.blade.php :: data-delete-text' => self::A_LINE_IS_A_TEMPLATE,
        'resources/views/admin-views/third-party/offline-payment-method/update-view.blade.php :: data-input-data' => self::A_LINE_IS_A_TEMPLATE,
        'resources/views/admin-views/third-party/offline-payment-method/update-view.blade.php :: data-input-data-placeholder' => self::A_LINE_IS_A_TEMPLATE,
        'resources/views/admin-views/third-party/offline-payment-method/update-view.blade.php :: data-input-field-name' => self::A_LINE_IS_A_TEMPLATE,
        'resources/views/admin-views/third-party/offline-payment-method/update-view.blade.php :: data-input-field-name-placeholder' => self::A_LINE_IS_A_TEMPLATE,
        'resources/views/admin-views/third-party/offline-payment-method/update-view.blade.php :: data-input-placeholder' => self::A_LINE_IS_A_TEMPLATE,
        'resources/views/admin-views/third-party/offline-payment-method/update-view.blade.php :: data-input-placeholder-placeholder' => self::A_LINE_IS_A_TEMPLATE,
        'resources/views/admin-views/third-party/offline-payment-method/update-view.blade.php :: data-require-text' => self::A_LINE_IS_A_TEMPLATE,
        'resources/views/admin-views/third-party/offline-payment-method/update-view.blade.php :: field is_required[{{ $key }}]' => self::A_LINE_IS_A_TEMPLATE,
        'resources/views/admin-views/customer/customer-view.blade.php :: .custom-scrollable' => self::A_CLASS_OF_THE_OLD_LOOK,
        'resources/views/admin-views/customer/customer-view.blade.php :: .edit' => self::A_CLASS_OF_THE_OLD_LOOK,
        'resources/views/admin-views/customer/customer-view.blade.php :: form GET {{ url()->current() }}' => self::THE_SEARCH_OF_A_LIST,
        'resources/views/admin-views/customer/list.blade.php :: data-off-button-text' => self::THE_NAME_THE_CONFIRM_WINDOW_READS,
        'resources/views/admin-views/customer/list.blade.php :: data-on-button-text' => self::THE_NAME_THE_CONFIRM_WINDOW_READS,
        'resources/views/admin-views/customer/loyalty/report.blade.php :: .icon-absolute-on-right' => self::A_CLASS_OF_THE_OLD_LOOK,
        "resources/views/admin-views/customer/loyalty/report.blade.php :: form GET {{route('admin.customer.loyalty.report')}}" => self::ONE_FILTER_OF_BOTH_BOOKS,
        'resources/views/admin-views/customer/wallet/report.blade.php :: .icon-absolute-on-right' => self::A_CLASS_OF_THE_OLD_LOOK,
        "resources/views/admin-views/customer/wallet/report.blade.php :: form GET {{ route('admin.customer.wallet.report') }}" => self::ONE_FILTER_OF_BOTH_BOOKS,
        'resources/views/admin-views/customer/customer-view.blade.php :: when $order[\'order_status\']==\'confirmed\'' => self::THE_MARK_OF_AN_ORDER,
        'resources/views/admin-views/customer/customer-view.blade.php :: when $order[\'order_status\']==\'delivered\'' => self::THE_MARK_OF_AN_ORDER,
        'resources/views/admin-views/customer/customer-view.blade.php :: when $order[\'order_status\']==\'failed\'' => self::THE_MARK_OF_AN_ORDER,
        'resources/views/admin-views/customer/customer-view.blade.php :: when $order[\'order_status\']==\'pending\'' => self::THE_MARK_OF_AN_ORDER,
        'resources/views/admin-views/customer/customer-view.blade.php :: when $order[\'order_status\']==\'processing\' || $order[\'order_status\']==\'out_for_delivery\'' => self::THE_MARK_OF_AN_ORDER,
        'resources/views/admin-views/order/order-details.blade.php :: #address' => self::THE_TWO_ADDRESSES_ARE_ONE_PART,
        'resources/views/admin-views/order/order-details.blade.php :: #billing-pac-input' => self::THE_TWO_ADDRESSES_ARE_ONE_PART,
        'resources/views/admin-views/order/order-details.blade.php :: #billing_address' => self::THE_TWO_ADDRESSES_ARE_ONE_PART,
        'resources/views/admin-views/order/order-details.blade.php :: #billing_latitude' => self::THE_TWO_ADDRESSES_ARE_ONE_PART,
        'resources/views/admin-views/order/order-details.blade.php :: #billing_longitude' => self::THE_TWO_ADDRESSES_ARE_ONE_PART,
        'resources/views/admin-views/order/order-details.blade.php :: #latitude' => self::THE_TWO_ADDRESSES_ARE_ONE_PART,
        'resources/views/admin-views/order/order-details.blade.php :: #location_map_canvas_billing' => self::THE_TWO_ADDRESSES_ARE_ONE_PART,
        'resources/views/admin-views/order/order-details.blade.php :: #location_map_canvas_shipping' => self::THE_TWO_ADDRESSES_ARE_ONE_PART,
        'resources/views/admin-views/order/order-details.blade.php :: #longitude' => self::THE_TWO_ADDRESSES_ARE_ONE_PART,
        'resources/views/admin-views/order/order-details.blade.php :: #name' => 'two forms had the same id for their first field; each has its own now',
        'resources/views/admin-views/order/order-details.blade.php :: #pac-input' => self::THE_TWO_ADDRESSES_ARE_ONE_PART,
        'resources/views/admin-views/order/order-details.blade.php :: .custom-select' => self::CHOSEN_FROM_WHAT_IS_SEEN,
        'resources/views/admin-views/order/order-details.blade.php :: .product-id' => 'the number of the product is read from data-product-id by order-edit.js; search-product.js, which read it here, is not loaded by this page',
        'resources/views/admin-views/order/order-details.blade.php :: data-placeholder' => 'the rider is chosen in a window from their pictures and names, and the window can be searched',
        'resources/views/admin-views/order/order-details.blade.php :: opens #billingAddressUpdateModal' => self::THE_TWO_ADDRESSES_ARE_ONE_PART,
        'resources/views/admin-views/order/order-details.blade.php :: opens #shippingAddressUpdateModal' => self::THE_TWO_ADDRESSES_ARE_ONE_PART,
        'resources/views/admin-views/order/order-details.blade.php :: when $order[\'order_status\'] == \'delivered\' || $order[\'order_status\'] == \'confirmed\'' => self::THE_ROAD_OF_THE_ORDER,
        'resources/views/admin-views/order/order-details.blade.php :: when $order[\'order_status\'] == \'failed\'' => self::THE_ROAD_OF_THE_ORDER,
        'resources/views/admin-views/order/order-details.blade.php :: when $order[\'order_status\'] == \'pending\'' => self::THE_ROAD_OF_THE_ORDER,
        'resources/views/admin-views/order/order-details.blade.php :: when $order[\'order_status\'] == \'processing\' || $order[\'order_status\'] == \'out_for_delivery\'' => self::THE_ROAD_OF_THE_ORDER,
        'resources/views/admin-views/order/order-details.blade.php :: when $order[\'order_status\']!=\'returned\' && $order[\'order_status\']!=\'failed\' && $order[\'order_status\']!=\'canceled\'' => self::THE_ROAD_OF_THE_ORDER,
        'resources/views/admin-views/order/order-details.blade.php :: when $order[\'order_status\']==\'confirmed\' && \\App\\Utils\\order_status_history(order: $order, status: \'confirmed\')' => self::THE_ROAD_OF_THE_ORDER,
        'resources/views/admin-views/order/order-details.blade.php :: when $order[\'order_status\']==\'delivered\' || $order[\'order_status\']==\'confirmed\'' => self::THE_ROAD_OF_THE_ORDER,
        'resources/views/admin-views/order/order-details.blade.php :: when $order[\'order_status\']==\'failed\'' => self::THE_ROAD_OF_THE_ORDER,
        'resources/views/admin-views/order/order-details.blade.php :: when $order[\'order_status\']==\'processing\' || $order[\'order_status\']==\'out_for_delivery\'' => self::THE_ROAD_OF_THE_ORDER,
        'resources/views/admin-views/order/order-details.blade.php :: when ($order[\'order_status\']==\'confirmed\') && $digitalProductProcessComplete && \\App\\Utils\\order_status_history(order: $order, status: \'confirme…' => self::THE_ROAD_OF_THE_ORDER,
        'resources/views/admin-views/order/order-details.blade.php :: when ($order[\'order_status\']==\'confirmed\') || ($order[\'order_status\']==\'processing\') || ($order[\'order_status\']==\'processed\') || ($order[\'order_…' => self::THE_ROAD_OF_THE_ORDER,
        'resources/views/admin-views/order/order-details.blade.php :: when ($order[\'order_status\']==\'delivered\') && \\App\\Utils\\order_status_history(order: $order, status: \'delivered\')' => self::THE_ROAD_OF_THE_ORDER,
        'resources/views/admin-views/order/order-details.blade.php :: when ($order[\'order_status\']==\'out_for_delivery\') || ($order[\'order_status\']==\'delivered\') && \\App\\Utils\\order_status_history(order: $order, sta…' => self::THE_ROAD_OF_THE_ORDER,
        'resources/views/admin-views/order/order-details.blade.php :: when ($order[\'order_status\']==\'processing\') || ($order[\'order_status\']==\'processed\') || ($order[\'order_status\']==\'out_for_delivery\') || ($order[…' => self::THE_ROAD_OF_THE_ORDER,
        'resources/views/admin-views/order/order-details.blade.php :: when \\App\\Utils\\order_status_history(order: $order, status: $order[\'order_status\'])' => self::THE_ROAD_OF_THE_ORDER,
        'resources/views/admin-views/order/order-details.blade.php :: when in_array($order[\'order_status\'], [\'returned\', \'canceled\'])' => self::THE_ROAD_OF_THE_ORDER,
        'resources/views/vendor-views/order/order-details.blade.php :: #address' => self::THE_TWO_ADDRESSES_ARE_ONE_PART,
        'resources/views/vendor-views/order/order-details.blade.php :: #billing-pac-input' => self::THE_TWO_ADDRESSES_ARE_ONE_PART,
        'resources/views/vendor-views/order/order-details.blade.php :: #billing_address' => self::THE_TWO_ADDRESSES_ARE_ONE_PART,
        'resources/views/vendor-views/order/order-details.blade.php :: #billing_latitude' => self::THE_TWO_ADDRESSES_ARE_ONE_PART,
        'resources/views/vendor-views/order/order-details.blade.php :: #billing_longitude' => self::THE_TWO_ADDRESSES_ARE_ONE_PART,
        'resources/views/vendor-views/order/order-details.blade.php :: #latitude' => self::THE_TWO_ADDRESSES_ARE_ONE_PART,
        'resources/views/vendor-views/order/order-details.blade.php :: #location_map_canvas_billing' => self::THE_TWO_ADDRESSES_ARE_ONE_PART,
        'resources/views/vendor-views/order/order-details.blade.php :: #location_map_canvas_shipping' => self::THE_TWO_ADDRESSES_ARE_ONE_PART,
        'resources/views/vendor-views/order/order-details.blade.php :: #longitude' => self::THE_TWO_ADDRESSES_ARE_ONE_PART,
        'resources/views/vendor-views/order/order-details.blade.php :: #name' => 'two forms had the same id for their first field; each has its own now',
        'resources/views/vendor-views/order/order-details.blade.php :: #pac-input' => self::THE_TWO_ADDRESSES_ARE_ONE_PART,
        'resources/views/vendor-views/order/order-details.blade.php :: .js-select2-custom' => self::CHOSEN_FROM_WHAT_IS_SEEN,
        'resources/views/vendor-views/order/order-details.blade.php :: .product-id' => 'the number of the product is read from data-product-id by order-edit.js; search-product.js, which read it here, is not loaded by this page',
        'resources/views/vendor-views/order/order-details.blade.php :: data-placement' => self::A_CLASS_OF_THE_OLD_LOOK,
        'resources/views/vendor-views/order/order-details.blade.php :: opens #billingAddressUpdateModal' => self::THE_TWO_ADDRESSES_ARE_ONE_PART,
        'resources/views/vendor-views/order/order-details.blade.php :: opens #shippingAddressUpdateModal' => self::THE_TWO_ADDRESSES_ARE_ONE_PART,
        'resources/views/vendor-views/order/order-details.blade.php :: when $order[\'order_status\'] !== \'delivered\'' => self::THE_TWO_ADDRESSES_ARE_ONE_PART,
        'resources/views/vendor-views/order/order-details.blade.php :: when $order[\'order_status\'] == \'delivered\' || $order[\'order_status\'] == \'confirmed\'' => self::THE_ROAD_OF_THE_ORDER,
        'resources/views/vendor-views/order/order-details.blade.php :: when $order[\'order_status\'] == \'failed\'' => self::THE_ROAD_OF_THE_ORDER,
        'resources/views/vendor-views/order/order-details.blade.php :: when $order[\'order_status\'] == \'pending\'' => self::THE_ROAD_OF_THE_ORDER,
        'resources/views/vendor-views/order/order-details.blade.php :: when $order[\'order_status\'] == \'processing\' || $order[\'order_status\'] == \'out_for_delivery\'' => self::THE_ROAD_OF_THE_ORDER,
        'resources/views/vendor-views/order/order-details.blade.php :: when $order[\'order_status\']!=\'returned\' && $order[\'order_status\']!=\'failed\' && $order[\'order_status\']!=\'canceled\'' => self::THE_ROAD_OF_THE_ORDER,
        'resources/views/vendor-views/order/order-details.blade.php :: when $order[\'order_status\']==\'confirmed\' && \\App\\Utils\\order_status_history(order: $order, status: \'confirmed\')' => self::THE_ROAD_OF_THE_ORDER,
        'resources/views/vendor-views/order/order-details.blade.php :: when $order[\'order_status\']==\'delivered\' || $order[\'order_status\']==\'confirmed\'' => self::THE_ROAD_OF_THE_ORDER,
        'resources/views/vendor-views/order/order-details.blade.php :: when $order[\'order_status\']==\'failed\'' => self::THE_ROAD_OF_THE_ORDER,
        'resources/views/vendor-views/order/order-details.blade.php :: when $order[\'order_status\']==\'pending\'' => self::THE_ROAD_OF_THE_ORDER,
        'resources/views/vendor-views/order/order-details.blade.php :: when $order[\'order_status\']==\'processing\' || $order[\'order_status\']==\'out_for_delivery\'' => self::THE_ROAD_OF_THE_ORDER,
        'resources/views/vendor-views/order/order-details.blade.php :: when ($order[\'order_status\']==\'confirmed\') && $digitalProductProcessComplete && \\App\\Utils\\order_status_history(order: $order, status: \'confirme…' => self::THE_ROAD_OF_THE_ORDER,
        'resources/views/vendor-views/order/order-details.blade.php :: when ($order[\'order_status\']==\'confirmed\') || ($order[\'order_status\']==\'processing\') || ($order[\'order_status\']==\'processed\') || ($order[\'order_…' => self::THE_ROAD_OF_THE_ORDER,
        'resources/views/vendor-views/order/order-details.blade.php :: when ($order[\'order_status\']==\'delivered\') && \\App\\Utils\\order_status_history(order: $order, status: \'delivered\')' => self::THE_ROAD_OF_THE_ORDER,
        'resources/views/vendor-views/order/order-details.blade.php :: when ($order[\'order_status\']==\'out_for_delivery\') || ($order[\'order_status\']==\'delivered\') && \\App\\Utils\\order_status_history(order: $order, sta…' => self::THE_ROAD_OF_THE_ORDER,
        'resources/views/vendor-views/order/order-details.blade.php :: when ($order[\'order_status\']==\'processing\') || ($order[\'order_status\']==\'processed\') || ($order[\'order_status\']==\'out_for_delivery\') || ($order[…' => self::THE_ROAD_OF_THE_ORDER,
        'resources/views/vendor-views/order/order-details.blade.php :: when \\App\\Utils\\order_status_history(order: $order, status: $order[\'order_status\'])' => self::THE_ROAD_OF_THE_ORDER,
        'resources/views/vendor-views/order/order-details.blade.php :: when in_array($order[\'order_status\'], [\'returned\', \'canceled\'])' => self::THE_ROAD_OF_THE_ORDER,
        'resources/views/vendor-views/order/order-details.blade.php :: when isset($order[\'transaction_ref\']) && $order->payment_method != \'cash_on_delivery\' && $order->payment_method != \'pay_by_wallet\' && !isset($or…' => 'the reference of the payment stood on the page twice; it stands once, on the receipt',
        'resources/views/vendor-views/order/partials/_quick-view.blade.php :: .alert--message' => self::A_HOOK_OF_THE_TILL,
        'resources/views/vendor-views/order/partials/_quick-view.blade.php :: .close-alert-message' => self::A_HOOK_OF_THE_TILL,
        'resources/views/vendor-views/order/partials/_quick-view.blade.php :: .current-stock-qty' => self::A_HOOK_OF_THE_TILL,
        'resources/views/vendor-views/order/partials/_quick-view.blade.php :: .default-quantity-system' => self::A_HOOK_OF_THE_TILL,
        'resources/views/vendor-views/order/partials/_quick-view.blade.php :: .input-number' => self::A_HOOK_OF_THE_TILL,
        'resources/views/vendor-views/order/partials/_quick-view.blade.php :: .pos-alert-message' => self::A_HOOK_OF_THE_TILL,
        'resources/views/vendor-views/order/partials/_quick-view.blade.php :: .product-stock-message' => self::A_HOOK_OF_THE_TILL,
        'resources/views/vendor-views/order/partials/_quick-view.blade.php :: .stock-status-in-quick-view' => self::A_HOOK_OF_THE_TILL,
        'resources/views/vendor-views/order/partials/_quick-view.blade.php :: data-placement' => self::A_CLASS_OF_THE_OLD_LOOK,
        'resources/views/vendor-views/order/partials/_quick-view.blade.php :: data-toggle' => self::A_CLASS_OF_THE_OLD_LOOK,
        'resources/views/vendor-views/order/partials/_quick-view.blade.php :: when $product->product_type === \'physical\'' => self::A_HOOK_OF_THE_TILL,
        'resources/views/vendor-views/order/order-details.blade.php :: when isset($productDetails->digital_product_type) && $productDetails->digital_product_type == \'ready_after_sell\'' => 'the same question was asked in two spellings; the window of the file and its button ask it in one',
        'resources/views/vendor-views/pos/order/order-details.blade.php :: .js-select2-custom' => self::THE_SALE_IS_READ_ON_ITS_RECEIPT,
        'resources/views/vendor-views/pos/order/order-details.blade.php :: data-placement' => self::THE_SALE_IS_READ_ON_ITS_RECEIPT,
        'resources/views/vendor-views/pos/order/order-details.blade.php :: opens #fileUploadModal-{{ $detail[\'id\'] ?? \'\' }}' => self::THE_SALE_IS_READ_ON_ITS_RECEIPT,
        'resources/views/vendor-views/pos/order/order-details.blade.php :: when ($order[\'order_status\'] ?? \'\')==\'delivered\' || ($order[\'order_status\'] ?? \'\')==\'confirmed\'' => self::THE_SALE_IS_READ_ON_ITS_RECEIPT,
        'resources/views/vendor-views/pos/order/order-details.blade.php :: when ($order[\'order_status\'] ?? \'\')==\'failed\'' => self::THE_SALE_IS_READ_ON_ITS_RECEIPT,
        'resources/views/vendor-views/pos/order/order-details.blade.php :: when ($order[\'order_status\'] ?? \'\')==\'pending\'' => self::THE_SALE_IS_READ_ON_ITS_RECEIPT,
        'resources/views/vendor-views/pos/order/order-details.blade.php :: when ($order[\'order_status\'] ?? \'\')==\'processing\' || ($order[\'order_status\'] ?? \'\')==\'out_for_delivery\'' => self::THE_SALE_IS_READ_ON_ITS_RECEIPT,
        'resources/views/vendor-views/pos/order/order-details.blade.php :: when ($order[\'order_type\'] ?? \'\') == \'POS\'' => self::THE_SALE_IS_READ_ON_ITS_RECEIPT,
        'resources/views/vendor-views/pos/order/order-details.blade.php :: when ($order[\'payment_status\'] ?? \'\')==\'paid\'' => self::THE_SALE_IS_READ_ON_ITS_RECEIPT,
        'resources/views/vendor-views/pos/order/order-details.blade.php :: when ($productDetails[\'digital_product_type\'] ?? \'\') == \'ready_after_sell\'' => self::THE_SALE_IS_READ_ON_ITS_RECEIPT,
        'resources/views/vendor-views/pos/order/order-details.blade.php :: when (($order[\'order_type\'] ?? \'\') == \'pos\') || (($order[\'order_type\'] ?? \'\') == \'POS\')' => self::THE_SALE_IS_READ_ON_ITS_RECEIPT,
        'resources/views/vendor-views/pos/order/order-details.blade.php :: when isset($order[\'transaction_ref\']) && (($order[\'payment_method\'] ?? \'\') != \'cash_on_delivery\') && (($order[\'payment_method\'] ?? \'\') != \'pay_b…' => self::THE_SALE_IS_READ_ON_ITS_RECEIPT,
        'resources/views/vendor-views/pos/order/order-details.blade.php :: when isset($productDetails[\'digital_product_type\']) && ($productDetails[\'digital_product_type\'] ?? \'\') == \'ready_after_sell\'' => self::THE_SALE_IS_READ_ON_ITS_RECEIPT,
        'resources/views/vendor-views/pos/order/order-details.blade.php :: when isset($productDetails[\'product_type\']) && ($productDetails[\'product_type\'] ?? \'\') == \'digital\'' => self::THE_SALE_IS_READ_ON_ITS_RECEIPT,
        'resources/views/admin-views/order/partials/_quick-view.blade.php :: .alert--message' => self::A_HOOK_OF_THE_TILL,
        'resources/views/admin-views/order/partials/_quick-view.blade.php :: .close-alert-message' => self::A_HOOK_OF_THE_TILL,
        'resources/views/admin-views/order/partials/_quick-view.blade.php :: .default-quantity-system' => self::A_HOOK_OF_THE_TILL,
        'resources/views/admin-views/order/partials/_quick-view.blade.php :: .input-number' => self::A_HOOK_OF_THE_TILL,
        'resources/views/admin-views/order/partials/_quick-view.blade.php :: .pos-alert-message' => self::A_HOOK_OF_THE_TILL,
        'resources/views/admin-views/order/partials/_quick-view.blade.php :: .product-stock-message' => self::A_HOOK_OF_THE_TILL,
        'resources/views/admin-views/vendor/view/order.blade.php :: .custom-select' => self::CHOSEN_FROM_WHAT_IS_SEEN,
        'resources/themes/default/layouts/front-end/app.blade.php :: .category-menu' => 'the departments are the same list; no script looks for it any more, the sheet opens it',
        'resources/themes/default/layouts/front-end/app.blade.php :: .mega_menu' => 'the departments are the same list; no script looks for it any more, the sheet opens it',
        'resources/themes/default/web-views/home.blade.php :: .category-menu' => 'the departments are the same list; no script looks for it any more, the sheet opens it',
        'resources/themes/default/web-views/home.blade.php :: .mega_menu' => 'the departments are the same list; no script looks for it any more, the sheet opens it',
        'resources/themes/default/layouts/front-end/app.blade.php :: .close-icon' => 'the cross of the menu is drawn by the icon of the house; the scripts that look for the name belong to the blog',
        'resources/themes/default/layouts/front-end/app.blade.php :: setting loader_gif' => 'the rings of the shop turn while one waits; the uploaded picture already stood only on pages without the look, and stays in the auction',
        'resources/themes/default/layouts/front-end/app.blade.php :: when $data[\'status\'] == 1' => 'the languages that are not published are taken out before the list is drawn',
        'resources/views/admin-views/business-settings/invoice-settings/index.blade.php :: #business-identity-value' => 'the script wrote an English "Enter Tax ID" into the empty field at every choice; the field has a label now, and the name of the number stands in the line of the paper beside it',
        'resources/views/admin-views/business-settings/invoice-settings/index.blade.php :: #invoice-logo-type-custom' => self::THE_CHOICE_IS_FOLLOWED_BY_THE_KIT,
        'resources/views/admin-views/business-settings/invoice-settings/index.blade.php :: #invoice-logo-type-default' => self::THE_CHOICE_IS_FOLLOWED_BY_THE_KIT,
        'resources/views/admin-views/business-settings/invoice-settings/index.blade.php :: .card-disabled-wrapper' => self::THE_CHOICE_IS_FOLLOWED_BY_THE_KIT,
        'resources/views/admin-views/business-settings/invoice-settings/index.blade.php :: file ' => 'a second place for a picture without a name, whose picture was never sent: the current logo is shown on the paper instead',
        'resources/views/admin-views/business-settings/invoice-settings/index.blade.php :: setting invoice_settings' => 'InvoiceSettingsController reads the same setting and hands it over as $invoiceSettings, which the page asks for both switches',
        'resources/views/admin-views/business-settings/website-info.blade.php :: .edit' => 'the same link opens the times of the maintenance; the scripts that look for .edit belong to the social links and the vendor registration',
        'Modules/Blog/resources/views/admin-views/blog/create.blade.php :: data-toggle' => self::THE_NAME_ITS_LIBRARY_READS,
        'Modules/Blog/resources/views/admin-views/blog/draft-edit.blade.php :: data-toggle' => self::THE_NAME_ITS_LIBRARY_READS,
        'Modules/Blog/resources/views/admin-views/blog/edit.blade.php :: data-toggle' => self::THE_NAME_ITS_LIBRARY_READS,
        'resources/views/admin-views/customer/subscriber-list.blade.php :: .custom-select' => self::A_CLASS_OF_THE_OLD_LOOK,
        'resources/views/admin-views/customer/subscriber-list.blade.php :: .icon-absolute-on-right' => self::A_CLASS_OF_THE_OLD_LOOK,
        'resources/views/admin-views/customer/subscriber-list.blade.php :: form GET {{ url()->current() }}' => 'the same form asks the same address, named by its route, from the drawer of the filter',
        'resources/views/admin-views/customer/wallet/wallet-bonus-edit.blade.php :: #bonus-title-percent' => self::THE_BENCH_READS_IT,
        'resources/views/admin-views/customer/wallet/wallet-bonus-edit.blade.php :: #max-bonus-amount-area' => self::THE_BENCH_READS_IT,
        'resources/views/admin-views/customer/wallet/wallet-bonus-setup.blade.php :: #bonus-title-percent' => self::THE_BENCH_READS_IT,
        'resources/views/admin-views/customer/wallet/wallet-bonus-setup.blade.php :: #max-bonus-amount-area' => self::THE_BENCH_READS_IT,
        'resources/views/admin-views/customer/wallet/wallet-bonus-setup.blade.php :: .edit' => self::A_CLASS_OF_THE_OLD_LOOK,
        'resources/views/admin-views/customer/wallet/wallet-bonus-setup.blade.php :: data-off-button-text' => self::THE_NAME_THE_CONFIRM_WINDOW_READS,
        'resources/views/admin-views/customer/wallet/wallet-bonus-setup.blade.php :: data-on-button-text' => self::THE_NAME_THE_CONFIRM_WINDOW_READS,
        'resources/views/admin-views/customer/wallet/wallet-bonus-setup.blade.php :: data-placement' => 'the hint of a switch that cannot be moved is written by data-k-tip, which finds its own place',
        'resources/views/admin-views/customer/wallet/wallet-bonus-setup.blade.php :: field search' => self::THE_SEARCH_OF_A_LIST,
        'resources/views/admin-views/customer/wallet/wallet-bonus-setup.blade.php :: form GET {{ url()->current() }}' => self::THE_SEARCH_OF_A_LIST,
        'resources/views/admin-views/customer/wallet/wallet-bonus-setup.blade.php :: data-toggle' => self::THE_NAME_ITS_LIBRARY_READS,
        'resources/views/admin-views/marketplace/category-governance.blade.php :: data-target' => self::THE_NAME_ITS_LIBRARY_READS,
        'resources/views/admin-views/marketplace/category-governance.blade.php :: data-toggle' => self::THE_NAME_ITS_LIBRARY_READS,
        'resources/views/admin-views/marketplace/returns.blade.php :: data-target' => self::THE_NAME_ITS_LIBRARY_READS,
        'resources/views/admin-views/marketplace/returns.blade.php :: data-toggle' => self::THE_NAME_ITS_LIBRARY_READS,
        'resources/views/admin-views/marketplace/seller-verification.blade.php :: data-target' => self::THE_NAME_ITS_LIBRARY_READS,
        'resources/views/admin-views/marketplace/seller-verification.blade.php :: data-toggle' => self::THE_NAME_ITS_LIBRARY_READS,
        'resources/views/admin-views/marketplace/suppliers.blade.php :: data-target' => self::THE_NAME_ITS_LIBRARY_READS,
        'resources/views/admin-views/marketplace/suppliers.blade.php :: data-toggle' => self::THE_NAME_ITS_LIBRARY_READS,
        'resources/views/admin-views/product/add/index.blade.php :: data-toggle' => self::THE_NAME_ITS_LIBRARY_READS,
        'resources/views/admin-views/product/update/index.blade.php :: data-toggle' => self::THE_NAME_ITS_LIBRARY_READS,
        'resources/views/vendor-views/product/view.blade.php :: opens javascript:' => self::A_LANGUAGE_OPENED_BY_ITS_SCRIPT,
        'resources/views/admin-views/push-notification/index.blade.php :: opens javascript:' => self::A_LANGUAGE_OPENED_BY_ITS_SCRIPT,
        'resources/views/admin-views/push-notification/partials/instructions.blade.php :: .instruction-carousel' => self::STEPS_THAT_ARE_ALL_SEEN,
        'resources/views/admin-views/push-notification/partials/instructions.blade.php :: .instruction-pagination' => self::STEPS_THAT_ARE_ALL_SEEN,
        'resources/views/admin-views/push-notification/partials/instructions.blade.php :: .instruction-pagination-custom' => self::STEPS_THAT_ARE_ALL_SEEN,
        'resources/views/admin-views/push-notification/partials/instructions.blade.php :: .swiper-button-next' => self::STEPS_THAT_ARE_ALL_SEEN,
        'resources/views/admin-views/push-notification/partials/instructions.blade.php :: .swiper-button-prev' => self::STEPS_THAT_ARE_ALL_SEEN,
        'resources/views/admin-views/push-notification/partials/instructions.blade.php :: .swiper-slide' => self::STEPS_THAT_ARE_ALL_SEEN,
        'resources/views/vendor-views/withdraw/index.blade.php :: when $withdrawRequest[\'request_method_type\'] == \'vendor\' && $withdrawRequest[\'withdrawal_method_id\'] != null' => self::THE_ACCOUNT_OF_THE_REQUEST,
        'resources/views/vendor-views/withdraw/index.blade.php :: when $withdrawRequest[\'request_method_type\'] == \'vendor\' && $withdrawRequest[\'withdrawal_method_id\'] != null && $vendorWithdrawMethod[\'id\'] == $…' => self::THE_ACCOUNT_OF_THE_REQUEST,
        'resources/views/admin-views/analytics/sections/settings.blade.php :: when !config(\'analytics.privacy.store_country\')' => 'the same line reads the rule the operator saved, not a file the platform does not have',
        'resources/views/admin-views/business-settings/email-template/admin-mail-template/order-received.blade.php :: when !empty($template[\'pages\']) && in_array(\'refund_policy\',$template[\'pages\'])' => self::THE_PAGES_OF_A_LETTER,
        'resources/views/admin-views/business-settings/email-template/customer-mail-template/account-block.blade.php :: when !empty($template[\'pages\']) && in_array(\'refund_policy\',$template[\'pages\'])' => self::THE_PAGES_OF_A_LETTER,
        'resources/views/admin-views/business-settings/email-template/customer-mail-template/account-unblock.blade.php :: when !empty($template[\'pages\']) && in_array(\'refund_policy\',$template[\'pages\'])' => self::THE_PAGES_OF_A_LETTER,
        'resources/views/admin-views/business-settings/email-template/customer-mail-template/add-fund-to-wallet.blade.php :: when !empty($template[\'pages\']) && in_array(\'refund_policy\',$template[\'pages\'])' => self::THE_PAGES_OF_A_LETTER,
        'resources/views/admin-views/business-settings/email-template/customer-mail-template/digital-product-download.blade.php :: when !empty($template[\'pages\']) && in_array(\'refund_policy\',$template[\'pages\'])' => self::THE_PAGES_OF_A_LETTER,
        'resources/views/admin-views/business-settings/email-template/customer-mail-template/digital-product-otp.blade.php :: when !empty($template[\'pages\']) && in_array(\'refund_policy\',$template[\'pages\'])' => self::THE_PAGES_OF_A_LETTER,
        'resources/views/admin-views/business-settings/email-template/customer-mail-template/forgot-password.blade.php :: when !empty($template[\'pages\']) && in_array(\'refund_policy\',$template[\'pages\'])' => self::THE_PAGES_OF_A_LETTER,
        'resources/views/admin-views/business-settings/email-template/customer-mail-template/order-place.blade.php :: when !empty($template[\'pages\']) && in_array(\'refund_policy\',$template[\'pages\'])' => self::THE_PAGES_OF_A_LETTER,
        'resources/views/admin-views/business-settings/email-template/customer-mail-template/registration-from-pos.blade.php :: when !empty($template[\'pages\']) && in_array(\'refund_policy\',$template[\'pages\'])' => self::THE_PAGES_OF_A_LETTER,
        'resources/views/admin-views/business-settings/email-template/customer-mail-template/registration-verification.blade.php :: when !empty($template[\'pages\']) && in_array(\'refund_policy\',$template[\'pages\'])' => self::THE_PAGES_OF_A_LETTER,
        'resources/views/admin-views/business-settings/email-template/customer-mail-template/registration.blade.php :: when !empty($template[\'pages\']) && in_array(\'refund_policy\',$template[\'pages\'])' => self::THE_PAGES_OF_A_LETTER,
        'resources/views/admin-views/business-settings/email-template/delivery-man-mail-template/reset-password-verification.blade.php :: when !empty($template[\'pages\']) && in_array(\'refund_policy\',$template[\'pages\'])' => self::THE_PAGES_OF_A_LETTER,
        'resources/views/admin-views/business-settings/email-template/index.blade.php :: setting company_web_logo' => self::THE_LOGO_OF_A_LETTER,
        'resources/views/admin-views/business-settings/email-template/vendor-mail-template/account-activation.blade.php :: when !empty($template[\'pages\']) && in_array(\'refund_policy\',$template[\'pages\'])' => self::THE_PAGES_OF_A_LETTER,
        'resources/views/admin-views/business-settings/email-template/vendor-mail-template/account-suspended.blade.php :: when !empty($template[\'pages\']) && in_array(\'refund_policy\',$template[\'pages\'])' => self::THE_PAGES_OF_A_LETTER,
        'resources/views/admin-views/business-settings/email-template/vendor-mail-template/forgot-password.blade.php :: when !empty($template[\'pages\']) && in_array(\'refund_policy\',$template[\'pages\'])' => self::THE_PAGES_OF_A_LETTER,
        'resources/views/admin-views/business-settings/email-template/vendor-mail-template/order-received.blade.php :: when !empty($template[\'pages\']) && in_array(\'refund_policy\',$template[\'pages\'])' => self::THE_PAGES_OF_A_LETTER,
        'resources/views/admin-views/business-settings/email-template/vendor-mail-template/registration-approved.blade.php :: when !empty($template[\'pages\']) && in_array(\'refund_policy\',$template[\'pages\'])' => self::THE_PAGES_OF_A_LETTER,
        'resources/views/admin-views/business-settings/email-template/vendor-mail-template/registration-denied.blade.php :: when !empty($template[\'pages\']) && in_array(\'refund_policy\',$template[\'pages\'])' => self::THE_PAGES_OF_A_LETTER,
        'resources/views/admin-views/business-settings/email-template/vendor-mail-template/registration.blade.php :: when !empty($template[\'pages\']) && in_array(\'refund_policy\',$template[\'pages\'])' => self::THE_PAGES_OF_A_LETTER,
        'resources/themes/default/web-views/users-profile/account-details/delivery-man-info.blade.php :: .reviewFilesValue' => self::THE_SCRIPT_OF_EVERY_PAGE,
        'resources/themes/default/web-views/users-profile/account-details/delivery-man-info.blade.php :: .selected-files-container' => self::THE_SCRIPT_OF_EVERY_PAGE,
        'resources/themes/default/web-views/users-profile/account-details/delivery-man-info.blade.php :: .upload_images_area' => self::THE_SCRIPT_OF_EVERY_PAGE,
        'resources/themes/default/web-views/users-profile/account-details/seller-info.blade.php :: .reviewFilesValue' => self::THE_SCRIPT_OF_EVERY_PAGE,
        'resources/themes/default/web-views/users-profile/account-details/seller-info.blade.php :: .selected-files-container' => self::THE_SCRIPT_OF_EVERY_PAGE,
        'resources/themes/default/web-views/users-profile/account-details/seller-info.blade.php :: .upload_images_area' => self::THE_SCRIPT_OF_EVERY_PAGE,
        'resources/themes/default/web-views/users-profile/account-details/track-order.blade.php :: .reviewFilesValue' => self::THE_SCRIPT_OF_EVERY_PAGE,
        'resources/themes/default/web-views/users-profile/account-details/track-order.blade.php :: .selected-files-container' => self::THE_SCRIPT_OF_EVERY_PAGE,
        'resources/themes/default/web-views/users-profile/account-details/track-order.blade.php :: .upload_images_area' => self::THE_SCRIPT_OF_EVERY_PAGE,
        'resources/themes/default/web-views/users-profile/account-order-details.blade.php :: .reviewFilesValue' => self::THE_SCRIPT_OF_EVERY_PAGE,
        'resources/themes/default/web-views/users-profile/account-order-details.blade.php :: .selected-files-container' => self::THE_SCRIPT_OF_EVERY_PAGE,
        'resources/themes/default/web-views/users-profile/account-order-details.blade.php :: .upload_images_area' => self::THE_SCRIPT_OF_EVERY_PAGE,
        'resources/themes/default/web-views/users-profile/account-tickets.blade.php :: .selected-files-container' => self::THE_SCRIPT_OF_EVERY_PAGE,
        'resources/themes/default/web-views/users-profile/account-tickets.blade.php :: .upload_images_area' => self::THE_SCRIPT_OF_EVERY_PAGE,
        'resources/themes/default/web-views/users-profile/account-details/reviews.blade.php :: .reviewFilesValue' => self::THE_SCRIPT_OF_EVERY_PAGE,
        'resources/themes/default/web-views/users-profile/account-details/reviews.blade.php :: .selected-files-container' => self::THE_SCRIPT_OF_EVERY_PAGE,
        'resources/themes/default/web-views/users-profile/account-details/reviews.blade.php :: .upload_images_area' => self::THE_SCRIPT_OF_EVERY_PAGE,
        'resources/views/admin-views/inhouse-shop/setup.blade.php :: when $minimumOrderAmountStatus || $free_delivery_status' => 'the page asked for a name the controller never gave, and answered 500 without a minimum order; it asks for $freeDeliveryStatus',
        'resources/themes/default/web-views/products/details.blade.php :: when $__authenticity || $__off > 0' => 'the badge of a discount that will not come back is shown for a discount that has a last day, and no longer for every discount',
        'resources/themes/default/web-views/order/tracking.blade.php :: when $order_verification_status && $orderDetails->order_type == "default_type"' => self::THE_CODE_OF_EVERY_RIDERS_ORDER,
        'resources/themes/default/web-views/users-profile/account-details/track-order.blade.php :: when $orderDetails->order_type == \'POS\'' => self::THE_CODE_OF_EVERY_RIDERS_ORDER,
        'resources/themes/default/web-views/users-profile/account-details/track-order.blade.php :: when $orderDetails->order_type == \'default_type\' && getWebConfig(name: \'order_verification\')' => self::THE_CODE_OF_EVERY_RIDERS_ORDER,
        'resources/views/admin-views/pos/order/order-details.blade.php :: when getWebConfig(\'order_verification\') && (($order[\'order_type\'] ?? \'\') == "default_type")' => self::THE_CODE_OF_EVERY_RIDERS_ORDER,
        'resources/views/vendor-views/pos/order/order-details.blade.php :: when getWebConfig(\'order_verification\') && (($order[\'order_type\'] ?? \'\') == "default_type")' => self::THE_CODE_OF_EVERY_RIDERS_ORDER,
        'resources/themes/default/web-views/pages/help-topics.blade.php :: opens #collapseTwo{{ $helps[$i][\'id\'] }}' => 'every question still opens its answer; the two columns are one list, so the target is written with $help',
        'resources/themes/default/web-views/customer-views/auth/register.blade.php :: address {{ asset(' => 'the flags of the phone field are asked of dynamicAsset(), which finds them where the server keeps its public files',
        'resources/themes/default/web-views/order/tracking-page.blade.php :: address {{ asset(' => 'the flags of the phone field are asked of dynamicAsset(), which finds them where the server keeps its public files',
        'resources/views/admin-views/banner/edit.blade.php :: #theme_ratio' => 'the ratio of the chosen banner type is written under its picture by <x-media-guide>, with its size, and follows the type as before',
        'resources/views/admin-views/banner/view.blade.php :: #theme_ratio' => 'the ratio of the chosen banner type is written under its picture by <x-media-guide>, with its size, and follows the type as before',
        'resources/views/admin-views/partials/_top-customer.blade.php :: the whole page' => self::A_PART_NOBODY_ASKED_FOR,
        'resources/views/admin-views/partials/_top-delivery-man.blade.php :: the whole page' => self::A_PART_NOBODY_ASKED_FOR,
        'resources/views/admin-views/partials/_top-selling-products.blade.php :: the whole page' => self::A_PART_NOBODY_ASKED_FOR,
        'resources/views/admin-views/partials/_top-selling-store.blade.php :: the whole page' => self::A_PART_NOBODY_ASKED_FOR,
        'resources/views/admin-views/partials/_top-store-by-order.blade.php :: the whole page' => self::A_PART_NOBODY_ASKED_FOR,
        'resources/views/admin-views/partials/_most-rated-products.blade.php :: the whole page' => self::A_PART_NOBODY_ASKED_FOR,
        'resources/views/admin-views/report/partials/products-table.blade.php :: the whole page' => self::A_PART_NOBODY_ASKED_FOR,
        'resources/views/admin-views/report/partials/products-stock-table.blade.php :: the whole page' => self::A_PART_NOBODY_ASKED_FOR,
        'resources/views/components/sc/activity.blade.php :: the whole page' => self::A_PART_OF_THE_SELLER_CENTRE_NOBODY_USED,
        'resources/views/components/sc/icon-button.blade.php :: the whole page' => self::A_PART_OF_THE_SELLER_CENTRE_NOBODY_USED,
        'resources/views/components/sc/modal.blade.php :: the whole page' => self::A_PART_OF_THE_SELLER_CENTRE_NOBODY_USED,
        'resources/views/components/sc/upload.blade.php :: the whole page' => self::A_PART_OF_THE_SELLER_CENTRE_NOBODY_USED,
        'resources/views/admin-views/delivery-man/earning-statement/active-log.blade.php :: field page_name' => self::A_NAME_THE_LIST_NEVER_READ,
        'resources/views/admin-views/delivery-man/earning-statement/active-log.blade.php :: field searchValue' => self::THE_SEARCH_OF_A_LIST,
        'resources/views/admin-views/delivery-man/earning-statement/active-log.blade.php :: form GET ' => self::THE_SEARCH_OF_A_LIST,
        'resources/views/admin-views/delivery-man/earning-statement/active-log.blade.php :: when $order[\'order_status\']==\'confirmed\'' => self::THE_MARK_OF_AN_ORDER,
        'resources/views/admin-views/delivery-man/earning-statement/active-log.blade.php :: when $order[\'order_status\']==\'delivered\'' => self::THE_MARK_OF_AN_ORDER,
        'resources/views/admin-views/delivery-man/earning-statement/active-log.blade.php :: when $order[\'order_status\']==\'failed\'' => self::THE_MARK_OF_AN_ORDER,
        'resources/views/admin-views/delivery-man/earning-statement/active-log.blade.php :: when $order[\'order_status\']==\'pending\'' => self::THE_MARK_OF_AN_ORDER,
        'resources/views/admin-views/delivery-man/earning-statement/active-log.blade.php :: when $order[\'order_status\']==\'processing\' || $order[\'order_status\']==\'out_for_delivery\'' => self::THE_MARK_OF_AN_ORDER,
        'resources/views/admin-views/delivery-man/earning-statement/earning.blade.php :: .earning_filter_menu' => self::THE_CHOICES_STAND_OPEN,
        'resources/views/admin-views/delivery-man/earning-statement/earning.blade.php :: opens #payment' => self::THE_CHOICES_STAND_OPEN,
        'resources/views/admin-views/delivery-man/earning-statement/earning.blade.php :: opens #status' => self::THE_CHOICES_STAND_OPEN,
        'resources/views/admin-views/delivery-man/earning-statement/overview.blade.php :: #invoice_close' => self::A_WINDOW_THAT_SENT_NOTHING,
        'resources/views/admin-views/delivery-man/earning-statement/overview.blade.php :: #order_stats' => self::A_NAME_THE_LIST_NEVER_READ,
        'resources/views/admin-views/delivery-man/earning-statement/overview.blade.php :: form GET ' => self::A_WINDOW_THAT_SENT_NOTHING,
        'resources/views/admin-views/delivery-man/earning-statement/overview.blade.php :: opens #exampleModal' => self::A_WINDOW_THAT_SENT_NOTHING,
        'resources/views/admin-views/delivery-man/withdraw/_details.blade.php :: .withdraw-info-hide' => self::THE_DRAWER_CLOSES_ITSELF,
        'resources/views/admin-views/delivery-man/withdraw/_details.blade.php :: .withdraw-info-sidebar' => self::THE_DRAWER_CLOSES_ITSELF,
        'resources/views/admin-views/delivery-man/withdraw/_details.blade.php :: .withdraw-info-sidebar-overlay' => self::THE_DRAWER_CLOSES_ITSELF,
        'resources/views/admin-views/delivery-man/withdraw/index.blade.php :: #get-status-filter-route' => self::THE_REQUESTS_ARE_CHOSEN_BY_LINKS,
        'resources/views/admin-views/delivery-man/withdraw/index.blade.php :: .custom-select' => self::THE_REQUESTS_ARE_CHOSEN_BY_LINKS,
        'resources/views/admin-views/delivery-man/withdraw/index.blade.php :: .status-filter' => self::THE_REQUESTS_ARE_CHOSEN_BY_LINKS,
        'resources/views/admin-views/delivery-man/edit.blade.php :: #coba-image' => self::NO_SCRIPT_ASKS_FOR_THESE_WORDS,
        'resources/views/admin-views/delivery-man/edit.blade.php :: #extension-error' => self::NO_SCRIPT_ASKS_FOR_THESE_WORDS,
        'resources/views/admin-views/delivery-man/edit.blade.php :: #size-error' => self::NO_SCRIPT_ASKS_FOR_THESE_WORDS,
        'resources/views/admin-views/delivery-man/edit.blade.php :: data-text' => self::NO_SCRIPT_ASKS_FOR_THESE_WORDS,
        'resources/views/admin-views/delivery-man/edit.blade.php :: data-url' => self::NO_SCRIPT_ASKS_FOR_THESE_WORDS,
        'resources/views/admin-views/delivery-man/edit.blade.php :: .imageSlide_next' => self::THE_PAPERS_LIE_ON_ONE_DESK,
        'resources/views/admin-views/delivery-man/edit.blade.php :: .imageSlide_prev' => self::THE_PAPERS_LIE_ON_ONE_DESK,
        'resources/views/admin-views/delivery-man/index.blade.php :: #coba-image' => self::NO_SCRIPT_ASKS_FOR_THESE_WORDS,
        'resources/views/admin-views/delivery-man/index.blade.php :: #extension-error' => self::NO_SCRIPT_ASKS_FOR_THESE_WORDS,
        'resources/views/admin-views/delivery-man/index.blade.php :: #size-error' => self::NO_SCRIPT_ASKS_FOR_THESE_WORDS,
        'resources/views/admin-views/delivery-man/index.blade.php :: data-text' => self::NO_SCRIPT_ASKS_FOR_THESE_WORDS,
        'resources/views/admin-views/delivery-man/index.blade.php :: data-url' => self::NO_SCRIPT_ASKS_FOR_THESE_WORDS,
        'resources/views/admin-views/delivery-man/index.blade.php :: .imageSlide_next' => self::THE_PAPERS_LIE_ON_ONE_DESK,
        'resources/views/admin-views/delivery-man/index.blade.php :: .imageSlide_prev' => self::THE_PAPERS_LIE_ON_ONE_DESK,
        'resources/views/admin-views/delivery-man/edit.blade.php :: .pass' => self::THE_KEY_SAYS_WHETHER_THEY_ARE_ALIKE,
        'resources/views/admin-views/custom-role/create.blade.php :: form GET {{url()->current() }}?search={{ requestString(\'searchValue\') }}' => self::THE_SEARCH_OF_A_LIST,
        'resources/views/admin-views/custom-role/create.blade.php :: when $role[\'module_access\'] != null' => self::THE_ROLE_IS_READ_BY_ONE_SERVICE,
        'resources/views/admin-views/custom-role/create.blade.php :: when array_key_exists($module, $employeeRolePermission)' => self::THE_ROLE_IS_READ_BY_ONE_SERVICE,
        'resources/views/admin-views/employee/add-new.blade.php :: #coba-image' => self::NO_SCRIPT_ASKS_FOR_THESE_WORDS,
        'resources/views/admin-views/employee/add-new.blade.php :: #extension-error' => self::NO_SCRIPT_ASKS_FOR_THESE_WORDS,
        'resources/views/admin-views/employee/add-new.blade.php :: #size-error' => self::NO_SCRIPT_ASKS_FOR_THESE_WORDS,
        'resources/views/admin-views/employee/add-new.blade.php :: .imageSlide_next' => self::THE_PAPERS_LIE_ON_ONE_DESK,
        'resources/views/admin-views/employee/add-new.blade.php :: .imageSlide_prev' => self::THE_PAPERS_LIE_ON_ONE_DESK,
        'resources/views/admin-views/employee/add-new.blade.php :: data-text' => self::NO_SCRIPT_ASKS_FOR_THESE_WORDS,
        'resources/views/admin-views/employee/add-new.blade.php :: data-url' => self::NO_SCRIPT_ASKS_FOR_THESE_WORDS,
        'resources/views/admin-views/employee/edit.blade.php :: #extension-error' => self::NO_SCRIPT_ASKS_FOR_THESE_WORDS,
        'resources/views/admin-views/employee/edit.blade.php :: #size-error' => self::NO_SCRIPT_ASKS_FOR_THESE_WORDS,
        'resources/views/admin-views/employee/edit.blade.php :: .confirm-password-error' => self::THE_KEY_SAYS_WHETHER_THEY_ARE_ALIKE,
        'resources/views/admin-views/employee/edit.blade.php :: .imageSlide_next' => self::THE_PAPERS_LIE_ON_ONE_DESK,
        'resources/views/admin-views/employee/edit.blade.php :: .imageSlide_prev' => self::THE_PAPERS_LIE_ON_ONE_DESK,
        'resources/views/admin-views/employee/edit.blade.php :: .password-error' => self::THE_KEY_SAYS_WHETHER_THEY_ARE_ALIKE,
        'resources/views/admin-views/employee/edit.blade.php :: data-text' => self::NO_SCRIPT_ASKS_FOR_THESE_WORDS,
        'resources/views/admin-views/delivery-man/list.blade.php :: data-off-button-text' => self::THE_WINDOW_DRAWS_THE_SWITCH_ITSELF,
        'resources/views/admin-views/delivery-man/list.blade.php :: data-on-button-text' => self::THE_WINDOW_DRAWS_THE_SWITCH_ITSELF,
        'resources/views/admin-views/employee/list.blade.php :: field {{ $key }}' => self::THE_SEARCH_OF_A_LIST,
        'resources/views/admin-views/employee/list.blade.php :: field {{ $searchName }}' => self::THE_SEARCH_OF_A_LIST,
        'resources/views/admin-views/employee/list.blade.php :: form GET the page itself' => self::THE_STATES_ARE_LINKS,
        'resources/views/vendor-views/delivery-man/index.blade.php :: #coba-image' => self::NO_SCRIPT_ASKS_FOR_THESE_WORDS,
        'resources/views/vendor-views/delivery-man/index.blade.php :: #extension-error' => self::NO_SCRIPT_ASKS_FOR_THESE_WORDS,
        'resources/views/vendor-views/delivery-man/index.blade.php :: #size-error' => self::NO_SCRIPT_ASKS_FOR_THESE_WORDS,
        'resources/views/vendor-views/delivery-man/index.blade.php :: #placeholderImg' => self::NO_SCRIPT_ASKS_FOR_THESE_WORDS,
        'resources/views/vendor-views/delivery-man/index.blade.php :: data-text' => self::NO_SCRIPT_ASKS_FOR_THESE_WORDS,
        'resources/views/vendor-views/delivery-man/index.blade.php :: data-url' => self::NO_SCRIPT_ASKS_FOR_THESE_WORDS,
        'resources/views/vendor-views/delivery-man/index.blade.php :: .action-upload-color-image' => self::NO_SCRIPT_ASKS_FOR_THESE_WORDS,
        'resources/views/vendor-views/delivery-man/index.blade.php :: data-imgpreview' => self::NO_SCRIPT_ASKS_FOR_THESE_WORDS,
        'resources/views/vendor-views/delivery-man/index.blade.php :: .imageSlide_next' => self::THE_PAPERS_LIE_ON_ONE_DESK,
        'resources/views/vendor-views/delivery-man/index.blade.php :: .imageSlide_prev' => self::THE_PAPERS_LIE_ON_ONE_DESK,
        'resources/views/vendor-views/delivery-man/index.blade.php :: .password-error' => self::THE_KEY_SAYS_WHETHER_THEY_ARE_ALIKE,
        'resources/views/vendor-views/delivery-man/index.blade.php :: data-toggle' => self::THE_KEY_SAYS_THE_RULES,
        'resources/views/vendor-views/delivery-man/index.blade.php :: data-placement' => self::THE_KEY_SAYS_THE_RULES,
        'resources/views/vendor-views/delivery-man/update-view.blade.php :: #coba-image' => self::NO_SCRIPT_ASKS_FOR_THESE_WORDS,
        'resources/views/vendor-views/delivery-man/update-view.blade.php :: #extension-error' => self::NO_SCRIPT_ASKS_FOR_THESE_WORDS,
        'resources/views/vendor-views/delivery-man/update-view.blade.php :: #size-error' => self::NO_SCRIPT_ASKS_FOR_THESE_WORDS,
        'resources/views/vendor-views/delivery-man/update-view.blade.php :: #placeholderImg' => self::NO_SCRIPT_ASKS_FOR_THESE_WORDS,
        'resources/views/vendor-views/delivery-man/update-view.blade.php :: data-text' => self::NO_SCRIPT_ASKS_FOR_THESE_WORDS,
        'resources/views/vendor-views/delivery-man/update-view.blade.php :: data-url' => self::NO_SCRIPT_ASKS_FOR_THESE_WORDS,
        'resources/views/vendor-views/delivery-man/update-view.blade.php :: .action-upload-color-image' => self::NO_SCRIPT_ASKS_FOR_THESE_WORDS,
        'resources/views/vendor-views/delivery-man/update-view.blade.php :: data-imgpreview' => self::NO_SCRIPT_ASKS_FOR_THESE_WORDS,
        'resources/views/vendor-views/delivery-man/update-view.blade.php :: .imageSlide_next' => self::THE_PAPERS_LIE_ON_ONE_DESK,
        'resources/views/vendor-views/delivery-man/update-view.blade.php :: .imageSlide_prev' => self::THE_PAPERS_LIE_ON_ONE_DESK,
        'resources/views/vendor-views/delivery-man/update-view.blade.php :: .password-error' => self::THE_KEY_SAYS_WHETHER_THEY_ARE_ALIKE,
        'resources/views/vendor-views/delivery-man/update-view.blade.php :: data-toggle' => self::THE_KEY_SAYS_THE_RULES,
        'resources/views/vendor-views/delivery-man/update-view.blade.php :: data-placement' => self::THE_KEY_SAYS_THE_RULES,
        'resources/views/vendor-views/delivery-man/update-view.blade.php :: field existing_images[]' => self::A_COPY_NOBODY_MADE,
        'resources/views/vendor-views/delivery-man/list.blade.php :: data-toggle' => self::THE_FILE_IS_ONE_PRESS,
        'resources/views/vendor-views/delivery-man/list.blade.php :: field {{ $key }}' => self::THE_SEARCH_IS_WRITTEN_IN_THE_PAGE,
        'resources/views/vendor-views/delivery-man/list.blade.php :: field {{ $searchName }}' => self::THE_SEARCH_IS_WRITTEN_IN_THE_PAGE,
        'resources/views/vendor-views/delivery-man/rating.blade.php :: field {{ $key }}' => self::THE_SEARCH_IS_WRITTEN_IN_THE_PAGE,
        'resources/views/vendor-views/delivery-man/rating.blade.php :: field {{ $searchName }}' => self::THE_SEARCH_IS_WRITTEN_IN_THE_PAGE,
        'resources/views/vendor-views/delivery-man/wallet/earning.blade.php :: field {{ $key }}' => self::THE_SEARCH_IS_WRITTEN_IN_THE_PAGE,
        'resources/views/vendor-views/delivery-man/wallet/earning.blade.php :: field {{ $searchName }}' => self::THE_SEARCH_IS_WRITTEN_IN_THE_PAGE,
        'resources/views/vendor-views/delivery-man/wallet/order-history.blade.php :: field {{ $key }}' => self::THE_SEARCH_IS_WRITTEN_IN_THE_PAGE,
        'resources/views/vendor-views/delivery-man/wallet/order-history.blade.php :: field {{ $searchName }}' => self::THE_SEARCH_IS_WRITTEN_IN_THE_PAGE,
        'resources/views/vendor-views/delivery-man/wallet/index.blade.php :: #invoice_close' => self::THE_CASH_IS_TAKEN_ON_ITS_OWN_PAGE,
        'resources/views/vendor-views/delivery-man/wallet/index.blade.php :: data-dismiss' => self::THE_CASH_IS_TAKEN_ON_ITS_OWN_PAGE,
        'resources/views/vendor-views/delivery-man/wallet/index.blade.php :: data-target' => self::THE_CASH_IS_TAKEN_ON_ITS_OWN_PAGE,
        'resources/views/vendor-views/delivery-man/wallet/index.blade.php :: data-toggle' => self::THE_CASH_IS_TAKEN_ON_ITS_OWN_PAGE,
        'resources/views/vendor-views/delivery-man/wallet/index.blade.php :: field amount' => self::THE_CASH_IS_TAKEN_ON_ITS_OWN_PAGE,
        'resources/views/vendor-views/delivery-man/wallet/index.blade.php :: form GET ' => self::THE_CASH_IS_TAKEN_ON_ITS_OWN_PAGE,
        'resources/views/vendor-views/delivery-man/wallet/index.blade.php :: opens #exampleModal' => self::THE_CASH_IS_TAKEN_ON_ITS_OWN_PAGE,
        'resources/views/vendor-views/delivery-man/withdraw/index.blade.php :: #withdraw-requests-count' => self::THE_REQUESTS_ARE_CHOSEN_BY_LINKS,
        'resources/views/vendor-views/delivery-man/withdraw/index.blade.php :: #get-status-filter-route' => self::THE_REQUESTS_ARE_CHOSEN_BY_LINKS,
        'resources/views/vendor-views/delivery-man/withdraw/index.blade.php :: .custom-select' => self::THE_REQUESTS_ARE_CHOSEN_BY_LINKS,
        'resources/views/vendor-views/delivery-man/withdraw/index.blade.php :: .status-filter' => self::THE_REQUESTS_ARE_CHOSEN_BY_LINKS,
        'resources/views/vendor-views/delivery-man/withdraw/index.blade.php :: field delivery_withdraw_status_filter' => self::THE_REQUESTS_ARE_CHOSEN_BY_LINKS,
        'resources/views/vendor-views/delivery-man/rating.blade.php :: form GET the page itself' => 'the search and the two days are one form now, which asks the same address',
        'resources/views/admin-views/profile/update-view.blade.php :: #general-div' => self::A_CLASS_OF_THE_OLD_LOOK,
        'resources/views/admin-views/profile/update-view.blade.php :: .password-error' => self::THE_KEY_SAYS_WHETHER_THEY_ARE_ALIKE,
        'resources/views/admin-views/profile/update-view.blade.php :: .confirm-password-error' => self::THE_KEY_SAYS_WHETHER_THEY_ARE_ALIKE,
        'resources/views/admin-views/delivery-man/view.blade.php :: #datatable' => self::NO_SCRIPT_LOOKS_FOR_THIS_TABLE,
        'resources/views/admin-views/product/list.blade.php :: #datatable' => self::NO_SCRIPT_LOOKS_FOR_THIS_TABLE,
        'resources/views/admin-views/report/admin-earning.blade.php :: #datatable' => self::NO_SCRIPT_LOOKS_FOR_THIS_TABLE,
        'resources/views/admin-views/report/seller-earning.blade.php :: #datatable' => self::NO_SCRIPT_LOOKS_FOR_THIS_TABLE,
        'resources/views/vendor-views/shipping-method/index.blade.php :: #datatable' => self::NO_SCRIPT_LOOKS_FOR_THIS_TABLE,
        'resources/views/vendor-views/shop/payment-information.blade.php :: #datatable' => self::NO_SCRIPT_LOOKS_FOR_THIS_TABLE,
        'Modules/TaxModule/resources/views/6valley/vendor/vendor-tax-report.blade.php :: .icon-absolute-on-right' => 'the picture of a calendar beside the field; the field opens the calendar itself',
        'Modules/TaxModule/resources/views/6valley/vendor/vendor-tax-report.blade.php :: field search' => 'the search stands in the head of the list (components/k/data-view), under the same name',
        'Modules/TaxModule/resources/views/6valley/vendor/vendor-tax-report.blade.php :: form GET {{ url()->current() }}' => 'the search stands in the head of the list (components/k/data-view) and asks the page itself',
        'resources/views/vendor-views/report/all-product.blade.php :: data-placement' => 'the sentence of a hint is written by data-k-tip, which finds its own place',
        'resources/views/vendor-views/report/all-product.blade.php :: data-toggle' => 'the sentence of a hint is written by data-k-tip, which finds its own place',
        'resources/views/vendor-views/report/all-product.blade.php :: form GET ' => self::A_REPORT_ASKS_ITSELF,
        'resources/views/vendor-views/report/all-product.blade.php :: when $product->product_type == \'digital\'' => 'asked once for each product, before its row is written ($isDigital in report/partials/_race)',
        'resources/views/vendor-views/report/order-report.blade.php :: data-placement' => 'the sentence of a hint is written by data-k-tip, which finds its own place',
        'resources/views/vendor-views/report/order-report.blade.php :: data-toggle' => 'the sentence of a hint is written by data-k-tip, which finds its own place',
        'resources/views/vendor-views/report/order-report.blade.php :: form GET ' => self::A_REPORT_ASKS_ITSELF,
        'resources/views/vendor-views/report/order-report.blade.php :: when count($payment_blocks) > 1' => 'the drawer of each currency is a drawer of its own, and the switch above names the one that is open',
        'resources/views/vendor-views/report/product-stock.blade.php :: .js-select2-custom' => 'a plain field of the panel, under the same name',
        'resources/views/vendor-views/report/product-stock.blade.php :: form GET ' => self::A_REPORT_ASKS_ITSELF,
        'resources/views/vendor-views/transaction/expense-list.blade.php :: #formUrlChange' => self::A_REPORT_ASKS_ITSELF,
        'resources/views/vendor-views/transaction/expense-list.blade.php :: data-action' => self::A_REPORT_ASKS_ITSELF,
        'resources/views/vendor-views/transaction/expense-list.blade.php :: data-placement' => 'the sentence of a hint is written by data-k-tip, which finds its own place',
        'resources/views/vendor-views/transaction/expense-list.blade.php :: data-toggle' => 'the sentence of a hint is written by data-k-tip, which finds its own place',
        'resources/views/vendor-views/transaction/expense-list.blade.php :: form GET #' => self::A_REPORT_ASKS_ITSELF,
        'resources/views/vendor-views/transaction/order-list.blade.php :: #formUrlChange' => self::A_REPORT_ASKS_ITSELF,
        'resources/views/vendor-views/transaction/order-list.blade.php :: .js-select2-custom' => 'a plain field of the panel, under the same name',
        'resources/views/vendor-views/transaction/order-list.blade.php :: data-action' => self::A_REPORT_ASKS_ITSELF,
        'resources/views/vendor-views/transaction/order-list.blade.php :: form GET #' => self::A_REPORT_ASKS_ITSELF,
        'resources/views/admin-views/report/seller-product-sale.blade.php :: .title' => self::A_DRAWING_WITHOUT_ITS_LIBRARY,
        'resources/views/admin-views/transaction/order-list.blade.php :: #formUrlChange' => self::A_REPORT_ASKS_ITSELF,
        'resources/views/admin-views/transaction/order-list.blade.php :: data-action' => self::A_REPORT_ASKS_ITSELF,
        'resources/views/admin-views/transaction/order-list.blade.php :: form GET #' => self::A_REPORT_ASKS_ITSELF,
        'resources/views/admin-views/transaction/expense-list.blade.php :: #formUrlChange' => self::A_REPORT_ASKS_ITSELF,
        'resources/views/admin-views/transaction/expense-list.blade.php :: data-action' => self::A_REPORT_ASKS_ITSELF,
        'resources/views/admin-views/transaction/expense-list.blade.php :: form GET #' => self::A_REPORT_ASKS_ITSELF,
        'resources/views/admin-views/transaction/order-list.blade.php :: when count($payment_blocks) > 1' => 'the payments of each currency have a page of the book of their own, and the switch above names the one that is open',
        'resources/views/admin-views/report/admin-earning.blade.php :: data-color' => 'the colours of the legend come from the stylesheet, so they follow light and dark',
        'resources/views/admin-views/report/order-index.blade.php :: data-color' => 'the colours of the legend come from the stylesheet, so they follow light and dark',
        'resources/views/admin-views/report/seller-earning.blade.php :: data-color' => 'the colours of the legend come from the stylesheet, so they follow light and dark',
        'resources/views/admin-views/system/dashboard.blade.php :: #apex-line-chart' => self::THE_SALES_ARE_THE_STAGE,
        'resources/views/admin-views/system/dashboard.blade.php :: #brand-text' => self::THE_WORDS_OF_A_SCRIPT,
        'resources/views/admin-views/system/dashboard.blade.php :: #business-text' => self::THE_WORDS_OF_A_SCRIPT,
        'resources/views/admin-views/system/dashboard.blade.php :: #chart' => self::THE_PEOPLE_ARE_TOTALS,
        'resources/views/admin-views/system/dashboard.blade.php :: #customer-text' => self::THE_WORDS_OF_A_SCRIPT,
        'resources/views/admin-views/system/dashboard.blade.php :: #earn-statistics' => self::WHAT_WAS_EARNED_PART_BY_PART,
        'resources/views/admin-views/system/dashboard.blade.php :: #earn-statistics-data' => self::WHAT_WAS_EARNED_PART_BY_PART,
        'resources/views/admin-views/system/dashboard.blade.php :: #earn-statistics-div' => self::WHAT_WAS_EARNED_PART_BY_PART,
        'resources/views/admin-views/system/dashboard.blade.php :: #earning-apex-line-chart' => self::WHAT_WAS_EARNED_PART_BY_PART,
        'resources/views/admin-views/system/dashboard.blade.php :: #order-statistics' => self::THE_SALES_ARE_THE_STAGE,
        'resources/views/admin-views/system/dashboard.blade.php :: #order-statistics-data' => self::THE_SALES_ARE_THE_STAGE,
        'resources/views/admin-views/system/dashboard.blade.php :: #order-statistics-div' => self::THE_SALES_ARE_THE_STAGE,
        'resources/views/admin-views/system/dashboard.blade.php :: #order-status-url' => self::ONE_CHOICE_OF_THE_PERIOD,
        'resources/views/admin-views/system/dashboard.blade.php :: #order-text' => self::THE_WORDS_OF_A_SCRIPT,
        'resources/views/admin-views/system/dashboard.blade.php :: #orders-text' => self::THE_WORDS_OF_A_SCRIPT,
        'resources/views/admin-views/system/dashboard.blade.php :: #product-text' => self::THE_WORDS_OF_A_SCRIPT,
        'resources/views/admin-views/system/dashboard.blade.php :: #statistics_type' => self::ONE_CHOICE_OF_THE_PERIOD,
        'resources/views/admin-views/system/dashboard.blade.php :: #store-text' => self::THE_WORDS_OF_A_SCRIPT,
        'resources/views/admin-views/system/dashboard.blade.php :: #user-overview-data' => self::THE_PEOPLE_ARE_TOTALS,
        'resources/views/admin-views/system/dashboard.blade.php :: .custom-select' => self::ONE_CHOICE_OF_THE_PERIOD,
        'resources/views/admin-views/system/dashboard.blade.php :: .earn-statistics' => self::WHAT_WAS_EARNED_PART_BY_PART,
        'resources/views/admin-views/system/dashboard.blade.php :: .earn-statistics-option' => self::WHAT_WAS_EARNED_PART_BY_PART,
        'resources/views/admin-views/system/dashboard.blade.php :: .order-statistics' => self::THE_SALES_ARE_THE_STAGE,
        'resources/views/admin-views/system/dashboard.blade.php :: .order-statistics-option' => self::THE_SALES_ARE_THE_STAGE,
        'resources/views/admin-views/system/dashboard.blade.php :: data-action' => self::ONE_CHOICE_OF_THE_PERIOD,
        'resources/views/admin-views/system/dashboard.blade.php :: data-commission-text' => self::WHAT_WAS_EARNED_PART_BY_PART,
        'resources/views/admin-views/system/dashboard.blade.php :: data-customer' => self::THE_PEOPLE_ARE_TOTALS,
        'resources/views/admin-views/system/dashboard.blade.php :: data-customer-title' => self::THE_PEOPLE_ARE_TOTALS,
        'resources/views/admin-views/system/dashboard.blade.php :: data-date-type' => self::ONE_CHOICE_OF_THE_PERIOD,
        'resources/views/admin-views/system/dashboard.blade.php :: data-delivery-man' => self::THE_PEOPLE_ARE_TOTALS,
        'resources/views/admin-views/system/dashboard.blade.php :: data-delivery-man-title' => self::THE_PEOPLE_ARE_TOTALS,
        'resources/views/admin-views/system/dashboard.blade.php :: data-inhouse-earn' => self::WHAT_WAS_EARNED_PART_BY_PART,
        'resources/views/admin-views/system/dashboard.blade.php :: data-inhouse-order-earn' => self::THE_SALES_ARE_THE_STAGE,
        'resources/views/admin-views/system/dashboard.blade.php :: data-inhouse-text' => self::THE_WORDS_OF_A_SCRIPT,
        'resources/views/admin-views/system/dashboard.blade.php :: data-text' => self::THE_WORDS_OF_A_SCRIPT,
        'resources/views/admin-views/system/dashboard.blade.php :: data-url' => self::ONE_CHOICE_OF_THE_PERIOD,
        'resources/views/admin-views/system/dashboard.blade.php :: data-vendor' => self::THE_PEOPLE_ARE_TOTALS,
        'resources/views/admin-views/system/dashboard.blade.php :: data-vendor-earn' => self::WHAT_WAS_EARNED_PART_BY_PART,
        'resources/views/admin-views/system/dashboard.blade.php :: data-vendor-order-earn' => self::THE_SALES_ARE_THE_STAGE,
        'resources/views/admin-views/system/dashboard.blade.php :: data-vendor-text' => self::THE_WORDS_OF_A_SCRIPT,
        'resources/views/admin-views/system/dashboard.blade.php :: data-vendor-title' => self::THE_PEOPLE_ARE_TOTALS,
        'resources/views/admin-views/system/dashboard.blade.php :: field earn_statistics_label_count' => self::WHAT_WAS_EARNED_PART_BY_PART,
        'resources/views/admin-views/system/dashboard.blade.php :: field order_statistics_label_count' => self::THE_SALES_ARE_THE_STAGE,
        'resources/views/admin-views/system/dashboard.blade.php :: field statistics' => self::WHAT_WAS_EARNED_PART_BY_PART,
        'resources/views/admin-views/system/dashboard.blade.php :: field statistics4' => self::THE_SALES_ARE_THE_STAGE,
        'resources/views/admin-views/system/dashboard.blade.php :: route admin.dashboard.earning-statistics' => self::WHAT_WAS_EARNED_PART_BY_PART,
        'resources/views/admin-views/system/dashboard.blade.php :: route admin.dashboard.order-statistics' => self::THE_SALES_ARE_THE_STAGE,
        'resources/views/admin-views/system/dashboard.blade.php :: .apex-legends' => 'the legend of the users chart is a list of names and numbers, coloured by the stylesheet',
        'resources/views/admin-views/system/dashboard.blade.php :: .get-view-by-onclick' => 'the tile that sent the browser on by script is a real link to the same page, so it also opens in a new tab and answers the keyboard',
        'resources/views/admin-views/system/dashboard.blade.php :: data-color' => 'the colours of the legend come from the stylesheet, so they follow light and dark',
        'resources/views/admin-views/system/dashboard.blade.php :: data-link' => 'the tile that sent the browser on by script is a real link to the same page, so it also opens in a new tab and answers the keyboard',
        'resources/views/admin-views/transaction/order-list.blade.php :: data-color' => 'the colours of the legend come from the stylesheet, so they follow light and dark',
        'resources/views/admin-views/app-builder/sections.blade.php :: #ab-filters' => 'the catalogue is sifted by assets/lavkoo-panels/areas/studio.js, which reads this name from the data of the page; its place in the page is the same',
        'resources/views/layouts/admin/app.blade.php :: .ppc-percents' => 'the ring of the way to the first sale is drawn by the server as one SVG in layouts/admin/partials/v2/_setup-popover: the same percentage, no script to turn it',
        'resources/views/layouts/admin/app.blade.php :: .ppc-progress-fill' => 'the ring of the way to the first sale is drawn by the server as one SVG in layouts/admin/partials/v2/_setup-popover: the same percentage, no script to turn it',
        'resources/views/layouts/admin/app.blade.php :: .progress-pie-chart' => 'the ring of the way to the first sale is drawn by the server as one SVG in layouts/admin/partials/v2/_setup-popover: the same percentage, no script to turn it',
        'resources/views/layouts/admin/app.blade.php :: data-percent' => 'the ring of the way to the first sale is drawn by the server as one SVG in layouts/admin/partials/v2/_setup-popover: the same percentage, no script to turn it',
        'resources/views/admin-views/app-builder/sections.blade.php :: #ab-search' => 'the catalogue is sifted by assets/lavkoo-panels/areas/studio.js, which reads this name from the data of the page; its place in the page is the same',
        'resources/views/admin-views/app-builder/sections.blade.php :: .ab-card' => 'the catalogue is sifted by assets/lavkoo-panels/areas/studio.js, which reads this name from the data of the page; its place in the page is the same',
        'resources/views/admin-views/theme/builder.blade.php :: #tb-file' => 'the picture manager of the studio stands in partials/_studio-media, opened from every picture field; its own script takes the element by its id',
        'resources/views/admin-views/theme/builder.blade.php :: #tb-media' => 'the picture manager of the studio stands in partials/_studio-media, opened from every picture field; its own script takes the element by its id',
        'resources/views/admin-views/theme/builder.blade.php :: #tb-media-grid' => 'the picture manager of the studio stands in partials/_studio-media, opened from every picture field; its own script takes the element by its id',
        'resources/views/admin-views/theme/builder.blade.php :: data-url-media-delete' => 'the picture manager reads the same address from the data of the studio (partials/_studio-data)',
        'resources/views/admin-views/theme/builder.blade.php :: data-url-media-library' => 'the picture manager reads the same address from the data of the studio (partials/_studio-data)',
        'resources/views/admin-views/theme/builder.blade.php :: data-url-media-upload' => 'the picture manager reads the same address from the data of the studio (partials/_studio-data)',
        'resources/views/admin-views/theme/builder.blade.php :: when !$goLive[\'active\']' => 'the button stands where the theme has a published version to show; one with none is shown by publishing it, with the choice beside that button',
        'resources/views/admin-views/theme/index.blade.php :: when !$theme->is_active' => 'the theme customers see stands first, the others under it in partials/_theme-choice, where each has the same button once it has something published',
        'resources/views/admin-views/theme/index.blade.php :: when !$theme->is_active && !$theme->is_system' => 'deleting a theme stands with the other themes in partials/_theme-choice under the same two conditions',
        'resources/views/admin-views/theme/settings.blade.php :: field settings[colors][{{ $key }}]' => 'the colours are chosen in Theme Studio, for light and for dark, with their contrast; the Classic theme goes on wearing the ones chosen here before',
        'resources/views/admin-views/theme/settings.blade.php :: field settings[layout][{{ $field }}]' => 'corners and widths are chosen in Theme Studio; page_spacing, button_style, input_style and card_style were stored and read by no page',
        'resources/views/admin-views/theme/settings.blade.php :: field settings[typography][base_font_size]' => 'the size of text is chosen in Theme Studio, as a part of a hundred',
        'resources/views/admin-views/theme/settings.blade.php :: field settings[typography][line_height]' => 'the height of a line is chosen in Theme Studio; the old value was stored and read by no page',
        'resources/views/admin-views/theme/settings.blade.php :: field settings[typography][{{ $field }}]' => 'the fonts are chosen in Theme Studio; the four old names were stored and read by no page',
        'resources/views/theme-sections/types/banner_strip.blade.php :: address {{ $image ?: $placeholder }}' => 'the picture is drawn by partials/picture, which every banner shares: the same picture, with its versions for a phone, the dark palette and each market',
        'resources/views/theme-sections/types/brand_showcase.blade.php :: field id' => 'the button carries the product itself (data-product-id): a form inside the form of a list was dropped by the browser, and the button did nothing there',
        'resources/views/theme-sections/types/brand_showcase.blade.php :: field quantity' => 'the button carries the quantity itself (data-quantity), the least that may be ordered, as before',
        'resources/views/theme-sections/types/brand_showcase.blade.php :: form GET the page itself' => 'the form was only read by the script of the basket; the script takes the same two values from the button and sends them to the same address',
        'resources/views/theme-sections/types/category_showcase.blade.php :: field id' => 'the button carries the product itself (data-product-id): a form inside the form of a list was dropped by the browser, and the button did nothing there',
        'resources/views/theme-sections/types/category_showcase.blade.php :: field quantity' => 'the button carries the quantity itself (data-quantity), the least that may be ordered, as before',
        'resources/views/theme-sections/types/category_showcase.blade.php :: form GET the page itself' => 'the form was only read by the script of the basket; the script takes the same two values from the button and sends them to the same address',
        'resources/views/theme-sections/types/clearance_sale.blade.php :: field id' => 'the button carries the product itself (data-product-id): a form inside the form of a list was dropped by the browser, and the button did nothing there',
        'resources/views/theme-sections/types/clearance_sale.blade.php :: field quantity' => 'the button carries the quantity itself (data-quantity), the least that may be ordered, as before',
        'resources/views/theme-sections/types/clearance_sale.blade.php :: form GET the page itself' => 'the form was only read by the script of the basket; the script takes the same two values from the button and sends them to the same address',
        'resources/views/theme-sections/types/deal_of_the_day.blade.php :: field id' => 'the button carries the product itself (data-product-id): a form inside the form of a list was dropped by the browser, and the button did nothing there',
        'resources/views/theme-sections/types/deal_of_the_day.blade.php :: field quantity' => 'the button carries the quantity itself (data-quantity), the least that may be ordered, as before',
        'resources/views/theme-sections/types/deal_of_the_day.blade.php :: form GET the page itself' => 'the form was only read by the script of the basket; the script takes the same two values from the button and sends them to the same address',
        'resources/views/theme-sections/types/flash_deal.blade.php :: field id' => 'the button carries the product itself (data-product-id): a form inside the form of a list was dropped by the browser, and the button did nothing there',
        'resources/views/theme-sections/types/flash_deal.blade.php :: field quantity' => 'the button carries the quantity itself (data-quantity), the least that may be ordered, as before',
        'resources/views/theme-sections/types/flash_deal.blade.php :: form GET the page itself' => 'the form was only read by the script of the basket; the script takes the same two values from the button and sends them to the same address',
        'resources/views/theme-sections/types/product_slider.blade.php :: field id' => 'the button carries the product itself (data-product-id): a form inside the form of a list was dropped by the browser, and the button did nothing there',
        'resources/views/theme-sections/types/product_slider.blade.php :: field quantity' => 'the button carries the quantity itself (data-quantity), the least that may be ordered, as before',
        'resources/views/theme-sections/types/product_slider.blade.php :: form GET the page itself' => 'the form was only read by the script of the basket; the script takes the same two values from the button and sends them to the same address',
        'resources/views/theme-sections/types/product_tabs.blade.php :: field id' => 'the button carries the product itself (data-product-id): a form inside the form of a list was dropped by the browser, and the button did nothing there',
        'resources/views/theme-sections/types/product_tabs.blade.php :: field quantity' => 'the button carries the quantity itself (data-quantity), the least that may be ordered, as before',
        'resources/views/theme-sections/types/product_tabs.blade.php :: form GET the page itself' => 'the form was only read by the script of the basket; the script takes the same two values from the button and sends them to the same address',
        'resources/views/theme-sections/types/recently_viewed.blade.php :: field id' => 'the button carries the product itself (data-product-id): a form inside the form of a list was dropped by the browser, and the button did nothing there',
        'resources/views/theme-sections/types/recently_viewed.blade.php :: field quantity' => 'the button carries the quantity itself (data-quantity), the least that may be ordered, as before',
        'resources/views/theme-sections/types/recently_viewed.blade.php :: form GET the page itself' => 'the form was only read by the script of the basket; the script takes the same two values from the button and sends them to the same address',
        'resources/views/theme-sections/types/vendor_showcase.blade.php :: field id' => 'the button carries the product itself (data-product-id): a form inside the form of a list was dropped by the browser, and the button did nothing there',
        'resources/views/theme-sections/types/vendor_showcase.blade.php :: field quantity' => 'the button carries the quantity itself (data-quantity), the least that may be ordered, as before',
        'resources/views/theme-sections/types/vendor_showcase.blade.php :: form GET the page itself' => 'the form was only read by the script of the basket; the script takes the same two values from the button and sends them to the same address',
        'resources/views/theme-sections/types/coupon_strip.blade.php :: when $coupon->discount_type === \'percent\'' => 'the condition is kept and also knows `percentage`, the word the coupon form stores, so a percentage coupon reads as one',
        'resources/views/admin-views/theme/builder.blade.php :: when !empty($publishCheck[\'warnings\'])' => 'the warnings are shown as before, in two lists that are each shown when they hold something: the pictures that are only examples, and the rest',
        'resources/views/theme-sections/types/faq.blade.php :: when !empty($qaSettings[\'question\'])' => 'a question without words is left out before the list is drawn, so its subject is not offered either',
        'resources/views/theme-sections/types/newsletter.blade.php :: form GET the page itself' => 'the form did nothing when it was sent; it now posts to the subscription of the shop',
        'resources/views/theme-sections/types/store_banner.blade.php :: address {{ $image ?: $placeholder }}' => 'the picture is drawn by partials/picture, which every banner shares: the same picture, with its versions for a phone, the dark palette and each market',
        'resources/views/vendor-views/auth/forgot-password/reset-password-view.blade.php :: .title' => 'the slogan beside the form is written by the page of entry they all share',
        'resources/views/vendor-views/auth/forgot-password/reset-password-view.blade.php :: address {{ dynamicAsset(path: ' => 'the picture behind the slogan is the monogram, drawn by the page of entry they all share',
        'resources/views/vendor-views/auth/forgot-password/reset-password-view.blade.php :: when $web_config[\'primary_color\']' => 'the colours of the pages of entry are those of the panels',
        'resources/views/vendor-views/auth/forgot-password/verify-otp-view.blade.php :: .title' => 'the slogan beside the form is written by the page of entry they all share',
        'resources/views/vendor-views/auth/forgot-password/verify-otp-view.blade.php :: address {{ dynamicAsset(path: ' => 'the picture behind the slogan is the monogram, drawn by the page of entry they all share',
        'resources/views/vendor-views/auth/forgot-password/verify-otp-view.blade.php :: when $web_config[\'primary_color\']' => 'the colours of the pages of entry are those of the panels',
        'resources/views/vendor-views/dashboard/index.blade.php :: .get-view-by-onclick' => 'the tile that sent the browser on by script is a real link to the same page, so it also opens in a new tab and answers the keyboard',
        'resources/views/vendor-views/dashboard/index.blade.php :: data-link' => 'the tile that sent the browser on by script is a real link to the same page, so it also opens in a new tab and answers the keyboard',
        'resources/views/vendor-views/order/list.blade.php :: when $status ==\'failed\'' => 'the title of the page is written in one expression with the same words for the same status',
        'resources/views/vendor-views/order/list.blade.php :: when $status ==\'processing\'' => 'the title of the page is written in one expression with the same words for the same status',
        'Modules/Blog/resources/views/admin-views/blog/create.blade.php :: form GET {{ route(\'admin.blog.category.status-update\') }}' => self::ASKED_BY_POST,
        'Modules/Blog/resources/views/admin-views/blog/draft-edit.blade.php :: form GET {{ route(\'admin.blog.category.status-update\') }}' => self::ASKED_BY_POST,
        'Modules/Blog/resources/views/admin-views/blog/edit.blade.php :: form GET {{ route(\'admin.blog.category.status-update\') }}' => self::ASKED_BY_POST,
        'resources/views/admin-views/coupon/add-new.blade.php :: form GET {{route(\'admin.coupon.status\',[$coupon[\'id\'],$coupon[\'status\']?0:1])}}' => self::ASKED_BY_POST,
        'resources/views/admin-views/system-setup/language/index.blade.php :: form GET {{ route(\'admin.system-setup.language.delete\', [$language[\'code\']]) }}' => self::ASKED_BY_POST,
        'resources/views/vendor-views/coupon/index.blade.php :: .js-example-responsive' => self::A_CLASS_OF_THE_OLD_LOOK,
        'resources/views/vendor-views/coupon/index.blade.php :: data-toggle' => 'the hint beside the word "status" said that a coupon of the platform cannot be switched here; the ticket of such a coupon says it itself, in words',
        'resources/views/vendor-views/coupon/index.blade.php :: when $platformCoupon[\'discount_type\'] == \'percentage\'' => 'CouponCountry::amountsOfEach() writes what a coupon takes off, a percentage as a percentage and an amount in the money of its own market',
        'resources/views/vendor-views/coupon/partials/_filter-offcanvas.blade.php :: the whole page' => 'no page included this drawer and no controller read what it asked for',
        'resources/views/vendor-views/coupon/quick-view.blade.php :: .title' => self::A_CLASS_OF_THE_OLD_LOOK,
        'resources/views/vendor-views/coupon/update-view.blade.php :: .js-example-responsive' => self::A_CLASS_OF_THE_OLD_LOOK,
        'resources/views/vendor-views/coupon/index.blade.php :: form GET {{ route(\'vendor.coupon.update-status\',[$coupon[\'id\'],$coupon->status?0:1]) }}' => self::ASKED_BY_POST,
        'resources/views/vendor-views/product/view.blade.php :: form GET {{ route(\'vendor.reviews.update-status\', [$review[\'id\'], $review->status ? 0 : 1]) }}' => self::ASKED_BY_POST,
        'resources/views/vendor-views/reviews/index.blade.php :: .js-form-search' => self::ONLY_AN_OLD_LOOK,
        'resources/views/vendor-views/reviews/index.blade.php :: .offcanvasAddNewCustomer' => self::ONLY_AN_OLD_LOOK,
        'resources/views/vendor-views/reviews/index.blade.php :: .search-bar-input' => self::ONLY_AN_OLD_LOOK,
        'resources/views/vendor-views/reviews/index.blade.php :: data-placeholder' => self::ONLY_AN_OLD_LOOK,
        'resources/views/vendor-views/reviews/index.blade.php :: .see_more_btn' => self::THE_WORDS_STAND_THERE_WHOLE,
        'resources/views/vendor-views/reviews/index.blade.php :: .short_text' => self::THE_WORDS_STAND_THERE_WHOLE,
        'resources/views/vendor-views/reviews/index.blade.php :: .short_text_wrapper' => self::THE_WORDS_STAND_THERE_WHOLE,
        'resources/views/vendor-views/reviews/index.blade.php :: data-maxlength' => self::THE_WORDS_STAND_THERE_WHOLE,
        'resources/views/vendor-views/reviews/index.blade.php :: data-see-less-text' => self::THE_WORDS_STAND_THERE_WHOLE,
        'resources/views/vendor-views/reviews/index.blade.php :: data-see-more-text' => self::THE_WORDS_STAND_THERE_WHOLE,
        'resources/views/vendor-views/reviews/index.blade.php :: .custom-date-div' => self::THE_TWO_DAYS_STAND_OPEN,
        'resources/views/vendor-views/reviews/index.blade.php :: .date-filter-wrapper' => self::THE_TWO_DAYS_STAND_OPEN,
        'resources/views/vendor-views/reviews/index.blade.php :: .date-type-select' => self::THE_TWO_DAYS_STAND_OPEN,
        'resources/views/vendor-views/reviews/index.blade.php :: opens #review-view-for-{{ $review[\'id\'] }}' => self::THE_REVIEW_IS_READ_AND_ANSWERED_WHERE_IT_STANDS,
        'resources/views/vendor-views/reviews/index.blade.php :: form GET {{ route(\'vendor.reviews.update-status\', [$review[\'id\'], $review->status ? 0 : 1]) }}' => self::ASKED_BY_POST,
        'resources/views/vendor-views/shop/payment-information.blade.php :: form GET {{ route(\'vendor.shop.payment-information.delete\', [$method[\'id\']]) }}' => self::ASKED_BY_POST,
        'resources/views/admin-views/pages-and-media/help-topics/list.blade.php :: form GET {{ route(\'admin.helpTopic.status\', [\'id\'=>$help[\'id\']])}}' => self::ONLY_ANSWERED_POST,
        'resources/views/vendor-views/shop/payment-information.blade.php :: form GET {{ route(\'vendor.shop.payment-information.add\') }}' => self::ONLY_ANSWERED_POST,
        'resources/views/admin-views/transaction/wallet-bonus.blade.php :: #start_date' => self::A_FILTER_NOBODY_READ,
        'resources/views/admin-views/transaction/wallet-bonus.blade.php :: field all_customers' => self::A_FILTER_NOBODY_READ,
        'resources/views/admin-views/transaction/wallet-bonus.blade.php :: field all_stores' => self::A_FILTER_NOBODY_READ,
        'resources/views/admin-views/transaction/wallet-bonus.blade.php :: field custom_date' => self::A_FILTER_NOBODY_READ,
        'resources/views/admin-views/transaction/wallet-bonus.blade.php :: field end_date' => self::A_FILTER_NOBODY_READ,
        'resources/views/admin-views/transaction/wallet-bonus.blade.php :: field expense_type' => self::A_FILTER_NOBODY_READ,
        'resources/views/admin-views/transaction/wallet-bonus.blade.php :: field start_date' => self::A_FILTER_NOBODY_READ,
        'resources/views/admin-views/transaction/wallet-bonus.blade.php :: form GET #' => self::A_FILTER_NOBODY_READ,
        'resources/views/admin-views/vat-tax/admin-tax-report/details.blade.php :: the whole page' => self::A_DRAFT_NOBODY_COULD_OPEN,
        'resources/views/admin-views/vat-tax/vendor-vat-report/details.blade.php :: the whole page' => self::A_DRAFT_NOBODY_COULD_OPEN,
        'resources/views/admin-views/vat-tax/vendor-vat-report/list.blade.php :: the whole page' => self::A_DRAFT_NOBODY_COULD_OPEN,
        'resources/views/admin-views/vat-tax/vat-tax-list.blade.php :: the whole page' => self::A_DRAFT_NOBODY_COULD_OPEN,
        'resources/views/admin-views/telemetry/monitoring.blade.php :: the whole page' => self::THE_MONITORING_IS_A_HOUSE_OF_ROOMS,
        'resources/views/layouts/back-end/partials/_header.blade.php :: the whole page' => 'An empty file of the first commit that no page named.',
        'resources/views/admin-views/business-settings/website-info.blade.php :: .bullet-next' => self::A_SAMPLE_LEFT_IN_THE_HELP,
        'resources/views/admin-views/business-settings/website-info.blade.php :: .bullet-prev' => self::A_SAMPLE_LEFT_IN_THE_HELP,
        'resources/views/admin-views/business-settings/website-info.blade.php :: .myOffcanvasSwiper' => self::A_SAMPLE_LEFT_IN_THE_HELP,
        'resources/views/admin-views/business-settings/website-info.blade.php :: .swiper-button-next' => self::A_SAMPLE_LEFT_IN_THE_HELP,
        'resources/views/admin-views/business-settings/website-info.blade.php :: .swiper-button-next-offcanvas' => self::A_SAMPLE_LEFT_IN_THE_HELP,
        'resources/views/admin-views/business-settings/website-info.blade.php :: .swiper-button-prev' => self::A_SAMPLE_LEFT_IN_THE_HELP,
        'resources/views/admin-views/business-settings/website-info.blade.php :: .swiper-button-prev-offcanvas' => self::A_SAMPLE_LEFT_IN_THE_HELP,
        'resources/views/admin-views/business-settings/website-info.blade.php :: .swiper-pagination-bullets' => self::A_SAMPLE_LEFT_IN_THE_HELP,
        'resources/views/admin-views/business-settings/website-info.blade.php :: .swiper-pagination-fraction' => self::A_SAMPLE_LEFT_IN_THE_HELP,
        'resources/views/admin-views/business-settings/website-info.blade.php :: .swiper-slide' => self::A_SAMPLE_LEFT_IN_THE_HELP,
        'resources/views/admin-views/business-settings/website-info.blade.php :: opens #collapseNewSlider' => self::A_SAMPLE_LEFT_IN_THE_HELP,
        'resources/views/layouts/admin/app.blade.php :: form POST {{ route(\'admin.logout\') }}' => 'the address has always answered GET alone, so the form of this dialog could only be refused; its button is the link the other sign-out dialog uses',
        'resources/views/admin-views/chatting/index.blade.php :: .custom-select' => self::A_PANEL_NOTHING_OPENED,
        'resources/views/admin-views/chatting/index.blade.php :: data-placeholder' => self::A_PANEL_NOTHING_OPENED,
        'resources/views/vendor-views/chatting/index.blade.php :: #bar' => self::THE_ANSWER_IS_ONE_PART,
        'resources/views/vendor-views/chatting/index.blade.php :: #chatting-post-url' => self::THE_PEOPLE_ARE_READ_BY_TALK_JS,
        'resources/views/vendor-views/chatting/index.blade.php :: #get-file-icon' => self::THE_ANSWER_IS_ONE_PART,
        'resources/views/vendor-views/chatting/index.blade.php :: #get-video-preview-icon' => self::THE_PHOTOGRAPHS_OPEN_IN_ONE_GALLERY,
        'resources/views/vendor-views/chatting/index.blade.php :: #message-media-error' => self::THE_ANSWER_IS_ONE_PART,
        'resources/views/vendor-views/chatting/index.blade.php :: #profile_image' => self::THE_PEOPLE_ARE_READ_BY_TALK_JS,
        'resources/views/vendor-views/chatting/index.blade.php :: #selected-files-container' => self::THE_ANSWER_IS_ONE_PART,
        'resources/views/vendor-views/chatting/index.blade.php :: #selected-media-container' => self::THE_ANSWER_IS_ONE_PART,
        'resources/views/vendor-views/chatting/index.blade.php :: .chat_ib' => self::THE_PEOPLE_ARE_READ_BY_TALK_JS,
        'resources/views/vendor-views/chatting/index.blade.php :: .chatting-messages-ajax-form' => self::THE_ANSWER_IS_ONE_PART,
        'resources/views/vendor-views/chatting/index.blade.php :: .circle-progress' => self::THE_ANSWER_IS_ONE_PART,
        'resources/views/vendor-views/chatting/index.blade.php :: .empty-state-for-chatting-msg' => self::THE_PEOPLE_ARE_READ_BY_TALK_JS,
        'resources/views/vendor-views/chatting/index.blade.php :: .file-array' => self::THE_ANSWER_IS_ONE_PART,
        'resources/views/vendor-views/chatting/index.blade.php :: .get-ajax-message-view' => self::THE_PEOPLE_ARE_READ_BY_TALK_JS,
        'resources/views/vendor-views/chatting/index.blade.php :: .image' => self::THE_PHOTOGRAPHS_OPEN_IN_ONE_GALLERY,
        'resources/views/vendor-views/chatting/index.blade.php :: .image-array' => self::THE_ANSWER_IS_ONE_PART,
        'resources/views/vendor-views/chatting/index.blade.php :: .imgView-item' => self::THE_PHOTOGRAPHS_OPEN_IN_ONE_GALLERY,
        'resources/views/vendor-views/chatting/index.blade.php :: .imgView-owl-next' => self::THE_PHOTOGRAPHS_OPEN_IN_ONE_GALLERY,
        'resources/views/vendor-views/chatting/index.blade.php :: .imgView-owl-prev' => self::THE_PHOTOGRAPHS_OPEN_IN_ONE_GALLERY,
        'resources/views/vendor-views/chatting/index.blade.php :: .imgView-slider' => self::THE_PHOTOGRAPHS_OPEN_IN_ONE_GALLERY,
        'resources/views/vendor-views/chatting/index.blade.php :: .imgViewModal' => self::THE_PHOTOGRAPHS_OPEN_IN_ONE_GALLERY,
        'resources/views/vendor-views/chatting/index.blade.php :: .list_filter' => self::THE_PEOPLE_ARE_READ_BY_TALK_JS,
        'resources/views/vendor-views/chatting/index.blade.php :: .modal_video-play-btn' => self::THE_PHOTOGRAPHS_OPEN_IN_ONE_GALLERY,
        'resources/views/vendor-views/chatting/index.blade.php :: .notify-alert-' => self::THE_PEOPLE_ARE_READ_BY_TALK_JS,
        'resources/views/vendor-views/chatting/index.blade.php :: .pdf-file-name' => self::THE_ANSWER_IS_ONE_PART,
        'resources/views/vendor-views/chatting/index.blade.php :: .text' => self::THE_ANSWER_IS_ONE_PART,
        'resources/views/vendor-views/chatting/index.blade.php :: .uploaded-file-item' => self::THE_ANSWER_IS_ONE_PART,
        'resources/views/vendor-views/chatting/index.blade.php :: .zip-images' => self::THE_PHOTOGRAPHS_OPEN_IN_ONE_GALLERY,
        'resources/views/vendor-views/chatting/index.blade.php :: .zip-wrapper' => self::THE_PHOTOGRAPHS_OPEN_IN_ONE_GALLERY,
        'resources/views/vendor-views/chatting/index.blade.php :: data-default-icon' => self::THE_ANSWER_IS_ONE_PART,
        'resources/views/vendor-views/chatting/index.blade.php :: data-icon' => self::THE_PHOTOGRAPHS_OPEN_IN_ONE_GALLERY,
        'resources/views/vendor-views/chatting/index.blade.php :: data-name' => self::THE_PEOPLE_ARE_READ_BY_TALK_JS,
        'resources/views/vendor-views/chatting/index.blade.php :: data-phone' => self::THE_PEOPLE_ARE_READ_BY_TALK_JS,
        'resources/views/vendor-views/chatting/index.blade.php :: data-placement' => self::A_CLASS_OF_THE_OLD_LOOK,
        'resources/views/vendor-views/chatting/index.blade.php :: data-text' => self::THE_ANSWER_IS_ONE_PART,
        'resources/views/vendor-views/chatting/index.blade.php :: data-type' => self::THE_PHOTOGRAPHS_OPEN_IN_ONE_GALLERY,
        'resources/views/vendor-views/chatting/index.blade.php :: data-url' => self::THE_PEOPLE_ARE_READ_BY_TALK_JS,
        'resources/views/vendor-views/chatting/index.blade.php :: data-word-icon' => self::THE_ANSWER_IS_ONE_PART,
        'resources/views/vendor-views/chatting/index.blade.php :: field message' => self::THE_ANSWER_IS_ONE_PART,
        'resources/views/vendor-views/chatting/index.blade.php :: file select-file' => self::THE_ANSWER_IS_ONE_PART,
        'resources/views/vendor-views/chatting/index.blade.php :: file select-media' => self::THE_ANSWER_IS_ONE_PART,
        'resources/views/vendor-views/chatting/index.blade.php :: opens #imgViewModal{{ $message->id }}' => self::THE_PHOTOGRAPHS_OPEN_IN_ONE_GALLERY,
        'resources/views/vendor-views/chatting/index.blade.php :: .custom-select' => self::A_PANEL_NOTHING_OPENED,
        'resources/views/vendor-views/chatting/index.blade.php :: .offcanvas-sidebar' => self::A_PANEL_NOTHING_OPENED,
        'resources/views/vendor-views/chatting/index.blade.php :: data-placeholder' => self::A_PANEL_NOTHING_OPENED,
        'resources/themes/default/layouts/front-end/app.blade.php :: setting company_phone' => self::THE_NUMBER_OF_THE_MARKET,
        'resources/themes/default/layouts/front-end/app.blade.php :: when getWebConfig(name: \'company_phone\')' => self::THE_NUMBER_OF_THE_MARKET,
        'resources/themes/default/web-views/maintenance-mode.blade.php :: setting company_phone' => self::THE_NUMBER_OF_THE_MARKET,
        'resources/themes/default/web-views/order/invoice.blade.php :: setting company_web_logo_png' => self::THE_LOGO_OF_A_PAPER,
        'resources/themes/default/web-views/order/invoice.blade.php :: when isset($invoiceSettings[\'invoice_logo_status\']) && $invoiceSettings[\'invoice_logo_status\'] == 1' => self::THE_LOGO_OF_A_PAPER,
        'resources/themes/default/web-views/order/invoice.blade.php :: when isset($invoiceSettings[\'invoice_logo_type\']) && $invoiceSettings[\'invoice_logo_type\'] == \'custom\' && isset($invoiceSettings[\'image\'])' => self::THE_LOGO_OF_A_PAPER,
        'resources/themes/default/web-views/order/invoice.blade.php :: when isset($invoiceSettings[\'invoice_logo_type\']) && $invoiceSettings[\'invoice_logo_type\'] == \'default\'' => self::THE_LOGO_OF_A_PAPER,
        'resources/views/admin-views/order/invoice.blade.php :: setting company_web_logo_png' => self::THE_LOGO_OF_A_PAPER,
        'resources/views/admin-views/order/invoice.blade.php :: when isset($invoiceSettings[\'invoice_logo_status\']) && $invoiceSettings[\'invoice_logo_status\'] == 1' => self::THE_LOGO_OF_A_PAPER,
        'resources/views/admin-views/order/invoice.blade.php :: when isset($invoiceSettings[\'invoice_logo_type\']) && $invoiceSettings[\'invoice_logo_type\'] == \'custom\' && isset($invoiceSettings[\'image\'])' => self::THE_LOGO_OF_A_PAPER,
        'resources/views/admin-views/order/invoice.blade.php :: when isset($invoiceSettings[\'invoice_logo_type\']) && $invoiceSettings[\'invoice_logo_type\'] == \'default\'' => self::THE_LOGO_OF_A_PAPER,
        'resources/views/admin-views/refund-transaction/refund_transaction_summary_report_pdf.blade.php :: address /' => self::THE_FOOT_OF_A_PAPER,
        'resources/views/admin-views/refund-transaction/refund_transaction_summary_report_pdf.blade.php :: setting company_web_logo_png' => self::THE_LOGO_OF_A_PAPER,
        'resources/views/admin-views/refund-transaction/refund_transaction_summary_report_pdf.blade.php :: when count($data[\'total_refund_blocks\']) > 1' => self::THE_LINES_OF_A_PAPER,
        'resources/views/admin-views/report/admin-earning-duration-wise-pdf.blade.php :: .first' => self::THE_LINES_OF_A_PAPER,
        'resources/views/admin-views/report/admin-earning-duration-wise-pdf.blade.php :: address /' => self::THE_FOOT_OF_A_PAPER,
        'resources/views/admin-views/report/admin-earning-duration-wise-pdf.blade.php :: setting company_web_logo' => self::THE_LOGO_OF_A_PAPER,
        'resources/views/admin-views/report/admin-earning-duration-wise-pdf.blade.php :: setting company_web_logo_png' => self::THE_LOGO_OF_A_PAPER,
        'resources/views/admin-views/report/admin-earning-duration-wise-pdf.blade.php :: setting invoice_settings' => self::THE_LOGO_OF_A_PAPER,
        'resources/views/admin-views/report/admin-earning-duration-wise-pdf.blade.php :: when isset($invoiceSettings[\'invoice_logo_status\']) && $invoiceSettings[\'invoice_logo_status\'] == 1' => self::THE_LOGO_OF_A_PAPER,
        'resources/views/admin-views/report/admin-earning-duration-wise-pdf.blade.php :: when isset($invoiceSettings[\'invoice_logo_type\']) && $invoiceSettings[\'invoice_logo_type\'] == \'custom\' && isset($invoiceSettings[\'image\'])' => self::THE_LOGO_OF_A_PAPER,
        'resources/views/admin-views/report/admin-earning-duration-wise-pdf.blade.php :: when isset($invoiceSettings[\'invoice_logo_type\']) && $invoiceSettings[\'invoice_logo_type\'] == \'default\'' => self::THE_LOGO_OF_A_PAPER,
        'resources/views/admin-views/transaction/expense_transaction_summary_report_pdf.blade.php :: address /' => self::THE_FOOT_OF_A_PAPER,
        'resources/views/admin-views/transaction/expense_transaction_summary_report_pdf.blade.php :: setting company_web_logo_png' => self::THE_LOGO_OF_A_PAPER,
        'resources/views/admin-views/transaction/expense_transaction_summary_report_pdf.blade.php :: setting invoice_settings' => self::THE_LOGO_OF_A_PAPER,
        'resources/views/admin-views/transaction/expense_transaction_summary_report_pdf.blade.php :: when isset($invoiceSettings[\'invoice_logo_status\']) && $invoiceSettings[\'invoice_logo_status\'] == 1' => self::THE_LOGO_OF_A_PAPER,
        'resources/views/admin-views/transaction/expense_transaction_summary_report_pdf.blade.php :: when isset($invoiceSettings[\'invoice_logo_type\']) && $invoiceSettings[\'invoice_logo_type\'] == \'custom\' && isset($invoiceSettings[\'image\'])' => self::THE_LOGO_OF_A_PAPER,
        'resources/views/admin-views/transaction/expense_transaction_summary_report_pdf.blade.php :: when isset($invoiceSettings[\'invoice_logo_type\']) && $invoiceSettings[\'invoice_logo_type\'] == \'default\'' => self::THE_LOGO_OF_A_PAPER,
        'resources/views/admin-views/transaction/order_transaction_summary_report_pdf.blade.php :: address /' => self::THE_FOOT_OF_A_PAPER,
        'resources/views/admin-views/transaction/order_transaction_summary_report_pdf.blade.php :: setting company_web_logo' => self::THE_LOGO_OF_A_PAPER,
        'resources/views/admin-views/transaction/order_transaction_summary_report_pdf.blade.php :: setting company_web_logo_png' => self::THE_LOGO_OF_A_PAPER,
        'resources/views/admin-views/transaction/order_transaction_summary_report_pdf.blade.php :: setting invoice_settings' => self::THE_LOGO_OF_A_PAPER,
        'resources/views/admin-views/transaction/order_transaction_summary_report_pdf.blade.php :: when isset($invoiceSettings[\'invoice_logo_status\']) && $invoiceSettings[\'invoice_logo_status\'] == 1' => self::THE_LOGO_OF_A_PAPER,
        'resources/views/admin-views/transaction/order_transaction_summary_report_pdf.blade.php :: when isset($invoiceSettings[\'invoice_logo_type\']) && $invoiceSettings[\'invoice_logo_type\'] == \'custom\' && isset($invoiceSettings[\'image\'])' => self::THE_LOGO_OF_A_PAPER,
        'resources/views/admin-views/transaction/order_transaction_summary_report_pdf.blade.php :: when isset($invoiceSettings[\'invoice_logo_type\']) && $invoiceSettings[\'invoice_logo_type\'] == \'default\'' => self::THE_LOGO_OF_A_PAPER,
        'resources/views/admin-views/transaction/order_wise_expense_pdf.blade.php :: address /' => self::THE_FOOT_OF_A_PAPER,
        'resources/views/admin-views/transaction/order_wise_expense_pdf.blade.php :: setting company_web_logo' => self::THE_LOGO_OF_A_PAPER,
        'resources/views/admin-views/transaction/order_wise_expense_pdf.blade.php :: setting company_web_logo_png' => self::THE_LOGO_OF_A_PAPER,
        'resources/views/admin-views/transaction/order_wise_expense_pdf.blade.php :: setting invoice_settings' => self::THE_LOGO_OF_A_PAPER,
        'resources/views/admin-views/transaction/order_wise_expense_pdf.blade.php :: when isset($invoiceSettings[\'invoice_logo_status\']) && $invoiceSettings[\'invoice_logo_status\'] == 1' => self::THE_LOGO_OF_A_PAPER,
        'resources/views/admin-views/transaction/order_wise_expense_pdf.blade.php :: when isset($invoiceSettings[\'invoice_logo_type\']) && $invoiceSettings[\'invoice_logo_type\'] == \'custom\' && isset($invoiceSettings[\'image\'])' => self::THE_LOGO_OF_A_PAPER,
        'resources/views/admin-views/transaction/order_wise_expense_pdf.blade.php :: when isset($invoiceSettings[\'invoice_logo_type\']) && $invoiceSettings[\'invoice_logo_type\'] == \'default\'' => self::THE_LOGO_OF_A_PAPER,
        'resources/views/admin-views/transaction/order_wise_pdf.blade.php :: address /' => self::THE_FOOT_OF_A_PAPER,
        'resources/views/admin-views/transaction/order_wise_pdf.blade.php :: setting company_web_logo' => self::THE_LOGO_OF_A_PAPER,
        'resources/views/admin-views/transaction/order_wise_pdf.blade.php :: setting company_web_logo_png' => self::THE_LOGO_OF_A_PAPER,
        'resources/views/admin-views/transaction/order_wise_pdf.blade.php :: setting invoice_settings' => self::THE_LOGO_OF_A_PAPER,
        'resources/views/admin-views/transaction/order_wise_pdf.blade.php :: when $transaction->order->delivery_type ==\'self_delivery\' && !empty($transaction->order->delivery_man_id)' => self::THE_LINES_OF_A_PAPER,
        'resources/views/admin-views/transaction/order_wise_pdf.blade.php :: when in_array($transaction->order->payment_method, [\'cash\', \'cash_on_delivery\', \'pay_by_wallet\', \'offline_payment\'])' => self::THE_LINES_OF_A_PAPER,
        'resources/views/admin-views/transaction/order_wise_pdf.blade.php :: when isset($invoiceSettings[\'invoice_logo_status\']) && $invoiceSettings[\'invoice_logo_status\'] == 1' => self::THE_LOGO_OF_A_PAPER,
        'resources/views/admin-views/transaction/order_wise_pdf.blade.php :: when isset($invoiceSettings[\'invoice_logo_type\']) && $invoiceSettings[\'invoice_logo_type\'] == \'custom\' && isset($invoiceSettings[\'image\'])' => self::THE_LOGO_OF_A_PAPER,
        'resources/views/admin-views/transaction/order_wise_pdf.blade.php :: when isset($invoiceSettings[\'invoice_logo_type\']) && $invoiceSettings[\'invoice_logo_type\'] == \'default\'' => self::THE_LOGO_OF_A_PAPER,
        'resources/views/admin-views/transaction/total_orders_report_pdf.blade.php :: address /' => self::THE_FOOT_OF_A_PAPER,
        'resources/views/admin-views/transaction/total_orders_report_pdf.blade.php :: setting company_web_logo_png' => self::THE_LOGO_OF_A_PAPER,
        'resources/views/admin-views/transaction/total_orders_report_pdf.blade.php :: setting invoice_settings' => self::THE_LOGO_OF_A_PAPER,
        'resources/views/admin-views/transaction/total_orders_report_pdf.blade.php :: when isset($invoiceSettings[\'invoice_logo_status\']) && $invoiceSettings[\'invoice_logo_status\'] == 1' => self::THE_LOGO_OF_A_PAPER,
        'resources/views/admin-views/transaction/total_orders_report_pdf.blade.php :: when isset($invoiceSettings[\'invoice_logo_type\']) && $invoiceSettings[\'invoice_logo_type\'] == \'custom\' && isset($invoiceSettings[\'image\'])' => self::THE_LOGO_OF_A_PAPER,
        'resources/views/admin-views/transaction/total_orders_report_pdf.blade.php :: when isset($invoiceSettings[\'invoice_logo_type\']) && $invoiceSettings[\'invoice_logo_type\'] == \'default\'' => self::THE_LOGO_OF_A_PAPER,
        'resources/views/vendor-views/order/invoice.blade.php :: setting company_web_logo_png' => self::THE_LOGO_OF_A_PAPER,
        'resources/views/vendor-views/order/invoice.blade.php :: when isset($invoiceSettings[\'invoice_logo_status\']) && $invoiceSettings[\'invoice_logo_status\'] == 1' => self::THE_LOGO_OF_A_PAPER,
        'resources/views/vendor-views/order/invoice.blade.php :: when isset($invoiceSettings[\'invoice_logo_type\']) && $invoiceSettings[\'invoice_logo_type\'] == \'custom\' && isset($invoiceSettings[\'image\'])' => self::THE_LOGO_OF_A_PAPER,
        'resources/views/vendor-views/order/invoice.blade.php :: when isset($invoiceSettings[\'invoice_logo_type\']) && $invoiceSettings[\'invoice_logo_type\'] == \'default\'' => self::THE_LOGO_OF_A_PAPER,
        'resources/views/vendor-views/product/barcode-pdf.blade.php :: .product-name' => self::THE_LINES_OF_A_PAPER,
        'resources/views/vendor-views/refund/details.blade.php :: .alert--message' => self::THE_CARD_A_SHOP_ANSWERS_ON,
        'resources/views/vendor-views/refund/details.blade.php :: .close-alert-message' => self::THE_CARD_A_SHOP_ANSWERS_ON,
        'resources/views/vendor-views/refund/details.blade.php :: .image' => self::THE_PHOTOGRAPHS_OPEN_IN_ONE_GALLERY,
        'resources/views/vendor-views/refund/details.blade.php :: .imgView-item' => self::THE_PHOTOGRAPHS_OPEN_IN_ONE_GALLERY,
        'resources/views/vendor-views/refund/details.blade.php :: .imgView-owl-next' => self::THE_PHOTOGRAPHS_OPEN_IN_ONE_GALLERY,
        'resources/views/vendor-views/refund/details.blade.php :: .imgView-owl-prev' => self::THE_PHOTOGRAPHS_OPEN_IN_ONE_GALLERY,
        'resources/views/vendor-views/refund/details.blade.php :: .imgView-slider' => self::THE_PHOTOGRAPHS_OPEN_IN_ONE_GALLERY,
        'resources/views/vendor-views/refund/details.blade.php :: .imgViewModal' => self::THE_PHOTOGRAPHS_OPEN_IN_ONE_GALLERY,
        'resources/views/vendor-views/refund/details.blade.php :: .nav--tab__next' => self::THE_PHOTOGRAPHS_OPEN_IN_ONE_GALLERY,
        'resources/views/vendor-views/refund/details.blade.php :: .nav--tab__prev' => self::THE_PHOTOGRAPHS_OPEN_IN_ONE_GALLERY,
        'resources/views/vendor-views/refund/details.blade.php :: .next_btn' => self::THE_PHOTOGRAPHS_OPEN_IN_ONE_GALLERY,
        'resources/views/vendor-views/refund/details.blade.php :: .onerror-image' => self::THE_PHOTOGRAPHS_OPEN_IN_ONE_GALLERY,
        'resources/views/vendor-views/refund/details.blade.php :: .prev_btn' => self::THE_PHOTOGRAPHS_OPEN_IN_ONE_GALLERY,
        'resources/views/vendor-views/refund/details.blade.php :: .refund-image-wrapper' => self::THE_PHOTOGRAPHS_OPEN_IN_ONE_GALLERY,
        'resources/views/vendor-views/refund/details.blade.php :: opens #note-modal-{{ $status[\'id\'] }}' => self::THE_WORDS_STAND_THERE_WHOLE,
        'resources/views/vendor-views/refund/details.blade.php :: opens #refund-reason-modal' => self::THE_WORDS_STAND_THERE_WHOLE,
        'resources/views/vendor-views/refund/details.blade.php :: when $refund->images' => self::THE_PHOTOGRAPHS_OPEN_IN_ONE_GALLERY,
        'resources/views/vendor-views/refund/details.blade.php :: when $refund[\'approved_count\'] >= 1' => self::THE_CARD_A_SHOP_ANSWERS_ON,
        'resources/views/vendor-views/refund/details.blade.php :: when $refund[\'denied_count\'] >= 1' => self::THE_CARD_A_SHOP_ANSWERS_ON,
        'resources/views/vendor-views/refund/details.blade.php :: when $refund[\'status\'] != \'pending\'' => self::THE_CARD_A_SHOP_ANSWERS_ON,
        'resources/views/vendor-views/refund/details.blade.php :: when $refund[\'status\'] == \'approved\'' => self::THE_CARD_A_SHOP_ANSWERS_ON,
        'resources/views/vendor-views/refund/details.blade.php :: when $refund[\'status\'] == \'pending\'' => self::THE_CARD_A_SHOP_ANSWERS_ON,
        'resources/views/vendor-views/refund/details.blade.php :: when $refund[\'status\'] == \'refunded\'' => self::THE_CARD_A_SHOP_ANSWERS_ON,
        'resources/views/vendor-views/refund/details.blade.php :: when $refund[\'status\'] == \'rejected\'' => self::THE_CARD_A_SHOP_ANSWERS_ON,
        'resources/views/vendor-views/refund/details.blade.php :: when $status[\'status\'] == \'approved\'' => self::THE_CARD_A_SHOP_ANSWERS_ON,
        'resources/views/vendor-views/refund/details.blade.php :: when $status[\'status\'] == \'pending\'' => self::THE_CARD_A_SHOP_ANSWERS_ON,
        'resources/views/vendor-views/refund/details.blade.php :: when $status[\'status\'] == \'refunded\'' => self::THE_CARD_A_SHOP_ANSWERS_ON,
        'resources/views/vendor-views/refund/details.blade.php :: when $status[\'status\'] == \'rejected\'' => self::THE_CARD_A_SHOP_ANSWERS_ON,
        'resources/views/vendor-views/refund/details.blade.php :: when Str::length($refund->refund_reason) > 100' => self::THE_WORDS_STAND_THERE_WHOLE,
        'resources/views/vendor-views/refund/details.blade.php :: when Str::length($status->message) > 100' => self::THE_WORDS_STAND_THERE_WHOLE,
        'resources/views/vendor-views/refund/details.blade.php :: when count($refund->images_full_url) > 1' => self::THE_PHOTOGRAPHS_OPEN_IN_ONE_GALLERY,
        'resources/views/vendor-views/transaction/expense_transaction_summary_report_pdf.blade.php :: address /' => self::THE_FOOT_OF_A_PAPER,
        'resources/views/vendor-views/transaction/expense_transaction_summary_report_pdf.blade.php :: setting company_web_logo_png' => self::THE_LOGO_OF_A_PAPER,
        'resources/views/vendor-views/transaction/expense_transaction_summary_report_pdf.blade.php :: setting invoice_settings' => self::THE_LOGO_OF_A_PAPER,
        'resources/views/vendor-views/transaction/expense_transaction_summary_report_pdf.blade.php :: when isset($invoiceSettings[\'invoice_logo_status\']) && $invoiceSettings[\'invoice_logo_status\'] == 1' => self::THE_LOGO_OF_A_PAPER,
        'resources/views/vendor-views/transaction/expense_transaction_summary_report_pdf.blade.php :: when isset($invoiceSettings[\'invoice_logo_type\']) && $invoiceSettings[\'invoice_logo_type\'] == \'custom\' && isset($invoiceSettings[\'image\'])' => self::THE_LOGO_OF_A_PAPER,
        'resources/views/vendor-views/transaction/expense_transaction_summary_report_pdf.blade.php :: when isset($invoiceSettings[\'invoice_logo_type\']) && $invoiceSettings[\'invoice_logo_type\'] == \'default\'' => self::THE_LOGO_OF_A_PAPER,
        'resources/views/vendor-views/transaction/order_transaction_summary_report_pdf.blade.php :: address /' => self::THE_FOOT_OF_A_PAPER,
        'resources/views/vendor-views/transaction/order_transaction_summary_report_pdf.blade.php :: setting company_web_logo' => self::THE_LOGO_OF_A_PAPER,
        'resources/views/vendor-views/transaction/order_transaction_summary_report_pdf.blade.php :: setting company_web_logo_png' => self::THE_LOGO_OF_A_PAPER,
        'resources/views/vendor-views/transaction/order_transaction_summary_report_pdf.blade.php :: setting invoice_settings' => self::THE_LOGO_OF_A_PAPER,
        'resources/views/vendor-views/transaction/order_transaction_summary_report_pdf.blade.php :: when isset($invoiceSettings[\'invoice_logo_status\']) && $invoiceSettings[\'invoice_logo_status\'] == 1' => self::THE_LOGO_OF_A_PAPER,
        'resources/views/vendor-views/transaction/order_transaction_summary_report_pdf.blade.php :: when isset($invoiceSettings[\'invoice_logo_type\']) && $invoiceSettings[\'invoice_logo_type\'] == \'custom\' && isset($invoiceSettings[\'image\'])' => self::THE_LOGO_OF_A_PAPER,
        'resources/views/vendor-views/transaction/order_transaction_summary_report_pdf.blade.php :: when isset($invoiceSettings[\'invoice_logo_type\']) && $invoiceSettings[\'invoice_logo_type\'] == \'default\'' => self::THE_LOGO_OF_A_PAPER,
        'resources/views/vendor-views/transaction/order_wise_expense_pdf.blade.php :: address /' => self::THE_FOOT_OF_A_PAPER,
        'resources/views/vendor-views/transaction/order_wise_expense_pdf.blade.php :: setting company_web_logo' => self::THE_LOGO_OF_A_PAPER,
        'resources/views/vendor-views/transaction/order_wise_expense_pdf.blade.php :: setting company_web_logo_png' => self::THE_LOGO_OF_A_PAPER,
        'resources/views/vendor-views/transaction/order_wise_expense_pdf.blade.php :: setting invoice_settings' => self::THE_LOGO_OF_A_PAPER,
        'resources/views/vendor-views/transaction/order_wise_expense_pdf.blade.php :: when isset($invoiceSettings[\'invoice_logo_status\']) && $invoiceSettings[\'invoice_logo_status\'] == 1' => self::THE_LOGO_OF_A_PAPER,
        'resources/views/vendor-views/transaction/order_wise_expense_pdf.blade.php :: when isset($invoiceSettings[\'invoice_logo_type\']) && $invoiceSettings[\'invoice_logo_type\'] == \'custom\' && isset($invoiceSettings[\'image\'])' => self::THE_LOGO_OF_A_PAPER,
        'resources/views/vendor-views/transaction/order_wise_expense_pdf.blade.php :: when isset($invoiceSettings[\'invoice_logo_type\']) && $invoiceSettings[\'invoice_logo_type\'] == \'default\'' => self::THE_LOGO_OF_A_PAPER,
        'resources/views/vendor-views/transaction/order_wise_pdf.blade.php :: address /' => self::THE_FOOT_OF_A_PAPER,
        'resources/views/vendor-views/transaction/order_wise_pdf.blade.php :: setting company_web_logo' => self::THE_LOGO_OF_A_PAPER,
        'resources/views/vendor-views/transaction/order_wise_pdf.blade.php :: when in_array($transaction->order->payment_method, [\'cash\', \'cash_on_delivery\', \'pay_by_wallet\', \'offline_payment\'])' => self::THE_LINES_OF_A_PAPER,
        'resources/views/admin-views/third-party/mail/index.blade.php :: .instruction-carousel' => self::THE_STEPS_STAND_UNDER_EACH_OTHER,
        'resources/views/admin-views/third-party/mail/index.blade.php :: .instruction-pagination-custom' => self::THE_STEPS_STAND_UNDER_EACH_OTHER,
        'resources/views/admin-views/third-party/mail/index.blade.php :: .swiper-slide' => self::THE_STEPS_STAND_UNDER_EACH_OTHER,
        'resources/views/admin-views/third-party/map-api/index.blade.php :: when getWebConfig(\'map_api_status\') == 1' => self::GOOGLE_IS_ASKED_ONLY_WITH_A_KEY,
        'resources/views/admin-views/third-party/social-login/view.blade.php :: form POST {{ route(\'admin.third-party.social-login.update\',[$socialLoginService[\'login_medium\']]) }}' => self::ONE_DRAWING_FOR_EVERY_SIGN_IN_HOUSE,
        'resources/views/admin-views/third-party/social-login/view.blade.php :: form POST {{ route(\'admin.third-party.social-login.update-apple\', [$appleLoginService[\'login_medium\']]) }}' => self::ONE_DRAWING_FOR_EVERY_SIGN_IN_HOUSE,
        'resources/views/admin-views/third-party/social-login/view.blade.php :: opens #{{ $appleLoginService[\'login_medium\'] }}-modal' => self::ONE_DRAWING_FOR_EVERY_SIGN_IN_HOUSE,
        'resources/views/admin-views/third-party/social-login/view.blade.php :: opens #{{ $socialLoginService[\'login_medium\'] }}-modal' => self::ONE_DRAWING_FOR_EVERY_SIGN_IN_HOUSE,
        'resources/views/admin-views/third-party/social-login/view.blade.php :: route home' => self::ONE_DRAWING_FOR_EVERY_SIGN_IN_HOUSE,
        'resources/themes/default/web-views/products/details.blade.php :: when $product->product_type == \'physical\' && $product->current_stock <= 0' => self::THE_CARD_SAYS_IT_ONCE,
        'resources/themes/default/web-views/products/flash-deals.blade.php :: when $product->product_type == \'physical\' && $product->current_stock <= 0' => self::THE_CARD_SAYS_IT_ONCE,
        'resources/themes/default/web-views/products/flash-deals.blade.php :: data-placement' => self::THE_CARD_SAYS_IT_ONCE,
        'resources/themes/default/web-views/products/flash-deals.blade.php :: data-toggle' => self::THE_CARD_SAYS_IT_ONCE,
        'resources/themes/default/web-views/products/view.blade.php :: when $product->product_type == \'physical\' && $product->current_stock <= 0' => self::THE_CARD_SAYS_IT_ONCE,
        'resources/themes/default/web-views/products/view.blade.php :: data-placement' => self::THE_CARD_SAYS_IT_ONCE,
        'resources/themes/default/web-views/products/view.blade.php :: data-toggle' => self::THE_CARD_SAYS_IT_ONCE,
        'resources/themes/default/web-views/seller-view/shopview.blade.php :: when $product->product_type == \'physical\' && $product->current_stock <= 0' => self::THE_CARD_SAYS_IT_ONCE,
        'resources/themes/default/web-views/seller-view/shopview.blade.php :: data-placement' => self::THE_CARD_SAYS_IT_ONCE,
        'resources/views/theme-sections/home.blade.php :: address https://fonts.googleapis.com/css2?family=IBM+Plex+Sans+Arabic:wght@400;500;600;700&family=Tajawal:wght@700;800;900&display=swap' => self::THE_LETTERS_COME_WITH_THE_SHOP,
        'resources/views/theme-sections/types/flash_deal.blade.php :: address {{ $deal[' => self::THE_ADDRESS_WAS_A_PICTURE_BEHIND_THE_WORDS,
        'resources/views/theme-sections/types/price_tiles.blade.php :: address {{ $band[' => self::THE_ADDRESS_WAS_A_PICTURE_BEHIND_THE_WORDS,
        'resources/views/theme-sections/types/hero_banner.blade.php :: .ml-reveal' => self::MOVED_BY_THE_SCRIPT_OF_ITS_AREA,
        'resources/views/theme-sections/types/hero_banner.blade.php :: data-interval' => self::MOVED_BY_THE_SCRIPT_OF_ITS_AREA,
        'resources/views/theme-sections/types/store_banner.blade.php :: data-interval' => self::MOVED_BY_THE_SCRIPT_OF_ITS_AREA,
        'resources/views/theme-sections/types/stats_bar.blade.php :: data-ml-count' => self::MOVED_BY_THE_SCRIPT_OF_ITS_AREA,
        'resources/views/theme-sections/types/product_tabs.blade.php :: data-ml-tab-panel' => self::MOVED_BY_THE_SCRIPT_OF_ITS_AREA,
        'resources/views/admin-views/third-party/analytics/index.blade.php :: .instruction-carousel' => self::THE_STEPS_STAND_UNDER_EACH_OTHER,
        'resources/views/admin-views/third-party/analytics/index.blade.php :: .swiper-slide' => self::THE_STEPS_STAND_UNDER_EACH_OTHER,
        'resources/views/admin-views/third-party/firebase-configuration/index.blade.php :: .instruction-carousel' => self::THE_STEPS_STAND_UNDER_EACH_OTHER,
        'resources/views/admin-views/third-party/firebase-configuration/index.blade.php :: .swiper-slide' => self::THE_STEPS_STAND_UNDER_EACH_OTHER,
        'resources/views/admin-views/third-party/analytics/index.blade.php :: .view-btn' => self::THE_FIELD_STANDS_BESIDE_THE_SWITCH,
        'resources/views/admin-views/third-party/analytics/index.blade.php :: .view-details' => self::THE_FIELD_STANDS_BESIDE_THE_SWITCH,
        'resources/views/admin-views/third-party/analytics/index.blade.php :: .view-details-container' => self::THE_FIELD_STANDS_BESIDE_THE_SWITCH,
        'resources/views/admin-views/third-party/analytics/index.blade.php :: opens #modalForFacebookMeta' => self::ONE_DRAWING_FOR_EVERY_HOUSE_THAT_COUNTS,
        'resources/views/admin-views/third-party/analytics/index.blade.php :: opens #modalForGoogleAnalytics' => self::ONE_DRAWING_FOR_EVERY_HOUSE_THAT_COUNTS,
        'resources/views/admin-views/third-party/analytics/index.blade.php :: opens #modalForGoogleTagManager' => self::ONE_DRAWING_FOR_EVERY_HOUSE_THAT_COUNTS,
        'resources/views/admin-views/third-party/analytics/index.blade.php :: opens #modalForLinkedInInsight' => self::ONE_DRAWING_FOR_EVERY_HOUSE_THAT_COUNTS,
        'resources/views/admin-views/third-party/analytics/index.blade.php :: opens #modalForPinterestPixel' => self::ONE_DRAWING_FOR_EVERY_HOUSE_THAT_COUNTS,
        'resources/views/admin-views/third-party/analytics/index.blade.php :: opens #modalForSnapchatPixel' => self::ONE_DRAWING_FOR_EVERY_HOUSE_THAT_COUNTS,
        'resources/views/admin-views/third-party/analytics/index.blade.php :: opens #modalForTikTokPixel' => self::ONE_DRAWING_FOR_EVERY_HOUSE_THAT_COUNTS,
        'resources/views/admin-views/third-party/analytics/index.blade.php :: opens #modalForTwitterPixel' => self::ONE_DRAWING_FOR_EVERY_HOUSE_THAT_COUNTS,
        'resources/views/admin-views/third-party/firebase-configuration/config-validation.blade.php :: when $data[\'type\'] == \'firebase\'' => self::ONE_WORD_FOR_EVERY_WAY_TO_SIGN_IN,
        'resources/views/admin-views/third-party/meta-app/index.blade.php :: #app_type' => self::THE_PHONE_IS_CHOSEN_BY_A_WAY,
        'resources/views/admin-views/third-party/meta-app/index.blade.php :: #platform' => self::THE_PHONE_IS_CHOSEN_BY_A_WAY,
        'Modules/AI/resources/views/admin-views/ai-setting/index.blade.php :: .view-details-container' => self::THE_FIELD_STANDS_BESIDE_THE_SWITCH,
        'Modules/AI/resources/views/admin-views/ai-setting/customers-usage-limits.blade.php :: .view-details-container' => self::THE_FIELD_STANDS_BESIDE_THE_SWITCH,
        'Modules/AI/resources/views/admin-views/ai-setting/vendors-usage-limits.blade.php :: .view-details-container' => self::THE_FIELD_STANDS_BESIDE_THE_SWITCH,
        'resources/views/admin-views/category/category-edit.blade.php :: .error-wrapper' => self::A_CATEGORY_IS_CHANGED_ON_ITS_OWN_PAGE,
        'resources/views/admin-views/category/sub-category-view.blade.php :: #reset' => self::A_CATEGORY_IS_MADE_ABOVE_THE_LIST,
        'resources/views/admin-views/category/sub-category-view.blade.php :: #route-admin-category-delete' => self::ONE_WINDOW_DELETES_A_CATEGORY,
        'resources/views/admin-views/category/sub-category-view.blade.php :: .action-get-sub-category-onchange' => self::A_CATEGORY_IS_MADE_ABOVE_THE_LIST,
        'resources/views/admin-views/category/sub-category-view.blade.php :: .category-delete-button' => self::ONE_WINDOW_DELETES_A_CATEGORY,
        'resources/views/admin-views/category/sub-category-view.blade.php :: .edit' => self::A_CATEGORY_IS_CHANGED_ON_ITS_OWN_PAGE,
        'resources/views/admin-views/category/sub-category-view.blade.php :: .load-more-categories-container' => self::A_CATEGORY_IS_MADE_ABOVE_THE_LIST,
        'resources/views/admin-views/category/sub-category-view.blade.php :: .load-more-categories-spinner' => self::A_CATEGORY_IS_MADE_ABOVE_THE_LIST,
        'resources/views/admin-views/category/sub-category-view.blade.php :: .multiple-select2' => self::A_CATEGORY_IS_MADE_ABOVE_THE_LIST,
        'resources/views/admin-views/category/sub-category-view.blade.php :: .pre-meta-image-viewer' => self::A_CATEGORY_IS_MADE_ABOVE_THE_LIST,
        'resources/views/admin-views/category/sub-category-view.blade.php :: data-url' => self::ONE_WINDOW_DELETES_A_CATEGORY,
        'resources/views/admin-views/category/sub-category-view.blade.php :: form POST {{ route(\'admin.category.store\') }}' => self::A_CATEGORY_IS_MADE_ABOVE_THE_LIST,
        'resources/views/admin-views/category/sub-category-view.blade.php :: form POST {{ route(\'admin.category.update\') }}' => self::A_CATEGORY_IS_CHANGED_ON_ITS_OWN_PAGE,
        'resources/views/admin-views/category/sub-category-view.blade.php :: opens #categoryAddOffcanvas' => self::A_CATEGORY_IS_MADE_ABOVE_THE_LIST,
        'resources/views/admin-views/category/sub-category-view.blade.php :: opens #categoryEditOffcanvas-{{ $category[\'id\'] }}' => self::A_CATEGORY_IS_CHANGED_ON_ITS_OWN_PAGE,
        'resources/views/admin-views/category/sub-category-view.blade.php :: opens #{{ $lang }}-add-form-category-name' => self::A_CATEGORY_IS_MADE_ABOVE_THE_LIST,
        'resources/views/admin-views/category/sub-category-view.blade.php :: opens #{{ $lang }}-edit-form-{{ $category[\'id\'] }}' => self::A_CATEGORY_IS_CHANGED_ON_ITS_OWN_PAGE,
        'resources/views/admin-views/category/sub-category-view.blade.php :: route admin.category.store' => self::A_CATEGORY_IS_MADE_ABOVE_THE_LIST,
        'resources/views/admin-views/category/sub-category-view.blade.php :: route admin.sub-sub-category.store' => self::A_CATEGORY_IS_MADE_ABOVE_THE_LIST,
        'resources/views/admin-views/category/sub-category-view.blade.php :: when $categoryType == \'category\'' => self::A_CATEGORY_IS_MADE_ABOVE_THE_LIST,
        'resources/views/admin-views/category/sub-category-view.blade.php :: when $categoryType == \'sub_category\'' => self::A_CATEGORY_IS_MADE_ABOVE_THE_LIST,
        'resources/views/admin-views/category/sub-category-view.blade.php :: when $categoryType == \'sub_category\' && isset($parentCategories)' => self::A_CATEGORY_IS_MADE_ABOVE_THE_LIST,
        'resources/views/admin-views/category/sub-category-view.blade.php :: when $categoryType == \'sub_sub_category\'' => self::A_CATEGORY_IS_MADE_ABOVE_THE_LIST,
        'resources/views/admin-views/category/sub-category-view.blade.php :: when $categoryType == \'sub_sub_category\' && isset($parentCategories)' => self::A_CATEGORY_IS_MADE_ABOVE_THE_LIST,
        'resources/views/admin-views/category/sub-sub-category-view.blade.php :: #reset' => self::A_CATEGORY_IS_MADE_ABOVE_THE_LIST,
        'resources/views/admin-views/category/sub-sub-category-view.blade.php :: #route-admin-category-delete' => self::ONE_WINDOW_DELETES_A_CATEGORY,
        'resources/views/admin-views/category/sub-sub-category-view.blade.php :: .action-get-sub-category-onchange' => self::A_CATEGORY_IS_MADE_ABOVE_THE_LIST,
        'resources/views/admin-views/category/sub-sub-category-view.blade.php :: .category-delete-button' => self::ONE_WINDOW_DELETES_A_CATEGORY,
        'resources/views/admin-views/category/sub-sub-category-view.blade.php :: .edit' => self::A_CATEGORY_IS_CHANGED_ON_ITS_OWN_PAGE,
        'resources/views/admin-views/category/sub-sub-category-view.blade.php :: .multiple-select2' => self::A_CATEGORY_IS_MADE_ABOVE_THE_LIST,
        'resources/views/admin-views/category/sub-sub-category-view.blade.php :: .pre-meta-image-viewer' => self::A_CATEGORY_IS_MADE_ABOVE_THE_LIST,
        'resources/views/admin-views/category/sub-sub-category-view.blade.php :: data-route' => self::ONE_WINDOW_DELETES_A_CATEGORY,
        'resources/views/admin-views/category/sub-sub-category-view.blade.php :: data-url' => self::ONE_WINDOW_DELETES_A_CATEGORY,
        'resources/views/admin-views/category/sub-sub-category-view.blade.php :: form POST {{ route(\'admin.category.store\') }}' => self::A_CATEGORY_IS_MADE_ABOVE_THE_LIST,
        'resources/views/admin-views/category/sub-sub-category-view.blade.php :: form POST {{ route(\'admin.category.update\') }}' => self::A_CATEGORY_IS_CHANGED_ON_ITS_OWN_PAGE,
        'resources/views/admin-views/category/sub-sub-category-view.blade.php :: opens #categoryAddOffcanvas' => self::A_CATEGORY_IS_MADE_ABOVE_THE_LIST,
        'resources/views/admin-views/category/sub-sub-category-view.blade.php :: opens #categoryEditOffcanvas-{{ $category[\'id\'] }}' => self::A_CATEGORY_IS_CHANGED_ON_ITS_OWN_PAGE,
        'resources/views/admin-views/category/sub-sub-category-view.blade.php :: opens #{{ $lang }}-add-form-category-name' => self::A_CATEGORY_IS_MADE_ABOVE_THE_LIST,
        'resources/views/admin-views/category/sub-sub-category-view.blade.php :: opens #{{ $lang }}-edit-form-{{ $category[\'id\'] }}' => self::A_CATEGORY_IS_CHANGED_ON_ITS_OWN_PAGE,
        'resources/views/admin-views/category/sub-sub-category-view.blade.php :: route admin.category.store' => self::A_CATEGORY_IS_MADE_ABOVE_THE_LIST,
        'resources/views/admin-views/category/sub-sub-category-view.blade.php :: route admin.sub-category.store' => self::A_CATEGORY_IS_MADE_ABOVE_THE_LIST,
        'resources/views/admin-views/category/sub-sub-category-view.blade.php :: when $categoryType == \'category\'' => self::A_CATEGORY_IS_MADE_ABOVE_THE_LIST,
        'resources/views/admin-views/category/sub-sub-category-view.blade.php :: when $categoryType == \'sub_category\'' => self::A_CATEGORY_IS_MADE_ABOVE_THE_LIST,
        'resources/views/admin-views/category/sub-sub-category-view.blade.php :: when $categoryType == \'sub_category\' && isset($parentCategories)' => self::A_CATEGORY_IS_MADE_ABOVE_THE_LIST,
        'resources/views/admin-views/category/sub-sub-category-view.blade.php :: when $categoryType == \'sub_sub_category\'' => self::A_CATEGORY_IS_MADE_ABOVE_THE_LIST,
        'resources/views/admin-views/category/sub-sub-category-view.blade.php :: when $categoryType == \'sub_sub_category\' && isset($parentCategories)' => self::A_CATEGORY_IS_MADE_ABOVE_THE_LIST,
        'resources/views/admin-views/category/view.blade.php :: #get-categories' => self::ONE_WINDOW_DELETES_A_CATEGORY,
        'resources/views/admin-views/category/view.blade.php :: #reset' => self::A_CATEGORY_IS_MADE_ABOVE_THE_LIST,
        'resources/views/admin-views/category/view.blade.php :: #route-admin-category-delete' => self::ONE_WINDOW_DELETES_A_CATEGORY,
        'resources/views/admin-views/category/view.blade.php :: #select-category-modal' => self::ONE_WINDOW_DELETES_A_CATEGORY,
        'resources/views/admin-views/category/view.blade.php :: .action-get-sub-category-onchange' => self::A_CATEGORY_IS_MADE_ABOVE_THE_LIST,
        'resources/views/admin-views/category/view.blade.php :: .category-option' => self::ONE_WINDOW_DELETES_A_CATEGORY,
        'resources/views/admin-views/category/view.blade.php :: .category-title-message' => self::ONE_WINDOW_DELETES_A_CATEGORY,
        'resources/views/admin-views/category/view.blade.php :: .delete-category' => self::ONE_WINDOW_DELETES_A_CATEGORY,
        'resources/views/admin-views/category/view.blade.php :: .edit' => self::A_CATEGORY_IS_CHANGED_ON_ITS_OWN_PAGE,
        'resources/views/admin-views/category/view.blade.php :: .js-select2-custom' => self::ONE_WINDOW_DELETES_A_CATEGORY,
        'resources/views/admin-views/category/view.blade.php :: .multiple-select2' => self::A_CATEGORY_IS_MADE_ABOVE_THE_LIST,
        'resources/views/admin-views/category/view.blade.php :: .pre-meta-image-viewer' => self::A_CATEGORY_IS_MADE_ABOVE_THE_LIST,
        'resources/views/admin-views/category/view.blade.php :: .product-category-update-form-submit' => self::A_CATEGORY_IS_CHANGED_ON_ITS_OWN_PAGE,
        'resources/views/admin-views/category/view.blade.php :: data-categories' => self::ONE_WINDOW_DELETES_A_CATEGORY,
        'resources/views/admin-views/category/view.blade.php :: data-product-count' => self::ONE_WINDOW_DELETES_A_CATEGORY,
        'resources/views/admin-views/category/view.blade.php :: data-route' => self::ONE_WINDOW_DELETES_A_CATEGORY,
        'resources/views/admin-views/category/view.blade.php :: data-text' => self::ONE_WINDOW_DELETES_A_CATEGORY,
        'resources/views/admin-views/category/view.blade.php :: data-url' => self::ONE_WINDOW_DELETES_A_CATEGORY,
        'resources/views/admin-views/category/view.blade.php :: field auction_home_status' => self::THE_NAME_COMES_FROM_THE_SWITCH,
        'resources/views/admin-views/category/view.blade.php :: form POST {{ route(\'admin.category.delete\') }}' => self::ONE_WINDOW_DELETES_A_CATEGORY,
        'resources/views/admin-views/category/view.blade.php :: form POST {{ route(\'admin.category.store\') }}' => self::A_CATEGORY_IS_MADE_ABOVE_THE_LIST,
        'resources/views/admin-views/category/view.blade.php :: form POST {{ route(\'admin.category.update\') }}' => self::A_CATEGORY_IS_CHANGED_ON_ITS_OWN_PAGE,
        'resources/views/admin-views/category/view.blade.php :: opens #categoryAddOffcanvas' => self::A_CATEGORY_IS_MADE_ABOVE_THE_LIST,
        'resources/views/admin-views/category/view.blade.php :: opens #categoryEditOffcanvas-{{ $category[\'id\'] }}' => self::A_CATEGORY_IS_CHANGED_ON_ITS_OWN_PAGE,
        'resources/views/admin-views/category/view.blade.php :: opens #{{ $lang }}-add-form-category-name' => self::A_CATEGORY_IS_MADE_ABOVE_THE_LIST,
        'resources/views/admin-views/category/view.blade.php :: opens #{{ $lang }}-edit-form-{{ $category[\'id\'] }}' => self::A_CATEGORY_IS_CHANGED_ON_ITS_OWN_PAGE,
        'resources/views/admin-views/category/view.blade.php :: route admin.sub-category.store' => self::A_CATEGORY_IS_MADE_ABOVE_THE_LIST,
        'resources/views/admin-views/category/view.blade.php :: route admin.sub-sub-category.store' => self::A_CATEGORY_IS_MADE_ABOVE_THE_LIST,
        'resources/views/admin-views/category/view.blade.php :: when $categoryType == \'category\'' => self::A_CATEGORY_IS_MADE_ABOVE_THE_LIST,
        'resources/views/admin-views/category/view.blade.php :: when $categoryType == \'sub_category\'' => self::A_CATEGORY_IS_MADE_ABOVE_THE_LIST,
        'resources/views/admin-views/category/view.blade.php :: when $categoryType == \'sub_category\' && isset($parentCategories)' => self::A_CATEGORY_IS_MADE_ABOVE_THE_LIST,
        'resources/views/admin-views/category/view.blade.php :: when $categoryType == \'sub_sub_category\'' => self::A_CATEGORY_IS_MADE_ABOVE_THE_LIST,
        'resources/views/admin-views/category/view.blade.php :: when $categoryType == \'sub_sub_category\' && isset($parentCategories)' => self::A_CATEGORY_IS_MADE_ABOVE_THE_LIST,
        'resources/views/admin-views/attribute/edit.blade.php :: #id' => self::THE_LANGUAGES_STAND_BESIDE_EACH_OTHER,
        'resources/views/admin-views/attribute/edit.blade.php :: #name' => self::THE_LANGUAGES_STAND_BESIDE_EACH_OTHER,
        'resources/views/admin-views/attribute/edit.blade.php :: .nav--tab' => self::THE_LANGUAGES_STAND_BESIDE_EACH_OTHER,
        'resources/views/admin-views/attribute/edit.blade.php :: .nav--tab__next' => self::THE_LANGUAGES_STAND_BESIDE_EACH_OTHER,
        'resources/views/admin-views/attribute/edit.blade.php :: .nav--tab__prev' => self::THE_LANGUAGES_STAND_BESIDE_EACH_OTHER,
        'resources/views/admin-views/attribute/edit.blade.php :: form POST {{route(\'admin.attribute.update\', [$attribute[\'id\']])}}' => self::THE_LANGUAGES_STAND_BESIDE_EACH_OTHER,
        'resources/views/admin-views/attribute/edit.blade.php :: opens #{{ $lang }}-form' => self::THE_LANGUAGES_STAND_BESIDE_EACH_OTHER,
        'resources/views/admin-views/attribute/view.blade.php :: #attribute-form' => self::THE_LANGUAGES_STAND_BESIDE_EACH_OTHER,
        'resources/views/admin-views/attribute/view.blade.php :: #attribute-id' => self::THE_LANGUAGES_STAND_BESIDE_EACH_OTHER,
        'resources/views/admin-views/attribute/view.blade.php :: #default-language' => self::THE_LANGUAGES_STAND_BESIDE_EACH_OTHER,
        'resources/views/admin-views/attribute/view.blade.php :: #route-admin-attribute-delete' => self::ONE_WINDOW_DELETES_AN_ATTRIBUTE,
        'resources/views/admin-views/attribute/view.blade.php :: #submit-btn' => self::THE_LANGUAGES_STAND_BESIDE_EACH_OTHER,
        'resources/views/admin-views/attribute/view.blade.php :: .attribute-delete-button' => self::ONE_WINDOW_DELETES_AN_ATTRIBUTE,
        'resources/views/admin-views/attribute/view.blade.php :: .nav--tab' => self::THE_LANGUAGES_STAND_BESIDE_EACH_OTHER,
        'resources/views/admin-views/attribute/view.blade.php :: .nav--tab__next' => self::THE_LANGUAGES_STAND_BESIDE_EACH_OTHER,
        'resources/views/admin-views/attribute/view.blade.php :: .nav--tab__prev' => self::THE_LANGUAGES_STAND_BESIDE_EACH_OTHER,
        'resources/views/admin-views/attribute/view.blade.php :: .product-attribute-management' => self::THE_LANGUAGES_STAND_BESIDE_EACH_OTHER,
        'resources/views/admin-views/attribute/view.blade.php :: data-url' => self::ONE_WINDOW_DELETES_AN_ATTRIBUTE,
        'resources/views/admin-views/attribute/view.blade.php :: field {{ $key }}' => self::THE_SEARCH_STANDS_IN_THE_HEAD_OF_THE_LIST,
        'resources/views/admin-views/attribute/view.blade.php :: field {{ $searchName }}' => self::THE_SEARCH_STANDS_IN_THE_HEAD_OF_THE_LIST,
        'resources/views/admin-views/attribute/view.blade.php :: form GET the page itself' => self::THE_SEARCH_STANDS_IN_THE_HEAD_OF_THE_LIST,
        'resources/views/admin-views/attribute/view.blade.php :: opens #{{ $lang }}-form' => self::THE_LANGUAGES_STAND_BESIDE_EACH_OTHER,
        'resources/views/admin-views/attribute/view.blade.php :: when app(App\Services\Catalogue\AttributeOptionValues::class)->isEnabled()' => self::THE_LANGUAGES_STAND_BESIDE_EACH_OTHER,
        'resources/views/admin-views/brand/add-new.blade.php :: .action-preview-for-uploaded-image' => self::A_BRAND_IS_MADE_AND_CHANGED_ON_ITS_OWN_PAGE,
        'resources/views/admin-views/brand/add-new.blade.php :: .brand-setup-form' => self::A_BRAND_IS_MADE_AND_CHANGED_ON_ITS_OWN_PAGE,
        'resources/views/admin-views/brand/add-new.blade.php :: data-preview-elements' => self::A_BRAND_IS_MADE_AND_CHANGED_ON_ITS_OWN_PAGE,
        'resources/views/admin-views/brand/edit.blade.php :: .brand-setup-form' => self::A_BRAND_IS_MADE_AND_CHANGED_ON_ITS_OWN_PAGE,
        'resources/views/admin-views/brand/list.blade.php :: #get-brands' => self::ONE_WINDOW_DELETES_A_BRAND,
        'resources/views/admin-views/brand/list.blade.php :: #meta_description' => self::A_BRAND_IS_MADE_AND_CHANGED_ON_ITS_OWN_PAGE,
        'resources/views/admin-views/brand/list.blade.php :: #meta_title' => self::A_BRAND_IS_MADE_AND_CHANGED_ON_ITS_OWN_PAGE,
        'resources/views/admin-views/brand/list.blade.php :: #reset' => self::A_BRAND_IS_MADE_AND_CHANGED_ON_ITS_OWN_PAGE,
        'resources/views/admin-views/brand/list.blade.php :: #select-brand-modal' => self::ONE_WINDOW_DELETES_A_BRAND,
        'resources/views/admin-views/brand/list.blade.php :: .action-preview-for-uploaded-image' => self::A_BRAND_IS_MADE_AND_CHANGED_ON_ITS_OWN_PAGE,
        'resources/views/admin-views/brand/list.blade.php :: .brand-edit-back-btn' => self::A_BRAND_IS_MADE_AND_CHANGED_ON_ITS_OWN_PAGE,
        'resources/views/admin-views/brand/list.blade.php :: .brand-edit-btn' => self::A_BRAND_IS_MADE_AND_CHANGED_ON_ITS_OWN_PAGE,
        'resources/views/admin-views/brand/list.blade.php :: .brand-option' => self::ONE_WINDOW_DELETES_A_BRAND,
        'resources/views/admin-views/brand/list.blade.php :: .brand-setup-form' => self::A_BRAND_IS_MADE_AND_CHANGED_ON_ITS_OWN_PAGE,
        'resources/views/admin-views/brand/list.blade.php :: .brand-title-message' => self::ONE_WINDOW_DELETES_A_BRAND,
        'resources/views/admin-views/brand/list.blade.php :: .custom-select' => self::ONE_WINDOW_DELETES_A_BRAND,
        'resources/views/admin-views/brand/list.blade.php :: .delete-brand' => self::ONE_WINDOW_DELETES_A_BRAND,
        'resources/views/admin-views/brand/list.blade.php :: .edit_btn' => self::A_BRAND_IS_MADE_AND_CHANGED_ON_ITS_OWN_PAGE,
        'resources/views/admin-views/brand/list.blade.php :: .nav--tab' => self::A_BRAND_IS_MADE_AND_CHANGED_ON_ITS_OWN_PAGE,
        'resources/views/admin-views/brand/list.blade.php :: .nav--tab__next' => self::A_BRAND_IS_MADE_AND_CHANGED_ON_ITS_OWN_PAGE,
        'resources/views/admin-views/brand/list.blade.php :: .nav--tab__prev' => self::A_BRAND_IS_MADE_AND_CHANGED_ON_ITS_OWN_PAGE,
        'resources/views/admin-views/brand/list.blade.php :: .overlay' => self::A_BRAND_IS_MADE_AND_CHANGED_ON_ITS_OWN_PAGE,
        'resources/views/admin-views/brand/list.blade.php :: .product-brand-update-form-submit' => self::ONE_WINDOW_DELETES_A_BRAND,
        'resources/views/admin-views/brand/list.blade.php :: .single_file_input' => self::A_BRAND_IS_MADE_AND_CHANGED_ON_ITS_OWN_PAGE,
        'resources/views/admin-views/brand/list.blade.php :: .upload-file' => self::A_BRAND_IS_MADE_AND_CHANGED_ON_ITS_OWN_PAGE,
        'resources/views/admin-views/brand/list.blade.php :: .upload-file-img' => self::A_BRAND_IS_MADE_AND_CHANGED_ON_ITS_OWN_PAGE,
        'resources/views/admin-views/brand/list.blade.php :: .upload-file-textbox' => self::A_BRAND_IS_MADE_AND_CHANGED_ON_ITS_OWN_PAGE,
        'resources/views/admin-views/brand/list.blade.php :: .view_btn' => self::ONE_DRAWER_READS_A_BRAND,
        'resources/views/admin-views/brand/list.blade.php :: data-brands' => self::ONE_WINDOW_DELETES_A_BRAND,
        'resources/views/admin-views/brand/list.blade.php :: data-default-src' => self::A_BRAND_IS_MADE_AND_CHANGED_ON_ITS_OWN_PAGE,
        'resources/views/admin-views/brand/list.blade.php :: data-max-size' => self::A_BRAND_IS_MADE_AND_CHANGED_ON_ITS_OWN_PAGE,
        'resources/views/admin-views/brand/list.blade.php :: data-maxlength' => self::A_BRAND_IS_MADE_AND_CHANGED_ON_ITS_OWN_PAGE,
        'resources/views/admin-views/brand/list.blade.php :: data-placeholder' => self::ONE_WINDOW_DELETES_A_BRAND,
        'resources/views/admin-views/brand/list.blade.php :: data-preview-elements' => self::A_BRAND_IS_MADE_AND_CHANGED_ON_ITS_OWN_PAGE,
        'resources/views/admin-views/brand/list.blade.php :: data-product-count' => self::ONE_WINDOW_DELETES_A_BRAND,
        'resources/views/admin-views/brand/list.blade.php :: data-required-msg' => self::A_BRAND_IS_MADE_AND_CHANGED_ON_ITS_OWN_PAGE,
        'resources/views/admin-views/brand/list.blade.php :: data-text' => self::ONE_WINDOW_DELETES_A_BRAND,
        'resources/views/admin-views/brand/list.blade.php :: data-url' => self::ONE_WINDOW_DELETES_A_BRAND,
        'resources/views/admin-views/brand/list.blade.php :: field image' => self::A_BRAND_IS_MADE_AND_CHANGED_ON_ITS_OWN_PAGE,
        'resources/views/admin-views/brand/list.blade.php :: field image_alt_text' => self::A_BRAND_IS_MADE_AND_CHANGED_ON_ITS_OWN_PAGE,
        'resources/views/admin-views/brand/list.blade.php :: field lang[]' => self::A_BRAND_IS_MADE_AND_CHANGED_ON_ITS_OWN_PAGE,
        'resources/views/admin-views/brand/list.blade.php :: field meta_description' => self::A_BRAND_IS_MADE_AND_CHANGED_ON_ITS_OWN_PAGE,
        'resources/views/admin-views/brand/list.blade.php :: field meta_image' => self::A_BRAND_IS_MADE_AND_CHANGED_ON_ITS_OWN_PAGE,
        'resources/views/admin-views/brand/list.blade.php :: field meta_title' => self::A_BRAND_IS_MADE_AND_CHANGED_ON_ITS_OWN_PAGE,
        'resources/views/admin-views/brand/list.blade.php :: field name[]' => self::A_BRAND_IS_MADE_AND_CHANGED_ON_ITS_OWN_PAGE,
        'resources/views/admin-views/brand/list.blade.php :: field page_banner' => self::A_BRAND_IS_MADE_AND_CHANGED_ON_ITS_OWN_PAGE,
        'resources/views/admin-views/brand/list.blade.php :: field {{ $key }}' => self::THE_SEARCH_STANDS_IN_THE_HEAD_OF_THE_LIST,
        'resources/views/admin-views/brand/list.blade.php :: field {{ $searchName }}' => self::THE_SEARCH_STANDS_IN_THE_HEAD_OF_THE_LIST,
        'resources/views/admin-views/brand/list.blade.php :: file image' => self::A_BRAND_IS_MADE_AND_CHANGED_ON_ITS_OWN_PAGE,
        'resources/views/admin-views/brand/list.blade.php :: file meta_image' => self::A_BRAND_IS_MADE_AND_CHANGED_ON_ITS_OWN_PAGE,
        'resources/views/admin-views/brand/list.blade.php :: file page_banner' => self::A_BRAND_IS_MADE_AND_CHANGED_ON_ITS_OWN_PAGE,
        'resources/views/admin-views/brand/list.blade.php :: form GET the page itself' => self::THE_SEARCH_STANDS_IN_THE_HEAD_OF_THE_LIST,
        'resources/views/admin-views/brand/list.blade.php :: form POST {{ route(\'admin.brand.add-new\') }}' => self::A_BRAND_IS_MADE_AND_CHANGED_ON_ITS_OWN_PAGE,
        'resources/views/admin-views/brand/list.blade.php :: form POST {{ route(\'admin.brand.update\', [$brand[\'id\']]) }}' => self::A_BRAND_IS_MADE_AND_CHANGED_ON_ITS_OWN_PAGE,
        'resources/views/admin-views/brand/list.blade.php :: opens #brandAddOffcanvas' => self::A_BRAND_IS_MADE_AND_CHANGED_ON_ITS_OWN_PAGE,
        'resources/views/admin-views/brand/list.blade.php :: opens #brandEditOffcanvas-{{ $brand[\'id\'] }}' => self::A_BRAND_IS_MADE_AND_CHANGED_ON_ITS_OWN_PAGE,
        'resources/views/admin-views/brand/list.blade.php :: opens #brandEditOffcanvas-{{$brand[\'id\']}}' => self::A_BRAND_IS_MADE_AND_CHANGED_ON_ITS_OWN_PAGE,
        'resources/views/admin-views/brand/list.blade.php :: opens #brandViewOffcanvas-{{ $brand[\'id\'] }}' => self::ONE_DRAWER_READS_A_BRAND,
        'resources/views/admin-views/brand/list.blade.php :: opens #deleteModal-{{$brand[\'id\']}}' => self::ONE_WINDOW_DELETES_A_BRAND,
        'resources/views/admin-views/brand/list.blade.php :: opens #{{ $lang }}offcanvas-edit-form' => self::A_BRAND_IS_MADE_AND_CHANGED_ON_ITS_OWN_PAGE,
        'resources/views/admin-views/brand/list.blade.php :: opens #{{ $lang }}offcanvas-form' => self::A_BRAND_IS_MADE_AND_CHANGED_ON_ITS_OWN_PAGE,
        'resources/views/admin-views/brand/list.blade.php :: route admin.banner.update' => self::A_BRAND_IS_MADE_AND_CHANGED_ON_ITS_OWN_PAGE,
        'resources/views/admin-views/brand/list.blade.php :: when !$currentBanner->published' => self::A_BRAND_IS_MADE_AND_CHANGED_ON_ITS_OWN_PAGE,
        'resources/views/admin-views/brand/list.blade.php :: data-off-button-text' => self::THE_QUESTION_OF_A_SWITCH_DRAWS_ITSELF,
        'resources/views/admin-views/brand/list.blade.php :: data-on-button-text' => self::THE_QUESTION_OF_A_SWITCH_DRAWS_ITSELF,
        'resources/views/admin-views/category/view.blade.php :: data-off-button-text' => self::THE_QUESTION_OF_A_SWITCH_DRAWS_ITSELF,
        'resources/views/admin-views/category/view.blade.php :: data-on-button-text' => self::THE_QUESTION_OF_A_SWITCH_DRAWS_ITSELF,
        'resources/views/layouts/admin/component.blade.php :: data-product-count' => 'a page of samples: nothing there was ever counted, and the script that read the count from the list of the brands is gone',
        'Modules/TaxModule/resources/views/6valley/report/admin-tax-report.blade.php :: .icon-absolute-on-right' => self::A_CLASS_OF_THE_OLD_LOOK,
        'Modules/TaxModule/resources/views/6valley/report/admin-tax-report.blade.php :: .js-daterangepicker_till_current' => 'the two days are two fields that write them out in the reader\'s language; delivery.js sends them in the same field',
        'Modules/TaxModule/resources/views/6valley/report/vendor-tax-report.blade.php :: .js-daterangepicker_till_current' => 'the same two days',
        'Modules/TaxModule/resources/views/6valley/vendor/vendor-tax-report.blade.php :: .js-daterangepicker_till_current' => 'the same two days',
        'Modules/TaxModule/resources/views/6valley/report/vendor-tax-report.blade.php :: .icon-absolute-on-right' => self::A_CLASS_OF_THE_OLD_LOOK,
        'Modules/TaxModule/resources/views/6valley/report/admin-tax-report-details.blade.php :: field search' => self::THE_SEARCH_OF_A_LIST,
        'Modules/TaxModule/resources/views/6valley/report/admin-tax-report-details.blade.php :: field {{ $key }}[]' => self::THE_SEARCH_OF_A_LIST,
        'Modules/TaxModule/resources/views/6valley/report/admin-tax-report-details.blade.php :: form GET {{ route(\'admin.report.getTaxDetails\') }}' => self::THE_SEARCH_OF_A_LIST,
        'Modules/TaxModule/resources/views/6valley/report/admin-tax-report-details.blade.php :: route admin.report.getTaxDetails' => self::THE_SEARCH_OF_A_LIST,
        'Modules/TaxModule/resources/views/6valley/report/vendor-tax-report-details.blade.php :: field search' => self::THE_SEARCH_OF_A_LIST,
        'Modules/TaxModule/resources/views/6valley/report/vendor-tax-report-details.blade.php :: field shop_id' => self::THE_SEARCH_OF_A_LIST,
        'Modules/TaxModule/resources/views/6valley/report/vendor-tax-report-details.blade.php :: form GET {{ url()->full() }}' => self::THE_SEARCH_OF_A_LIST,
        'Modules/TaxModule/resources/views/6valley/report/vendor-tax-report.blade.php :: field search' => self::THE_SEARCH_OF_A_LIST,
        'Modules/TaxModule/resources/views/6valley/report/vendor-tax-report.blade.php :: form GET {{ url()->current() }}' => self::THE_SEARCH_OF_A_LIST,
        'resources/views/admin-views/pages-and-media/company-reliability/index.blade.php :: data-maxlength' => self::THE_PROMISES_THEMSELVES_ARE_DRAWN,
        'resources/views/admin-views/pages-and-media/company-reliability/index.blade.php :: opens #offcanvasSectionPreview' => self::THE_PROMISES_THEMSELVES_ARE_DRAWN,
        'resources/views/layouts/admin/app.blade.php :: .message-for-our-commitments-features' => self::THE_PROMISES_THEMSELVES_ARE_DRAWN,
        'resources/views/layouts/admin/app.blade.php :: data-click-to-upload' => self::THE_PROMISES_THEMSELVES_ARE_DRAWN,
        'resources/views/layouts/admin/app.blade.php :: data-drag-and-drop' => self::THE_PROMISES_THEMSELVES_ARE_DRAWN,
        'resources/views/admin-views/pages-and-media/features-section/view.blade.php :: #get-feature-section-append-translate-text' => self::A_CARD_IS_WRITTEN_WHERE_IT_STANDS,
        'resources/views/admin-views/pages-and-media/features-section/view.blade.php :: .custom-upload-input-file' => self::A_CARD_IS_WRITTEN_WHERE_IT_STANDS,
        'resources/views/admin-views/pages-and-media/features-section/view.blade.php :: .custom_upload_input' => self::A_CARD_IS_WRITTEN_WHERE_IT_STANDS,
        'resources/views/admin-views/pages-and-media/features-section/view.blade.php :: .delete-file-input' => self::A_CARD_IS_WRITTEN_WHERE_IT_STANDS,
        'resources/views/admin-views/pages-and-media/features-section/view.blade.php :: .get-upload-icon' => self::A_CARD_IS_WRITTEN_WHERE_IT_STANDS,
        'resources/views/admin-views/pages-and-media/features-section/view.blade.php :: .img_area_with_preview' => self::A_CARD_IS_WRITTEN_WHERE_IT_STANDS,
        'resources/views/admin-views/pages-and-media/features-section/view.blade.php :: .remove-this-features-card' => self::A_CARD_IS_WRITTEN_WHERE_IT_STANDS,
        'resources/views/admin-views/pages-and-media/features-section/view.blade.php :: .remove-this-features-card-div' => self::A_CARD_IS_WRITTEN_WHERE_IT_STANDS,
        'resources/views/admin-views/pages-and-media/features-section/view.blade.php :: .upload-color-image' => self::A_CARD_IS_WRITTEN_WHERE_IT_STANDS,
        'resources/views/admin-views/pages-and-media/features-section/view.blade.php :: data-icon-box' => self::A_CARD_IS_WRITTEN_WHERE_IT_STANDS,
        'resources/views/admin-views/pages-and-media/features-section/view.blade.php :: data-imgpreview' => self::A_CARD_IS_WRITTEN_WHERE_IT_STANDS,
        'resources/views/admin-views/pages-and-media/features-section/view.blade.php :: data-sub-title' => self::A_CARD_IS_WRITTEN_WHERE_IT_STANDS,
        'resources/views/admin-views/pages-and-media/features-section/view.blade.php :: data-sub-title-placeholder' => self::A_CARD_IS_WRITTEN_WHERE_IT_STANDS,
        'resources/views/admin-views/pages-and-media/features-section/view.blade.php :: data-title-placeholder' => self::A_CARD_IS_WRITTEN_WHERE_IT_STANDS,
        'resources/views/admin-views/pages-and-media/features-section/view.blade.php :: data-upload-icon' => self::A_CARD_IS_WRITTEN_WHERE_IT_STANDS,
        'resources/views/admin-views/pages-and-media/features-section/view.blade.php :: field icontitle' => self::A_CARD_IS_WRITTEN_WHERE_IT_STANDS,
        'resources/views/admin-views/pages-and-media/help-topics/list.blade.php :: #answer-field' => self::A_QUESTION_IS_CHANGED_WHERE_IT_STANDS,
        'resources/views/admin-views/pages-and-media/help-topics/list.blade.php :: #question-filed' => self::A_QUESTION_IS_CHANGED_WHERE_IT_STANDS,
        'resources/views/admin-views/pages-and-media/help-topics/list.blade.php :: #ranking-field' => self::A_QUESTION_IS_CHANGED_WHERE_IT_STANDS,
        'resources/views/admin-views/pages-and-media/help-topics/list.blade.php :: #update-form-submit' => self::A_QUESTION_IS_CHANGED_WHERE_IT_STANDS,
        'resources/views/admin-views/pages-and-media/help-topics/list.blade.php :: data-id' => self::A_QUESTION_IS_CHANGED_WHERE_IT_STANDS,
        'resources/views/admin-views/pages-and-media/help-topics/list.blade.php :: opens #deleteModal{{$help[\'id\']}}' => self::A_QUESTION_IS_CHANGED_WHERE_IT_STANDS,
        'resources/views/admin-views/pages-and-media/social-media/index.blade.php :: #dataTable' => self::A_MARK_OPENS_ITS_OWN_FORM,
        'resources/views/admin-views/pages-and-media/social-media/index.blade.php :: #id' => self::A_MARK_OPENS_ITS_OWN_FORM,
        'resources/views/admin-views/pages-and-media/social-media/index.blade.php :: .custom-select' => self::A_MARK_OPENS_ITS_OWN_FORM,
        'resources/views/admin-views/pages-and-media/social-media/index.blade.php :: .edit' => self::A_MARK_OPENS_ITS_OWN_FORM,
        'resources/views/admin-views/pages-and-media/social-media/index.blade.php :: .reset-form' => self::A_MARK_OPENS_ITS_OWN_FORM,
        'resources/views/admin-views/pages-and-media/social-media/index.blade.php :: data-id' => self::A_MARK_OPENS_ITS_OWN_FORM,
        'resources/views/admin-views/pages-and-media/social-media/index.blade.php :: data-placeholder' => self::A_MARK_OPENS_ITS_OWN_FORM,
        'resources/views/admin-views/pages-and-media/social-media/index.blade.php :: opens #deleteModal{{$socialMediaLink[\'id\']}}' => self::A_MARK_OPENS_ITS_OWN_FORM,
        'resources/views/admin-views/pages-and-media/social-media/index.blade.php :: opens #offcanvasSocialMediaEdit-{{ $socialMediaLink[\'id\'] }}' => self::A_MARK_OPENS_ITS_OWN_FORM,
        'resources/views/admin-views/pages-and-media/list.blade.php :: when $businessPage[\'status\'] != 1' => self::A_PAGE_NOT_SHOWN_SAYS_SO,
        'resources/views/admin-views/pages-and-media/update.blade.php :: data-id' => self::A_CLASS_OF_THE_OLD_LOOK,
        'resources/views/admin-views/business-settings/vendor-registration-setting/business-process.blade.php :: .nav--tab' => self::THE_PAGE_IN_SMALL,
        'resources/views/admin-views/business-settings/vendor-registration-setting/business-process.blade.php :: .nav--tab__next' => self::THE_PAGE_IN_SMALL,
        'resources/views/admin-views/business-settings/vendor-registration-setting/business-process.blade.php :: .nav--tab__prev' => self::THE_PAGE_IN_SMALL,
        'resources/views/admin-views/business-settings/vendor-registration-setting/download-app.blade.php :: .nav--tab' => self::THE_PAGE_IN_SMALL,
        'resources/views/admin-views/business-settings/vendor-registration-setting/download-app.blade.php :: .nav--tab__next' => self::THE_PAGE_IN_SMALL,
        'resources/views/admin-views/business-settings/vendor-registration-setting/download-app.blade.php :: .nav--tab__prev' => self::THE_PAGE_IN_SMALL,
        'resources/views/admin-views/business-settings/vendor-registration-setting/faq.blade.php :: .nav--tab' => self::THE_PAGE_IN_SMALL,
        'resources/views/admin-views/business-settings/vendor-registration-setting/faq.blade.php :: .nav--tab__next' => self::THE_PAGE_IN_SMALL,
        'resources/views/admin-views/business-settings/vendor-registration-setting/faq.blade.php :: .nav--tab__prev' => self::THE_PAGE_IN_SMALL,
        'resources/views/admin-views/business-settings/vendor-registration-setting/header.blade.php :: .nav--tab' => self::THE_PAGE_IN_SMALL,
        'resources/views/admin-views/business-settings/vendor-registration-setting/header.blade.php :: .nav--tab__next' => self::THE_PAGE_IN_SMALL,
        'resources/views/admin-views/business-settings/vendor-registration-setting/header.blade.php :: .nav--tab__prev' => self::THE_PAGE_IN_SMALL,
        'resources/views/admin-views/business-settings/vendor-registration-setting/with-us.blade.php :: .nav--tab' => self::THE_PAGE_IN_SMALL,
        'resources/views/admin-views/business-settings/vendor-registration-setting/with-us.blade.php :: .nav--tab__next' => self::THE_PAGE_IN_SMALL,
        'resources/views/admin-views/business-settings/vendor-registration-setting/with-us.blade.php :: .nav--tab__prev' => self::THE_PAGE_IN_SMALL,
        'resources/views/admin-views/business-settings/vendor-registration-setting/download-app.blade.php :: field download_apple_app' => self::BOTH_STORES_ARE_ONE_LINE,
        'resources/views/admin-views/business-settings/vendor-registration-setting/download-app.blade.php :: field download_apple_app_status' => self::BOTH_STORES_ARE_ONE_LINE,
        'resources/views/admin-views/business-settings/vendor-registration-setting/download-app.blade.php :: field download_google_app' => self::BOTH_STORES_ARE_ONE_LINE,
        'resources/views/admin-views/business-settings/vendor-registration-setting/download-app.blade.php :: field download_google_app_status' => self::BOTH_STORES_ARE_ONE_LINE,
        'resources/views/admin-views/business-settings/vendor-registration-setting/business-process.blade.php :: data-maxlength' => self::THE_WORDS_OF_A_PART_ARE_WRITTEN_ONCE,
        'resources/views/admin-views/business-settings/vendor-registration-setting/business-process.blade.php :: field section_{{$index}}_description' => self::THE_WORDS_OF_A_PART_ARE_WRITTEN_ONCE,
        'resources/views/admin-views/business-settings/vendor-registration-setting/business-process.blade.php :: field section_{{$index}}_title' => self::THE_WORDS_OF_A_PART_ARE_WRITTEN_ONCE,
        'resources/views/admin-views/business-settings/vendor-registration-setting/business-process.blade.php :: field sub_title' => self::THE_WORDS_OF_A_PART_ARE_WRITTEN_ONCE,
        'resources/views/admin-views/business-settings/vendor-registration-setting/business-process.blade.php :: field title' => self::THE_WORDS_OF_A_PART_ARE_WRITTEN_ONCE,
        'resources/views/admin-views/business-settings/vendor-registration-setting/download-app.blade.php :: data-maxlength' => self::THE_WORDS_OF_A_PART_ARE_WRITTEN_ONCE,
        'resources/views/admin-views/business-settings/vendor-registration-setting/download-app.blade.php :: field sub_title' => self::THE_WORDS_OF_A_PART_ARE_WRITTEN_ONCE,
        'resources/views/admin-views/business-settings/vendor-registration-setting/download-app.blade.php :: field title' => self::THE_WORDS_OF_A_PART_ARE_WRITTEN_ONCE,
        'resources/views/admin-views/business-settings/vendor-registration-setting/faq.blade.php :: data-maxlength' => self::THE_WORDS_OF_A_PART_ARE_WRITTEN_ONCE,
        'resources/views/admin-views/business-settings/vendor-registration-setting/header.blade.php :: data-maxlength' => self::THE_WORDS_OF_A_PART_ARE_WRITTEN_ONCE,
        'resources/views/admin-views/business-settings/vendor-registration-setting/header.blade.php :: field sub_title' => self::THE_WORDS_OF_A_PART_ARE_WRITTEN_ONCE,
        'resources/views/admin-views/business-settings/vendor-registration-setting/header.blade.php :: field title' => self::THE_WORDS_OF_A_PART_ARE_WRITTEN_ONCE,
        'resources/views/admin-views/business-settings/vendor-registration-setting/with-us.blade.php :: data-maxlength' => self::THE_WORDS_OF_A_PART_ARE_WRITTEN_ONCE,
        'resources/views/admin-views/business-settings/vendor-registration-setting/with-us.blade.php :: field sub_title' => self::THE_WORDS_OF_A_PART_ARE_WRITTEN_ONCE,
        'resources/views/admin-views/business-settings/vendor-registration-setting/faq.blade.php :: #answer-field' => self::A_QUESTION_IS_CHANGED_WHERE_IT_STANDS,
        'resources/views/admin-views/business-settings/vendor-registration-setting/faq.blade.php :: #question-filed' => self::A_QUESTION_IS_CHANGED_WHERE_IT_STANDS,
        'resources/views/admin-views/business-settings/vendor-registration-setting/faq.blade.php :: #ranking-field' => self::A_QUESTION_IS_CHANGED_WHERE_IT_STANDS,
        'resources/views/admin-views/business-settings/vendor-registration-setting/faq.blade.php :: .edit' => self::A_QUESTION_IS_CHANGED_WHERE_IT_STANDS,
        'resources/views/admin-views/business-settings/vendor-registration-setting/faq.blade.php :: data-id' => self::A_QUESTION_IS_CHANGED_WHERE_IT_STANDS,
        'resources/views/admin-views/business-settings/vendor-registration-setting/faq.blade.php :: form GET ' => self::A_QUESTION_IS_CHANGED_WHERE_IT_STANDS,
        'resources/views/admin-views/business-settings/vendor-registration-setting/faq.blade.php :: opens #deleteModal{{$help[\'id\']}}' => self::A_QUESTION_IS_CHANGED_WHERE_IT_STANDS,
        'resources/views/admin-views/business-settings/vendor-registration-setting/faq.blade.php :: opens #offcanvasFaqEdit{{$help[\'id\']}}' => self::A_QUESTION_IS_CHANGED_WHERE_IT_STANDS,
        'resources/views/admin-views/business-settings/vendor-registration-setting/with-us.blade.php :: #update-form-submit' => self::A_QUESTION_IS_CHANGED_WHERE_IT_STANDS,
        'resources/views/admin-views/business-settings/vendor-registration-setting/with-us.blade.php :: data-id' => self::A_QUESTION_IS_CHANGED_WHERE_IT_STANDS,
        'resources/views/admin-views/business-settings/vendor-registration-setting/with-us.blade.php :: opens #deleteModal{{$reason[\'id\']}}' => self::A_QUESTION_IS_CHANGED_WHERE_IT_STANDS,
        'resources/views/admin-views/business-settings/vendor-registration-setting/with-us.blade.php :: opens #offcanvasReasonEdit-{{ $reason[\'id\'] }}' => self::A_QUESTION_IS_CHANGED_WHERE_IT_STANDS,
        'Modules/Blog/resources/views/admin-views/blog/index.blade.php :: .custom-select' => self::A_CLASS_OF_THE_OLD_LOOK,
        'Modules/Blog/resources/views/admin-views/blog/index.blade.php :: .icon-absolute-on-right' => self::A_CLASS_OF_THE_OLD_LOOK,
        'Modules/Blog/resources/views/admin-views/blog/index.blade.php :: .js-daterangepicker-with-range' => 'two fields of a day, from and to, are read as the same span by DateRangeFilter::askedIn(); an address with publish_date still answers',
        'Modules/Blog/resources/views/admin-views/blog/index.blade.php :: data-element-id' => self::A_CLASS_OF_THE_OLD_LOOK,
        'Modules/Blog/resources/views/admin-views/blog/index.blade.php :: data-element-type' => self::A_CLASS_OF_THE_OLD_LOOK,
        'Modules/Blog/resources/views/admin-views/blog/index.blade.php :: data-off-button-text' => 'the window of a switch says its two words and draws its own picture by itself',
        'Modules/Blog/resources/views/admin-views/blog/index.blade.php :: data-on-button-text' => 'the window of a switch says its two words and draws its own picture by itself',
        'Modules/Blog/resources/views/admin-views/blog/index.blade.php :: data-placement' => self::A_CLASS_OF_THE_OLD_LOOK,
        'Modules/Blog/resources/views/admin-views/blog/index.blade.php :: data-url-prefix' => self::A_CLASS_OF_THE_OLD_LOOK,
        'Modules/Blog/resources/views/admin-views/blog/index.blade.php :: field publish_date' => 'two fields of a day, from and to, are read as the same span by DateRangeFilter::askedIn(); an address with publish_date still answers',
        'Modules/Blog/resources/views/admin-views/blog/index.blade.php :: setting blog_feature_sub_title' => 'BlogController reads the same setting and hands it to the page',
        'Modules/Blog/resources/views/admin-views/blog/index.blade.php :: setting blog_feature_title' => 'BlogController reads the same setting and hands it to the page',
        // Finding: lists, departments, brands, offers and shops.
        'resources/themes/default/web-views/partials/_category-list-ajax.blade.php :: .get-view-by-onclick' => self::A_NAME_IS_A_LINK_AND_NOT_A_SCRIPT,
        'resources/themes/default/web-views/partials/_category-list-ajax.blade.php :: data-link' => self::A_NAME_IS_A_LINK_AND_NOT_A_SCRIPT,
        'resources/themes/default/web-views/products/brands.blade.php :: data-bg-img' => self::THE_NAME_OF_THE_PAGE_NEEDS_NO_PICTURE_BEHIND_IT,
        'resources/themes/default/web-views/products/brands.blade.php :: data-name' => self::A_FIELD_ONE_SEARCHES_WITH_IS_SENT_BY_ITS_FORM,
        'resources/themes/default/web-views/products/brands.blade.php :: field search' => self::ONE_HEAD_FOR_THE_PAGES_OF_DOORS,
        'resources/themes/default/web-views/products/brands.blade.php :: form GET {{ route(\'brands\') }}' => self::ONE_HEAD_FOR_THE_PAGES_OF_DOORS,
        'resources/themes/default/web-views/products/categories.blade.php :: data-bg-img' => self::THE_NAME_OF_THE_PAGE_NEEDS_NO_PICTURE_BEHIND_IT,
        'resources/themes/default/web-views/products/categories.blade.php :: data-name' => self::A_FIELD_ONE_SEARCHES_WITH_IS_SENT_BY_ITS_FORM,
        'resources/themes/default/web-views/products/categories.blade.php :: field search' => self::ONE_HEAD_FOR_THE_PAGES_OF_DOORS,
        'resources/themes/default/web-views/products/categories.blade.php :: form GET {{ route(\'categories\') }}' => self::ONE_HEAD_FOR_THE_PAGES_OF_DOORS,
        'resources/themes/default/web-views/products/flash-deals.blade.php :: #search-form' => self::A_FIELD_ONE_SEARCHES_WITH_IS_SENT_BY_ITS_FORM,
        'resources/themes/default/web-views/products/flash-deals.blade.php :: #shop-sidebar' => self::WHAT_NARROWS_A_LIST_IS_ONE_NATIVE_WINDOW,
        'resources/themes/default/web-views/products/flash-deals.blade.php :: .get-view-by-onclick' => self::A_NAME_IS_A_LINK_AND_NOT_A_SCRIPT,
        'resources/themes/default/web-views/products/flash-deals.blade.php :: data-dismiss' => self::WHAT_NARROWS_A_LIST_IS_ONE_NATIVE_WINDOW,
        'resources/themes/default/web-views/products/flash-deals.blade.php :: data-from' => self::THE_ADDRESS_SAYS_WHAT_IS_CHOSEN_IN_A_LIST,
        'resources/themes/default/web-views/products/flash-deals.blade.php :: data-link' => self::A_NAME_IS_A_LINK_AND_NOT_A_SCRIPT,
        'resources/themes/default/web-views/products/flash-deals.blade.php :: data-message' => self::THE_ADDRESS_SAYS_WHAT_IS_CHOSEN_IN_A_LIST,
        'resources/themes/default/web-views/products/flash-deals.blade.php :: data-name' => self::THE_ADDRESS_SAYS_WHAT_IS_CHOSEN_IN_A_LIST,
        'resources/themes/default/web-views/products/flash-deals.blade.php :: data-page' => self::THE_ADDRESS_SAYS_WHAT_IS_CHOSEN_IN_A_LIST,
        'resources/themes/default/web-views/products/flash-deals.blade.php :: data-product-type' => self::THE_ADDRESS_SAYS_WHAT_IS_CHOSEN_IN_A_LIST,
        'resources/themes/default/web-views/products/flash-deals.blade.php :: data-url' => self::THE_ADDRESS_SAYS_WHAT_IS_CHOSEN_IN_A_LIST,
        'resources/themes/default/web-views/products/flash-deals.blade.php :: field flash_deals_id' => self::WHAT_THE_ADDRESS_SAID_IS_KEPT_BY_ONE_LINE,
        'resources/themes/default/web-views/products/flash-deals.blade.php :: field offer_type' => self::WHAT_THE_ADDRESS_SAID_IS_KEPT_BY_ONE_LINE,
        'resources/themes/default/web-views/products/flash-deals.blade.php :: form POST {{ url()->current() }}' => self::A_LIST_IS_ASKED_FOR_BY_GET,
        'resources/themes/default/web-views/products/flash-deals.blade.php :: when $web_config[\'brand_setting\']' => self::THE_SAME_SETTING_AND_WHETHER_THERE_IS_ANY,
        'resources/themes/default/web-views/products/flash-deals.blade.php :: when isset($iconType) && $iconType == \'sorting\'' => self::ONE_FORM_OF_THE_ORDER,
        'resources/themes/default/web-views/products/view.blade.php :: #search-form' => self::A_FIELD_ONE_SEARCHES_WITH_IS_SENT_BY_ITS_FORM,
        'resources/themes/default/web-views/products/view.blade.php :: #shop-sidebar' => self::WHAT_NARROWS_A_LIST_IS_ONE_NATIVE_WINDOW,
        'resources/themes/default/web-views/products/view.blade.php :: .category-header' => 'the head of a department is .lk-dept: its name, its photograph and what stands under it',
        'resources/themes/default/web-views/products/view.blade.php :: .get-view-by-onclick' => self::A_NAME_IS_A_LINK_AND_NOT_A_SCRIPT,
        'resources/themes/default/web-views/products/view.blade.php :: data-dismiss' => self::WHAT_NARROWS_A_LIST_IS_ONE_NATIVE_WINDOW,
        'resources/themes/default/web-views/products/view.blade.php :: data-from' => self::THE_ADDRESS_SAYS_WHAT_IS_CHOSEN_IN_A_LIST,
        'resources/themes/default/web-views/products/view.blade.php :: data-link' => self::A_NAME_IS_A_LINK_AND_NOT_A_SCRIPT,
        'resources/themes/default/web-views/products/view.blade.php :: data-message' => self::THE_ADDRESS_SAYS_WHAT_IS_CHOSEN_IN_A_LIST,
        'resources/themes/default/web-views/products/view.blade.php :: data-name' => self::THE_ADDRESS_SAYS_WHAT_IS_CHOSEN_IN_A_LIST,
        'resources/themes/default/web-views/products/view.blade.php :: data-page' => self::THE_ADDRESS_SAYS_WHAT_IS_CHOSEN_IN_A_LIST,
        'resources/themes/default/web-views/products/view.blade.php :: data-product-type' => self::THE_ADDRESS_SAYS_WHAT_IS_CHOSEN_IN_A_LIST,
        'resources/themes/default/web-views/products/view.blade.php :: data-url' => self::THE_ADDRESS_SAYS_WHAT_IS_CHOSEN_IN_A_LIST,
        'resources/themes/default/web-views/products/view.blade.php :: field offer_type' => self::WHAT_THE_ADDRESS_SAID_IS_KEPT_BY_ONE_LINE,
        'resources/themes/default/web-views/products/view.blade.php :: form POST {{ url()->current() }}' => self::A_LIST_IS_ASKED_FOR_BY_GET,
        'resources/themes/default/web-views/products/view.blade.php :: when $web_config[\'brand_setting\']' => self::THE_SAME_SETTING_AND_WHETHER_THERE_IS_ANY,
        'resources/themes/default/web-views/products/view.blade.php :: when isset($iconType) && $iconType == \'sorting\'' => self::ONE_FORM_OF_THE_ORDER,
        'resources/themes/default/web-views/seller-view/sellers.blade.php :: #shop-sidebar' => self::WHAT_NARROWS_A_LIST_IS_ONE_NATIVE_WINDOW,
        'resources/themes/default/web-views/seller-view/sellers.blade.php :: .get-view-by-onclick' => self::A_NAME_IS_A_LINK_AND_NOT_A_SCRIPT,
        'resources/themes/default/web-views/seller-view/sellers.blade.php :: data-bg-img' => self::THE_NAME_OF_THE_PAGE_NEEDS_NO_PICTURE_BEHIND_IT,
        'resources/themes/default/web-views/seller-view/sellers.blade.php :: data-dismiss' => self::WHAT_NARROWS_A_LIST_IS_ONE_NATIVE_WINDOW,
        'resources/themes/default/web-views/seller-view/sellers.blade.php :: data-link' => self::A_NAME_IS_A_LINK_AND_NOT_A_SCRIPT,
        'resources/themes/default/web-views/seller-view/sellers.blade.php :: data-name' => self::A_FIELD_ONE_SEARCHES_WITH_IS_SENT_BY_ITS_FORM,
        'resources/themes/default/web-views/seller-view/sellers.blade.php :: field filter' => self::ONE_HEAD_FOR_THE_PAGES_OF_DOORS,
        'resources/themes/default/web-views/seller-view/sellers.blade.php :: field shop_name' => self::ONE_HEAD_FOR_THE_PAGES_OF_DOORS,
        'resources/themes/default/web-views/seller-view/sellers.blade.php :: form GET {{ route(\'vendors\') }}' => self::ONE_HEAD_FOR_THE_PAGES_OF_DOORS,
        'resources/themes/default/web-views/seller-view/sellers.blade.php :: when $web_config[\'brand_setting\']' => self::THE_SAME_SETTING_AND_WHETHER_THERE_IS_ANY,
        'resources/themes/default/web-views/seller-view/sellers.blade.php :: when checkVendorAbility(type: $vendorItemType, status: \'temporary_close\', vendor: $vendorItem)' => self::ONE_QUESTION_WHETHER_A_SHOP_IS_SHUT,
        'resources/themes/default/web-views/seller-view/sellers.blade.php :: when checkVendorAbility(type: $vendorItemType, status: \'vacation_status\', vendor: $vendorItem)' => self::ONE_QUESTION_WHETHER_A_SHOP_IS_SHUT,
        'resources/themes/default/web-views/seller-view/shopview.blade.php :: #search-form' => self::A_FIELD_ONE_SEARCHES_WITH_IS_SENT_BY_ITS_FORM,
        'resources/themes/default/web-views/seller-view/shopview.blade.php :: #shop-sidebar' => self::WHAT_NARROWS_A_LIST_IS_ONE_NATIVE_WINDOW,
        'resources/themes/default/web-views/seller-view/shopview.blade.php :: .get-view-by-onclick' => self::A_NAME_IS_A_LINK_AND_NOT_A_SCRIPT,
        'resources/themes/default/web-views/seller-view/shopview.blade.php :: address /' => self::THE_ADDRESS_SAYS_WHAT_IS_CHOSEN_IN_A_LIST,
        'resources/themes/default/web-views/seller-view/shopview.blade.php :: data-dismiss' => self::WHAT_NARROWS_A_LIST_IS_ONE_NATIVE_WINDOW,
        'resources/themes/default/web-views/seller-view/shopview.blade.php :: data-from' => self::THE_ADDRESS_SAYS_WHAT_IS_CHOSEN_IN_A_LIST,
        'resources/themes/default/web-views/seller-view/shopview.blade.php :: data-link' => self::A_NAME_IS_A_LINK_AND_NOT_A_SCRIPT,
        'resources/themes/default/web-views/seller-view/shopview.blade.php :: data-message' => self::THE_ADDRESS_SAYS_WHAT_IS_CHOSEN_IN_A_LIST,
        'resources/themes/default/web-views/seller-view/shopview.blade.php :: data-name' => self::THE_ADDRESS_SAYS_WHAT_IS_CHOSEN_IN_A_LIST,
        'resources/themes/default/web-views/seller-view/shopview.blade.php :: data-page' => self::THE_ADDRESS_SAYS_WHAT_IS_CHOSEN_IN_A_LIST,
        'resources/themes/default/web-views/seller-view/shopview.blade.php :: data-product-type' => self::THE_ADDRESS_SAYS_WHAT_IS_CHOSEN_IN_A_LIST,
        'resources/themes/default/web-views/seller-view/shopview.blade.php :: data-target' => 'the message to a shop is the window #lk-shop-message, opened by data-lk-open',
        'resources/themes/default/web-views/seller-view/shopview.blade.php :: data-toggle' => 'the message to a shop is the window #lk-shop-message, opened by data-lk-open',
        'resources/themes/default/web-views/seller-view/shopview.blade.php :: data-url' => self::THE_ADDRESS_SAYS_WHAT_IS_CHOSEN_IN_A_LIST,
        'resources/themes/default/web-views/seller-view/shopview.blade.php :: field brand_id' => self::WHAT_THE_ADDRESS_SAID_IS_KEPT_BY_ONE_LINE,
        'resources/themes/default/web-views/seller-view/shopview.blade.php :: field category_id' => self::WHAT_THE_ADDRESS_SAID_IS_KEPT_BY_ONE_LINE,
        'resources/themes/default/web-views/seller-view/shopview.blade.php :: field offer_type' => self::WHAT_THE_ADDRESS_SAID_IS_KEPT_BY_ONE_LINE,
        'resources/themes/default/web-views/seller-view/shopview.blade.php :: form POST {{ url()->current() }}' => self::A_LIST_IS_ASKED_FOR_BY_GET,
        'resources/themes/default/web-views/seller-view/shopview.blade.php :: form POST {{route(\'messages\')}}' => 'the form stands in the window #lk-shop-message under the same address, #shop-view-chat-form with message and vendor_id',
        'resources/themes/default/web-views/seller-view/shopview.blade.php :: opens #exampleModal' => 'the message to a shop is the window #lk-shop-message, opened by data-lk-open',
        'resources/themes/default/web-views/seller-view/shopview.blade.php :: when $web_config[\'brand_setting\']' => self::THE_SAME_SETTING_AND_WHETHER_THERE_IS_ANY,
        'resources/themes/default/web-views/seller-view/shopview.blade.php :: when checkVendorAbility(type: \'inhouse\', status: \'temporary_close\', vendor: $shopInfoArray)' => self::ONE_QUESTION_WHETHER_A_SHOP_IS_SHUT,
        'resources/themes/default/web-views/seller-view/shopview.blade.php :: when checkVendorAbility(type: \'inhouse\', status: \'vacation_status\', vendor: $shopInfoArray)' => self::ONE_QUESTION_WHETHER_A_SHOP_IS_SHUT,
        'resources/themes/default/web-views/seller-view/shopview.blade.php :: when checkVendorAbility(type: \'vendor\', status: \'temporary_close\', vendor: $shopInfoArray)' => self::ONE_QUESTION_WHETHER_A_SHOP_IS_SHUT,
        'resources/themes/default/web-views/seller-view/shopview.blade.php :: when checkVendorAbility(type: \'vendor\', status: \'vacation_status\', vendor: $shopInfoArray)' => self::ONE_QUESTION_WHETHER_A_SHOP_IS_SHUT,
        'resources/themes/default/web-views/seller-view/shopview.blade.php :: when isset($iconType) && $iconType == \'sorting\'' => self::ONE_FORM_OF_THE_ORDER,
        'resources/themes/default/web-views/users-profile/account-address-edit.blade.php :: #shop-sidebar' => self::WHAT_NARROWS_A_LIST_IS_ONE_NATIVE_WINDOW,
        'resources/themes/default/web-views/users-profile/account-address.blade.php :: #shop-sidebar' => self::WHAT_NARROWS_A_LIST_IS_ONE_NATIVE_WINDOW,
        'resources/themes/default/web-views/users-profile/account-details/delivery-man-info.blade.php :: #shop-sidebar' => self::WHAT_NARROWS_A_LIST_IS_ONE_NATIVE_WINDOW,
        'resources/themes/default/web-views/users-profile/account-details/reviews.blade.php :: #shop-sidebar' => self::WHAT_NARROWS_A_LIST_IS_ONE_NATIVE_WINDOW,
        'resources/themes/default/web-views/users-profile/account-details/seller-info.blade.php :: #shop-sidebar' => self::WHAT_NARROWS_A_LIST_IS_ONE_NATIVE_WINDOW,
        'resources/themes/default/web-views/users-profile/account-details/track-order.blade.php :: #shop-sidebar' => self::WHAT_NARROWS_A_LIST_IS_ONE_NATIVE_WINDOW,
        'resources/themes/default/web-views/users-profile/account-order-details.blade.php :: #shop-sidebar' => self::WHAT_NARROWS_A_LIST_IS_ONE_NATIVE_WINDOW,
        'resources/themes/default/web-views/users-profile/account-orders.blade.php :: #shop-sidebar' => self::WHAT_NARROWS_A_LIST_IS_ONE_NATIVE_WINDOW,
        'resources/themes/default/web-views/users-profile/account-restock-requests.blade.php :: #shop-sidebar' => self::WHAT_NARROWS_A_LIST_IS_ONE_NATIVE_WINDOW,
        'resources/themes/default/web-views/users-profile/account-tickets.blade.php :: #shop-sidebar' => self::WHAT_NARROWS_A_LIST_IS_ONE_NATIVE_WINDOW,
        'resources/themes/default/web-views/users-profile/account-wishlist.blade.php :: #shop-sidebar' => self::WHAT_NARROWS_A_LIST_IS_ONE_NATIVE_WINDOW,
        'resources/themes/default/web-views/users-profile/coupons.blade.php :: #shop-sidebar' => self::WHAT_NARROWS_A_LIST_IS_ONE_NATIVE_WINDOW,
        'resources/themes/default/web-views/users-profile/inbox/index.blade.php :: #shop-sidebar' => self::WHAT_NARROWS_A_LIST_IS_ONE_NATIVE_WINDOW,
        'resources/themes/default/web-views/users-profile/refer-earn.blade.php :: #shop-sidebar' => self::WHAT_NARROWS_A_LIST_IS_ONE_NATIVE_WINDOW,
        'resources/themes/default/web-views/users-profile/refund-request.blade.php :: #shop-sidebar' => self::WHAT_NARROWS_A_LIST_IS_ONE_NATIVE_WINDOW,
        'resources/themes/default/web-views/users-profile/submit-delivery-man-review.blade.php :: #shop-sidebar' => self::WHAT_NARROWS_A_LIST_IS_ONE_NATIVE_WINDOW,
        'resources/themes/default/web-views/users-profile/submit-review.blade.php :: #shop-sidebar' => self::WHAT_NARROWS_A_LIST_IS_ONE_NATIVE_WINDOW,
        'resources/themes/default/web-views/users-profile/ticket-view.blade.php :: #shop-sidebar' => self::WHAT_NARROWS_A_LIST_IS_ONE_NATIVE_WINDOW,
        'resources/themes/default/web-views/users-profile/user-account.blade.php :: #shop-sidebar' => self::WHAT_NARROWS_A_LIST_IS_ONE_NATIVE_WINDOW,
        'resources/themes/default/web-views/users-profile/user-loyalty.blade.php :: #shop-sidebar' => self::WHAT_NARROWS_A_LIST_IS_ONE_NATIVE_WINDOW,
        'resources/themes/default/web-views/users-profile/user-wallet.blade.php :: #shop-sidebar' => self::WHAT_NARROWS_A_LIST_IS_ONE_NATIVE_WINDOW,
    ];

    /**
     * What a part of the design system does now on every page that draws it: the hook the old markup held on to => the part. Only a page that really draws the part is
     * excused, so the row of pages of a section or the bar with "save" can be drawn otherwise and cannot go.
     *
     * @var array<string, string>
     */
    private const TAKEN_OVER = [
        '.nav--tab' => ['resources/views/components/k/way.blade.php', 'resources/views/components/k/languages.blade.php'],
        '.nav--tab__next' => ['resources/views/components/k/way.blade.php', 'resources/views/components/k/languages.blade.php'],
        '.nav--tab__prev' => ['resources/views/components/k/way.blade.php', 'resources/views/components/k/languages.blade.php'],
        '.upload-file' => ['resources/views/components/k/drop.blade.php'],
        '.action-btn-wrapper' => ['resources/views/components/k/save.blade.php'],
        '.action-btn-wrapper-container' => ['resources/views/components/k/save.blade.php'],
    ];

    /**
     * The drawings of the reports are written by the page itself, with their amounts beside them; the marks a library read its figures from went with the library.
     * The amounts themselves are held by EveryReportScreenTotalsOneCurrencyAtATimeTest and its neighbours.
     *
     * @var array<string, list<string>> page => the marks of its old drawing
     */
    private const MARKS_OF_THE_OLD_DRAWINGS = [
        'resources/views/admin-views/delivery-man/list.blade.php' => ['data-off-button-text', 'data-on-button-text'],
        'resources/views/admin-views/report/seller-product-sale.blade.php' => ['#apex-line-chart', '#statistics-data', 'data-count', 'data-end', 'data-from', 'data-label', 'data-start', 'data-statistics-title', 'data-statistics-value', 'data-to', 'field currency_symbol_show_status', 'field dateType'],
        'resources/views/admin-views/transaction/order-list.blade.php' => ['#apex-line-chart', '#cash_payment', '#cash_payment_format', '#cash_payment_text', '#currency_symbol', '#digital_payment', '#digital_payment_format', '#digital_payment_text', '#dognut-pie', '#offline_payment', '#offline_payment_format', '#offline_payment_text', '#return_amount', '#return_amount_format', '#return_amount_text', '#statistics-data', '#wallet_payment', '#wallet_payment_format', '#wallet_payment_text', '.apex-legends', 'data-count', 'data-end', 'data-from', 'data-label', 'data-start', 'data-statistics-title', 'data-statistics-value', 'data-text', 'data-to', 'field currency_symbol_show_status', 'field dateType'],
        'resources/views/admin-views/transaction/expense-list.blade.php' => ['#apex-line-chart', '#statistics-data', 'data-count', 'data-end', 'data-from', 'data-label', 'data-start', 'data-statistics-title', 'data-statistics-value', 'data-to', 'field currency_symbol_show_status', 'field dateType'],
        'resources/views/admin-views/report/all-product.blade.php' => ['#apex-line-chart', '#statistics-data', 'data-count', 'data-end', 'data-from', 'data-label', 'data-start', 'data-statistics-title', 'data-statistics-value', 'data-to', 'field currency_symbol_show_status', 'field dateType'],
        'resources/views/admin-views/report/seller-earning.blade.php' => ['#already_withdrawn', '#already_withdrawn_format', '#already_withdrawn_text', '#apex-line-chart', '#currency_symbol', '#dognut-pie', '#pending_withdraw', '#pending_withdraw_format', '#pending_withdraw_text', '#statistics-data', '#withdrawable_balance', '#withdrawable_balance_format', '#withdrawable_balance_text', '.apex-legends', 'data-count', 'data-end', 'data-from', 'data-label', 'data-start', 'data-statistics-title', 'data-statistics-value', 'data-text', 'data-to', 'field currency_symbol_show_status', 'field dateType'],
        'resources/views/admin-views/report/order-index.blade.php' => ['#apex-line-chart', '#cash_payment', '#cash_payment_format', '#cash_payment_text', '#currency_symbol', '#digital_payment', '#digital_payment_format', '#digital_payment_text', '#dognut-pie', '#offline_payment', '#offline_payment_format', '#offline_payment_text', '#return_amount', '#return_amount_format', '#return_amount_text', '#statistics-data', '#wallet_payment', '#wallet_payment_format', '#wallet_payment_text', '.apex-legends', 'data-count', 'data-end', 'data-from', 'data-label', 'data-start', 'data-statistics-title', 'data-statistics-value', 'data-text', 'data-to', 'field currency_symbol_show_status', 'field dateType'],
        'resources/views/vendor-views/report/all-product.blade.php' => ['#apex-line-chart', '#statistics-data', 'data-count', 'data-end', 'data-from', 'data-label', 'data-start', 'data-statistics-title', 'data-statistics-value', 'data-to', 'field currency_symbol_show_status', 'field dateType'],
        'resources/views/vendor-views/report/order-report.blade.php' => ['#apex-line-chart', '#cash_payment', '#cash_payment_format', '#cash_payment_text', '#currency_symbol', '#digital_payment', '#digital_payment_format', '#digital_payment_text', '#dognut-pie', '#offline_payment', '#offline_payment_format', '#offline_payment_text', '#return_amount', '#return_amount_format', '#return_amount_text', '#statistics-data', '#wallet_payment', '#wallet_payment_format', '#wallet_payment_text', '.apex-legends', 'data-count', 'data-end', 'data-from', 'data-label', 'data-start', 'data-statistics-title', 'data-statistics-value', 'data-text', 'data-to', 'field currency_symbol_show_status', 'field dateType'],
        'resources/views/vendor-views/transaction/expense-list.blade.php' => ['#apex-line-chart', '#statistics-data', 'data-count', 'data-end', 'data-from', 'data-label', 'data-start', 'data-statistics-title', 'data-statistics-value', 'data-to', 'field currency_symbol_show_status', 'field dateType'],
        'resources/views/vendor-views/transaction/order-list.blade.php' => ['#apex-line-chart', '#cash_payment', '#cash_payment_format', '#cash_payment_text', '#currency_symbol', '#digital_payment', '#digital_payment_format', '#digital_payment_text', '#dognut-pie', '#offline_payment', '#offline_payment_format', '#offline_payment_text', '#return_amount', '#return_amount_format', '#return_amount_text', '#statistics-data', '#wallet_payment', '#wallet_payment_format', '#wallet_payment_text', '.apex-legends', 'data-count', 'data-end', 'data-from', 'data-label', 'data-start', 'data-statistics-title', 'data-statistics-value', 'data-text', 'data-to', 'field currency_symbol_show_status', 'field dateType'],
        'resources/views/admin-views/support-ticket/singleView.blade.php' => ['.type'],
        'resources/views/admin-views/report/admin-earning.blade.php' => ['#apex-line-chart', '#cash_payment', '#cash_payment_format', '#cash_payment_text', '#currency_symbol', '#digital_payment', '#digital_payment_format', '#digital_payment_text', '#dognut-pie', '#offline_payment', '#offline_payment_format', '#offline_payment_text', '#return_amount', '#return_amount_format', '#return_amount_text', '#statistics-data', '#wallet_payment', '#wallet_payment_format', '#wallet_payment_text', '.apex-legends', 'data-count', 'data-end', 'data-from', 'data-label', 'data-start', 'data-statistics-title', 'data-statistics-value', 'data-text', 'data-to', 'field currency_symbol_show_status', 'field dateType'],
        'resources/themes/default/auction/web-views/_search-page.blade.php' => ['.icon'],
    ];

    private const ROUTES_CHANGED_ON_PURPOSE = [
        'GET admin/marketplace/approvals | admin.marketplace.approvals.index | web, admin, actch:admin_panel, module:marketplace,people,orders,3rd_party_setup,system_settings,business_settings,sales_channels,operational_costs,storefront_lifecycle,storefront_default' => self::TWO_MORE_RIGHTS_ANSWER_HERE,
        'POST admin/marketplace/approvals/{id}/approve | admin.marketplace.approvals.approve | web, admin, actch:admin_panel, module:marketplace,people,orders,3rd_party_setup,system_settings,business_settings,sales_channels,operational_costs,storefront_lifecycle,storefront_default' => self::TWO_MORE_RIGHTS_ANSWER_HERE,
        'POST admin/marketplace/approvals/{id}/reject | admin.marketplace.approvals.reject | web, admin, actch:admin_panel, module:marketplace,people,orders,3rd_party_setup,system_settings,business_settings,sales_channels,operational_costs,storefront_lifecycle,storefront_default' => self::TWO_MORE_RIGHTS_ANSWER_HERE,
        'POST digital-product-download-otp-verify | digital-product-download-otp-verify | web, storefront, storefront.session, logUserBrowsingNavigation, maintenance_mode, guestCheck' => self::ANSWERS_A_FEW_TIMES_A_MINUTE,
        'GET api/platform-admin/v1/alerts | platform_admin.alerts.view | platform_admin, platform_admin_auth, platform_admin_can:alerts' => self::SPEAKS_THE_LANGUAGE_ASKED_FOR,
        'GET api/platform-admin/v1/alerts/{id} | platform_admin.alerts.entities | platform_admin, platform_admin_auth, platform_admin_can:alerts' => self::SPEAKS_THE_LANGUAGE_ASKED_FOR,
        'GET api/platform-admin/v1/audit-logs | platform_admin.audit_logs.view | platform_admin, platform_admin_auth, platform_admin_can:audit' => self::SPEAKS_THE_LANGUAGE_ASKED_FOR,
        'GET api/platform-admin/v1/configuration | platform_admin.configuration.view | platform_admin, platform_admin_auth, platform_admin_can:configuration' => self::SPEAKS_THE_LANGUAGE_ASKED_FOR,
        'GET api/platform-admin/v1/devices | platform_admin.devices.list | platform_admin, platform_admin_auth, platform_admin_can:alerts' => self::SPEAKS_THE_LANGUAGE_ASKED_FOR,
        'GET api/platform-admin/v1/health | platform_admin.health.view | platform_admin, platform_admin_auth, platform_admin_can:health' => self::SPEAKS_THE_LANGUAGE_ASKED_FOR,
        'GET api/platform-admin/v1/inventory | platform_admin.inventory.view | platform_admin, platform_admin_auth, platform_admin_can:inventory' => self::SPEAKS_THE_LANGUAGE_ASKED_FOR,
        'GET api/platform-admin/v1/logistics | platform_admin.logistics.view | platform_admin, platform_admin_auth, platform_admin_can:logistics' => self::SPEAKS_THE_LANGUAGE_ASKED_FOR,
        'GET api/platform-admin/v1/market-notes | platform_admin.market_notes.view | platform_admin, platform_admin_auth, platform_admin_can:market_notes, platform_admin_level:2' => self::SPEAKS_THE_LANGUAGE_ASKED_FOR,
        'GET api/platform-admin/v1/market-settings | platform_admin.market_settings.view | platform_admin, platform_admin_auth, platform_admin_can:market_settings, platform_admin_level:2' => self::SPEAKS_THE_LANGUAGE_ASKED_FOR,
        'GET api/platform-admin/v1/markets | platform_admin.markets.view | platform_admin, platform_admin_auth, platform_admin_can:markets' => self::SPEAKS_THE_LANGUAGE_ASKED_FOR,
        'GET api/platform-admin/v1/orders | platform_admin.orders.view | platform_admin, platform_admin_auth, platform_admin_can:orders' => self::SPEAKS_THE_LANGUAGE_ASKED_FOR,
        'GET api/platform-admin/v1/overview | platform_admin.overview.view | platform_admin, platform_admin_auth, platform_admin_can:overview' => self::SPEAKS_THE_LANGUAGE_ASKED_FOR,
        'GET api/platform-admin/v1/products | platform_admin.products.view | platform_admin, platform_admin_auth, platform_admin_can:products' => self::SPEAKS_THE_LANGUAGE_ASKED_FOR,
        'GET api/platform-admin/v1/reports | platform_admin.reports.view | platform_admin, platform_admin_auth, platform_admin_can:reports' => self::SPEAKS_THE_LANGUAGE_ASKED_FOR,
        'GET api/platform-admin/v1/returns | platform_admin.returns.view | platform_admin, platform_admin_auth, platform_admin_can:returns' => self::SPEAKS_THE_LANGUAGE_ASKED_FOR,
        'GET api/platform-admin/v1/seller-task-approvals | platform_admin.seller_task_approvals.view | platform_admin, platform_admin_auth, platform_admin_can:seller_task_approvals, platform_admin_level:2' => self::SPEAKS_THE_LANGUAGE_ASKED_FOR,
        'GET api/platform-admin/v1/sellers | platform_admin.sellers.view | platform_admin, platform_admin_auth, platform_admin_can:sellers' => self::SPEAKS_THE_LANGUAGE_ASKED_FOR,
        'GET api/platform-admin/v1/stock-reviews | platform_admin.stock_reviews.view | platform_admin, platform_admin_auth, platform_admin_can:stock_reviews, platform_admin_level:2' => self::SPEAKS_THE_LANGUAGE_ASKED_FOR,
        'GET api/platform-admin/v1/support-issues | platform_admin.support_issues.view | platform_admin, platform_admin_auth, platform_admin_can:support_assignment, platform_admin_level:2' => self::SPEAKS_THE_LANGUAGE_ASKED_FOR,
        'GET api/v3/seller/get-vat-tax-report-list | (none) | api, seller_api_auth, seller_market, api_lang, seller_can:finance.view' => self::SPEAKS_THE_LANGUAGE_ASKED_FOR,
        'GET api/v1/taxmodule | api.taxmodule | api, auth:sanctum' => self::THE_GUARD_OF_THE_API,
        'DELETE admin/system-setup/language/auto-translate-all/{lang} | admin.system-setup.language.auto-translate-all | web, admin, actch:admin_panel, module:system_settings, module:system_settings' => self::ASKED_BY_POST,
        'DELETE admin/system-setup/language/auto-translate/{lang} | admin.system-setup.language.auto-translate | web, admin, actch:admin_panel, module:system_settings, module:system_settings' => self::ASKED_BY_POST,
        'DELETE admin/vat-tax/update-vat-tax-data | admin.vat-tax.update | web, admin, module:business_settings' => self::ASKED_BY_POST,
        'GET account-address-delete | address-delete | web, storefront, storefront.session, logUserBrowsingNavigation, maintenance_mode, guestCheck' => self::ASKED_BY_POST,
        'GET account-delete/{id} | account-delete | web, storefront, storefront.session, logUserBrowsingNavigation, maintenance_mode, guestCheck, customer' => self::ASKED_BY_POST,
        'GET admin/blog/category/status | admin.blog.category.status-update | web, admin, module:marketing' => self::ASKED_BY_POST,
        'GET admin/coupon/status/{id}/{status} | admin.coupon.status | web, admin, actch:admin_panel, module:marketing, money.market:coupon' => self::ASKED_BY_POST,
        'GET admin/orders/add-delivery-man/{order_id}/{d_man_id} | admin.orders.add-delivery-man | web, admin, actch:admin_panel, module:orders' => self::ASKED_BY_POST,
        'GET admin/products/delete-image | admin.products.delete-image | web, admin, actch:admin_panel, module:catalog, money.market' => self::ASKED_BY_POST,
        'GET admin/seo-settings/redirects/delete | admin.seo-settings.redirects.delete | web, admin, actch:admin_panel, module:business_settings' => self::ASKED_BY_POST,
        'GET admin/seo-settings/redirects/status | admin.seo-settings.redirects.status | web, admin, actch:admin_panel, module:business_settings' => self::ASKED_BY_POST,
        'GET admin/seo-settings/robots-meta-content/delete-page | admin.seo-settings.robots-meta-content.delete-page | web, admin, actch:admin_panel, module:business_settings' => self::ASKED_BY_POST,
        'GET admin/seo-settings/sitemap-delete | admin.seo-settings.sitemap-delete | web, admin, actch:admin_panel, module:business_settings' => self::ASKED_BY_POST,
        'GET admin/seo-settings/sitemap-generate-download | admin.seo-settings.sitemap-generate-download | web, admin, actch:admin_panel, module:business_settings' => self::ASKED_BY_POST,
        'GET admin/seo-settings/sitemap-generate-upload | admin.seo-settings.sitemap-generate-upload | web, admin, actch:admin_panel, module:business_settings' => self::ASKED_BY_POST,
        'GET admin/seo-settings/templates/delete | admin.seo-settings.templates.delete | web, admin, actch:admin_panel, module:business_settings' => self::ASKED_BY_POST,
        'GET admin/seo-settings/translations/delete | admin.seo-settings.translations.delete | web, admin, actch:admin_panel, module:business_settings' => self::ASKED_BY_POST,
        'GET admin/system-setup/language/auto-translate-all/{lang} | admin.system-setup.language.auto-translate-all | web, admin, actch:admin_panel, module:system_settings, module:system_settings' => self::ASKED_BY_POST,
        'GET admin/system-setup/language/auto-translate/{lang} | admin.system-setup.language.auto-translate | web, admin, actch:admin_panel, module:system_settings, module:system_settings' => self::ASKED_BY_POST,
        'GET admin/system-setup/language/delete/{lang} | admin.system-setup.language.delete | web, admin, actch:admin_panel, module:system_settings, module:system_settings' => self::ASKED_BY_POST,
        'GET admin/vat-tax/update-vat-tax-data | admin.vat-tax.update | web, admin, module:business_settings' => self::ASKED_BY_POST,
        'GET cart/remove-all | cart.remove-all | web, storefront, storefront.session, logUserBrowsingNavigation, storefront.available' => self::ASKED_BY_POST,
        'GET customer/reward-points/convert | customer.reward-points.convert | web, storefront, storefront.session, logUserBrowsingNavigation, auth:customer' => self::ASKED_BY_POST,
        'GET delete-wishlist-all | delete-wishlist-all | web, storefront, storefront.session, logUserBrowsingNavigation, maintenance_mode, guestCheck, customer' => self::ASKED_BY_POST,
        'GET order-cancel/{id} | order-cancel | web, storefront, storefront.session, logUserBrowsingNavigation, maintenance_mode, guestCheck, customer' => self::ASKED_BY_POST,
        'GET product-compare/delete | product-compare.delete | web, storefront, storefront.session, logUserBrowsingNavigation, maintenance_mode, guestCheck, storefront.available' => self::ASKED_BY_POST,
        'GET product-compare/delete-all | product-compare.delete-all | web, storefront, storefront.session, logUserBrowsingNavigation, maintenance_mode, guestCheck, storefront.available' => self::ASKED_BY_POST,
        'GET support-ticket/close/{id} | support-ticket.close | web, storefront, storefront.session, logUserBrowsingNavigation, maintenance_mode, guestCheck, customer' => self::ASKED_BY_POST,
        'GET support-ticket/delete/{id} | support-ticket.delete | web, storefront, storefront.session, logUserBrowsingNavigation, maintenance_mode, guestCheck, customer' => self::ASKED_BY_POST,
        'GET user-restock-request-delete | user-restock-request-delete | web, storefront, storefront.session, logUserBrowsingNavigation, maintenance_mode, guestCheck, customer' => self::ASKED_BY_POST,
        'GET vendor/coupon/update-status/{id}/{status} | vendor.coupon.update-status | web, maintenance_mode, actch:admin_panel, seller, seller_staff_access, seller_panel_market, money.market:seller-coupon' => self::ASKED_BY_POST,
        'GET vendor/orders/add-delivery-man/{order_id}/{d_man_id} | vendor.orders.add-delivery-man | web, maintenance_mode, actch:admin_panel, seller, seller_staff_access, seller_panel_market' => self::ASKED_BY_POST,
        'GET vendor/products/delete-image | vendor.products.delete-image | web, maintenance_mode, actch:admin_panel, seller, seller_staff_access, seller_panel_market, money.market:seller-product' => self::ASKED_BY_POST,
        'GET vendor/reviews/update-status/{id}/{status} | vendor.reviews.update-status | web, maintenance_mode, actch:admin_panel, seller, seller_staff_access, seller_panel_market' => self::ASKED_BY_POST,
        'GET vendor/shop/payment-information/delete/{id?} | vendor.shop.payment-information.delete | web, maintenance_mode, actch:admin_panel, seller, seller_staff_access, seller_panel_market, seller_market_named:panel,vendor_withdraw_method_infos' => self::ASKED_BY_POST,
        'OPTIONS admin/system-setup/language/auto-translate-all/{lang} | admin.system-setup.language.auto-translate-all | web, admin, actch:admin_panel, module:system_settings, module:system_settings' => self::ASKED_BY_POST,
        'OPTIONS admin/system-setup/language/auto-translate/{lang} | admin.system-setup.language.auto-translate | web, admin, actch:admin_panel, module:system_settings, module:system_settings' => self::ASKED_BY_POST,
        'OPTIONS admin/vat-tax/update-vat-tax-data | admin.vat-tax.update | web, admin, module:business_settings' => self::ASKED_BY_POST,
        'PATCH admin/system-setup/language/auto-translate-all/{lang} | admin.system-setup.language.auto-translate-all | web, admin, actch:admin_panel, module:system_settings, module:system_settings' => self::ASKED_BY_POST,
        'PATCH admin/system-setup/language/auto-translate/{lang} | admin.system-setup.language.auto-translate | web, admin, actch:admin_panel, module:system_settings, module:system_settings' => self::ASKED_BY_POST,
        'PATCH admin/vat-tax/update-vat-tax-data | admin.vat-tax.update | web, admin, module:business_settings' => self::ASKED_BY_POST,
        'PUT admin/system-setup/language/auto-translate-all/{lang} | admin.system-setup.language.auto-translate-all | web, admin, actch:admin_panel, module:system_settings, module:system_settings' => self::ASKED_BY_POST,
        'PUT admin/system-setup/language/auto-translate/{lang} | admin.system-setup.language.auto-translate | web, admin, actch:admin_panel, module:system_settings, module:system_settings' => self::ASKED_BY_POST,
        'PUT admin/vat-tax/update-vat-tax-data | admin.vat-tax.update | web, admin, module:business_settings' => self::ASKED_BY_POST,
    ];

    /**
     * The seller centre had a table, a drawer and rows of filters of its own. Its pages are drawn with the parts of the panels now: the list asks and searches by the
     * part data-view and the drawer partials/_asks (the same names in the same address, each question named once by TableFilters), a drawer is closed by its own
     * script, and what the old table could say about a role was never said by any page of the centre -- a page without the right is shut by its route and answered by
     * seller-views/permission-denied. The diary asks what a line is about before the page is drawn (App\Services\SellerCenter\Diary), and the sheet of
     * parts shows the parts and no longer the forms of the old ones.
     *
     * @var array<string, list<string>>
     */
    private const WHAT_THE_CENTRE_DRAWS_WITH_THE_PARTS_OF_THE_PANELS = [
        'resources/views/seller-views/audit/index.blade.php' => ['when $entry[\'subject_type\']', 'when $hiddenByRole', 'when $state === \'permission\''],
        'resources/views/seller-views/automation/history.blade.php' => ['data-sc-drawer-scrim', 'when $hiddenByRole', 'when $state === \'permission\''],
        'resources/views/seller-views/automation/index.blade.php' => ['when $hiddenByRole', 'when $state === \'permission\''],
        'resources/views/seller-views/automation/preview.blade.php' => ['when $hiddenByRole', 'when $state === \'permission\''],
        'resources/views/seller-views/foundation.blade.php' => ['address vendor/dashboard', 'field size', 'field {{ $name }}', 'form GET the page itself', 'route seller.home', 'field q', 'field {{ $field[\'key\'] }}', 'form GET {{ $field[\'action\'] ?? url()->current() }}', 'form GET {{ $searchUrl }}', 'when ($field[\'type\'] ?? \'text\') === \'enum\' && !empty($field[\'options\'])', 'when $hiddenByRole', 'when $state === \'permission\''],
        'resources/views/seller-views/inventory/index.blade.php' => ['field q', 'field {{ $field[\'key\'] }}', 'form GET {{ $field[\'action\'] ?? url()->current() }}', 'form GET {{ $searchUrl }}', 'when ($field[\'type\'] ?? \'text\') === \'enum\' && !empty($field[\'options\'])', 'when $hiddenByRole', 'when $state === \'permission\''],
        'resources/views/seller-views/inventory/movements.blade.php' => ['when $hiddenByRole', 'when $state === \'permission\''],
        'resources/views/seller-views/issues/index.blade.php' => ['field q', 'field {{ $field[\'key\'] }}', 'form GET {{ $field[\'action\'] ?? url()->current() }}', 'form GET {{ $searchUrl }}', 'when ($field[\'type\'] ?? \'text\') === \'enum\' && !empty($field[\'options\'])', 'when $hiddenByRole', 'when $state === \'permission\''],
        'resources/views/seller-views/orders/index.blade.php' => ['field q', 'field {{ $field[\'key\'] }}', 'form GET {{ $field[\'action\'] ?? url()->current() }}', 'form GET {{ $searchUrl }}', 'when ($field[\'type\'] ?? \'text\') === \'enum\' && !empty($field[\'options\'])', 'when $hiddenByRole', 'when $state === \'permission\''],
        'resources/views/seller-views/products/index.blade.php' => ['field q', 'field {{ $field[\'key\'] }}', 'form GET {{ $field[\'action\'] ?? url()->current() }}', 'form GET {{ $searchUrl }}', 'when ($field[\'type\'] ?? \'text\') === \'enum\' && !empty($field[\'options\'])', 'when $hiddenByRole', 'when $state === \'permission\''],
    ];

    /**
     * The rooms of the account, drawn anew. What every one of them lost is one thing: the list of rooms used to carry the deleting of the account with it, and that stands
     * in the profile now, in a window of its own (`route account-delete`, `data-message`, `data-route`). The other marks opened and closed windows of the library of the old
     * theme, or were its names for a part; the same forms, fields and conditions stand in the parts these pages share: `_account-ledger` (what moved, with its filter),
     * `_account-letters` and `_account-writing-line` (a talk and a ticket), `address/_account-address-form` and the card of a product.
     *
     * @var array<string, list<string>> page => the marks it no longer carries itself
     */
    private const WHAT_THE_ROOMS_OF_THE_ACCOUNT_SHARE = [
        'resources/themes/default/web-views/users-profile/account-address-edit.blade.php' => ['data-message', 'data-route', 'route account-delete', 'when $country_restrict_status'],
        'resources/themes/default/web-views/users-profile/account-address.blade.php' => ['#name', 'data-dismiss', 'data-link', 'data-message', 'data-route', 'data-target', 'data-toggle', 'opens #exampleModal', 'route account-delete'],
        'resources/themes/default/web-views/users-profile/account-details/delivery-man-info.blade.php' => ['data-message', 'route account-delete'],
        'resources/themes/default/web-views/users-profile/account-details/reviews.blade.php' => ['data-message', 'route account-delete'],
        'resources/themes/default/web-views/users-profile/account-details/seller-info.blade.php' => ['data-message', 'route account-delete'],
        'resources/themes/default/web-views/users-profile/account-details/track-order.blade.php' => ['data-message', 'route account-delete'],
        'resources/themes/default/web-views/users-profile/account-order-details.blade.php' => ['route account-delete'],
        'resources/themes/default/web-views/users-profile/account-orders.blade.php' => ['data-message', 'data-route', 'route account-delete'],
        'resources/themes/default/web-views/users-profile/account-restock-requests.blade.php' => ['.discounted-unit-price', '.product-total-unit-price', 'data-id', 'data-message', 'data-route', 'route account-delete', 'when getProductPriceByType(product: $restockProduct?->product, type: \'discount\', result: \'value\') > 0', 'when getWebConfig(name: \'product_brand\')'],
        'resources/themes/default/web-views/users-profile/account-tickets.blade.php' => ['.custom-select', '.filearray', '.get-view-by-onclick', 'data-dismiss', 'data-link', 'data-message', 'data-route', 'data-target', 'data-toggle', 'file attachmentfiles', 'form POST {{route(\'ticket-submit\')}}', 'opens #open-ticket', 'route account-delete'],
        'resources/themes/default/web-views/users-profile/account-wishlist.blade.php' => ['data-id', 'data-message', 'data-route', 'route account-delete', 'route brand-products', 'when $brand_setting && $product->product_type != \'digital\' && $product->brand', 'when getProductPriceByType(product: $product, type: \'discount\', result: \'value\') > 0'],
        'resources/themes/default/web-views/users-profile/coupons.blade.php' => ['data-message', 'data-route', 'data-value', 'route account-delete', 'when $item->coupon_type != "free_delivery" && $item->discount_type == "amount"', 'when $item->coupon_type != "free_delivery" && $item->discount_type == "percentage"', 'when $item->coupon_type == "free_delivery"'],
        'resources/themes/default/web-views/users-profile/inbox/index.blade.php' => ['#bar', '#get-file-icon', '#get-video-preview-icon', '#message-media-error', '#msgInputValue', '#select-file', '#select-media', '#selected-files-container', '#selected-media-container', '.chat_ib', '.circle-progress', '.file-array', '.get-ajax-message-view', '.image', '.image-array', '.imgView-item', '.imgView-owl-next', '.imgView-owl-prev', '.imgView-slider', '.imgViewModal', '.modal_video-play-btn', '.pdf-file-name', '.text', '.uploaded-file-item', 'data-default-icon', 'data-dismiss', 'data-icon', 'data-index', 'data-message', 'data-route', 'data-target', 'data-text', 'data-toggle', 'data-type', 'data-user-id', 'data-word-icon', 'field message', 'file select-file', 'file select-media', 'form GET the page itself', 'opens #imgViewModal{{ $message->id }}', 'route account-delete', 'when $userType == \'admin\''],
        'resources/themes/default/web-views/users-profile/refer-earn.blade.php' => ['address /', 'data-message', 'data-route', 'route account-delete'],
        'resources/themes/default/web-views/users-profile/refund-request.blade.php' => ['data-message', 'data-route', 'route account-delete'],
        'resources/themes/default/web-views/users-profile/submit-delivery-man-review.blade.php' => ['data-message', 'data-route', 'route account-delete'],
        'resources/themes/default/web-views/users-profile/submit-review.blade.php' => ['data-message', 'route account-delete'],
        'resources/themes/default/web-views/users-profile/ticket-view.blade.php' => ['#selected-files-container', '.filearray', 'data-message', 'data-route', 'field comment', 'file f_p_v_up1', 'form POST the page itself', 'route account-delete', 'when $ticket->status != \'close\''],
        'resources/themes/default/web-views/users-profile/user-account.blade.php' => ['.password-error', 'data-message', 'data-placement', 'data-route', 'data-toggle', 'form POST {{route(\'user-update\')}}'],
        'resources/themes/default/web-views/users-profile/user-loyalty.blade.php' => ['#filterCloseBtn', '.icon-absolute-on-right', '.transaction-filter_dropdown', 'data-dismiss', 'data-message', 'data-route', 'data-target', 'data-toggle', 'form GET {{ route(\'loyalty\') }}', 'opens #convertToCurrency', 'route account-delete', 'when $walletStatus == 1 && $loyaltyPointStatus == 1'],
        'resources/themes/default/web-views/users-profile/user-wallet.blade.php' => ['#filterCloseBtn', '.icon-absolute-on-right', '.transaction-filter_dropdown', 'data-dismiss', 'data-message', 'data-placement', 'data-route', 'data-target', 'data-toggle', 'form GET {{ route(\'wallet\') }}', 'opens #addFundToWallet', 'route account-delete', 'when !$addFundsToWalletStatus || count($addFundBonusList) <= 0', 'when $bonus->bonus_type == \'percentage\'', 'when $item[\'transaction_type\'] == \'add_fund\'', 'when $item[\'transaction_type\'] == \'add_fund_by_admin\'', 'when $item[\'transaction_type\'] == \'loyalty_point\'', 'when $item[\'transaction_type\'] == \'order_place\'', 'when request()->has(\'type\')'],
    ];

    // The question of a switch draws a lamp that lights up or goes out, on every page alike; no script reads these two pictures any more.
    private const PICTURES_OF_THE_OLD_QUESTION = ['data-on-image', 'data-off-image'];

    // One page's own script named each of these, and the page is drawn anew without it: on every other page they have only ever been a look.
    private const CLASSES_NO_SCRIPT_NAMES_ANY_LONGER = ['.generate_btn_wrapper', '.upload-file__input'];

    public function test_no_page_loses_a_control(): void
    {
        $now = PageInventory::of(root: base_path());
        $lost = array_values(array_filter(
            PageInventory::lost(before: FeaturePreservation::pagesBefore(), now: $now),
            static fn (string $line): bool => !self::isTakenOver(line: $line, now: $now),
        ));

        $gone = [...array_keys(self::GONE_ON_PURPOSE), ...self::marksOfTheOldDrawings()];

        $this->assertSame([], array_values(array_diff($lost, $gone)), 'a page can do less than before the redesign');
        $this->assertSame([], array_values(array_diff($gone, $lost)), 'declared as gone and still there; take it off the list');
    }

    /** @return list<string> */
    private static function marksOfTheOldDrawings(): array
    {
        $lines = [];

        foreach (array_merge_recursive(self::MARKS_OF_THE_OLD_DRAWINGS, self::WHAT_THE_ROOMS_OF_THE_ACCOUNT_SHARE, self::WHAT_THE_CENTRE_DRAWS_WITH_THE_PARTS_OF_THE_PANELS) as $page => $marks) {
            array_push($lines, ...array_map(static fn (string $mark): string => $page . ' :: ' . $mark, $marks));
        }

        return $lines;
    }

    public function test_a_hook_is_taken_over_only_on_a_page_that_draws_the_part(): void
    {
        $page = 'resources/views/admin-views/a.blade.php';
        $part = 'resources/views/admin-views/partials/b.blade.php';
        $draws = [$page => ['in' => [$part], 'has' => []], $part => ['in' => [self::TAKEN_OVER['.nav--tab'][0]], 'has' => []]];

        $this->assertTrue(self::isTakenOver(line: $page . ' :: .nav--tab', now: $draws));
        $this->assertFalse(self::isTakenOver(line: $page . ' :: .action-btn-wrapper', now: $draws));
        $this->assertFalse(self::isTakenOver(line: $page . ' :: route admin.a.export', now: $draws));
        $this->assertFalse(self::isTakenOver(line: $page . ' :: .nav--tab', now: [$page => ['in' => [], 'has' => []]]));
    }

    /** @param array<string, array{in: list<string>, has: list<string>}> $now */
    private static function isTakenOver(string $line, array $now): bool
    {
        [$page, $gone] = explode(' :: ', $line, 2);

        return in_array($gone, [...self::PICTURES_OF_THE_OLD_QUESTION, ...self::CLASSES_NO_SCRIPT_NAMES_ANY_LONGER], true) || array_any(
            array: self::TAKEN_OVER[$gone] ?? [],
            callback: static fn (string $part): bool => PageInventory::draws(inventory: $now, page: $page, file: $part),
        );
    }

    public function test_no_route_is_lost_or_guarded_differently(): void
    {
        $lost = array_values(array_diff(FeaturePreservation::routesBefore(), $this->routesWithoutTheGuardsAddedSince()));

        $this->assertSame([], array_values(array_diff($lost, array_keys(self::ROUTES_CHANGED_ON_PURPOSE))), 'a route is gone, renamed or has other middleware');
    }

    public function test_what_is_asked_by_post_now_keeps_its_address_its_name_and_its_guards(): void
    {
        $asPost = array_map(static fn (string $line): string => preg_replace('/^\w+ /', 'POST ', $line), array_keys(self::ROUTES_CHANGED_ON_PURPOSE, self::ASKED_BY_POST, true));

        $this->assertSame([], array_values(array_diff($asPost, $this->routesWithoutTheGuardsAddedSince())));
    }

    /** @return list<string> every route as it stands, and those that were given a guard more without that one */
    private function routesWithoutTheGuardsAddedSince(): array
    {
        $added = [];
        foreach (require base_path(self::GUARDS_ADDED_SINCE) as $guard => $where) {
            foreach ($where['on'] as $address) {
                $added[$address][] = $guard;
            }
        }

        $missing = [];
        $routes = array_map(static function (string $line) use ($added, &$missing): string {
            [$address, $name, $guards] = explode(' | ', $line, 3);
            $guards = explode(', ', $guards);
            $mine = $added[$address] ?? [];
            array_push($missing, ...array_map(static fn (string $guard): string => "$address | $guard", array_diff($mine, $guards)));

            return "$address | $name | " . implode(', ', array_diff($guards, $mine));
        }, RouteInventory::lines());

        $this->assertSame([], $missing, 'listed with a guard that was added, and it is not there any more');

        return $routes;
    }

    public function test_the_baseline_is_the_whole_of_the_panels_and_the_shop(): void
    {
        $before = FeaturePreservation::pagesBefore();
        $orders = PageInventory::holds(inventory: $before, page: 'resources/views/admin-views/order/list.blade.php');

        $this->assertGreaterThan(1500, count($before));
        $this->assertGreaterThan(2400, count(FeaturePreservation::routesBefore()));
        foreach (['route admin.orders.export-excel', 'route admin.orders.bulk-status', 'field payment_status[]', 'opens #offcanvasOrderFilter', '#from_date'] as $control) {
            $this->assertContains($control, $orders);
        }
    }

    public function test_a_control_that_moves_within_its_page_is_kept_and_one_that_goes_is_named(): void
    {
        $page = 'resources/views/admin-views/a.blade.php';
        $part = 'resources/views/admin-views/partials/b.blade.php';
        $before = [$page => ['in' => [$part], 'has' => ['field name']], $part => ['in' => [], 'has' => ['route admin.a.export']]];

        $this->assertSame([], PageInventory::lost(before: $before, now: [$page => ['in' => [], 'has' => ['field name', 'route admin.a.export']]]));
        $this->assertSame(
            [$page . ' :: route admin.a.export'],
            PageInventory::lost(before: $before, now: [$page => ['in' => [], 'has' => ['field name']], $part => $before[$part]]),
        );
        $this->assertSame([$page . ' :: the whole page'], PageInventory::lost(before: $before, now: [$part => $before[$part]]));
    }

    public function test_the_matrix_has_a_line_for_every_page(): void
    {
        $matrix = (string) file_get_contents(base_path(FeaturePreservation::MATRIX));

        foreach (PageInventory::pages(FeaturePreservation::pagesBefore()) as $page) {
            $this->assertStringContainsString('| `' . str_replace(['resources/views/', 'resources/themes/default/', '.blade.php'], '', $page) . '` |', $matrix);
        }
    }
}
