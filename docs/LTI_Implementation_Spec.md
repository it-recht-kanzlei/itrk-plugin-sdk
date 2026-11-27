# LTI Implementation Specification

**Audience:** Developers and AI coding agents that implement the receiving side of the
IT-Recht Kanzlei legal text interface (LTI) in a language other than PHP (e.g. Java, C#,
Node.js/TypeScript, Python, Go).

**Status:** This document is self-contained and normative. It describes the protocol as
implemented by the official PHP SDK, version 1.4.0. The human-readable explanation of the
protocol is [LTI_XML_Specification.md](LTI_XML_Specification.md). Both documents are
maintained together. If they contradict each other, contact the technical support of
IT-Recht Kanzlei.

**Disclaimer:** IT-Recht Kanzlei provides and supports only the PHP SDK. Implementations
created on the basis of this document (by humans or by AI agents) are the responsibility of
their authors. Verify every implementation with the test suite (see section 10) before
using it in production.

The key words MUST, MUST NOT, SHOULD, SHOULD NOT and MAY are to be interpreted as
described in RFC 2119.

## Instructions for AI agents

1. Implement exactly what this document specifies. Do not add elements, actions or
   relaxations of validation rules that are not described here.
2. All validation rules in section 6 and all security requirements in section 8 are
   mandatory. Do not skip or simplify them, even if a rule looks redundant.
3. Keep the protocol layer (parsing, authentication, validation, response) separate from
   the integration into the target system (storing legal texts, configuration). Expose the
   integration as an interface the user implements (see section 9).
4. Write unit tests for every rule in section 6 and every test vector in section 11.
5. Run the test suite (section 10) against the finished endpoint and fix every failure.
6. Finish with the checklist in section 12.

## 1. Overview

IT-Recht Kanzlei pushes legal texts to the client's system. The client's system provides a
publicly accessible HTTP endpoint. Each request is an XML document that contains an
*action*. The endpoint answers every request with an XML document.

| Action           | Purpose                                                                 |
|------------------|-------------------------------------------------------------------------|
| `getversion`     | Checks the access credentials and returns information about the system. |
| `getaccountlist` | Returns the sales channels (accounts) of the system.                    |
| `push`           | Transfers a legal text.                                                 |

## 2. Transport

The SDK is a library that sits outside the HTTP layer. It receives the request document
(as bytes or string) and returns the response document; it does not read requests or send
responses itself, so the document could just as well come from a file. The HTTP endpoint of
the target system (controller, route, servlet) passes the request body to the SDK and sends
the response. Both parts are described here, as IT-Recht Kanzlei evaluates the HTTP
response as well.

* The SDK SHOULD accept the request document as bytes, so that it can perform the checks of
  section 4.2 itself. If it accepts a string, the endpoint MUST decode the body strictly as
  UTF-8: invalid byte sequences MUST lead to error code `12` and MUST NOT be replaced
  (e.g. by U+FFFD). The endpoint MUST NOT use another character encoding, even if the
  request specifies one.
* How the endpoint handles requests that are not `POST` is not specified. If it passes them
  to the SDK, the missing body results in error code `12`.

* Requests are sent as HTTP `POST`. The XML document is the raw request body; IT-Recht
  Kanzlei sends it with the content type `text/xml; charset=utf-8`.
* The endpoint MUST pass the raw body to the SDK unchanged. It SHOULD NOT reject requests
  based on the `Content-Type` header.
* The endpoint SHOULD accept request bodies of at least 32 MiB, as a push may contain a
  Base64-encoded PDF of up to 20 MiB. Larger bodies SHOULD be answered with HTTP status
  `413` without passing them to the SDK. IT-Recht Kanzlei recognizes this status and shows
  a specific message to the client.
* Every response of the SDK, including errors, MUST be sent with HTTP status `200` and the
  header `Content-Type: application/xml; charset=utf-8`. The result is determined by the
  `status` element of the response. IT-Recht Kanzlei treats other status codes (e.g. `404`,
  `405`, `500`), empty bodies and `text/html` responses as "endpoint not reachable" or as
  an aborted request.
* Nothing else may be written to the response body (no debug output, warnings or HTML).

## 3. Processing pipeline

The endpoint MUST process each request in exactly this order. The first failing step ends
the processing and produces an error response (section 7.2).

| Step | Description                                                  | Error code on failure |
|------|--------------------------------------------------------------|-----------------------|
| 1    | Optional system precondition checks (e.g. plugin configured) | defined by the system |
| 2    | Parse the XML document (section 4)                           | 12                    |
| 3    | Check the API version (section 4.3)                          | 1                     |
| 4    | Authenticate (section 5)                                     | 3                     |
| 5    | Determine and execute the action (section 6)                 | see section 6         |

Steps 1 to 4 are executed **before** the request is authenticated. Responses produced in
these steps MUST NOT contain information about the system (section 7.2).

## 4. Request document

### 4.1 Basic structure

```xml
<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<api>
  <api_version>1.0</api_version>
  <user_auth_token>EXAMPLE_TOKEN</user_auth_token>
  <action>push</action>
  ...
</api>
```

* The root element MUST be `api`; documents with a different root element are rejected with
  error code `12`. All values are direct child elements of the root element; elements at a
  deeper level are not values, even if they have the name of a value.
* Elements are identified by their name exactly as written (case-sensitive, including a
  prefix, if any). Namespaces are not part of the protocol; namespace declarations are
  ignored. For example, `<Action>` and `<p:action>` are not the element `action`.
