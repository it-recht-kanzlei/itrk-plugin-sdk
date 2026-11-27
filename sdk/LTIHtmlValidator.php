<?php
/*
 * Please do NOT edit this class to ensure that the code remains executable.
 */

namespace ITRechtKanzlei\LegalText\Sdk;

/**
 * Validates the HTML variant of a legal text (rechtstext_html).
 *
 * The SDK uses this class to check every pushed legal text. You can use it as well,
 * e.g. to check legal texts that have been stored by an older version of your plugin.
 */
class LTIHtmlValidator {

    /**
     * @var string[] HTML elements that are allowed.
     *
     * Besides the elements currently used by IT-Recht Kanzlei, this list contains further
     * harmless elements that may be used in the future. As the SDK is part of plugins that
     * are often not updated for a long time, they are allowed in advance.
     *
     * Elements must not be added if they load or embed resources (e.g. iframe, video),
     * contain raw text (e.g. script, style, textarea), switch to foreign content (svg, math),
     * depend on scripting (noscript, template) or are form controls.
     */
    public const ALLOWED_ELEMENTS = [
        // Headings and sections
        'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'section', 'article',
        // Grouping content
        'div', 'p', 'hr', 'blockquote', 'address', 'figure', 'figcaption', 'pre',
        // Lists
        'ol', 'ul', 'li', 'dl', 'dt', 'dd',
        // Tables
        'table', 'caption', 'colgroup', 'col', 'thead', 'tbody', 'tfoot', 'tr', 'th', 'td',
        // Text-level semantics
        'span', 'a', 'img', 'strong', 'b', 'i', 'em', 'u', 's', 'small', 'sub', 'sup', 'mark',
        'abbr', 'cite', 'q', 'dfn', 'code', 'time', 'del', 'ins', 'wbr', 'br',
    ];

    /** @var array<string,string[]> Allowed attributes per element. '*' applies to all elements. */
    public const ALLOWED_ATTRIBUTES = [
        '*'        => ['id', 'class', 'title', 'style', 'lang', 'dir', 'role'],
        'a'        => ['href', 'target', 'rel'],
        'img'      => ['src', 'alt', 'width', 'height'],
        'ol'       => ['start', 'reversed', 'type'],
        'li'       => ['value'],
        'th'       => ['colspan', 'rowspan', 'headers', 'scope'],
        'td'       => ['colspan', 'rowspan', 'headers'],
        'col'      => ['span'],
        'colgroup' => ['span'],
        'time'     => ['datetime'],
        'del'      => ['datetime'],
        'ins'      => ['datetime'],
    ];

    /** @var string[] Prefixes of attributes that are allowed for all elements. */
    public const ALLOWED_ATTRIBUTE_PREFIXES = ['aria-'];

    /** @var array<string,string[]> Allowed URL schemes for URL attributes. */
    /**
     * Named character references allowed in the attributes "style", "href" and "src": all
     * references of the HTML Living Standard whose result contains an ASCII character. Other
     * named references are rejected in these attributes, so that the result of the validation
     * does not depend on the table of named references of the implementation.
     */
    public const URL_AND_STYLE_NAMED_REFERENCES = [
        'Tab', 'NewLine', 'excl', 'quot', 'QUOT', 'num', 'dollar', 'percnt',
        'amp', 'AMP', 'apos', 'lpar', 'rpar', 'ast', 'midast', 'plus',
        'comma', 'period', 'sol', 'colon', 'semi', 'lt', 'LT', 'equals',
        'gt', 'GT', 'quest', 'commat', 'lsqb', 'lbrack', 'bsol', 'rsqb',
        'rbrack', 'Hat', 'lowbar', 'UnderBar', 'grave', 'DiacriticalGrave', 'lcub', 'lbrace',
        'verbar', 'vert', 'VerticalLine', 'rcub', 'rbrace', 'nvlt', 'nvgt', 'bne',
        'fjlig',
    ];

    public const URL_ATTRIBUTES = [
        'href' => ['http', 'https', 'mailto', 'tel'],
        'src'  => ['http', 'https'],
    ];

