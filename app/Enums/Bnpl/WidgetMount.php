<?php

namespace App\Enums\Bnpl;

/** How a provider's own widget is put on a page. Whoever draws the page needs to know these three ways and nothing about any one provider. */
enum WidgetMount: string
{
    /** The script gives a class: `new Name({selector, ...inputs})`, called again when the price changes. */
    case CONSTRUCTOR = 'constructor';

    /** The script gives a tag: `<name ...inputs>`, its attributes changed when the price changes. */
    case ELEMENT = 'element';

    /** The script tag carries the inputs as `data-*` and draws where it stands: put in again when the price changes. */
    case SCRIPT = 'script';
}