* The order of the child elements is not defined. Implementations MUST NOT depend on it.
* Only the elements described in this document are part of the protocol. Requests may
  contain further elements, e.g. for compatibility with older SDK versions or for individual
  partners. They are not part of the protocol, MUST be ignored and MUST NOT be relied on.
  Implementations MAY make them accessible to the integration, but MUST treat them as
  unvalidated input.
* An element that is missing and an element that is empty are treated the same way, unless
  stated otherwise.
* The value of an element is its own text content (text and CDATA sections) after XML
  entity decoding. Text of nested child elements is not part of the value. Comments and
  processing instructions inside an element are ignored: the value of
  `<rechtstext_title>A<!--x-->B</rechtstext_title>` is `AB`.
* Values MUST NOT be trimmed or otherwise normalized before validation. The end-of-line
  normalization of the XML parser (CR LF and CR become LF) is part of parsing and therefore
  applies. For example,
  `<api_version> 1.0</api_version>` is rejected, and file names are not converted to a
  Unicode normalization form.
* If an element occurs more than once, the first occurrence is used.

### 4.2 Parsing

The endpoint MUST perform these checks before or during parsing. Every failure results in
error code `12`.

1. Remove a leading UTF-8 byte order mark (`EF BB BF`; if the SDK receives a string, a
   leading U+FEFF).
2. Remove leading and trailing whitespace (space, tab, CR, LF). An empty document is
   rejected.
3. Reject the document if it contains a NUL byte, if it is not valid UTF-8, or if the XML
   declaration specifies an encoding other than `UTF-8`/`UTF8` (case-insensitive). If the
   XML parser does not support the label `UTF8`, parse the already decoded string or replace
   the label with `UTF-8` before parsing.
4. Reject the document if it contains the string `<!DOCTYPE` (case-insensitive).
   Document type definitions are not part of the protocol.
5. Parse the document with a parser configuration that does not resolve external
   entities, does not load DTDs and does not access the network or the file system.
   In Java, for example, enable `XMLConstants.FEATURE_SECURE_PROCESSING` and
   `http://apache.org/xml/features/disallow-doctype-decl`.
6. Reject documents that are not well-formed. The document is always parsed according to
   XML 1.0, independent of the version in the XML declaration; for example, `&#x1;` is not
   well-formed and results in error code `12`, even if the declaration specifies `1.1`. The
   version in the declaration MUST match `1\.[0-9]+` (as required by XML 1.0), otherwise the
   document is rejected with error code `12` (e.g. `2.0`, `abc`). If the parser rejects
   `1.1`, replace the version with `1.0` before parsing. The
   parser MUST NOT be namespace-aware: namespace errors (e.g. an undeclared prefix) are not
   a reason to reject the document.
7. The protocol only uses two levels (`api` is level 1, its children are level 2).
   Implementations SHOULD reject documents with more than 8 levels. If an implementation
   limits the depth, it SHOULD do so while parsing, so that deeply nested documents cannot
   exhaust the stack or the memory. The limit protects parsers without a depth limit of
   their own. Implementations whose parser already enforces a fixed limit (e.g. libxml2,
   used by the PHP SDK, with 256 levels) MAY rely on it; documents with 9 to 256 levels are
   then accepted.

The error message MAY contain the first error reported by the parser, including line and
column. It MUST be shortened to at most 200 characters (Unicode code points). It MAY contain
element names, but MUST NOT contain parts of element values (the request may contain
credentials). If the parser messages may contain values, use a generic message with line
and column only.

### 4.3 API version

* `api_version` MUST be present and not empty, otherwise error code `1`.
* Supported are all versions `1.x`: the value MUST match `^([0-9]+)(\.[0-9]+)+$` (at least
  two numeric components) and the first component MUST be `1` after removing leading zeros.
  Compare the first component as a string, not as a number, so that large values cannot
  overflow. Any other value results in error code `1`.
* Accepted: `1.0`, `1.1`, `1.10.3`, `01.0`, `1.0.0.1`. Rejected: `1`, `1.`, `0.9`, `2.0`,
  `11.0`, `1.0a`, `1.0-beta`, `v1.0`, ` 1.0`, `1,0`.

## 5. Authentication

Credentials are checked in this order:

1. If `user_auth_token` is not empty, the token is checked. Username and password are
   ignored in this case.
2. Otherwise, if both `user_username` and `user_password` are not empty, they are checked.
3. Otherwise the request is rejected (missing credentials).

Missing or invalid credentials result in error code `3`.

**Token (preferred).** New implementations SHOULD use `user_auth_token` only.

* The token is checked by the integration (`isTokenValid(token)`, section 9), as only the
  integration knows the stored token. The SDK SHOULD provide a helper function for the
  comparison that meets the following requirements, and the documentation of the handler
  interface MUST point to it.
* Tokens MUST be compared in constant time (e.g. `hash_equals()` in PHP,
  `MessageDigest.isEqual` in Java). A wrong token of a different length MUST result in code
  `3`, not in an exception. `crypto.timingSafeEqual` in Node.js throws for values of
  different length; hash both values first (e.g. HMAC-SHA-256) and compare the hashes.
* An error of the SDK's error type (section 9) thrown by `isTokenValid` or
  `validateUserPass` is passed on with its code, like in step 1 (e.g. `80` if no token is
  stored yet). Any other exception is an unexpected error and results in error code `99`
  with a generic message (section 7.2), not in code `3`. In both cases the request is not
  authenticated, so the response contains no meta data.
* Generated tokens SHOULD consist of at least 32 alphanumeric characters from a
  cryptographically secure random number generator.
