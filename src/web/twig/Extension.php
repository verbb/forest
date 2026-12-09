<?php
namespace verbb\forest\web\twig;

use verbb\forest\Forest;
use verbb\forest\errors\ForestException;
use verbb\forest\helpers\Collections;
use verbb\forest\helpers\Colors;
use verbb\forest\helpers\CssClasses;
use verbb\forest\helpers\Dates;
use verbb\forest\helpers\Device;
use verbb\forest\helpers\Formats;
use verbb\forest\helpers\Html;
use verbb\forest\helpers\Hyphenation;
use verbb\forest\helpers\Media;
use verbb\forest\helpers\Minification;
use verbb\forest\helpers\Numbers;
use verbb\forest\helpers\Obfuscation;
use verbb\forest\helpers\Phone;
use verbb\forest\helpers\Predicates;
use verbb\forest\helpers\Profanity;
use verbb\forest\helpers\Regex;
use verbb\forest\helpers\Strings;
use verbb\forest\helpers\Svg;
use verbb\forest\helpers\TextAnalysis;
use verbb\forest\helpers\Typography;
use verbb\forest\helpers\Units;
use verbb\forest\helpers\Urls;
use verbb\forest\services\Extensions;
use verbb\forest\variables\ForestVariable;
use verbb\forest\web\twig\nodes\EmptyCoalesceExpression;
use verbb\forest\web\twig\nodevisitors\OwnershipNodeVisitor;

use LogicException;
use WeakReference;

use Twig\Environment;
use Twig\Error\RuntimeError;
use Twig\ExpressionParser\Infix\BinaryOperatorExpressionParser;
use Twig\ExpressionParser\InfixAssociativity;
use Twig\ExpressionParser\InfixExpressionParserInterface;
use Twig\Extension\AbstractExtension;
use Twig\Extension\GlobalsInterface;
use Twig\Source;
use Twig\TwigFilter;
use Twig\TwigFunction;
use Twig\TwigTest;

class Extension extends AbstractExtension implements GlobalsInterface
{
    // Constants
    // =========================================================================

    // HTML marked safe going in stays safe coming out, as these transforms only rearrange it.
    private const PRESERVES_HTML = ['preserves_safety' => ['html']];


    // Static Methods
    // =========================================================================