    /**
     * Checks whether the URL in an HTML attribute uses one of the allowed schemes.
     * Relative URLs and anchors are allowed.
     *
     * @param string $url
     * @param string[] $allowedSchemes
     * @return bool
     */
    private static function isUrlAllowed(string $url, array $allowedSchemes): bool {
        // Browsers ignore whitespace and control characters within the scheme ("java\tscript:").
        $url = preg_replace('/[\x00-\x20\x7F]+/', '', $url);
        if (!preg_match('/^([^\/?#]*?):/', $url, $match)) {
            return true;
        }
        return in_array(strtolower($match[1]), $allowedSchemes, true);
    }

    /**
     * Checks that the CSS does not execute code, load external resources and
     * is not obfuscated using escape sequences or comments.
     *
     * Properties that can move the element out of the text flow or place it above other
     * content are not allowed either (e.g. position, z-index, transform). Otherwise, the
     * legal text could cover the whole page, e.g. with a fake login form.
     *
     * @param string $style
     * @return bool
     */
    private static function isStyleAllowed(string $style): bool {
        if (preg_match('/expression|javascript|vbscript|url\s*\(|@import|behavior|binding|\/\*|[\\\\<>]/i', $style)) {
            return false;
        }
        // Properties are matched at the beginning of a declaration, including vendor prefixes
        // (e.g. "-webkit-transform"), but not as part of other properties (e.g. "text-transform").
        return !preg_match(
            '/(?:^|[;\s])(?:-[a-z]+-)?(?:position|z-index|transform|translate|rotate|scale|content)\s*:/i',
            $style
        );
    }