* A request with a token MAY contain `user_username` as well. It MUST be ignored and MUST
  NOT cause the request to be rejected.

**Username and password (legacy).** This method exists for compatibility with older
integrations. Use it only after agreement with the technical support of IT-Recht Kanzlei.

* How `user_password` is transferred (in plain text or hashed, and with which procedure) is
  agreed individually with the technical support. This document does not specify it.
* The SDK passes `user_username` and `user_password` unchanged to the integration, which
  verifies them according to the agreed procedure.
* Passwords that are transferred in plain text MUST be stored hashed (e.g. bcrypt, Argon2)
  and verified with the corresponding verification function.

**Both methods:**

* Credentials MUST NOT be written to logs or included in responses.

## 6. Actions

`action` is compared case-insensitively. A missing, empty or unknown action results in
error code `10`.

### 6.1 `getversion`

No further request elements. The response is a success response (section 7.1). It MAY
contain the list of installed third-party plugins:

```xml
<meta_system_plugins>
  <plugin><name>plugin-image-enhancer</name><version>2.4.2</version></plugin>
</meta_system_plugins>
```

### 6.2 `getaccountlist`

No further request elements. The response lists the sales channels of the system:

```xml
<response>
  <status>success</status>
  <meta_shopversion>6.5.8</meta_shopversion>
  <meta_modulversion>1.0.0</meta_modulversion>
  <meta_apiversion>1.0.0</meta_apiversion>
  <account>
    <accountid>sc-id-01</accountid>
    <accountname>Apparel</accountname>
    <locales><locale>de</locale><locale>en</locale></locales>
    <countries><country>DE</country><country>AT</country></countries>
  </account>
</response>
```

* `accountid` (required): any string that identifies the sales channel. It is sent back
  unchanged as `user_account_id` in `push` requests.
* `accountname` (required unless `accountid` is `0`): name of the sales channel shown to
  the user.
* `locales` (optional): accepted languages as ISO 639-1 codes (`de`) or POSIX locales
  (`de_DE`).
* `countries` (optional): countries the sales channel is legally aimed at (ISO 3166-1
  alpha-2, uppercase).
* `additionaldata` (optional): further data only after agreement with the technical
  support of IT-Recht Kanzlei.
* Systems with a single sales channel return one account with `accountid` `0` and an empty
  `accountname`. They are not multishop systems in the sense of this document.
* The `accountid` `0` is reserved for systems with a single sales channel. Multishop
  systems MUST NOT use `0` as `accountid`; if a system uses `0` internally, the integration
  maps it to another value. Whether an interface is a multishop interface is configured at
  IT-Recht Kanzlei; it is not derived from the account list.
* The structure of `additionaldata` is agreed individually and therefore not specified
  here. An SDK SHOULD allow the integration to add arbitrary child elements.
* The SDK does not validate the accounts returned by the integration. The integration is
  responsible for correct values.

### 6.3 `push`

#### 6.3.1 Elements

| Element                                            | Required          | Description                                                     |
|----------------------------------------------------|-------------------|-----------------------------------------------------------------|
| `user_account_id`                                  | multishop systems | `accountid` of the selected sales channel                       |
| `rechtstext_type`                                  | yes               | `impressum`, `agb`, `datenschutz` or `widerruf`                 |
| `rechtstext_type_ucase`                            | no                | Uppercase variant of the type; not validated, do not use        |
| `rechtstext_title`                                 | yes               | Title of the legal text                                         |
| `rechtstext_language`                              | yes               | ISO 639-1 language code                                         |
| `rechtstext_language_iso639_2b`                    | yes               | ISO 639-2/B language code                                       |
| `rechtstext_country`                               | yes               | ISO 3166-1 alpha-2 country code (jurisdiction)                  |
| `rechtstext_text`                                  | yes               | Plain text variant                                              |
| `rechtstext_html`                                  | yes               | HTML variant (XML-escaped)                                      |
| `rechtstext_pdf`                                   | no                | Base64-encoded PDF                                              |
| `rechtstext_pdf_url`                               | with PDF          | HTTPS download URL of the PDF                                   |
| `rechtstext_pdf_md5hash`                           | with PDF          | MD5 checksum of the PDF                                         |
| `rechtstext_pdf_localized_filenamebase_suggestion` | with PDF          | File name in the language of the text, without extension        |
| `rechtstext_pdf_filenamebase_suggestion`           | with PDF          | Deprecated file name, without extension                         |

A push contains a PDF if `rechtstext_pdf` or `rechtstext_pdf_url` is not empty. In this case
all elements marked "with PDF" are required. `rechtstext_pdf` may be omitted to keep the
request small. Pushes of type `impressum` currently never contain a PDF.

If the push does not contain a PDF, the other PDF elements are ignored and not validated.
The getters for the PDF values (e.g. file names) return empty values, and `getPdf()` fails
with error code `7`.

#### 6.3.2 Validation

The endpoint MUST validate the push request completely **before** passing any value to the
integration. Rules are checked in the order of the table; the first violation ends the
processing. "Required" means: missing or empty values are rejected with the given code.