    public static function builtInFunctions(): array
    {
        return [
            new TwigFunction('sort_values', [Collections::class, 'sortValues'], ['needs_environment' => true, 'needs_is_sandboxed' => true]),
            new TwigFunction('collection_macro', [Collections::class, 'macro']),
            new TwigFunction('get', [Collections::class, 'get'], ['needs_environment' => true, 'needs_is_sandboxed' => true]),
            new TwigFunction('has', [Collections::class, 'has'], ['needs_environment' => true, 'needs_is_sandboxed' => true]),
            new TwigFunction('has_any', [Collections::class, 'hasAny'], ['needs_environment' => true, 'needs_is_sandboxed' => true]),
            new TwigFunction('set', [Collections::class, 'set']),
            new TwigFunction('previous_item', [Collections::class, 'previousItem']),
            new TwigFunction('next_item', [Collections::class, 'nextItem']),
            new TwigFunction('difference_by', [Collections::class, 'differenceBy'], ['needs_environment' => true, 'needs_is_sandboxed' => true]),
            new TwigFunction('symmetric_difference', [Collections::class, 'symmetricDifference']),
            new TwigFunction('unzip', [Collections::class, 'unzip']),
            new TwigFunction('compact', [Collections::class, 'compact']),

            new TwigFunction('humanize', [Strings::class, 'humanize']),
            new TwigFunction('headline_case', [Strings::class, 'headlineCase']),
            new TwigFunction('pluralize', [Strings::class, 'pluralize']),
            new TwigFunction('singularize', [Strings::class, 'singularize']),
            new TwigFunction('slug', [Strings::class, 'slug']),
            new TwigFunction('before', [Strings::class, 'before']),
            new TwigFunction('after', [Strings::class, 'after']),
            new TwigFunction('between', [Strings::class, 'between']),
            new TwigFunction('char_at', [Strings::class, 'charAt']),
            new TwigFunction('ensure_prefix', [Strings::class, 'ensurePrefix']),
            new TwigFunction('ensure_suffix', [Strings::class, 'ensureSuffix']),
            new TwigFunction('remove_prefix', [Strings::class, 'removePrefix']),
            new TwigFunction('remove_suffix', [Strings::class, 'removeSuffix']),
            new TwigFunction('common_prefix', [Strings::class, 'commonPrefix']),
            new TwigFunction('common_suffix', [Strings::class, 'commonSuffix']),
            new TwigFunction('replace_first', [Strings::class, 'replaceFirst']),
            new TwigFunction('replace_last', [Strings::class, 'replaceLast']),
            new TwigFunction('unwrap', [Strings::class, 'unwrap']),
            new TwigFunction('collapse_repeats', [Strings::class, 'collapseRepeats']),
            new TwigFunction('squish', [Strings::class, 'squish']),
            new TwigFunction('remove_whitespace', [Strings::class, 'removeWhitespace']),
            new TwigFunction('normalize_lines', [Strings::class, 'normalizeLines']),
            new TwigFunction('indent', [Strings::class, 'indent']),
            new TwigFunction('outdent', [Strings::class, 'outdent']),
            new TwigFunction('normalize_unicode', [Strings::class, 'normalizeUnicode']),
            new TwigFunction('strip_punctuation', [Strings::class, 'stripPunctuation']),
            new TwigFunction('remove_short_words', [Strings::class, 'removeShortWords']),
            new TwigFunction('highlight', [Strings::class, 'highlight']),
            new TwigFunction('initials', [Strings::class, 'initials']),
            new TwigFunction('mask', [Strings::class, 'mask']),

            new TwigFunction('regex_match', [Regex::class, 'match']),
            new TwigFunction('regex_matches', [Regex::class, 'matches']),
            new TwigFunction('regex_split', [Regex::class, 'split']),
            new TwigFunction('regex_escape', [Regex::class, 'escape']),
            new TwigFunction('regex_replace', [Regex::class, 'replace']),
            new TwigFunction('regex_filter', [Regex::class, 'filter']),
            new TwigFunction('regex_replace_callbacks', [Regex::class, 'replaceCallbacks']),
            new TwigFunction('regex_grep', [Regex::class, 'grep']),
            new TwigFunction('regex_result', [Regex::class, 'result']),

            new TwigFunction('color_with', [Colors::class, 'with']),
            new TwigFunction('color_flatten', [Colors::class, 'flatten']),
            new TwigFunction('color', [Colors::class, 'color']),
            new TwigFunction('color_components', [Colors::class, 'colorComponents']),
            new TwigFunction('lighten', [Colors::class, 'lighten']),
            new TwigFunction('darken', [Colors::class, 'darken']),
            new TwigFunction('saturate', [Colors::class, 'saturate']),
            new TwigFunction('desaturate', [Colors::class, 'desaturate']),
            new TwigFunction('brighten', [Colors::class, 'brighten']),
            new TwigFunction('grayscale', [Colors::class, 'grayscale']),
            new TwigFunction('mix', [Colors::class, 'mix']),
            new TwigFunction('tint', [Colors::class, 'tint']),
            new TwigFunction('shade', [Colors::class, 'shade']),
            new TwigFunction('fade', [Colors::class, 'fade']),
            new TwigFunction('fade_in', [Colors::class, 'fadeIn']),
            new TwigFunction('fade_out', [Colors::class, 'fadeOut']),
            new TwigFunction('complement', [Colors::class, 'complement']),
            new TwigFunction('luminance', [Colors::class, 'luminance']),
            new TwigFunction('contrast', [Colors::class, 'contrast']),

            new TwigFunction('html_select', [Html::class, 'select']),
            new TwigFunction('html_attributes', [Html::class, 'attributes']),
            new TwigFunction('html_classes', [Html::class, 'classes']),
            new TwigFunction('html_styles', [Html::class, 'styles']),
            new TwigFunction('html_rename', [Html::class, 'rename']),
            new TwigFunction('html_remove', [Html::class, 'remove']),
            new TwigFunction('html_keep', [Html::class, 'keep']),
            new TwigFunction('html_wrap', [Html::class, 'wrap']),
            new TwigFunction('html_unwrap', [Html::class, 'unwrap']),
            new TwigFunction('html_content', [Html::class, 'content']),
            new TwigFunction('html_remove_empty', [Html::class, 'removeEmpty']),
            new TwigFunction('html_strip_comments', [Html::class, 'stripComments']),
            new TwigFunction('normalize_headings', [Html::class, 'normalizeHeadings']),
            new TwigFunction('headings', [Html::class, 'headings']),
            new TwigFunction('heading_anchors', [Html::class, 'headingAnchors']),
            new TwigFunction('table_of_contents', [Html::class, 'tableOfContents']),
            new TwigFunction('html_excerpt', [Html::class, 'excerpt']),
            new TwigFunction('html_text', [Html::class, 'text']),
            new TwigFunction('html_inline_css', [Html::class, 'inlineCss']),
            new TwigFunction('html_to_markdown', [Html::class, 'toMarkdown']),
            new TwigFunction('paragraphs', [Html::class, 'paragraphs']),

            new TwigFunction('smart_punctuation', [Typography::class, 'smartPunctuation']),
            new TwigFunction('html_widont', [Typography::class, 'widont']),
            new TwigFunction('soft_hyphen', [Typography::class, 'softHyphen']),
            new TwigFunction('remove_soft_hyphens', [Typography::class, 'removeSoftHyphens']),
            new TwigFunction('nonbreaking', [Typography::class, 'nonbreaking']),
            new TwigFunction('roman', [Typography::class, 'roman']),
            new TwigFunction('from_roman', [Typography::class, 'fromRoman']),

            new TwigFunction('date_range', [Dates::class, 'range']),
            new TwigFunction('date_range_contains', [Dates::class, 'contains']),
            new TwigFunction('date_range_overlaps', [Dates::class, 'overlaps']),
            new TwigFunction('date_range_intersection', [Dates::class, 'intersection']),
            new TwigFunction('date_range_merge', [Dates::class, 'merge']),
            new TwigFunction('date_range_gap', [Dates::class, 'gap']),
            new TwigFunction('date_range_duration', [Dates::class, 'duration']),
            new TwigFunction('date_range_split', [Dates::class, 'split']),
            new TwigFunction('date_range_clamp', [Dates::class, 'clamp']),
            new TwigFunction('date_range_compare', [Dates::class, 'compare']),
            new TwigFunction('business_is_day', [Dates::class, 'businessIsDay']),
            new TwigFunction('business_add', [Dates::class, 'businessAdd']),
            new TwigFunction('business_diff', [Dates::class, 'businessDiff']),
            new TwigFunction('business_regions', [Dates::class, 'businessRegions']),
            new TwigFunction('business_holidays', [Dates::class, 'businessHolidays']),
            new TwigFunction('business_holidays_on', [Dates::class, 'businessHolidaysOn']),
            new TwigFunction('cron_valid', [Dates::class, 'cronValid']),
            new TwigFunction('cron_next', [Dates::class, 'cronNext']),
            new TwigFunction('cron_previous', [Dates::class, 'cronPrevious']),
            new TwigFunction('cron_due', [Dates::class, 'cronDue']),
            new TwigFunction('date_relative', [Dates::class, 'relative']),

            new TwigFunction('hyphenate', [Hyphenation::class, 'text']),
            new TwigFunction('html_hyphenate', [Hyphenation::class, 'html']),
            new TwigFunction('hyphenation_languages', [Hyphenation::class, 'languages']),

            new TwigFunction('readability', [TextAnalysis::class, 'readability']),
            new TwigFunction('text_stats', [TextAnalysis::class, 'stats']),
            new TwigFunction('read_time', [TextAnalysis::class, 'readTime']),
            new TwigFunction('limit_words', [TextAnalysis::class, 'limitWords']),
            new TwigFunction('text_around', [TextAnalysis::class, 'around']),

            new TwigFunction('uri_parts', [Urls::class, 'parts']),
            new TwigFunction('uri_with', [Urls::class, 'with']),
            new TwigFunction('uri_resolve', [Urls::class, 'resolve']),
            new TwigFunction('query_pairs', [Urls::class, 'queryPairs']),
            new TwigFunction('query_string', [Urls::class, 'queryString']),
            new TwigFunction('uri_query', [Urls::class, 'query']),
            new TwigFunction('query_parse', [Urls::class, 'queryParse']),
            new TwigFunction('path_edit', [Urls::class, 'pathEdit']),
            new TwigFunction('path_parts', [Urls::class, 'pathParts']),
            new TwigFunction('path_join', [Urls::class, 'pathJoin']),
            new TwigFunction('calendar_link', [Urls::class, 'calendarLink']),
            new TwigFunction('url_decode', [Urls::class, 'decode']),
            new TwigFunction('linkify', [Urls::class, 'linkify']),

            new TwigFunction('obfuscate', [Obfuscation::class, 'obfuscate']),
            new TwigFunction('obfuscate_email', [Obfuscation::class, 'email']),
            new TwigFunction('obfuscate_html', [Obfuscation::class, 'html']),

            new TwigFunction('number_compact', [Numbers::class, 'compact']),
            new TwigFunction('number_clamp', [Numbers::class, 'clamp']),
            new TwigFunction('number_between', [Numbers::class, 'between']),
            new TwigFunction('number_ordinal', [Numbers::class, 'ordinal']),

            new TwigFunction('media_embed', [Media::class, 'embed']),
            new TwigFunction('youtube_chat', [Media::class, 'liveChat']),
            new TwigFunction('media_url', [Media::class, 'url']),
            new TwigFunction('media_thumbnail', [Media::class, 'thumbnail']),

            new TwigFunction('unit_convert', [Units::class, 'convert']),
            new TwigFunction('units', [Units::class, 'units']),
            new TwigFunction('number_fraction', [Units::class, 'fraction']),
            new TwigFunction('unit_quantities', [Units::class, 'quantities']),

            new TwigFunction('phone_parse', [Phone::class, 'parse']),
            new TwigFunction('phone_valid', [Phone::class, 'valid']),
            new TwigFunction('phone_possible', [Phone::class, 'possible']),
            new TwigFunction('phone_format', [Phone::class, 'format']),
            new TwigFunction('phone_info', [Phone::class, 'info']),
            new TwigFunction('phone_find', [Phone::class, 'find']),
            new TwigFunction('phone_link', [Phone::class, 'link']),
            new TwigFunction('phone_linkify', [Phone::class, 'linkify']),
            new TwigFunction('phone_regions', [Phone::class, 'regions']),

            new TwigFunction('minify', [Minification::class, 'minify']),

            new TwigFunction('device_info', [Device::class, 'info']),
            new TwigFunction('device_is', [Device::class, 'is']),
            new TwigFunction('device_version', [Device::class, 'version']),
            new TwigFunction('device_data', [Device::class, 'data']),

            new TwigFunction('profanity_has', [Profanity::class, 'has']),
            new TwigFunction('profanity_mask', [Profanity::class, 'mask']),
            new TwigFunction('profanity_words', [Profanity::class, 'words']),

            new TwigFunction('tailwind_merge_v3', [CssClasses::class, 'tailwindMergeV3']),
            new TwigFunction('tailwind_merge', [CssClasses::class, 'tailwindMerge']),
            new TwigFunction('cx', [CssClasses::class, 'compose']),

            new TwigFunction('svg_attributes', [Svg::class, 'attributes']),
            new TwigFunction('svg_title', [Svg::class, 'title']),
            new TwigFunction('svg_replace_colors', [Svg::class, 'replaceColors']),
            new TwigFunction('svg_recolor', [Svg::class, 'recolor']),
            new TwigFunction('svg_dimensions', [Svg::class, 'dimensions']),
            new TwigFunction('svg_symbol', [Svg::class, 'symbol']),
            new TwigFunction('svg_use', [Svg::class, 'use']),
            new TwigFunction('qr_code', [Svg::class, 'qrCode']),

            new TwigFunction('csv_decode', [Formats::class, 'csvDecode']),
            new TwigFunction('csv_encode', [Formats::class, 'csvEncode']),
            new TwigFunction('hex_encode', [Formats::class, 'hexEncode']),
            new TwigFunction('hex_decode', [Formats::class, 'hexDecode']),
            new TwigFunction('base32_encode', [Formats::class, 'base32Encode']),
            new TwigFunction('base32_decode', [Formats::class, 'base32Decode']),
            new TwigFunction('xml_decode', [Formats::class, 'xmlDecode']),
            new TwigFunction('xml_encode', [Formats::class, 'xmlEncode']),
            new TwigFunction('data_uri', [Formats::class, 'dataUri']),
        ];
    }

