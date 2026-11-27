<?php

namespace ITRechtKanzlei\LegalText\Sdk\Tests;

use ITRechtKanzlei\LegalText\Sdk\LTIHtmlValidator;
use PHPUnit\Framework\TestCase;

class LTIHtmlValidatorTest extends TestCase {

    private function assertValid(string $html, string $message = ''): void {
        try {
            LTIHtmlValidator::validate($html);
            $this->addToAssertionCount(1);
        } catch (\InvalidArgumentException $e) {
            $this->fail(trim($message . ' ' . $e->getMessage()));
        }
    }

    private function assertInvalid(string $html): void {
        try {
            LTIHtmlValidator::validate($html);
            $this->fail('Invalid HTML has not been rejected: ' . $html);
        } catch (\InvalidArgumentException $e) {
            $this->addToAssertionCount(1);
        }
    }

    public function testAllowedHtml(): void {
        $cases = [
            '<p>Hallo</p>',
            'Preise a < b und 3<4',
            '<h1 id="x" class="c">T</h1><h6>h</h6><p>a<br>b<br/>c<wbr>d</p>',
            '<a href="https://example.com" target="_blank" rel="noopener">Link</a>',
            '<a href="mailto:info@example.com">m</a><a href="tel:+49123">t</a><a href="/relativ#x">r</a><a href="#top">a</a>',
            '<img src="https://example.com/logo.png" alt="a > b" width="10" height="10" />',
            "<ul>\n<li>x</li></ul><ol><li>y</li></ol>",
            '<span title=\'a"b\'>x</span><strong>s</strong><b>b</b><i>i</i><em>e</em><u>u</u><div dir=ltr lang=de>d</div>',
            '<p style="color: red; font-size: 12px">x</p><div STYLE=\'margin-top: 8em;\'>a</div>',
            '<p style="text-transform: uppercase; background-position: 0 0; float: right; white-space: nowrap">x</p>',
            '<p>&lt;script&gt; &amp; &auml;</p>',
            '</p >',
            // Elements and attributes for future use
            '<section><article><h2>T</h2><p>a</p><hr></article></section>',
            '<figure><img src="https://example.com/a.png" alt="a"><figcaption>c</figcaption></figure>',
            '<blockquote><p>z</p></blockquote><address>Musterstr. 1</address><pre>a  b</pre>',
            '<ol start="3" reversed type="a"><li value="5">x</li></ol><dl><dt>t</dt><dd>d</dd></dl>',
            '<table><caption>Cookies</caption><colgroup span="2"><col span="1"></colgroup><thead><tr><th scope="col" colspan="2">a</th></tr></thead>'
                . '<tbody><tr><td rowspan="2" headers="h1">b</td></tr></tbody><tfoot><tr><td>c</td></tr></tfoot></table>',
            '<small>s</small><sub>1</sub><sup>2</sup><s>x</s><mark>m</mark><abbr title="Gesetz">G</abbr><cite>c</cite><q>q</q>',
            '<dfn>d</dfn><code>c</code><time datetime="2026-01-01">1.1.</time><del datetime="2026-01-01">a</del><ins>b</ins>',
            '<div role="note" aria-label="Hinweis" aria-describedby="x">a</div>',
            // U+00A0 is not whitespace in CSS, browsers ignore the property.
            "<p style=\"x;\u{A0}position:fixed\">x</p>",
            // Named references with an ASCII result in style, href and src; others in other attributes.
            '<p style="font-family:&quot;Open Sans&quot;">x</p><a href="/?a=1&amp;b=2">x</a><img src="/a&lpar;1&rpar;.png">',
            '<p title="&auml; &iexcl; &foo;">x</p>',
            '<p title="&fjlig; &bne; &#X6A; &#000106;">x</p>',
            'a <',
        ];
        foreach ($cases as $html) {
            $this->assertValid($html, $html);
        }
    }