| #  | Element                                            | Rule                                                                 | Code |
|----|----------------------------------------------------|----------------------------------------------------------------------|------|
| 1  | `rechtstext_type`                                  | required, exactly one of `impressum`, `agb`, `datenschutz`, `widerruf` | 4    |
| 2  | `rechtstext_title`                                 | required, single-line plain text (6.3.3)                             | 18   |
| 3  | `rechtstext_language`                              | required, `^[a-z]{2}$`                                               | 9    |
| 4  | `rechtstext_language_iso639_2b`                    | required, `^[a-z]{3}$`                                               | 9    |
| 5  | `rechtstext_country`                               | required, `^[A-Z]{2}$`                                               | 17   |
| 6  | `rechtstext_text`                                  | required, plain text (6.3.3)                                         | 5    |
| 7  | `rechtstext_html`                                  | required, HTML allowlist (6.3.4)                                     | 6    |
|    | *Only if the push contains a PDF:*                 |                                                                      |      |
| 8a | `rechtstext_pdf`                                   | if present: Base64 (6.3.5)                                           | 7    |
| 8b | `rechtstext_pdf_url`                               | if `rechtstext_pdf` is present: required, absolute URL (see below)   | 7    |
| 8c | `rechtstext_pdf_url`                               | if `rechtstext_pdf` is absent: required, download URL rules (6.3.6)  | 7    |
| 9  | `rechtstext_pdf_md5hash`                           | required, `^[a-fA-F0-9]{32}$`                                        | 7    |
| 10 | `rechtstext_pdf_localized_filenamebase_suggestion` | required, file name (6.3.7)                                          | 8    |
| 11 | `rechtstext_pdf_filenamebase_suggestion`           | required, file name (6.3.7)                                          | 19   |

Regular expressions that start with `^` and end with `$` (in this table and in sections
4.3, 6.3.5, 6.3.6 and 6.3.7) MUST match the complete value; a trailing line break MUST NOT be
accepted (in PHP/PCRE use the `D` modifier, in Java use `matches()`). All other regular
expressions (e.g. in 6.3.3 and the CSS rules of 6.3.4) are searched anywhere in the value
(in Java use `find()`). All comparisons are case-sensitive unless stated otherwise.

Unless stated otherwise, the following applies to all rules in this document:

* *Case-insensitive* and *lowercased* refer to the ASCII letters `A`–`Z` only. Other
  characters are not case-folded (e.g. `ſ` U+017F does not match `s`).
* *Whitespace* and `\s` in regular expressions mean the ASCII characters space, tab, LF, CR
  and FF only. In engines where `\s` matches more characters (e.g. U+00A0 in JavaScript and
  .NET), use the explicit class `[ \t\n\r\f]`.

An element is *present* if it exists and its value is not empty. A value consisting only of
whitespace is present and validated like any other value.

*Absolute URL* (rule 8b): the value MUST start with `http://` or `https://`
(case-insensitive), followed by at least one character that is not `/`, `?` or `#`, and MUST
NOT contain the characters U+0000–U+0020, U+007F or backslashes. The URL is not used in this
case, so it is checked for plausibility only; the host rules of 6.3.6 do not apply.

After a successful validation, the SDK checks for the legacy credentials check:
if `rechtstext_country` is `XX` **and** `rechtstext_language` is `xx`, the endpoint MUST
NOT store anything and MUST answer with an error response (`<status>error</status>`) with
error code `2`. As the request is authenticated, the response contains the meta data
(section 7.1). The message SHOULD be `Credentials OK`. IT-Recht Kanzlei sends all required
elements in this request (with dummy values), so the validation succeeds; a response with
`<status>success</status>` is treated as an error by IT-Recht Kanzlei.

Then the push data is passed to the integration. The following checks depend on the
configuration of the target system and are the responsibility of the **integration** (the
handler implemented by the user), not of the SDK. The SDK MUST allow the integration to
report them with the given error codes:

* Multishop systems MUST reject a push whose `user_account_id` is missing, empty or not
  assigned to a sales channel with error code `11`. Systems with a single sales channel
  ignore `user_account_id`. `user_account_id` may be any string; treat it as untrusted
  input (parameterized queries, escaping).
* A language that is not available in the sales channel results in error code `82`, a
  country that is not available results in error code `17`.

#### 6.3.3 Plain text and single-line text

Plain text (`rechtstext_text`, `rechtstext_title`):

* MUST NOT match `<[a-zA-Z/!?]` (no tags, comments or declarations). A `<` followed by
  any other character (e.g. `3 < 5`) is allowed.
* MUST NOT contain the control characters U+0000–U+0008, U+000B, U+000C, U+000E–U+001F
  and U+007F. Tab, line feed and carriage return are allowed.

Single-line text (`rechtstext_title`) additionally MUST NOT contain carriage return, line
feed, tab or the bidirectional control characters U+202A–U+202E and U+2066–U+2069.

#### 6.3.4 HTML allowlist

`rechtstext_html` is HTML that is XML-escaped in the request (`&lt;p&gt;`). After XML
decoding, the HTML MUST only contain the following elements and attributes. Any violation
rejects the push with error code `6`. The HTML MUST NOT be sanitized or repaired instead.

**Elements** (case-insensitive):

```
h1 h2 h3 h4 h5 h6 section article
div p hr blockquote address figure figcaption pre
ol ul li dl dt dd
table caption colgroup col thead tbody tfoot tr th td
span a img strong b i em u s small sub sup mark abbr cite q dfn code time del ins wbr br
```

**Attributes** (case-insensitive):

| Element         | Allowed attributes                                           |
|-----------------|--------------------------------------------------------------|
| all elements    | `id`, `class`, `title`, `style`, `lang`, `dir`, `role`, and every attribute matching `^aria-[a-z-]*$` |
| `a`             | `href`, `target`, `rel`                                      |
| `img`           | `src`, `alt`, `width`, `height`                              |
| `ol`            | `start`, `reversed`, `type`                                  |
| `li`            | `value`                                                      |
| `th`            | `colspan`, `rowspan`, `headers`, `scope`                     |
| `td`            | `colspan`, `rowspan`, `headers`                              |
| `col`, `colgroup` | `span`                                                     |
| `time`, `del`, `ins` | `datetime`                                              |