    public static function builtInFilters(): array
    {
        return [
            new TwigFilter('sort_values', [Collections::class, 'sortValues'], ['needs_environment' => true, 'needs_is_sandboxed' => true]),
            new TwigFilter('collection_macro', [Collections::class, 'macro']),
            new TwigFilter('get', [Collections::class, 'get'], ['needs_environment' => true, 'needs_is_sandboxed' => true]),
            new TwigFilter('set', [Collections::class, 'set']),
            new TwigFilter('compact', [Collections::class, 'compact']),
            new TwigFilter('has', [Collections::class, 'has'], ['needs_environment' => true, 'needs_is_sandboxed' => true]),
            new TwigFilter('has_any', [Collections::class, 'hasAny'], ['needs_environment' => true, 'needs_is_sandboxed' => true]),

            new TwigFilter('humanize', [Strings::class, 'humanize']),
            new TwigFilter('headline_case', [Strings::class, 'headlineCase']),
            new TwigFilter('pluralize', [Strings::class, 'pluralize']),
            new TwigFilter('singularize', [Strings::class, 'singularize']),
            new TwigFilter('slug', [Strings::class, 'slug']),
            new TwigFilter('before', [Strings::class, 'before']),
            new TwigFilter('after', [Strings::class, 'after']),
            new TwigFilter('between', [Strings::class, 'between']),
            new TwigFilter('char_at', [Strings::class, 'charAt']),
            new TwigFilter('ensure_prefix', [Strings::class, 'ensurePrefix']),
            new TwigFilter('ensure_suffix', [Strings::class, 'ensureSuffix']),
            new TwigFilter('remove_prefix', [Strings::class, 'removePrefix']),
            new TwigFilter('remove_suffix', [Strings::class, 'removeSuffix']),
            new TwigFilter('replace_first', [Strings::class, 'replaceFirst']),
            new TwigFilter('replace_last', [Strings::class, 'replaceLast']),
            new TwigFilter('unwrap', [Strings::class, 'unwrap']),
            new TwigFilter('collapse_repeats', [Strings::class, 'collapseRepeats']),
            new TwigFilter('squish', [Strings::class, 'squish']),
            new TwigFilter('remove_whitespace', [Strings::class, 'removeWhitespace']),
            new TwigFilter('normalize_lines', [Strings::class, 'normalizeLines']),
            new TwigFilter('indent', [Strings::class, 'indent']),
            new TwigFilter('outdent', [Strings::class, 'outdent']),
            new TwigFilter('normalize_unicode', [Strings::class, 'normalizeUnicode']),
            new TwigFilter('strip_punctuation', [Strings::class, 'stripPunctuation']),
            new TwigFilter('remove_short_words', [Strings::class, 'removeShortWords']),
            new TwigFilter('highlight', [Strings::class, 'highlight']),
            new TwigFilter('initials', [Strings::class, 'initials']),
            new TwigFilter('mask', [Strings::class, 'mask']),

            new TwigFilter('regex_match', [Regex::class, 'match']),
            new TwigFilter('regex_matches', [Regex::class, 'matches']),
            new TwigFilter('regex_split', [Regex::class, 'split']),
            new TwigFilter('regex_escape', [Regex::class, 'escape']),
            new TwigFilter('regex_replace', [Regex::class, 'replace']),
            new TwigFilter('regex_filter', [Regex::class, 'filter']),
            new TwigFilter('regex_replace_callbacks', [Regex::class, 'replaceCallbacks']),
            new TwigFilter('regex_grep', [Regex::class, 'grep']),
            new TwigFilter('regex_result', [Regex::class, 'result']),

            new TwigFilter('color_with', [Colors::class, 'with']),
            new TwigFilter('color_flatten', [Colors::class, 'flatten']),
            new TwigFilter('color', [Colors::class, 'color']),
            new TwigFilter('color_components', [Colors::class, 'colorComponents']),
            new TwigFilter('lighten', [Colors::class, 'lighten']),
            new TwigFilter('darken', [Colors::class, 'darken']),
            new TwigFilter('saturate', [Colors::class, 'saturate']),
            new TwigFilter('desaturate', [Colors::class, 'desaturate']),
            new TwigFilter('brighten', [Colors::class, 'brighten']),
            new TwigFilter('grayscale', [Colors::class, 'grayscale']),
            new TwigFilter('mix', [Colors::class, 'mix']),
            new TwigFilter('tint', [Colors::class, 'tint']),
            new TwigFilter('shade', [Colors::class, 'shade']),
            new TwigFilter('fade', [Colors::class, 'fade']),
            new TwigFilter('fade_in', [Colors::class, 'fadeIn']),
            new TwigFilter('fade_out', [Colors::class, 'fadeOut']),
            new TwigFilter('complement', [Colors::class, 'complement']),
            new TwigFilter('luminance', [Colors::class, 'luminance']),

            new TwigFilter('html_select', [Html::class, 'select']),
            new TwigFilter('html_attributes', [Html::class, 'attributes'], self::PRESERVES_HTML),
            new TwigFilter('html_classes', [Html::class, 'classes'], self::PRESERVES_HTML),
            new TwigFilter('html_styles', [Html::class, 'styles'], self::PRESERVES_HTML),
            new TwigFilter('html_rename', [Html::class, 'rename'], self::PRESERVES_HTML),
            new TwigFilter('html_remove', [Html::class, 'remove'], self::PRESERVES_HTML),
            new TwigFilter('html_keep', [Html::class, 'keep'], self::PRESERVES_HTML),
            new TwigFilter('html_wrap', [Html::class, 'wrap'], self::PRESERVES_HTML),
            new TwigFilter('html_unwrap', [Html::class, 'unwrap'], self::PRESERVES_HTML),
            new TwigFilter('html_content', [Html::class, 'content']),
            new TwigFilter('html_remove_empty', [Html::class, 'removeEmpty'], self::PRESERVES_HTML),
            new TwigFilter('html_strip_comments', [Html::class, 'stripComments'], self::PRESERVES_HTML),
            new TwigFilter('normalize_headings', [Html::class, 'normalizeHeadings'], self::PRESERVES_HTML),
            new TwigFilter('heading_anchors', [Html::class, 'headingAnchors'], self::PRESERVES_HTML),
            new TwigFilter('html_excerpt', [Html::class, 'excerpt'], self::PRESERVES_HTML),
            new TwigFilter('html_text', [Html::class, 'text']),
            new TwigFilter('html_inline_css', [Html::class, 'inlineCss'], self::PRESERVES_HTML),
            new TwigFilter('html_to_markdown', [Html::class, 'toMarkdown']),
            new TwigFilter('paragraphs', [Html::class, 'paragraphs']),
            new TwigFilter('headings', [Html::class, 'headings']),
            new TwigFilter('table_of_contents', [Html::class, 'tableOfContents']),

            new TwigFilter('smart_punctuation', [Typography::class, 'smartPunctuation'], self::PRESERVES_HTML),
            new TwigFilter('html_widont', [Typography::class, 'widont'], self::PRESERVES_HTML),
            new TwigFilter('soft_hyphen', [Typography::class, 'softHyphen']),
            new TwigFilter('remove_soft_hyphens', [Typography::class, 'removeSoftHyphens']),
            new TwigFilter('nonbreaking', [Typography::class, 'nonbreaking']),
            new TwigFilter('roman', [Typography::class, 'roman']),
            new TwigFilter('from_roman', [Typography::class, 'fromRoman']),

            new TwigFilter('date_range', [Dates::class, 'range']),
            new TwigFilter('date_range_contains', [Dates::class, 'contains']),
            new TwigFilter('date_range_overlaps', [Dates::class, 'overlaps']),
            new TwigFilter('date_range_intersection', [Dates::class, 'intersection']),
            new TwigFilter('date_range_merge', [Dates::class, 'merge']),
            new TwigFilter('date_range_gap', [Dates::class, 'gap']),
            new TwigFilter('date_range_duration', [Dates::class, 'duration']),
            new TwigFilter('date_range_split', [Dates::class, 'split']),
            new TwigFilter('date_range_clamp', [Dates::class, 'clamp']),
            new TwigFilter('date_range_compare', [Dates::class, 'compare']),
            new TwigFilter('business_is_day', [Dates::class, 'businessIsDay']),
            new TwigFilter('business_add', [Dates::class, 'businessAdd']),
            new TwigFilter('business_diff', [Dates::class, 'businessDiff']),
            new TwigFilter('business_holidays', [Dates::class, 'businessHolidays']),
            new TwigFilter('business_holidays_on', [Dates::class, 'businessHolidaysOn']),
            new TwigFilter('cron_valid', [Dates::class, 'cronValid']),
            new TwigFilter('cron_next', [Dates::class, 'cronNext']),
            new TwigFilter('cron_previous', [Dates::class, 'cronPrevious']),
            new TwigFilter('cron_due', [Dates::class, 'cronDue']),
            new TwigFilter('date_relative', [Dates::class, 'relative']),

            new TwigFilter('hyphenate', [Hyphenation::class, 'text']),
            new TwigFilter('html_hyphenate', [Hyphenation::class, 'html'], self::PRESERVES_HTML),

            new TwigFilter('readability', [TextAnalysis::class, 'readability']),
            new TwigFilter('limit_words', [TextAnalysis::class, 'limitWords']),
            new TwigFilter('text_around', [TextAnalysis::class, 'around']),
            new TwigFilter('read_time', [TextAnalysis::class, 'readTime']),
            new TwigFilter('text_stats', [TextAnalysis::class, 'stats']),

            new TwigFilter('uri_parts', [Urls::class, 'parts']),
            new TwigFilter('uri_with', [Urls::class, 'with']),
            new TwigFilter('query_pairs', [Urls::class, 'queryPairs']),
            new TwigFilter('uri_query', [Urls::class, 'query']),
            new TwigFilter('query_parse', [Urls::class, 'queryParse']),
            new TwigFilter('path_edit', [Urls::class, 'pathEdit']),
            new TwigFilter('path_parts', [Urls::class, 'pathParts']),
            new TwigFilter('url_decode', [Urls::class, 'decode']),
            new TwigFilter('linkify', [Urls::class, 'linkify']),

            new TwigFilter('obfuscate', [Obfuscation::class, 'obfuscate']),
            new TwigFilter('obfuscate_email', [Obfuscation::class, 'email']),
            new TwigFilter('obfuscate_html', [Obfuscation::class, 'html'], self::PRESERVES_HTML),

            new TwigFilter('number_compact', [Numbers::class, 'compact']),
            new TwigFilter('number_clamp', [Numbers::class, 'clamp']),
            new TwigFilter('number_between', [Numbers::class, 'between']),
            new TwigFilter('number_ordinal', [Numbers::class, 'ordinal']),

            new TwigFilter('media_embed', [Media::class, 'embed']),
            new TwigFilter('youtube_chat', [Media::class, 'liveChat']),
            new TwigFilter('media_url', [Media::class, 'url']),
            new TwigFilter('media_thumbnail', [Media::class, 'thumbnail']),

            new TwigFilter('unit_convert', [Units::class, 'convert']),
            new TwigFilter('units', [Units::class, 'units']),
            new TwigFilter('number_fraction', [Units::class, 'fraction']),

            new TwigFilter('phone_parse', [Phone::class, 'parse']),
            new TwigFilter('phone_valid', [Phone::class, 'valid']),
            new TwigFilter('phone_possible', [Phone::class, 'possible']),
            new TwigFilter('phone_format', [Phone::class, 'format']),
            new TwigFilter('phone_info', [Phone::class, 'info']),
            new TwigFilter('phone_find', [Phone::class, 'find']),
            new TwigFilter('phone_link', [Phone::class, 'link']),
            new TwigFilter('phone_linkify', [Phone::class, 'linkify']),

            new TwigFilter('minify', [Minification::class, 'minify'], self::PRESERVES_HTML),

            new TwigFilter('device_info', [Device::class, 'info']),

            new TwigFilter('profanity_has', [Profanity::class, 'has']),
            new TwigFilter('profanity_mask', [Profanity::class, 'mask']),

            new TwigFilter('svg_attributes', [Svg::class, 'attributes'], self::PRESERVES_HTML),
            new TwigFilter('svg_title', [Svg::class, 'title'], self::PRESERVES_HTML),
            new TwigFilter('svg_replace_colors', [Svg::class, 'replaceColors'], self::PRESERVES_HTML),
            new TwigFilter('svg_recolor', [Svg::class, 'recolor'], self::PRESERVES_HTML),
            new TwigFilter('svg_dimensions', [Svg::class, 'dimensions'], self::PRESERVES_HTML),
            new TwigFilter('svg_symbol', [Svg::class, 'symbol'], self::PRESERVES_HTML),
            new TwigFilter('svg_use', [Svg::class, 'use']),
            new TwigFilter('qr_code', [Svg::class, 'qrCode']),

            new TwigFilter('csv_decode', [Formats::class, 'csvDecode']),
            new TwigFilter('csv_encode', [Formats::class, 'csvEncode']),
            new TwigFilter('hex_encode', [Formats::class, 'hexEncode']),
            new TwigFilter('hex_decode', [Formats::class, 'hexDecode']),
            new TwigFilter('base32_encode', [Formats::class, 'base32Encode']),
            new TwigFilter('base32_decode', [Formats::class, 'base32Decode']),
            new TwigFilter('xml_decode', [Formats::class, 'xmlDecode']),
            new TwigFilter('xml_encode', [Formats::class, 'xmlEncode']),
            new TwigFilter('data_uri', [Formats::class, 'dataUri']),
        ];
    }