    /**
     * @param string $attrName
     * @param string[] $allowedAttributes
     * @return bool
     */
    private static function isAttributeAllowed(string $attrName, array $allowedAttributes): bool {
        if (in_array($attrName, $allowedAttributes, true)) {
            return true;
        }
        foreach (self::ALLOWED_ATTRIBUTE_PREFIXES as $prefix) {
            if ((strpos($attrName, $prefix) === 0) && preg_match('/^[a-z-]+$/D', $attrName)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Restricts a tag or attribute name to harmless characters, so it can be used in an error message.
     *
     * @param string $name
     * @return string
     */
    private static function sanitizeName(string $name): string {
        return substr(preg_replace('/[^a-z0-9_:-]/i', '', $name), 0, 50);
    }

    /**
     * Checks that the html contains only allowed elements and attributes.
     *
     * What is allowed is defined in the following constants and methods:
     *   - ALLOWED_ELEMENTS:           the allowed elements
     *   - ALLOWED_ATTRIBUTES:         the allowed attributes per element ('*' for all elements)
     *   - ALLOWED_ATTRIBUTE_PREFIXES: prefixes of attributes allowed for all elements
     *   - URL_ATTRIBUTES:             the allowed URL schemes for attributes containing a URL
     *                                 (relative URLs are always allowed)
     *   - isStyleAllowed():           the CSS restrictions for the style attribute
     * Any violation results in an \InvalidArgumentException describing the first violation found.
     *
     * The markup is tokenized the same way a browser does it (HTML Living Standard,
     * tokenization of tags and attributes), so nothing can be hidden from this check by
     * markup that an HTML parser would silently fix or drop. Since none of the allowed
     * elements contains raw text (like script or style), only tags have to be considered.
     * Comments, CDATA sections, doctypes and processing instructions are not allowed.
     *
     * @param string $html The HTML to check.
     * @return void
     * @throws \InvalidArgumentException If the HTML contains anything that is not allowed.
     */
    public static function validate(string $html): void {
        $length = strlen($html);
        $whitespace = " \t\n\r\f";
        $pos = 0;

        while (($pos = strpos($html, '<', $pos)) !== false) {
            $pos++;
            $endTag = false;
            if (($pos < $length) && ($html[$pos] === '/')) {
                $endTag = true;
                $pos++;
            }
            if (($pos >= $length) || !preg_match('/[a-z]/i', $html[$pos])) {
                if ($endTag || (($pos < $length) && (($html[$pos] === '!') || ($html[$pos] === '?')))) {
                    throw new \InvalidArgumentException('Comments, doctypes and other markup declarations are not allowed.');
                }
                // A single "<" is just text.
                continue;
            }

            $nameLength = strcspn($html, $whitespace . '/>', $pos);
            $tagName = strtolower(substr($html, $pos, $nameLength));
            $pos += $nameLength;
            if (!in_array($tagName, self::ALLOWED_ELEMENTS, true)) {
                throw new \InvalidArgumentException(sprintf('The element "%s" is not allowed.', self::sanitizeName($tagName)));
            }
            $allowedAttributes = array_merge(
                self::ALLOWED_ATTRIBUTES['*'],
                self::ALLOWED_ATTRIBUTES[$tagName] ?? []
            );

            // Attributes
            while (true) {
                $pos += strspn($html, $whitespace . '/', $pos);
                if ($pos >= $length) {
                    throw new \InvalidArgumentException(sprintf('The element "%s" is not terminated.', $tagName));
                }
                if ($html[$pos] === '>') {
                    $pos++;
                    break;
                }

                // An attribute name may start with "=".
                $nameLength = 1 + strcspn($html, $whitespace . '/>=', $pos + 1);
                $attrName = strtolower(substr($html, $pos, $nameLength));
                $pos += $nameLength;

                $value = '';
                $valuePos = $pos + strspn($html, $whitespace, $pos);
                if (($valuePos < $length) && ($html[$valuePos] === '=')) {
                    $pos = $valuePos + 1;
                    $pos += strspn($html, $whitespace, $pos);
                    if (($pos < $length) && (($html[$pos] === '"') || ($html[$pos] === "'"))) {
                        $end = strpos($html, $html[$pos], $pos + 1);
                        if ($end === false) {
                            throw new \InvalidArgumentException(sprintf('The attribute "%s" is not terminated.', self::sanitizeName($attrName)));
                        }
                        $value = substr($html, $pos + 1, $end - $pos - 1);
                        $pos = $end + 1;
                    } else {
                        $valueLength = strcspn($html, $whitespace . '>', $pos);
                        $value = substr($html, $pos, $valueLength);
                        $pos += $valueLength;
                    }
                }

                if ($endTag) {
                    // Attributes of end tags are ignored by browsers.
                    continue;
                }
                if (!self::isAttributeAllowed($attrName, $allowedAttributes)) {
                    throw new \InvalidArgumentException(sprintf(
                        'The attribute "%s" is not allowed in element "%s".',
                        self::sanitizeName($attrName),
                        $tagName
                    ));
                }
                if ((($attrName === 'style') || isset(self::URL_ATTRIBUTES[$attrName]))
                    && preg_match_all('/&([A-Za-z][A-Za-z0-9]*);/', $value, $references)
                ) {
                    foreach ($references[1] as $reference) {
                        if (!in_array($reference, self::URL_AND_STYLE_NAMED_REFERENCES, true)) {
                            throw new \InvalidArgumentException(sprintf(
                                'The attribute "%s" of element "%s" contains a character reference that is not allowed.',
                                $attrName,
                                $tagName
                            ));
                        }
                    }
                }
                $value = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
                // Browsers also decode numeric character references without a trailing semicolon
                // (e.g. "javascript&#58alert(1)"), html_entity_decode() does not.
                if (strpos($value, '&#') !== false) {
                    throw new \InvalidArgumentException(sprintf(
                        'The attribute "%s" of element "%s" contains an incomplete character reference.',
                        $attrName,
                        $tagName
                    ));
                }
                if (($attrName === 'style') && !self::isStyleAllowed($value)) {
                    throw new \InvalidArgumentException(sprintf('The CSS in element "%s" is not allowed.', $tagName));
                }
                if (isset(self::URL_ATTRIBUTES[$attrName])
                    && !self::isUrlAllowed($value, self::URL_ATTRIBUTES[$attrName])
                ) {
                    throw new \InvalidArgumentException(sprintf(
                        'The URL in attribute "%s" of element "%s" is not allowed.',
                        $attrName,
                        $tagName
                    ));
                }
            }
        }
    }
}