**Tokenizer.** The HTML MUST be checked on the token level the same way a browser tokenizes
tags (HTML Living Standard). Do not use an HTML parser that repairs or drops markup and
then validate the resulting tree, as repaired markup can hide forbidden content. Use this
algorithm (whitespace = space, tab, LF, CR, FF):

1. Find the next `<`. If there is none, the HTML is valid.
2. If the next character is `/`, this is an end tag; skip it.
3. If the next character is not an ASCII letter (the end of the input counts as not an
   ASCII letter):
   * if it is an end tag, or the character is `!` or `?`: **reject** (comments, CDATA,
     doctypes, processing instructions, `</ x>`);
   * otherwise the `<` is text; continue with step 1.
4. Tag name: all characters up to whitespace, `/` or `>`, lowercased. It MUST be in the
   element list (this also applies to end tags).
5. Attribute loop:
   1. Skip whitespace and `/`. If the end of the input is reached: **reject**
      (unterminated tag). If the character is `>`: the tag ends; continue with step 1.
   2. Attribute name: the current character (even if it is `=`) plus all following
      characters up to whitespace, `/`, `>` or `=`, lowercased.
   3. Skip whitespace. If the next character is `=`: skip it and following whitespace and
      read the value:
      * starts with `"` or `'`: up to the next identical quote; if there is none: **reject**;
      * otherwise: up to whitespace or `>`.
      Without `=`, the value is empty.
   4. Attributes of end tags are ignored. For start tags:
      * the attribute name MUST be allowed for the element;
      * decode HTML character references in the value (see below); if the decoded value
        still contains `&#`: **reject** (browsers decode `&#58` without semicolon);
      * `style`: apply the CSS rules below;
      * `href`, `src`: apply the URL rules below.

**Character references** in attribute values:

* Numeric references (`&#106;`, `&#x6A;`, `&#X6A;`) are only decoded if they end with `;`.
  Leading zeros are allowed and do not count (`&#000106;` is `j`); only the numeric value
  matters, regardless of the number of digits. A
  reference to U+0000, a control character (U+0001–U+001F except tab, LF and FF, and
  U+007F–U+009F, including CR), a surrogate (U+D800–U+DFFF), a noncharacter (U+FDD0–U+FDEF,
  U+xxFFFE, U+xxFFFF) or a value above U+10FFFF is not decoded. Implementations MUST
  determine this without integer overflow (e.g. by removing leading zeros and treating more
  than 7 remaining decimal or 6 hexadecimal digits as too large). As it still contains `&#`, the value is rejected.
* A named reference is `&`, an ASCII letter, further ASCII letters or digits, and `;`
  (regular expression `&[A-Za-z][A-Za-z0-9]*;`). Other sequences such as `&;`, `&a_b;` or
  `&1x;` are not references and remain unchanged.
* Named references are only decoded if they end with `;`. Decoding is done in a single pass
  from left to right: `&amp;#160;` becomes `&#160;` (and is then rejected as described
  above), not U+00A0.
* In `style`, `href` and `src`, only the following named references are allowed. They are
  all named references of the HTML Living Standard whose result contains an ASCII character
  (`&nvlt;` is `<` followed by U+20D2, `&fjlig;` is `fj`). Implementations MUST decode them
  in all attributes.
  Any other named reference (`&name;`, also an unknown name) in these attributes rejects
  the value; this check is done on the value **before** decoding.

  ```
  Tab NewLine excl quot QUOT num dollar percnt amp AMP
  apos lpar rpar ast midast plus comma period sol colon
  semi lt LT equals gt GT quest commat lsqb lbrack
  bsol rsqb rbrack Hat lowbar UnderBar grave DiacriticalGrave lcub lbrace
  verbar vert VerticalLine rcub rbrace nvlt nvgt bne fjlig
  ```

  The restriction makes the result independent of the table of named references of the
  implementation: an undecoded reference would leave a `;` in the value, which the CSS
  rules treat as a separator (e.g. `x;&iexcl;position:fixed`).
* In all other attributes, further named references are allowed. They are only relevant
  for the `&#` check, which does not depend on them, as long as the names of the list above
  (in particular `&amp;` and `&num;`) are decoded. Implementations MAY decode further names
  there.
* Legacy named references without `;` (e.g. `&amp`, `&lt`), which browsers partly decode,
  MUST NOT be decoded, so that all implementations produce the same result.

**CSS rules** for the decoded `style` value. Reject if

* it matches (case-insensitive) `expression|javascript|vbscript|url\s*\(|@import|behavior|binding|/\*|[\\<>]`, or
* it matches (case-insensitive)
  `(?:^|[;\s])(?:-[a-z]+-)?(?:position|z-index|transform|translate|rotate|scale|content)\s*:`
  (properties that take elements out of the text flow; `text-transform` is allowed).

`\s` means ASCII whitespace only (see 6.3.2). U+00A0 is not whitespace in CSS, so a style
value containing the character U+00A0 directly (not as `&nbsp;`) followed by `position:`
is accepted: browsers ignore the property name starting with U+00A0.

**URL rules** for the decoded `href` and `src` values:

1. Remove all characters U+0000–U+0020 and U+007F.
2. If the result matches `^([^/?#]*?):`, the captured scheme (case-insensitive) MUST be
   `http`, `https`, `mailto` or `tel` for `href` and `http` or `https` for `src`.