    /**
     * Craft's sandbox policy never checks tests, so these run in sandboxed templates whatever a site
     * allows. Keep every test a pure predicate on its arguments, with no object access, files or network.
     * `external_url` also reads the sites' own hosts, which any template can already print.
     */
    public static function builtInTests(): array
    {
        return [
            new TwigTest('light_color', [Colors::class, 'lightColor']),
            new TwigTest('dark_color', [Colors::class, 'darkColor']),

            new TwigTest('email', [Predicates::class, 'email']),
            new TwigTest('url', [Predicates::class, 'url']),
            new TwigTest('external_url', [Predicates::class, 'externalUrl']),
            new TwigTest('uri', [Predicates::class, 'uri']),
            new TwigTest('json', [Predicates::class, 'json']),
            new TwigTest('uuid', [Predicates::class, 'uuid']),
            new TwigTest('ulid', [Predicates::class, 'ulid']),
            new TwigTest('utf8', [Predicates::class, 'utf8']),
            new TwigTest('hexadecimal', [Predicates::class, 'hexadecimal']),
            new TwigTest('base32', [Predicates::class, 'base32']),
            new TwigTest('base64', [Predicates::class, 'base64']),
            new TwigTest('ip', [Predicates::class, 'ip']),
            new TwigTest('ipv4', [Predicates::class, 'ipv4']),
            new TwigTest('ipv6', [Predicates::class, 'ipv6']),
            new TwigTest('domain', [Predicates::class, 'domain']),
            new TwigTest('hostname', [Predicates::class, 'hostname']),
            new TwigTest('meaningful_html', [Predicates::class, 'meaningfulHtml']),
            new TwigTest('regex', [Predicates::class, 'regex']),
            new TwigTest('finite', [Predicates::class, 'finite']),
            new TwigTest('infinite', [Predicates::class, 'infinite']),
            new TwigTest('nan', [Predicates::class, 'nan']),
        ];
    }