    public function testForbiddenHtml(): void {
        $cases = [
            // Elements
            '<script>alert(1)</script>',
            '<style>p {}</style>',
            // Named references with an ASCII character and a combining character.
            '<p style="&nvlt;">x</p>',
            '<p style="&nvgt;">x</p>',
            // Decoded once only: "&amp;#160;" becomes "&#160;".
            '<p title="Use &amp;#160;">x</p>',
            // Named references without an ASCII result are not allowed in style, href and src.
            '<p style="x;&iexcl;position:fixed">x</p>',
            '<p style="color:red&nbsp;">x</p>',
            '<a href="/&auml;">x</a>',
            '<img src="/&foo;.png">',
            'a </',
            '<iframe src="https://example.com"></iframe>',
            '<header>h</header>',
            '<footer>f</footer>',
            '<nav>n</nav>',
            '<aside>a</aside>',
            '<form><input></form>',
            '<video src="https://example.com/a.mp4"></video>',
            '<noscript>x</noscript>',
            '<template>x</template>',
            '<font>x</font>',
            '<svg><a>x</a></svg>',
            '<body onload="x()">a</body>',
            '</body></html><script>x</script>',
            // Attributes
            '<p onclick="x">x</p>',
            '<p/onclick="x">x</p>',
            '<a title="x"onclick="y">a</a>',
            '<img src=x onerror=alert(1)//>',
            '<p =onclick=x>a</p>',
            '<a href="https://example.com" data-x="1">a</a>',
            '<p src="https://example.com">a</p>',
            '<blockquote cite="https://example.com">a</blockquote>',
            '<div aria-x"="y">a</div>',
            '<td colspan="2">a</td><p colspan="2">b</p>',
            // URLs
            '<a href="javascript:alert(1)">j</a>',
            '<a href=" JaVa&#x09;script:alert(1)">j</a>',
            '<a href="&#106;avascript:x">j</a>',
            '<a href="javascript&#58alert(1)">j</a>',
            '<a href="javascript&#x3Aalert(1)">j</a>',
            '<img src="data:image/png;base64,AA">',
            '<img src="mailto:x@example.com">',
            // CSS
            '<div style="background: url(https://example.com/x.png)">a</div>',
            '<div style="background: url&#40;x)">a</div>',
            '<div style="background: url&#40https://example.com/x.png)">a</div>',
            '<div style="width: expression(alert(1))">a</div>',
            '<div style="background: u\72l(x)">a</div>',
            '<div style="@import \'x\'">a</div>',
            '<div style="x: /**/y">a</div>',
            '<div style="-moz-binding: x">a</div>',
            '<div style="position: fixed; top: 0">a</div>',
            '<div style="color: red;position:absolute">a</div>',
            '<div style="z-index: 99999">a</div>',
            '<div style="transform: scale(10)">a</div>',
            '<div style="-webkit-transform: scale(10)">a</div>',
            '<div style="translate: 0 -100px">a</div>',
            '<div style="rotate: 180deg">a</div>',
            '<div style="scale: 10">a</div>',
            '<div style="content: \'x\'">a</div>',
            '<div style="POSITION : fixed">a</div>',
            // Other markup
            '<!-- Kommentar -->',
            '<![CDATA[<script>x</script>]]>',
            '<?php echo 1; ?>',
            '<!DOCTYPE html>',
            '</ x>',
            // Unterminated markup
            '<p title="unterminated>x</p>',
            '<p',
        ];
        foreach ($cases as $html) {
            $this->assertInvalid($html);
        }
    }

    public function testErrorMessages(): void {
        $cases = [
            '<script>x</script>'                 => 'The element "script" is not allowed.',
            '<p onclick="x">a</p>'               => 'The attribute "onclick" is not allowed in element "p".',
            '<a href="javascript:x">a</a>'       => 'The URL in attribute "href" of element "a" is not allowed.',
            '<a href="javascript&#58x">a</a>'    => 'The attribute "href" of element "a" contains an incomplete character reference.',
            '<p style="background: url(x)">a</p>' => 'The CSS in element "p" is not allowed.',
            '<!-- x -->'                         => 'Comments, doctypes and other markup declarations are not allowed.',
            '<p'                                 => 'The element "p" is not terminated.',
            '<p title="x>a</p>'                  => 'The attribute "title" is not terminated.',
        ];
        foreach ($cases as $html => $message) {
            try {
                LTIHtmlValidator::validate($html);
                $this->fail('Invalid HTML has not been rejected: ' . $html);
            } catch (\InvalidArgumentException $e) {
                $this->assertSame($message, $e->getMessage(), $html);
            }
        }
    }

    public function testExampleDocumentsAreValid(): void {
        $files = glob(__DIR__ . '/../docs/example-implementation/storage/*.html');
        $this->assertNotEmpty($files);
        foreach ($files as $file) {
            $this->assertValid(file_get_contents($file), basename($file));
        }
    }
}