3. Otherwise the URL is relative and allowed.

#### 6.3.5 Base64 (`rechtstext_pdf`)

1. Remove all ASCII whitespace (space, tab, LF, CR, FF; the value may contain line breaks).
2. The result MUST match `^[A-Za-z0-9+/]*={0,2}$` and its length MUST be a multiple of 4.
   Non-zero padding bits (e.g. `QR==`) are accepted.
3. The decoded content MUST start with `%PDF`.

#### 6.3.6 PDF download URL (`rechtstext_pdf_url`)

If `rechtstext_pdf` is absent, the PDF is downloaded from `rechtstext_pdf_url`. The URL is
part of a request from the internet and MUST be restricted, otherwise the endpoint can be
abused to send requests to internal services (SSRF).

URL rules (checked during validation and again before the download). They apply only if the
PDF is downloaded, i.e. if `rechtstext_pdf` is absent (rule 8c):

* The URL MUST match this grammar (case-insensitive):

  ```
  ^https://([a-z0-9-]+(\.[a-z0-9-]+)*\.?)(:[0-9]{1,5})?([/?#][\x21-\x7E]*)?$
  ```

  and MUST NOT contain `\` or `@`. The host consists of ASCII letters, digits and hyphens,
  without empty labels and without percent-encoding; internationalized domain names are only
  allowed in their ASCII form (`xn--`). A port is allowed if it is between 1 and 65535. User
  information (`user:password@`) is not allowed.
* The grammar replaces a check with a URL parser on purpose: URL parsers interpret
  characters such as `\`, `@` or `%` differently (e.g. `https://itrk.legal\@evil.com/`),
  so a check with one parser could allow a request to another host. With the grammar, every
  parser determines the same host.
* The host (first group) is normalized: lowercased, a trailing `.` removed.
* The host MUST be `it-recht-kanzlei.de` or `itrk.legal`, or a subdomain of them
  (`*.it-recht-kanzlei.de`, `*.itrk.legal`). Compare on a label boundary:
  `evil-it-recht-kanzlei.de` is not allowed.
* The download MUST request the host and port of the checked URL. The HTTP client MAY
  percent-encode characters of the path or query and does not send the fragment; if it
  rejects the URL, the download fails with error code `7`.

Download rules:

* TLS certificate and host name verification MUST be enabled.
* Content encodings MUST NOT be requested or decoded (no `Accept-Encoding` other than
  `identity`, no automatic decompression). All checks (size, MD5, `%PDF`) apply to the bytes
  received.
* Redirects MUST NOT be followed.
* Connect timeout 10 seconds, total timeout 30 seconds.
* Abort the download as soon as it exceeds 20 MiB.
* Only HTTP status `200` is accepted.
* The MD5 checksum of the downloaded content MUST match `rechtstext_pdf_md5hash`
  (case-insensitive). For a PDF taken from `rechtstext_pdf`, the checksum MAY be verified
  as well; the PHP SDK does not verify it in this case. If an implementation verifies it,
  it MUST do so during validation (rule 8a), before any value is passed to the integration.
* The content MUST start with `%PDF`.

Every failure results in error code `7`. The PDF SHOULD only be downloaded when the
integration requests it (e.g. `getPdf()`); if the integration does not need the PDF, it SHOULD
NOT be downloaded at all. The URL rules (rule 8c) are checked during validation in any case.

If the download fails, `getPdf()` throws an error with code `7`. The failure is not cached,
so a further call tries again. The integration MAY catch the error and report another code
(e.g. `51`); it is responsible for undoing changes it has already made, if necessary.

For development, an implementation MAY offer a method to allow an additional test host
(also via HTTP, with invalid certificates or as an IP address), e.g.
`addAllowedPdfHost(host)`. It MUST only be enabled by an explicit call in the code. It MUST
NOT be possible to enable it via configuration, environment variables or request data. Code
that calls this method MUST NOT be part of the version of the integration that is shipped
or deployed to production.

#### 6.3.7 File name suggestions

* MUST match `^[\p{L}\p{N}][\p{L}\p{N} _-]*$` (Unicode letters and digits, space, `-`, `_`;
  in JavaScript use the `u` flag). Dots and path separators are not allowed.
* The expression is evaluated per Unicode code point, not per UTF-16 code unit: a letter
  outside the Basic Multilingual Plane (e.g. U+20000) is one letter. In engines that work
  on code units (e.g. .NET), check the code points individually.
* The value contains no file extension. The integration appends `.pdf` itself.

#### 6.3.8 Push response

On success, the response MAY contain `target_url`, the URL where the legal text is
published:

```xml
<target_url>https://www.example.com/terms-and-conditions/</target_url>
```

## 7. Response document

```xml
<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<response>
  <status>success</status>
  ...
</response>
```

* The root element is `response`; the first child is `status` (`success` or `error`).
* The order of the other elements is not significant. The PHP SDK puts the meta data
  (section 7.1) directly after `status`, followed by the content of the response
  (e.g. `error` and `error_message`).
* All text values MUST be XML-escaped by the XML library. Characters that are not allowed
  in XML 1.0 MUST be removed: U+0000–U+0008, U+000B, U+000C, U+000E–U+001F, U+FFFE, U+FFFF
  and unpaired surrogates (U+D800–U+DFFF, e.g. in Java or JavaScript strings). Byte sequences
  that are not valid UTF-8 MUST be removed or replaced by U+FFFD.