    /**
     * Finds the Twig name of a helper method, for naming the operation in error messages. Only
     * reached when an operation fails, so the lists are not built during normal rendering.
     */
    public static function operationName(string $class, string $method): ?string
    {
        if (self::$_operationNames === null) {
            self::$_operationNames = [];

            foreach ([...self::builtInFunctions(), ...self::builtInFilters(), ...self::builtInTests()] as $descriptor) {
                [$owner, $function] = $descriptor->getCallable();
                self::$_operationNames[$owner . '::' . $function] = $descriptor->getName();
            }
        }

        return self::$_operationNames[$class . '::' . $method] ?? null;
    }


    // Properties
    // =========================================================================

    private static ?array $_operationNames = null;

    private WeakReference $_environment;
    private Extensions $_extensions;
    private bool $_verified = false;
    private ?ForestVariable $_proxy = null;
    private ?BinaryOperatorExpressionParser $_emptyCoalesce = null;


    // Public Methods
    // =========================================================================

    public function __construct(Environment $environment, ?Extensions $extensions = null)
    {
        $this->_environment = WeakReference::create($environment);
        $this->_extensions = $extensions ?? Forest::$plugin->getExtensions();
    }

    public function getFunctions(): array
    {
        return $this->_extensions->getActiveDeclarations($this->getEnvironment(), 'function');
    }

