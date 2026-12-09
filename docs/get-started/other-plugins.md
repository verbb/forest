# Other Plugins

Forest covers Twig features from a number of other Craft plugins. If your templates use one of these plugins, the tables below show the matching Forest name. Arguments and results can differ, so check the Forest guide for a feature before relying on it.

## When Both Are Installed

Forest works alongside these plugins. When Forest and another plugin register the same name, the other plugin keeps it, and [Name Clashes](../feature-tour/usage.md#name-clashes) explains how to reach Forest's version. Run `php craft forest/extensions` to see which names on your site belong to whom. The exception is Tailwind Merge, which needs a version of a shared package that conflicts with Forest's, so Composer can't install both.

## Plugins

### Calendar Links

[Calendar Links on the Plugin Store](https://plugins.craftcms.com/calendar-links)

#### Variables and Methods

| Calendar Links | Forest |
| --- | --- |
| `craft.calendarLinks.create()` | `calendar_link()` |
| `link.google()` | `calendar_link(event, 'google')` |
| `link.yahoo()` | `calendar_link(event, 'yahoo')` |
| `link.webOutlook()` | `calendar_link(event, 'webOutlook')` |
| `link.webOffice()` | `calendar_link(event, 'webOffice')` |
| `link.ics()` | `calendar_link(event, 'ics')` |

### Classnames

[Classnames on the Plugin Store](https://plugins.craftcms.com/classnames)

#### Functions

| Classnames | Forest |
| --- | --- |
| `classNames()` | `cx()` |
| `cx()` | `cx()` |

### Collections

[Collections on the Plugin Store](https://plugins.craftcms.com/collections)

#### Settings

| Collections | Forest |
| --- | --- |
| `macros` | `collectionMacros` |

### Color Mixer

[Color Mixer on the Plugin Store](https://plugins.craftcms.com/craft-color-mixer)

#### Filters

| Color Mixer | Forest |
| --- | --- |
| `\|toHex` | `\|color('hex')` |
| `\|toHexa` | `\|color('hexa')` |
| `\|toHsl` | `\|color('hsl')` |
| `\|toHsla` | `\|color('hsla')` |
| `\|toHsv` | `\|color('hsv')` |
| `\|toRgb` | `\|color('rgb')` |
| `\|toRgba` | `\|color('rgba')` |
| `\|toCmyk` | `\|color('cmyk')` |
| `\|toOklch` | `\|color('oklch')` |
| `\|saturate` | `\|saturate` |
| `\|desaturate` | `\|desaturate` |
| `\|grayscale` | `\|grayscale` |
| `\|lighten` | `\|lighten` |
| `\|darken` | `\|darken` |
| `\|brighten` | `\|brighten` |
| `\|mix` | `\|mix` |
| `\|tint` | `\|tint` |
| `\|shade` | `\|shade` |
| `\|fade` | `\|fade` |
| `\|fadeIn` | `\|fade_in` |
| `\|fadeOut` | `\|fade_out` |
| `\|complementary` | `\|complement` |
| `\|isLight` | `is light_color` |
| `\|isDark` | `is dark_color` |

Color Mixer drops the alpha of eight-digit hex such as `#ff000080` when it converts or adjusts the colour. Forest composites it against white, as both plugins do for `rgba()`, so `'#ff000080' | color('rgb')` gives `rgb(255,127,127)` rather than `rgb(255,0,0)`. Ask for `hexa`, `rgba` or `hsla` to keep the transparency.

### Craft Email Obfuscator

[Craft Email Obfuscator on the Plugin Store](https://plugins.craftcms.com/craft-emailobfuscator)

#### Filters

| Craft Email Obfuscator | Forest |
| --- | --- |
| `\|obfuscateEmail` | `\|obfuscate_html` |

### Curses!

[Curses! on the Plugin Store](https://plugins.craftcms.com/curses)

#### Filters

| Curses! | Forest |
| --- | --- |
| `\|maskProfanity` | `\|profanity_mask` |
| `\|hasProfanity` | `\|profanity_has` |

#### Functions

| Curses! | Forest |
| --- | --- |
| `hasProfanity()` | `profanity_has()` |

#### Variables and Methods

| Curses! | Forest |
| --- | --- |
| `craft.curses.hasProfanity()` | `profanity_has()` |
| `craft.curses.maskProfanity()` | `profanity_mask()` |

### Datastone obfuscate

[Datastone obfuscate on the Plugin Store](https://plugins.craftcms.com/datastone-obfuscate)

#### Filters

| Datastone obfuscate | Forest |
| --- | --- |
| `\|obfuscate` | `\|obfuscate` |
| `\|obfuscateEmail` | `\|obfuscate` |
| `\|obfuscateMailTo` | `\|obfuscate_email` |

#### Variables and Methods

| Datastone obfuscate | Forest |
| --- | --- |
| `craft.obfuscator.obfuscate()` | `obfuscate()` |
| `craft.obfuscator.email()` | `obfuscate()` |
| `craft.obfuscator.mailto()` | `obfuscate_email()` |

### Device Detect

[Device Detect on the Plugin Store](https://plugins.craftcms.com/device-detect)

#### Variables and Methods

| Device Detect | Forest |
| --- | --- |
| `craft.deviceDetect.isMobile()` | `device_is('mobile')` |
| `craft.deviceDetect.isTablet()` | `device_is('tablet')` |
| `craft.deviceDetect.isPhone()` | `device_is('phone')` |
| `craft.deviceDetect.isiPad()` | `device_is('iPad')` |
| `craft.deviceDetect.isiOS()` | `device_is('iOS')` |
| `craft.deviceDetect.isiPadOS()` | `device_is('iPadOS')` |
| `craft.deviceDetect.isAndroidOS()` | `device_is('AndroidOS')` |

### Empty Coalesce

[Empty Coalesce on the Plugin Store](https://plugins.craftcms.com/empty-coalesce)

#### Operators

| Empty Coalesce | Forest |
| --- | --- |
| `???` | `???` |

### Excerptify

[Excerptify on the Plugin Store](https://plugins.craftcms.com/craft-excerptify)

#### Filters

| Excerptify | Forest |
| --- | --- |
| `\|excerptify` | `\|html_excerpt` |

### Expressive

[Expressive on the Plugin Store](https://plugins.craftcms.com/expressive)

#### Filters

| Expressive | Forest |
| --- | --- |
| `\|preg_filter` | `\|regex_filter` |
| `\|preg_grep` | `\|regex_grep` |
| `\|preg_last_error` | `\|regex_result` |
| `\|preg_match` | `\|regex_match` |
| `\|preg_match_first` | `\|regex_match` |
| `\|preg_match_all` | `\|regex_matches` |
| `\|preg_quote` | `\|regex_escape` |
| `\|preg_replace` | `\|regex_replace` |
| `\|preg_replace_callback` | `\|regex_replace` |
| `\|preg_replace_callback_array` | `\|regex_replace_callbacks` |
| `\|preg_split` | `\|regex_split` |

#### Functions

| Expressive | Forest |
| --- | --- |
| `preg_filter()` | `regex_filter()` |
| `preg_grep()` | `regex_grep()` |
| `preg_last_error()` | `regex_result()` |
| `preg_match()` | `regex_match()` |
| `preg_match_first()` | `regex_match()` |
| `preg_match_all()` | `regex_matches()` |
| `preg_quote()` | `regex_escape()` |
| `preg_replace()` | `regex_replace()` |
| `preg_replace_callback()` | `regex_replace()` |
| `preg_replace_callback_array()` | `regex_replace_callbacks()` |
| `preg_split()` | `regex_split()` |

### Minify

[Minify on the Plugin Store](https://plugins.craftcms.com/minify)

#### Tags

| Minify | Forest |
| --- | --- |
| `{% minify %}` | `{% apply minify %}` |

### MobileDetect

[MobileDetect on the Plugin Store](https://plugins.craftcms.com/mobile-detect)

#### Variables and Methods

| MobileDetect | Forest |
| --- | --- |
| `craft.mobileDetect.isMobile()` | `device_is('mobile')` |
| `craft.mobileDetect.isTablet()` | `device_is('tablet')` |
| `craft.mobileDetect.isPhone()` | `device_is('phone')` |
| `craft.mobileDetect.is()` | `device_is(rule)` |
| `craft.mobileDetect.is*()` | `device_is('*')` |
| `craft.mobileDetect.match()` | `regex_match()` |
| `craft.mobileDetect.version()` | `device_version()` |
| `craft.mobileDetect.getVersion()` | `device_data('version')` |

`device_version` returns `null` where MobileDetect's `version()` returns `false`, so a check such as `{% if device_version('iOS') %}` works the same way. On a Mac, MobileDetect returns `X` for the iOS version because its pattern matches “OS X”. Forest returns `null` there.

### Obfuscator

[Obfuscator on the Plugin Store](https://plugins.craftcms.com/obfuscator)

#### Filters

| Obfuscator | Forest |
| --- | --- |
| `\|enkode` | `\|obfuscate_html('text')` |
| `\|enkode_emails` | `\|obfuscate_html('emails', true)` |
| `\|enkode_mailtos` | `\|obfuscate_html('mailtos')` |
| `\|enkode_plaintext_emails` | `\|obfuscate_html('plaintext', true)` |

### PathTools

[PathTools on the Plugin Store](https://plugins.craftcms.com/path-tools)

#### Filters

| PathTools | Forest |
| --- | --- |
| `\|pathinfo` | `\|path_parts` |
| `\|basename` | `\|path_parts.basename` |
| `\|dirname` | `\|path_parts.dirname` |
| `\|parse_url` | `\|uri_parts` |
| `\|parse_string` | `\|query_parse` |
| `\|swap_extension` | `\|path_edit({extension: ...})` |
| `\|swap_directory` | `\|path_edit({directory: ...})` |
| `\|append_suffix` | `\|path_edit({suffix: ...})` |

#### Functions

| PathTools | Forest |
| --- | --- |
| `pathinfo()` | `path_parts()` |
| `basename()` | `path_parts(path).basename` |
| `dirname()` | `path_parts(path).dirname` |
| `parse_url()` | `uri_parts()` |
| `parse_string()` | `query_parse()` |
| `swap_extension()` | `path_edit(path, {extension: ...})` |
| `swap_directory()` | `path_edit(path, {directory: ...})` |
| `append_suffix()` | `path_edit(path, {suffix: ...})` |

Forest matches PathTools for dotfiles, so `path_parts('.env')` reads `env` as the extension with an empty file name. `path_edit` handles them as you'd expect, so `.env` with a suffix of `-x` becomes `.env-x`.

### Phone Number

[Phone Number on the Plugin Store](https://plugins.craftcms.com/phone-number)

#### Filters

| Phone Number | Forest |
| --- | --- |
| `\|tel` | `\|phone_linkify` |

#### Variables and Methods

| Phone Number | Forest |
| --- | --- |
| `craft.phoneNumber.getAllSupportedRegions()` | `phone_regions()` |
| `craft.phoneNumber.convertNumbersToLinks()` | `phone_linkify()` |
| `phone.format()` | `phone_format()` |
| `phone.formatForCountry()` | `phone_format(phone, 'out_of_country')` |
| `phone.formatForMobileDialing()` | `phone_format(phone, 'mobile')` |
| `phone.getLink()` | `phone_link()` |
| `phone.getCarrierName()` | `phone_info(phone, 'carrier')` |
| `phone.getDescription()` | `phone_info(phone, 'description')` |
| `phone.getTimeZones()` | `phone_info(phone, 'timezones')` |
| `phone.getCountryCode()` | `phone_parse(phone).callingCode` |
| `phone.getRegionCode()` | `phone_parse(phone).region` |
| `phone.getExtension()` | `phone_parse(phone).extension` |
| `phone.getType()` | `phone_parse(phone).type` |

### Readability

[Readability on the Plugin Store](https://plugins.craftcms.com/readability)

#### Filters

| Readability | Forest |
| --- | --- |
| `\|readingEase` | `\|readability('readingEase')` |
| `\|readingEaseDescription` | `\|readability('readingEaseDescription')` |
| `\|schoolLevel` | `\|readability('schoolLevel')` |
| `\|cleanText` | `\|readability('cleanText')` |
| `\|characterCount` | `\|readability('characterCount')` |
| `\|letterCount` | `\|readability('letterCount')` |
| `\|syllableCount` | `\|readability('syllableCount')` |
| `\|averageSyllablesPerWord` | `\|readability('averageSyllablesPerWord')` |
| `\|percentageWordsWithThreeSyllables` | `\|readability('percentageWordsWithThreeSyllables')` |
| `\|sentenceCount` | `\|readability('sentenceCount')` |
| `\|averageWordsPerSentence` | `\|readability('averageWordsPerSentence')` |
| `\|gradeLevel` | `\|readability('gradeLevel')` |
| `\|gunningFogScore` | `\|readability('gunningFogScore')` |
| `\|colemanLiauIndex` | `\|readability('colemanLiauIndex')` |
| `\|smogIndex` | `\|readability('smogIndex')` |
| `\|automatedReadabilityIndex` | `\|readability('automatedReadabilityIndex')` |
| `\|daleChallReadabilityScore` | `\|readability('daleChallReadabilityScore')` |
| `\|spacheReadabilityScore` | `\|readability('spacheReadabilityScore')` |
| `\|wordCount` | `\|readability('wordCount')` |
| `\|readingTime` | `\|readability('readingTime')` |
| `\|humanReadingTime` | `\|readability('humanReadingTime')` |
| `\|averageReadingTime` | `\|readability('averageReadingTime')` |
| `\|humanAverageReadingTime` | `\|readability('humanAverageReadingTime')` |

#### Functions

| Readability | Forest |
| --- | --- |
| `readingEase()` | `readability(text, 'readingEase')` |
| `readingEaseDescription()` | `readability(text, 'readingEaseDescription')` |
| `schoolLevel()` | `readability(text, 'schoolLevel')` |
| `cleanText()` | `readability(text, 'cleanText')` |
| `characterCount()` | `readability(text, 'characterCount')` |
| `letterCount()` | `readability(text, 'letterCount')` |
| `syllableCount()` | `readability(text, 'syllableCount')` |
| `averageSyllablesPerWord()` | `readability(text, 'averageSyllablesPerWord')` |
| `percentageWordsWithThreeSyllables()` | `readability(text, 'percentageWordsWithThreeSyllables')` |
| `sentenceCount()` | `readability(text, 'sentenceCount')` |
| `averageWordsPerSentence()` | `readability(text, 'averageWordsPerSentence')` |
| `gradeLevel()` | `readability(text, 'gradeLevel')` |
| `gunningFogScore()` | `readability(text, 'gunningFogScore')` |
| `colemanLiauIndex()` | `readability(text, 'colemanLiauIndex')` |
| `smogIndex()` | `readability(text, 'smogIndex')` |
| `automatedReadabilityIndex()` | `readability(text, 'automatedReadabilityIndex')` |
| `daleChallReadabilityScore()` | `readability(text, 'daleChallReadabilityScore')` |
| `spacheReadabilityScore()` | `readability(text, 'spacheReadabilityScore')` |
| `wordCount()` | `readability(text, 'wordCount')` |
| `readingTime()` | `readability(text, 'readingTime')` |
| `humanReadingTime()` | `readability(text, 'humanReadingTime')` |
| `averageReadingTime()` | `readability(text, 'averageReadingTime')` |
| `humanAverageReadingTime()` | `readability(text, 'humanAverageReadingTime')` |

Forest scores text as Readability does, including markup with no text. An empty rich-text field saved as `<p></p>` still gets a reading ease of `100` beside a difficult label, so check the field with the [`meaningful_html`](../template-guides/tests.md#check-rich-text-has-content) test first.

### Regex Replace Twig Filter

[Regex Replace Twig Filter on the Plugin Store](https://plugins.craftcms.com/regex-replace-twig-filter)

#### Filters

| Regex Replace Twig Filter | Forest |
| --- | --- |
| `\|preg_replace` | `\|regex_replace` |

### remarry

[remarry on the Plugin Store](https://plugins.craftcms.com/remarry-twig-filter)

#### Filters

| remarry | Forest |
| --- | --- |
| `\|remarry` | `\|html_widont` |

### SuperSort

[SuperSort on the Plugin Store](https://plugins.craftcms.com/supersort)

#### Filters

| SuperSort | Forest |
| --- | --- |
| `\|supersort` | `\|sort_values` |

#### Functions

| SuperSort | Forest |
| --- | --- |
| `supersort()` | `sort_values()` |

### SVG Toolkit

[SVG Toolkit on the Plugin Store](https://plugins.craftcms.com/svg-toolkit)

#### Filters

| SVG Toolkit | Forest |
| --- | --- |
| `\|svgColor` | `\|svg_recolor` |
| `\|svgReplaceColor` | `\|svg_replace_colors` |
| `\|svgTitle` | `\|svg_title` |

### Table of contents

[Table of contents on the Plugin Store](https://plugins.craftcms.com/table-of-contents)

#### Variables and Methods

| Table of contents | Forest |
| --- | --- |
| `craft.toc.getLinks()` | `table_of_contents()` |

### Tailwind Merge

[Tailwind Merge on the Plugin Store](https://plugins.craftcms.com/tailwind-merge)

#### Functions

| Tailwind Merge | Forest |
| --- | --- |
| `twMerge()` | `tailwind_merge_v3()` |

### Twig Toolbox

[Twig Toolbox on the Plugin Store](https://plugins.craftcms.com/twig-toolbox)

#### Settings

| Twig Toolbox | Forest |
| --- | --- |
| `functions` | `functions` |
| `filters` | `filters` |
| `tests` | `tests` |
| `globals` | `globals` |

### Units

[Units on the Plugin Store](https://plugins.craftcms.com/units)

#### Variables and Methods

| Units | Forest |
| --- | --- |
| `craft.units.fraction()` | `number_fraction()` |
| `craft.units.float2ratio()` | `number_fraction()` |
| `craft.units.availableUnits()` | `units()` |
| `measurement.toUnit()` | `unit_convert()` |
| `measurement.toNativeUnit()` | `unit_convert()` |
| `measurement.availableUnits()` | `units()` |
| `measurement.toFraction()` | `number_fraction()` |
| `measurement.getValueFraction()` | `number_fraction()` |

### Video Utils

[Video Utils on the Plugin Store](https://plugins.craftcms.com/video-utils)

#### Filters

| Video Utils | Forest |
| --- | --- |
| `\|getVideoId` | `\|media_url.id` |
| `\|getYoutubeId` | `\|media_url.id` |
| `\|getVimeoId` | `\|media_url.id` |
| `\|isYoutube` | `\|media_url.provider == 'youtube'` |
| `\|isVimeo` | `\|media_url.provider == 'vimeo'` |
| `\|generateVideoEmbedUrl` | `\|media_embed` |
| `\|generateYoutubeEmbedUrl` | `\|media_embed` |
| `\|generateVimeoEmbedUrl` | `\|media_embed` |
| `\|generateYoutubeLiveChatUrl` | `\|youtube_chat` |