* Never build the response by string concatenation of unescaped values.

### 7.1 Meta data (authenticated requests only)

Meta data is optional; IT-Recht Kanzlei uses it for support purposes. Responses to
**authenticated** requests (successful or not) SHOULD contain:

| Element             | Content                                         |
|---------------------|-------------------------------------------------|
| `meta_shopversion`  | Version of the target system (shop/CMS)         |
| `meta_modulversion` | Version of the plugin/module                    |
| `meta_apiversion`   | Version of the SDK (this implementation)        |

`meta_apiversion` contains the version of the implementation itself, not the version of the
PHP SDK or of this document. Each implementation has its own version numbering.

The PHP SDK additionally sends `meta_phpversion`. Other implementations do not send
information about their runtime. Further `meta_*` elements MAY only be added after agreement
with the technical support of IT-Recht Kanzlei.

### 7.2 Error responses

```xml
<response>
  <status>error</status>
  <error>3</error>
  <error_message>Invalid authentication token.</error_message>
</response>
```

* Responses to **unauthenticated** requests (steps 1 to 4 of section 3, including failed
  authentication) MUST contain only `status`, `error` and `error_message`. They MUST NOT
  contain meta data, versions, stack traces, file paths or messages of unexpected
  exceptions.
* IT-Recht Kanzlei evaluates the error code, not the message. The text of `error_message` is
  not normative and its language is not specified. It may be shown to the client, so it
  SHOULD describe the problem understandably and MUST NOT contain credentials or other
  secrets.
* Codes reported by the integration (error type of section 9) are passed on unchanged. A
  response to an authenticated request contains the meta data (section 7.1), even if the
  integration reports code `3`.
* Unexpected errors (exceptions that are not protocol errors) result in error code `99`.
  Before authentication the message MUST be generic (e.g. `An internal error occurred.`).
  After authentication the message MAY contain details; stack traces MUST NOT be included
  in production.

### 7.3 Error codes

| Code | Meaning                                                                          |
|------|----------------------------------------------------------------------------------|
| 1    | API version missing or not supported                                             |
| 2    | Not an error: legacy credentials check succeeded (section 6.3.2)                 |
| 3    | Credentials missing or invalid                                                   |
| 4    | `rechtstext_type` invalid                                                        |
| 5    | `rechtstext_text` invalid                                                        |
| 6    | `rechtstext_html` invalid                                                        |
| 7    | PDF elements invalid or PDF download failed                                      |
| 8    | `rechtstext_pdf_localized_filenamebase_suggestion` invalid                       |
| 9    | `rechtstext_language` or `rechtstext_language_iso639_2b` invalid                 |
| 10   | `action` missing or invalid                                                      |
| 11   | `user_account_id` required but missing or unknown                                |
| 12   | XML document missing or cannot be parsed                                         |
| 17   | `rechtstext_country` invalid or not available for the sales channel              |
| 18   | `rechtstext_title` invalid                                                       |
| 19   | `rechtstext_pdf_filenamebase_suggestion` invalid                                 |
| 20   | The store has been closed and no longer exists                                   |
| 50   | The legal text cannot be saved (give the reason in `error_message`)              |
| 51   | The PDF cannot be saved (give the reason in `error_message`)                     |
| 80   | The configuration of the interface in the target system is incomplete            |
| 81   | The page in the target system for the legal text was not found                   |
| 82   | Language not available for the sales channel                                     |
| 99   | Other error (avoid if a more specific code applies)                              |

Recommended codes for situations that depend on the target system:

* The interface is not set up completely in the target system (e.g. no token stored,
  plugin deactivated): `80`.
* The target system cannot store this type of legal text or the target page is missing: `81`.
* Storing the legal text or the PDF fails (e.g. database or file system error): `50` / `51`.

Codes `>= 100` MAY be defined by the implementation after informing IT-Recht Kanzlei.

## 8. Security requirements (summary)

| Requirement                                                                    | Section |
|--------------------------------------------------------------------------------|---------|
| Only UTF-8, no DOCTYPE, no external entities, no network access while parsing  | 4.2     |
| Tokens compared in constant time, passwords stored hashed                      | 5       |
| Credentials never logged or returned                                           | 5       |
| Push validated completely before any value reaches the integration             | 6.3.2   |
| HTML checked on the token level against the allowlist, rejected on violation   | 6.3.4   |
| PDF downloaded only via HTTPS from the allowed hosts, no redirects, limits set | 6.3.6   |
| File name suggestions without dots or path separators                          | 6.3.7   |
| No meta data or internals in responses to unauthenticated requests             | 7.2     |
| All response values escaped by the XML library                                 | 7       |
| `user_account_id` and other values treated as untrusted input in the integration | 6.3.2 |

## 9. Recommended SDK structure

Language-specific naming is up to the implementation. The PHP SDK uses this structure:

* **Handler interface** implemented by the user:
  * `preHandleRequest()` – optional precondition checks (step 1);
  * `isTokenValid(token)` and `validateUserPass(username, password)`;
  * `handleGetVersion()`, `handleGetAccountList()`, `handlePush(pushData)`.
* **Entry point** `handleRequest(document) -> Result` (preferably bytes, see section 2): runs the pipeline of section 3,
  catches all exceptions and converts them into error results. It never throws.
* **Push data**: an immutable object with validated getters (type, title, languages,
  country, text, HTML, PDF availability, file names, `user_account_id`) and `getPdf()`,
  which decodes or downloads the PDF once and caches it (failures are not cached).
* **Error type** carrying the error code, thrown by the handler to report errors such as
  `50` or `81`.