    public function getFilters(): array
    {
        return $this->_extensions->getActiveDeclarations($this->getEnvironment(), 'filter');
    }

    public function getTests(): array
    {
        return $this->_extensions->getActiveDeclarations($this->getEnvironment(), 'test');
    }

    public function getExpressionParsers(): array
    {
        if (!$this->_extensions->isOperatorActive($this->getEnvironment())) {
            return [];
        }

        $this->_emptyCoalesce ??= new BinaryOperatorExpressionParser(EmptyCoalesceExpression::class, '???', 300, InfixAssociativity::Right);

        return [$this->_emptyCoalesce];
    }

    public function getGlobals(): array
    {
        $environment = $this->getEnvironment();
        $globals = $this->_extensions->getActiveGlobals($environment);

        // `craft.forest` keeps working when something else owns the short name.
        if ($this->_extensions->isForestGlobalAvailable($environment)) {
            $this->_proxy ??= new ForestVariable($environment);
            $globals = ['forest' => $this->_proxy, ...$globals];
        }

        return $globals;
    }

    public function getNodeVisitors(): array
    {
        return [new OwnershipNodeVisitor()];
    }

    /**
     * Compares Forest's declarations with what Twig ended up with, which catches registrations made
     * directly on the environment. It runs when a template compiles and adds nothing to the template.
     */
    public function verify(?Source $source = null): void
    {
        if ($this->_verified) {
            return;
        }

        $environment = $this->getEnvironment();

        try {
            $this->_extensions->verify($environment, $this->_emptyCoalesce === null || $environment->getExpressionParsers()->getByName(InfixExpressionParserInterface::class, '???') === $this->_emptyCoalesce);
        } catch (ForestException $exception) {
            throw new RuntimeError($exception->getMessage(), -1, $source, $exception);
        }

        $this->_verified = true;
    }

    public function getEnvironment(): Environment
    {
        return $this->_environment->get() ?? throw new LogicException('The Forest Twig environment has been released.');
    }

    public function getExtensions(): Extensions
    {
        return $this->_extensions;
    }
}
