<!-- feature-intro -->
Forest adds more than 200 Twig functions, filters and tests to Craft for the template jobs that turn up on every project, from class names and colours to phone links, calendar links and tables of contents. Install it once and they're in every template, with nothing to configure and no macro file to carry from site to site.
<!-- feature-intro-end -->

<!-- feature-media -->
## Build an event page from the fields you already have

An event page is mostly small jobs. The date needs to get into a calendar, the video someone pasted needs to become an embed, and the phone number typed into a field needs to become a link that actually dials. Forest handles each one in a line of Twig, straight from your entry fields.

`calendar_link` builds links for Google, Yahoo, Outlook and Office, plus a downloadable ICS file for everything else. `media_embed` turns a YouTube or Vimeo URL into a privacy-friendly embed, `phone_link` only returns a link when the number is valid, and `obfuscate_email` keeps the contact address working for visitors while giving simple harvesting bots nothing readable.

![An event page for a community garden's planting day, with add-to-calendar buttons, an embedded YouTube video, a phone link and an email link, each outlined and labelled with the Forest function that rendered it](../screenshots/event-page.png)
<!-- feature-media-end -->

<!-- feature-media -->
## Give long articles a reading time, a table of contents and linkable headings

Guides and articles collect the same extras, and they can all come from one rich text field. `read_time` works out how long the article takes, `table_of_contents` lists its headings with subheadings nested beneath them, and `heading_anchors` gives every heading an ID and a link, keeping any IDs your editors set themselves.

Rich text goes in as HTML and comes out as HTML, so there's no `|raw` to remember. Forest can also trim an article to an excerpt that ends on a whole word with its tags still balanced, keep the last two words of a heading together, add smart quotes and hyphenate long words by language.

![A gardening guide with a three-minute reading time, an "On this page" list linking to its four sections and a heading with an anchor link beside it](../screenshots/article-page.png)
<!-- feature-media-end -->

<!-- feature-section media-size="large" -->
## Fall back past empty values with one operator

Twig's `??` only steps in when a value is missing or `null`. A Dropdown field with nothing selected, a filtered value that comes back as an empty string or a list with nothing in it all get straight past it, and the page prints an empty badge where the fallback should have been.

Forest's `???` operator treats empty as empty. It moves on when the left side is an empty string, an empty array, an empty relation field or `false`, while `0` still counts as a real value, so a price or a stock level of zero prints as you'd expect. Chain as many fallbacks as you like, and each one is only evaluated when it's needed.

![Template lines comparing ?? and ??? on an event with no type selected and a product with zero stock, above two event cards, one missing its badge and one showing the General fallback](../screenshots/empty-fallbacks.png)
<!-- feature-section-end -->

<!-- feature-media -->
## Work out a palette from one brand colour

A brand colour often lives in a global set or a site setting, where your stylesheet can't reach it. Give Forest that one value and it can darken it for a hover state, tint it for a banner and fade it for an overlay, right where you print your CSS variables.

`contrast` returns the WCAG contrast ratio between two colours, so a template can choose light or dark text for whatever colour an editor picks. Colours convert between hex, RGB, HSL and OKLCH along the way.

![Template lines turning the brand colour #2f6f4f into a darker hover colour, a pale tint and a contrast ratio of 5.99 on white, above two buttons and a banner that use those colours](../screenshots/colours.png)
<!-- feature-media-end -->

<!-- feature-section media-size="large" -->
## Add your own Twig utilities from a config file

Every project ends up needing a few helpers of its own, like a stock label, a link into a ticketing system or a check for weekend opening hours. Normally that means a module, an entry in `config/app.php` and a Twig extension class, all for one line of logic.

With Forest, you add functions, filters, tests and globals to `config/forest.php` and they're available in every template. Named arguments and defaults come straight from your PHP, and whatever your helpers return is escaped like any other Twig value unless you say otherwise.

![A config/forest.php file defining a stock label filter, a weekend test and a support phone number, the shop template that uses them, and the plant shop page it renders with stock labels and weekend opening hours](../screenshots/custom-utilities.png)
<!-- feature-section-end -->

<!-- feature-grid -->
- :icon[brackets-angle] **Conditional class names** Build a class attribute from strings, lists and conditions with `cx()`, and let `tailwind_merge` resolve conflicting Tailwind 3 or Tailwind 4 utilities so an override wins over the default.
- :icon[calendar-week] **Business days and schedules** Add or count business days using regional public holiday calendars, compare and split date ranges, and preview the next runs of a cron schedule.
- :icon[phone] **Phone numbers in one format** Parse, validate and format phone numbers for any region, however editors typed them, with the numbering data bundled so nothing is looked up online.
- :icon[html] **Rich text for emails and exports** Select and change parts of rich-text HTML, remove empty tags, inline CSS for email templates and convert HTML to Markdown.
- :icon[vector] **SVG titles, sizes and colours** Give an inline SVG a title, a size and extra attributes, swap its colours for `currentColor` and build references to icon sprites.
- :icon[ruler-measure] **Numbers and units** Print compact numbers such as 1.2M, clamp values to a range, convert physical units and show fractions like 1 1/2 in.
- :icon[letter-case] **Labels and text clean-up** Turn handles into readable labels, pluralise words, highlight search terms, mask sensitive values and tidy whitespace, without splitting an accented letter or an emoji in half.
- :icon[text-recognition] **Word counts and readability** Count words and sentences, shorten text to a word limit, show the text around a search term and score how readable a piece of writing is.
- :icon[link] **URLs and paths** Take apart and rebuild URLs, query strings and file paths without string concatenation.
- :icon[braces] **Nested data and sorting** Read and set nested values by path, sort lists by a computed value or an order an editor chose, and compare two lists to find what's missing from one.
- :icon[checklist] **Format checks and conversions** Test whether a value is an email address, URL, IP address, JSON or UUID before a template relies on it, and read or write CSV, XML and Base32.
- :icon[regex] **Regular expressions** Match, split and replace text with regular expressions, and get a plain error message when a pattern is invalid.
- :icon[file-zip] **Minification** Minify HTML, CSS and JavaScript, including a captured block of a template.
- :icon[device-mobile] **Device detection** Check for phones, tablets, platforms and browsers on the current request, for app download links and device-specific hints.
- :icon[message-off] **Word screening** Detect or mask words from your own list, or from a bundled English list, in text that visitors submit.
<!-- feature-grid-end -->

<!-- feature-section -->
## Works alongside the plugins you already use

Forest has no control panel screens and nothing to set up. If another plugin already uses a name, that plugin keeps it and Forest's function stays reachable through the `forest` global, so installing Forest doesn't change what an existing template prints. Run `php craft forest/extensions` to see any names that are shared on your site, and check [Other Plugins](https://verbb.io/craft-plugins/forest/docs/get-started/other-plugins) for the Forest names that match Twig features from plugins you may already have installed.

Every function, filter and test is listed in the [reference](https://verbb.io/craft-plugins/forest/docs/reference/functions-filters-and-tests) with its signature, and the user guides build complete examples, from [article navigation](https://verbb.io/craft-plugins/forest/docs/user-guides/article-navigation) to [styled email content](https://verbb.io/craft-plugins/forest/docs/user-guides/styled-email-content).
<!-- feature-section-end -->