* **Result types** for each action that build the response document of section 7.

## 10. Conformance test suite

The repository contains a test suite that tests any endpoint via HTTP, independent of the
programming language: [testSuite](../testSuite). It requires PHP (>= 7.1) with the cURL
extension.

```bash
php testSuite/runTestSuite.php --api-url=http://localhost:8080/lti --api-token=TEST_TOKEN
```

* Configure the endpoint under test to accept the token passed via `--api-token`.
* For systems with multiple sales channels, add `--user-account-id=<accountid>`.
* For systems with a single sales channel, add `--single-channel`. This skips the tests
  that only apply to multishop systems.
* Single test: `--test-name=<file name in testSuite/testCases without .php>`.
* The tests overwrite existing legal texts. Use a test system.

All tests MUST pass. The test cases in `testSuite/testCases` also serve as request examples.

## 11. Test vectors for `rechtstext_html`

The following values are shown after XML decoding.

**MUST be accepted:**

```html
<p>3 < 5 &amp; 7 > 6</p>
<P CLASS="intro">Uppercase tags</P>
<p style="text-transform:uppercase; margin:0 0 1em">Text</p>
<a href="https://example.com/" target="_blank" rel="noopener">Link</a>
<a href="mailto:info@example.com">Mail</a>
<a href="#section-1">Anchor</a>
<a href="/relative/path">Relative</a>
<img src="https://example.com/logo.png" alt="" width="100">
<td colspan="2" aria-label="Cell">x</td>
Line<br/>break<wbr>
</p class="ignored">
<p title="Line&#10;break &amp; &colon; &#xA0;">x</p>
<p title="&#X6A; &#000106;">x</p>
<p style="font-family:&quot;Open Sans&quot;">x</p>
<a href="/?a=1&amp;b=2">Query</a>
<p title="&auml; &iexcl; &foo;">x</p>
a < b
```

**MUST be rejected:**

```html
<script>alert(1)</script>
<style>p{}</style>
<iframe src="https://example.com"></iframe>
<svg><a href="#">x</a></svg>
<body onload="alert(1)">
<p onclick="alert(1)">x</p>
<div/onload=alert(1)>
<p title="x"<img src=x onerror=alert(1)>
<a href="javascript:alert(1)">x</a>
<a href=" JaVaScRiPt:alert(1)">x</a>
<a href="java&#x09;script:alert(1)">x</a>
<a href="javascript&#58alert(1)">x</a>
<a href="javascript&colon;alert(1)">x</a>
<p title="&#0;">x</p>
<p title="&#13;">x</p>
<p title="&#xD800;">x</p>
<p title="&#x110000;">x</p>
<p title="Use &amp;#160;">x</p>
<p style="&nvlt;">x</p>
<p style="x;&iexcl;position:fixed">x</p>
<p style="x;&nbsp;position:fixed">x</p>
<a href="/&auml;">x</a>
a </
<img src="data:image/svg+xml,<svg/onload=alert(1)>">
<p style="background:url(https://example.com/x.png)">x</p>
<p style="width:expression(alert(1))">x</p>
<p style="position:fixed;top:0">x</p>
<p style="-webkit-transform:scale(9)">x</p>
<p style="col\6f r:red">x</p>
<p style="color:red/**/">x</p>
<!-- comment -->
<![CDATA[x]]>
<?php echo 1; ?>
</ p>
<p class="unterminated
<p
```

**Plain text** (`rechtstext_text`): `3 < 5` MUST be accepted; `<b>x</b>`, `</p>`,
`<!-- x -->` MUST be rejected.

**File names**: `widerrufsbelehrung`, `allgemeine geschäftsbedingungen`, `terms_2024-01`
MUST be accepted; `widerruf.pdf`, `../etc/passwd`, `-x`, `a/b`, `` (empty) MUST be rejected.

## 12. Checklist

- [ ] The XML document is read from the raw request body; the `Content-Type` header is not checked (recommended).
- [ ] Every SDK response is sent with HTTP `200` and `Content-Type: application/xml; charset=utf-8`.
- [ ] Bodies over the limit get HTTP `413` (recommended).
- [ ] Parsing rejects non-UTF-8 input, NUL bytes and DOCTYPE; external entities are disabled.
- [ ] The pipeline order of section 3 is followed.
- [ ] The root element is `api`; the nesting depth is limited while parsing (recommended).
- [ ] API versions `1.x` are accepted, everything else results in code `1`.
- [ ] Authenticated responses contain the meta data of section 7.1 (recommended).
- [ ] Regular expressions and case-insensitive comparisons use ASCII semantics (6.3.2).
- [ ] PDF download URLs are checked with the grammar of section 6.3.6, not with a URL parser.
- [ ] The PDF is only downloaded when the integration requests it (recommended).
- [ ] Token takes precedence over username/password.
- [ ] The SDK provides a constant-time comparison helper; a token of a different length results in code `3`.
- [ ] Every validation rule of section 6.3.2 is implemented in the given order with the given code.
- [ ] HTML is validated with the tokenizer algorithm and all test vectors of section 11 pass.
- [ ] Legacy credentials check (`XX`/`xx`) returns `<status>error</status>` with code `2` without storing anything.
- [ ] PDF: base64 is preferred; downloads follow all rules of section 6.3.6.
- [ ] Unauthenticated responses contain only `status`, `error`, `error_message`.
- [ ] Responses are built with an XML library and validate as well-formed XML.
- [ ] Unit tests cover every rule; the test suite of section 10 passes completely.
