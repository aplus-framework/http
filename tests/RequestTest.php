<?php
/*
 * This file is part of Aplus Framework HTTP Library.
 *
 * (c) Natan Felles <natanfelles@gmail.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace Tests\Http;

use Aplus\Http\Request;
use Aplus\Http\Response;
use Aplus\Http\UploadedFile;
use Aplus\Http\Url;
use Aplus\Http\UserAgent;
use LogicException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class RequestTest extends TestCase
{
    protected RequestMock $request;

    public function setUp() : void
    {
        $this->request = new RequestMock([
            'domain.tld',
        ]);
    }

    public function testInvalidFilterInputType() : void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid input type: 6');
        $this->request->filterInput(6);
    }

    public function testGetInputWithFilter() : void
    {
        self::assertSame(
            'http://domain.tld/contact.html',
            $this->request->filterInput(\INPUT_SERVER, 'HTTP_REFERER', \FILTER_VALIDATE_URL)
        );
        self::assertFalse(
            $this->request->filterInput(\INPUT_SERVER, 'HTTP_USER_AGENT', \FILTER_VALIDATE_URL)
        );
    }

    public function testFilterInputCookie() : void
    {
        self::assertSame(
            'abc',
            $this->request->filterInput(\INPUT_COOKIE, 'session_id')
        );
        self::assertNull(
            $this->request->filterInput(\INPUT_COOKIE, 'foobar')
        );
    }

    /**
     * @runInSeparateProcess
     */
    public function testForceHttpsWithHttp() : void
    {
        RequestMock::setInput(\INPUT_SERVER, [
            'REQUEST_SCHEME' => 'http',
        ]);
        $request = new RequestMock();
        $request->forceHttps();
        self::assertFalse($request->isSecure());
        $url = $request->getUrl()->setScheme('https');
        self::assertContains('Location: ' . $url, xdebug_get_headers());
        self::assertSame(301, \http_response_code());
    }

    /**
     * @runInSeparateProcess
     */
    public function testForceHttpsWithHttps() : void
    {
        RequestMock::setInput(\INPUT_SERVER, [
            'HTTPS' => 'on',
            'REQUEST_SCHEME' => 'https',
        ]);
        $request = new RequestMock();
        $request->forceHttps();
        self::assertTrue($request->isSecure());
    }

    public function testUserAgent() : void
    {
        self::assertInstanceOf(
            UserAgent::class,
            $this->request->getUserAgent()
        );
        self::assertInstanceOf(
            UserAgent::class,
            $this->request->getUserAgent()
        );
        $this->request->userAgent = null;
        $_SERVER['HTTP_USER_AGENT'] = '0';
        self::assertInstanceOf(
            UserAgent::class,
            $this->request->getUserAgent()
        );
        $this->request->userAgent = null;
        unset($_SERVER['HTTP_USER_AGENT']);
        self::assertNull($this->request->getUserAgent());
    }

    public function testHost() : void
    {
        self::assertSame('domain.tld', $this->request->getHost());
    }

    public function testHostKeysConflictInConstructor() : void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(
            'The "host" and "host_key" configs cannot be set together'
        );
        new Request([
            'host' => 'foo.com',
            'host_key' => 'HTTP_HOST',
        ]);
    }

    public function testSetHostInConstructor() : void
    {
        $request = new Request([
            'host' => 'foo.com',
        ]);
        self::assertSame('foo.com', $request->getHost());
    }

    public function testHostKeyInConstructor() : void
    {
        $_SERVER['HTTP_FOO'] = 'foo.tld';
        $request = new Request(['host_key' => 'HTTP_FOO']);
        self::assertSame($request->getHostKey(), 'HTTP_FOO');
        self::assertSame($request->getHost(), 'foo.tld');
    }

    public function testHostWithInvalidChars() : void
    {
        new Request([
            'host' => 'foo.com',
        ]);
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('The value of "host" is not a valid host');
        new Request([
            'host' => 'foo.com@bar',
        ]);
    }

    public function testInvalidHost() : void
    {
        new Request([
            'host' => 'foo.com:8080',
        ]);
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('The value of "host" is not a valid host');
        new Request([
            'host' => 'foo.com:8080:80',
        ]);
    }

    public function testHostKeyWithHttpXForwardedHost() : void
    {
        $_SERVER['HTTP_X_FORWARDED_HOST'] = 'foo.tld';
        $request = new Request(['host_key' => 'HTTP_X_FORWARDED_HOST']);
        self::assertSame('foo.tld', $request->getHost());
    }

    public function testHostKeyWithHttpForwarded() : void
    {
        $_SERVER['HTTP_FORWARDED'] = 'for=192.0.2.60;proto=https;by=203.0.113.43;host=example.com';
        $request = new Request(['host_key' => 'HTTP_FORWARDED']);
        self::assertSame('example.com', $request->getHost());
        $_SERVER['HTTP_FORWARDED'] = 'for=192.0.2.60;host=foo.tld;proto=http;by=203.0.113.43';
        $request = new Request(['host_key' => 'HTTP_FORWARDED']);
        self::assertSame('foo.tld', $request->getHost());
        $_SERVER['HTTP_FORWARDED'] = 'for=192.0.2.43;host=bar.tld';
        $request = new Request(['host_key' => 'HTTP_FORWARDED']);
        self::assertSame('bar.tld', $request->getHost());
        $_SERVER['HTTP_FORWARDED'] = 'proto=http;by=203.0.113.43;host=foo.tld;for=192.0.2.60';
        $request = new Request(['host_key' => 'HTTP_FORWARDED']);
        self::assertSame('foo.tld', $request->getHost());
        $_SERVER['HTTP_FORWARDED'] = 'For="[2001:db8:cafe::17]:4711";Host=bar.tld';
        $request = new Request(['host_key' => 'HTTP_FORWARDED']);
        self::assertSame('bar.tld', $request->getHost());
        $_SERVER['HTTP_FORWARDED'] = 'host=foo.tld;for=192.0.2.43, for="[2001:db8:cafe::17]"';
        $request = new Request(['host_key' => 'HTTP_FORWARDED']);
        self::assertSame('foo.tld', $request->getHost());
        $_SERVER['HTTP_FORWARDED'] = 'host=foo.tld;';
        $request = new Request(['host_key' => 'HTTP_FORWARDED']);
        self::assertSame('foo.tld', $request->getHost());
        $_SERVER['HTTP_FORWARDED'] = 'foo';
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('The host could not be get from the Forwarded header');
        $request = new Request(['host_key' => 'HTTP_FORWARDED']);
    }

    public function testHostKeyException() : void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'The Host Key "HTTP_FOO_BAR" is not set in the $_SERVER'
        );
        new Request(['host_key' => 'HTTP_FOO_BAR']);
    }

    public function testHostKeyWithClosure() : void
    {
        $request = new Request(['host_key' => static function () {
            return 'foo.com';
        }]);
        self::assertSame('foo.com', $request->getHost());
    }

    public function testAllowedHosts() : void
    {
        $request = new Request();
        self::assertSame([], $request->getAllowedHosts());
        $_SERVER['HTTP_HOST'] = 'foo.tld';
        $request = new Request([
            'allowed_hosts' => [
                'foo.tld',
                'bar.tld',
            ],
        ]);
        self::assertSame([
            'foo.tld',
            'bar.tld',
        ], $request->getAllowedHosts());
    }

    public function testAllowedHostsWithEmptyArray() : void
    {
        $request = new Request([
            'allowed_hosts' => [],
        ]);
        self::assertSame([], $request->getAllowedHosts());
    }

    public function testHostNotAllowed() : void
    {
        $this->expectException(\UnexpectedValueException::class);
        $this->expectExceptionMessage('Host not allowed: domain.tld');
        $this->request = new RequestMock([
            'allowed_hosts' => [
                'other.tld',
            ],
        ]);
    }

    public function testAccept() : void
    {
        self::assertSame([
            'text/html',
            'application/xhtml+xml',
            'application/xml',
            '*/*',
        ], $this->request->getAccepts());
        self::assertSame('text/html', $this->request->negotiateAccept([
            'text/html',
            'application/xml',
        ]));
        self::assertSame('text/html', $this->request->negotiateAccept([
            'application/xml',
            'text/html',
        ]));
        self::assertSame('text/html', $this->request->negotiateAccept([
            'foo',
            'text/html',
        ]));
        self::assertSame('foo', $this->request->negotiateAccept([
            'foo',
            'bar',
        ]));
    }

    public function testBody() : void
    {
        self::assertSame('', $this->request->getBody());
        // @phpstan-ignore-next-line
        $this->request->setBody('color=red&height=500px&width=800');
        $this->request->setFormContentType();
        self::assertSame([
            'color' => 'red',
            'height' => '500px',
            'width' => '800',
        ], $this->request->getParsedBody());
        self::assertSame([
            'color' => 'red',
            'height' => '500px',
            'width' => '800',
        ], $this->request->getParsedBody());
        self::assertSame('red', $this->request->getParsedBody('color', \FILTER_SANITIZE_FULL_SPECIAL_CHARS));
        self::assertSame(800, $this->request->getParsedBody('width', \FILTER_VALIDATE_INT));
        self::assertFalse($this->request->getParsedBody('height', \FILTER_VALIDATE_INT));
        $this->request->setMethod('POST');
        self::assertSame([
            'username' => 'phpdev',
            'password' => 'Aw3S0me',
            'user' => [
                'name' => 'foo',
                'email' => 'foo@bar.com',
                'city' => 'bar',
            ],
            'csrf_token' => 'foo',
        ], $this->request->getParsedBody());
        $this->request->setMethod('GET');
        // @phpstan-ignore-next-line
        $this->request->setBody('');
        $this->request->parsedBody = null;
        self::assertSame('', $this->request->getBody());
        self::assertSame([], $this->request->getParsedBody());
        // @phpstan-ignore-next-line
        $this->request->setBody('0');
        self::assertSame('0', $this->request->getBody());
    }

    public function testRepeatParseBody() : void
    {
        $this->request->setFormContentType();
        $this->request->parseBody();
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Parse error: the request body has already been parsed');
        $this->request->parseBody();
    }

    public function testRequestParseBody() : void
    {
        $this->expectException(\RequestParseBodyException::class);
        $this->expectExceptionMessage('Request does not provide a content type');
        $this->request->requestParseBodyOriginal();
    }

    public function testIsParsedBody() : void
    {
        $this->request->setFormContentType();
        self::assertFalse($this->request->isParsedBody());
        $this->request->parseBody();
        self::assertTrue($this->request->isParsedBody());
    }

    public function testPatch() : void
    {
        // @phpstan-ignore-next-line
        $this->request->setBody('color=red&height=500px&width=800');
        self::assertSame([], $this->request->getPatch());
        self::assertNull($this->request->getPatch('color'));
        $this->request->setMethod('PATCH');
        $this->request->setHeader('Content-Type', 'application/x-www-form-urlencoded');
        self::assertSame([
            'color' => 'red',
            'height' => '500px',
            'width' => '800',
        ], $this->request->getPatch());
        self::assertSame('red', $this->request->getPatch('color'));
    }

    public function testPut() : void
    {
        // @phpstan-ignore-next-line
        $this->request->setBody('color=red&height=500px&width=800');
        self::assertSame([], $this->request->getPut());
        self::assertNull($this->request->getPut('color'));
        $this->request->setMethod('PUT');
        $this->request->setHeader('Content-Type', 'application/x-www-form-urlencoded');
        self::assertSame([
            'color' => 'red',
            'height' => '500px',
            'width' => '800',
        ], $this->request->getPut());
        self::assertSame('red', $this->request->getPut('color'));
    }

    public function testQuery() : void
    {
        // @phpstan-ignore-next-line
        $this->request->setBody('select * from users');
        self::assertNull($this->request->getQuery());
        $this->request->setMethod('QUERY');
        self::assertSame('select * from users', $this->request->getQuery());
    }

    public function testCharset() : void
    {
        self::assertSame([
            'utf-8',
            'iso-8859-1',
            '*',
        ], $this->request->getCharsets());
        self::assertSame('utf-8', $this->request->negotiateCharset([
            'utf-8',
            '*',
        ]));
        self::assertSame('utf-8', $this->request->negotiateCharset([
            '*',
            'utf-8',
        ]));
        self::assertSame('iso-8859-1', $this->request->negotiateCharset([
            'foo',
            'iso-8859-1',
        ]));
        self::assertSame('foo', $this->request->negotiateCharset([
            'foo',
            'bar',
        ]));
    }

    public function testContentType() : void
    {
        self::assertSame('text/html; charset=UTF-8', $this->request->getContentType());
    }

    public function testProtocol() : void
    {
        self::assertSame('HTTP/1.1', $this->request->getProtocol());
    }

    public function testStartLine() : void
    {
        self::assertSame(
            'GET /blog/posts?order_by=title&order=asc HTTP/1.1',
            $this->request->getStartLine()
        );
    }

    /**
     * @runInSeparateProcess
     */
    public function testToString() : void
    {
        $startLine = 'GET /blog/posts?order_by=title&order=asc HTTP/1.1';
        $headerLines = [
            'Accept: text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
            'Accept-Encoding: gzip, deflate',
            'Accept-Language: pt-BR,es;q=0.8,en;q=0.5,en-US;q=0.3',
            'Accept-Charset: utf-8, iso-8859-1;q=0.5, *;q=0.1',
            'Content-Type: text/html; charset=UTF-8',
            'Host: domain.tld',
            'Referer: http://domain.tld/contact.html',
            'User-Agent: Mozilla/5.0 (X11; Linux x86_64; rv:61.0) Gecko/20100101 Firefox/61.0',
            'X-Forwarded-For: 45.181.102.88',
            'X-Request-ID: abc123',
            'X-Requested-With: XMLHTTPREQUEST',
            'Content-Length: 1024',
        ];
        $body = '';
        $message = $startLine . "\r\n"
            . \implode("\r\n", $headerLines) . "\r\n"
            . "\r\n"
            . $body;
        self::assertSame($message, (string) $this->request);
    }

    /**
     * @runInSeparateProcess
     */
    public function testToStringMultipart() : void
    {
        RequestMock::$input[\INPUT_SERVER] = [
            'HTTP_CONTENT_TYPE' => 'multipart/form-data; boundary=---------------------------8721656041911415653955004498',
            'HTTP_HOST' => 'domain.tld',
            'HTTP_USER_AGENT' => 'Mozilla/5.0 (X11; Linux x86_64; rv:61.0) Gecko/20100101 Firefox/61.0',
            'REMOTE_ADDR' => '127.0.0.1',
            'REQUEST_METHOD' => 'POST',
            'REQUEST_SCHEME' => 'http',
            'REQUEST_URI' => '/blog/posts',
            'SERVER_PROTOCOL' => 'HTTP/1.1',
        ];
        RequestMock::$input[\INPUT_POST] = [
            'name' => 'Maria',
            'country' => [
                'city' => 'Porto Alegre',
            ],
        ];
        $filepath = __DIR__ . '/files/file.txt';
        $_FILES = [
            'files' => [
                'name' => [
                    1 => [
                        'aa' => [
                            0 => 'Test.php',
                            1 => '',
                        ],
                    ],
                    2 => 'Other File.php',
                ],
                'full_path' => [
                    1 => [
                        'aa' => [
                            0 => 'dir/Test.php',
                            1 => '',
                        ],
                    ],
                    2 => 'dir/Other File.php',
                ],
                'type' => [
                    1 => [
                        'aa' => [
                            0 => 'application/x-httpd-php',
                            1 => '',
                        ],
                    ],
                    2 => 'text/x-php',
                ],
                'tmp_name' => [
                    1 => [
                        'aa' => [
                            0 => $filepath,
                            1 => '',
                        ],
                    ],
                    2 => $filepath,
                ],
                'error' => [
                    1 => [
                        'aa' => [
                            0 => 0,
                            1 => 4,
                        ],
                    ],
                    2 => 0,
                ],
                'size' => [
                    1 => [
                        'aa' => [
                            0 => \filesize($filepath),
                            1 => 0,
                        ],
                    ],
                    2 => \filesize($filepath),
                ],
            ],
            'foo' => [
                'name' => '',
                'full_path' => '',
                'type' => '',
                'tmp_name' => '',
                'error' => 4,
                'size' => 0,
            ],
        ];
        $this->request = new RequestMock();
        $startLine = 'POST /blog/posts HTTP/1.1';
        $headerLines = [
            'Content-Type: multipart/form-data; boundary=---------------------------8721656041911415653955004498',
            'Host: domain.tld',
            'User-Agent: Mozilla/5.0 (X11; Linux x86_64; rv:61.0) Gecko/20100101 Firefox/61.0',
        ];
        $fields[0] = [
            'Content-Disposition: form-data; name="name"',
            '',
            'Maria',
        ];
        $fields[1] = [
            'Content-Disposition: form-data; name="country[city]"',
            '',
            'Porto Alegre',
        ];
        $files[0] = [
            'Content-Disposition: form-data; name="files[][aa][]"; filename="dir/Test.php"',
            'Content-Type: application/x-httpd-php',
            '',
            \file_get_contents($filepath),
        ];
        $files[1] = [
            'Content-Disposition: form-data; name="files[][aa][]"; filename=""',
            'Content-Type: application/octet-stream',
            '',
            '',
        ];
        $files[2] = [
            'Content-Disposition: form-data; name="files[]"; filename="dir/Other File.php"',
            'Content-Type: text/x-php',
            '',
            \file_get_contents($filepath),
        ];
        $files[3] = [
            'Content-Disposition: form-data; name="foo"; filename=""',
            'Content-Type: application/octet-stream',
            '',
            '',
        ];
        $boundary = '-----------------------------8721656041911415653955004498';
        $body = $boundary . "\r\n";
        $body .= \implode("\r\n", $fields[0]) . "\r\n";
        $body .= $boundary . "\r\n";
        $body .= \implode("\r\n", $fields[1]) . "\r\n";
        $body .= $boundary . "\r\n";
        $body .= \implode("\r\n", $files[0]) . "\r\n";
        $body .= $boundary . "\r\n";
        $body .= \implode("\r\n", $files[1]) . "\r\n";
        $body .= $boundary . "\r\n";
        $body .= \implode("\r\n", $files[2]) . "\r\n";
        $body .= $boundary . "\r\n";
        $body .= \implode("\r\n", $files[3]) . "\r\n";
        $body .= $boundary . "--\r\n";
        $contentLength = \strlen($body);
        self::assertSame(1004, $contentLength);
        $message = $startLine . "\r\n"
            . \implode("\r\n", $headerLines) . "\r\n"
            . "\r\n"
            . $body;
        self::assertSame($message, (string) $this->request);
    }

    public function testCookie() : void
    {
        self::assertSame('cart-123', $this->request->getCookie('cart')->getValue());
        self::assertSame('abc', $this->request->getCookie('session_id')->getValue());
        self::assertNull($this->request->getCookie('unknown'));
    }

    public function testCookies() : void
    {
        self::assertIsArray($this->request->getCookies()); // @phpstan-ignore-line
    }

    public function testBasicAuth() : void
    {
        $_SERVER['HTTP_AUTHORIZATION'] = 'Basic ' . \base64_encode('user:pass');
        $expected = [
            'username' => 'user',
            'password' => 'pass',
        ];
        self::assertSame($expected, $this->request->getBasicAuth());
        self::assertSame($expected, $this->request->getBasicAuth());
    }

    public function testBearerAuth() : void
    {
        $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer foobar';
        $expected = [
            'token' => 'foobar',
        ];
        self::assertSame($expected, $this->request->getBearerAuth());
        self::assertSame($expected, $this->request->getBearerAuth());
    }

    public function testDigestAuth() : void
    {
        $_SERVER['HTTP_AUTHORIZATION'] = 'Digest realm="testrealm@host.com",'
            . ' qop="auth,auth-int", nonce="dcd98b7102dd2f0e8b11d0f600bfb0c093",'
            . ' opaque="5ccc069c403ebaf9f0171e9517f40e41"';
        $expected = [
            'username' => null,
            'realm' => 'testrealm@host.com',
            'nonce' => 'dcd98b7102dd2f0e8b11d0f600bfb0c093',
            'uri' => null,
            'response' => null,
            'opaque' => '5ccc069c403ebaf9f0171e9517f40e41',
            'qop' => 'auth,auth-int',
            'nc' => null,
            'cnonce' => null,
        ];
        self::assertSame($expected, $this->request->getDigestAuth());
    }

    public function testEmptyAuth() : void
    {
        self::assertNull($this->request->getBasicAuth());
        self::assertNull($this->request->getBearerAuth());
        self::assertNull($this->request->getDigestAuth());
    }

    public function testEncoding() : void
    {
        self::assertSame([
            'gzip',
            'deflate',
        ], $this->request->getEncodings());
        self::assertSame('gzip', $this->request->negotiateEncoding([
            'gzip',
            'deflate',
        ]));
        self::assertSame('gzip', $this->request->negotiateEncoding([
            'deflate',
            'gzip',
        ]));
        self::assertSame('deflate', $this->request->negotiateEncoding([
            'foo',
            'deflate',
        ]));
        self::assertSame('foo', $this->request->negotiateEncoding([
            'foo',
            'bar',
        ]));
    }

    public function testEnv() : void
    {
        self::assertSame([], $this->request->getEnv());
    }

    // TODO: ParsedBody with files!
    public function testFiles() : void
    {
        $_FILES = [
            'file' => [
                'name' => [
                    1 => [
                        'aa' => [
                            0 => 'Screen Shot 2018-10-28 at 04.53.13.png',
                            1 => '',
                        ],
                    ],
                    2 => 'Screen Shot 2018-10-28 at 04.51.13.png',
                ],
                'full_path' => [
                    1 => [
                        'aa' => [
                            0 => 'Screen Shot 2018-10-28 at 04.53.13.png',
                            1 => '',
                        ],
                    ],
                    2 => 'Screen Shot 2018-10-28 at 04.51.13.png',
                ],
                'type' => [
                    1 => [
                        'aa' => [
                            0 => 'image/png',
                            1 => '',
                        ],
                    ],
                    2 => 'image/png',
                ],
                'tmp_name' => [
                    1 => [
                        'aa' => [
                            0 => '/tmp/phpP0AhMI',
                            1 => '',
                        ],
                    ],
                    2 => '/tmp/phpK5PJNm',
                ],
                'error' => [
                    1 => [
                        'aa' => [
                            0 => 0,
                            1 => 4,
                        ],
                    ],
                    2 => 0,
                ],
                'size' => [
                    1 => [
                        'aa' => [
                            0 => 41706,
                            1 => 0,
                        ],
                    ],
                    2 => 62820,
                ],
            ],
            'foo' => [
                'name' => '',
                'full_path' => '',
                'type' => '',
                'tmp_name' => '',
                'error' => 4,
                'size' => 0,
            ],
        ];
        $this->request = new RequestMock();
        self::assertIsArray($this->request->getFiles()); // @phpstan-ignore-line
        self::assertInstanceOf(
            UploadedFile::class,
            // @phpstan-ignore-next-line
            $this->request->getFiles()['file'][1]['aa'][0]
        );
        self::assertInstanceOf(
            UploadedFile::class,
            $this->request->getFile('file[1][aa][0]')
        );
        self::assertInstanceOf(
            UploadedFile::class,
            // @phpstan-ignore-next-line
            $this->request->getFiles()['file'][2]
        );
        self::assertInstanceOf(
            UploadedFile::class,
            $this->request->getFile('foo')
        );
    }

    public function testEmptyFiles() : void
    {
        $_FILES = [];
        $this->request = new RequestMock([
            'domain.tld',
        ]);
        self::assertEmpty($this->request->getFiles());
    }

    public function testGet() : void
    {
        self::assertSame([
            'order_by' => 'title',
            'order' => 'asc',
        ], $this->request->getGet());
        self::assertSame('asc', $this->request->getGet('order'));
        self::assertSame('title', $this->request->getGet('order_by'));
        self::assertNull($this->request->getGet('unknow'));
    }

    public function testHeader() : void
    {
        self::assertSame('domain.tld', $this->request->getHeader('host'));
    }

    public function testHeaders() : void
    {
        self::assertSame([
            'accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
            'accept-encoding' => 'gzip, deflate',
            'accept-language' => 'pt-BR,es;q=0.8,en;q=0.5,en-US;q=0.3',
            'accept-charset' => 'utf-8, iso-8859-1;q=0.5, *;q=0.1',
            'content-type' => 'text/html; charset=UTF-8',
            'host' => 'domain.tld',
            'referer' => 'http://domain.tld/contact.html',
            'user-agent' => 'Mozilla/5.0 (X11; Linux x86_64; rv:61.0) Gecko/20100101 Firefox/61.0',
            'x-forwarded-for' => '45.181.102.88',
            'x-request-id' => 'abc123',
            'x-requested-with' => 'XMLHTTPREQUEST',
            'content-length' => '1024',
        ], $this->request->getHeaders());
    }

    public function testIP() : void
    {
        self::assertSame('192.168.1.100', $this->request->getIp());
    }

    public function testIpKeyInConstructor() : void
    {
        $_SERVER['HTTP_FOO'] = '127.0.0.2';
        $request = new Request(['ip_key' => 'HTTP_FOO']);
        self::assertSame($request->getIpKey(), 'HTTP_FOO');
        self::assertSame($request->getIp(), '127.0.0.2');
    }

    public function testIpKeyWithHttpXForwardedFor() : void
    {
        $_SERVER['HTTP_X_FORWARDED_FOR'] = '45.181.102.88';
        $request = new Request(['ip_key' => 'HTTP_X_FORWARDED_FOR']);
        self::assertSame('45.181.102.88', $request->getIp());
    }

    public function testIpKeyWithHttpXForwardedForWithMultipleIps() : void
    {
        $_SERVER['HTTP_X_FORWARDED_FOR'] = '203.0.113.195, 2001:db8:85a3:8d3:1319:8a2e:370:7348';
        $request = new Request(['ip_key' => 'HTTP_X_FORWARDED_FOR']);
        self::assertSame('203.0.113.195', $request->getIp());
    }

    public function testIpKeyWithHttpForwarded() : void
    {
        $_SERVER['HTTP_FORWARDED'] = 'for=192.0.2.60;proto=https;by=203.0.113.43;host=example.com';
        $request = new Request(['ip_key' => 'HTTP_FORWARDED']);
        self::assertSame('192.0.2.60', $request->getIp());
        $_SERVER['HTTP_FORWARDED'] = 'for=192.0.2.60;proto=http;by=203.0.113.43';
        $request = new Request(['ip_key' => 'HTTP_FORWARDED']);
        self::assertSame('192.0.2.60', $request->getIp());
        $_SERVER['HTTP_FORWARDED'] = 'for=192.0.2.43, for=198.51.100.17';
        $request = new Request(['ip_key' => 'HTTP_FORWARDED']);
        self::assertSame('192.0.2.43', $request->getIp());
        $_SERVER['HTTP_FORWARDED'] = 'proto=http;by=203.0.113.43;for=192.0.2.60';
        $request = new Request(['ip_key' => 'HTTP_FORWARDED']);
        self::assertSame('192.0.2.60', $request->getIp());
        $_SERVER['HTTP_FORWARDED'] = 'For="[2001:db8:cafe::17]:4711"';
        $request = new Request(['ip_key' => 'HTTP_FORWARDED']);
        self::assertSame('2001:db8:cafe::17', $request->getIp());
        $_SERVER['HTTP_FORWARDED'] = 'for=192.0.2.43, for="[2001:db8:cafe::17]"';
        $request = new Request(['ip_key' => 'HTTP_FORWARDED']);
        self::assertSame('192.0.2.43', $request->getIp());
        $_SERVER['HTTP_FORWARDED'] = 'for="[2001:db8:cafe::17]", for=192.0.2.43';
        $request = new Request(['ip_key' => 'HTTP_FORWARDED']);
        self::assertSame('2001:db8:cafe::17', $request->getIp());
        $_SERVER['HTTP_FORWARDED'] = 'foo';
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('The IP address could not be get from the Forwarded header');
        $request = new Request(['ip_key' => 'HTTP_FORWARDED']);
    }

    public function testIpKeyWithHttpForwardedInvalidIp() : void
    {
        $_SERVER['HTTP_FORWARDED'] = 'for="Foo", for=192.0.2.43';
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('The value of HTTP_FORWARDED is not a valid IP address');
        new Request(['ip_key' => 'HTTP_FORWARDED']);
    }

    /**
     * @see https://developer.mozilla.org/en-US/docs/Web/HTTP/Reference/Headers/Forwarded#using_the_forwarded_header
     */
    public function testIpKeyWithHttpForwardedWithObfuscatedIdentifier() : void
    {
        $_SERVER['HTTP_FORWARDED'] = 'for="fooBar", for=192.0.2.43';
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('The value of HTTP_FORWARDED is not a valid IP address');
        new Request(['ip_key' => 'HTTP_FORWARDED']);
    }

    public function testIpKeyException() : void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'The IP Key "HTTP_CF_CONNECTING_IP" is not set in the $_SERVER'
        );
        new Request(['ip_key' => 'HTTP_CF_CONNECTING_IP']);
    }

    public function testIpKeyWithClosure() : void
    {
        $request = new Request(['ip_key' => static function () {
            return '192.168.0.201';
        }]);
        self::assertSame('192.168.0.201', $request->getIp());
    }

    public function testIpKeyWithClosureAndException() : void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('The value of Closure is not a valid IP address');
        new Request(['ip_key' => static function () {
            return 'foo';
        }]);
    }

    public function testIsAjax() : void
    {
        self::assertTrue($this->request->isAjax());
        self::assertTrue($this->request->isAjax());
    }

    public function testProto() : void
    {
        self::assertSame('http', $this->request->getProto());
    }

    public function testProtoKeysConflictInConstructor() : void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(
            'The "proto" and "proto_key" configs cannot be set together'
        );
        new Request([
            'proto' => 'http',
            'proto_key' => 'HTTPS',
        ]);
    }

    public function testSetProtoInConstructor() : void
    {
        $request = new Request([
            'proto' => 'https',
        ]);
        self::assertSame('https', $request->getProto());
    }

    public function testSetInvalidProtoInConstructor() : void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage(
            'The value of "proto" is not a valid proto'
        );
        new Request([
            'proto' => 'httpss',
        ]);
    }

    public function testProtoWithHttpsWithoutProtoKey() : void
    {
        $_SERVER['HTTPS'] = 'on';
        $request = new Request();
        self::assertTrue($request->isSecure());
        $_SERVER['HTTPS'] = 'Off';
        $request = new Request();
        self::assertFalse($request->isSecure());
    }

    public function testProtoWithHttpsWithProtoKey() : void
    {
        $_SERVER['HTTPS'] = 'OFF';
        $request = new Request(['proto_key' => 'HTTPS']);
        self::assertFalse($request->isSecure());
        $_SERVER['HTTPS'] = 'On';
        $request = new Request(['proto_key' => 'HTTPS']);
        self::assertTrue($request->isSecure());
    }

    public function testProtoWithHttpsNotSet() : void
    {
        unset($_SERVER['HTTPS']);
        $request = new Request(['proto_key' => 'HTTPS']);
        self::assertFalse($request->isSecure());
    }

    public function testProtoWithRequestScheme() : void
    {
        $_SERVER['REQUEST_SCHEME'] = 'https';
        $request = new Request(['proto_key' => 'REQUEST_SCHEME']);
        self::assertTrue($request->isSecure());
        $_SERVER['REQUEST_SCHEME'] = 'http';
        $request = new Request(['proto_key' => 'REQUEST_SCHEME']);
        self::assertFalse($request->isSecure());
    }

    public function testProtoKeyInConstructor() : void
    {
        $_SERVER['HTTP_FOO'] = 'http';
        $request = new Request(['proto_key' => 'HTTP_FOO']);
        self::assertSame($request->getProtoKey(), 'HTTP_FOO');
        self::assertSame($request->getProto(), 'http');
    }

    public function testProtoKeyWithHttpXForwardedProto() : void
    {
        $_SERVER['HTTP_X_FORWARDED_PROTO'] = 'https';
        $request = new Request(['proto_key' => 'HTTP_X_FORWARDED_PROTO']);
        self::assertSame('https', $request->getProto());
    }

    public function testProtoKeyWithHttpXForwardedProtoWithMultipleIps() : void
    {
        $_SERVER['HTTP_X_FORWARDED_PROTO'] = 'http';
        $request = new Request(['proto_key' => 'HTTP_X_FORWARDED_PROTO']);
        self::assertSame('http', $request->getProto());
    }

    public function testProtoKeyWithHttpForwarded() : void
    {
        $_SERVER['HTTP_FORWARDED'] = 'for=192.0.2.60;proto=https;by=203.0.113.43;host=example.com';
        $request = new Request(['proto_key' => 'HTTP_FORWARDED']);
        self::assertSame('https', $request->getProto());
        $_SERVER['HTTP_FORWARDED'] = 'for=192.0.2.60;proto=http;by=203.0.113.43';
        $request = new Request(['proto_key' => 'HTTP_FORWARDED']);
        self::assertSame('http', $request->getProto());
        $_SERVER['HTTP_FORWARDED'] = 'proto=https, proto=http';
        $request = new Request(['proto_key' => 'HTTP_FORWARDED']);
        self::assertSame('https', $request->getProto());
        $_SERVER['HTTP_FORWARDED'] = 'proto=http;by=203.0.113.43;for=192.0.2.60';
        $request = new Request(['proto_key' => 'HTTP_FORWARDED']);
        self::assertSame('http', $request->getProto());
        $_SERVER['HTTP_FORWARDED'] = 'For="[2001:db8:cafe::17]:4711";proto=https';
        $request = new Request(['proto_key' => 'HTTP_FORWARDED']);
        self::assertSame('https', $request->getProto());
        $_SERVER['HTTP_FORWARDED'] = 'proto=http, for="[2001:db8:cafe::17]"';
        $request = new Request(['proto_key' => 'HTTP_FORWARDED']);
        self::assertSame('http', $request->getProto());
        $_SERVER['HTTP_FORWARDED'] = 'foo';
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('The proto could not be get from the Forwarded header');
        $request = new Request(['proto_key' => 'HTTP_FORWARDED']);
    }

    /**
     * @see https://developer.mozilla.org/en-US/docs/Web/HTTP/Reference/Headers/Forwarded#using_the_forwarded_header
     */
    public function testProtoKeyWithHttpForwardedWithObfuscatedIdentifier() : void
    {
        $_SERVER['HTTP_FORWARDED'] = 'proto="fooBar", for=192.0.2.43';
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('The value of "HTTP_FORWARDED" is not a valid proto');
        new Request(['proto_key' => 'HTTP_FORWARDED']);
    }

    public function testProtoKeyException() : void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'The Proto Key "HTTP_FOO" is not set in the $_SERVER'
        );
        new Request(['proto_key' => 'HTTP_FOO']);
    }

    public function testProtoKeyWithClosure() : void
    {
        $request = new Request(['proto_key' => static function () {
            return 'https';
        }]);
        self::assertSame('https', $request->getProto());
        $request = new Request(['proto_key' => static function () {
            return 'http';
        }]);
        self::assertSame('http', $request->getProto());
    }

    public function testProtoKeyWithClosureAndException() : void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('The value of "Closure" is not a valid proto');
        new Request(['proto_key' => static function () {
            return 'foo';
        }]);
    }

    public function testJson() : void
    {
        self::assertFalse($this->request->isJson());
        self::assertFalse($this->request->getJson());
    }

    public function testJsonFlags() : void
    {
        self::assertSame(
            0,
            $this->request->getJsonFlags()
        );
        $this->request->setJsonFlags(\JSON_BIGINT_AS_STRING);
        self::assertSame(
            \JSON_BIGINT_AS_STRING,
            $this->request->getJsonFlags()
        );
    }

    public function testIsFormUrlEncoded() : void
    {
        self::assertFalse($this->request->isFormUrlEncoded());
        $this->request->setHeader(
            'Content-Type',
            'application/x-www-form-urlencoded'
        );
        self::assertTrue($this->request->isFormUrlEncoded());
    }

    public function testIsFormData() : void
    {
        self::assertFalse($this->request->isFormData());
        $this->request->setHeader(
            'Content-Type',
            'multipart/form-data; boundary=---------------------------24713327432370132601268317390'
        );
        self::assertTrue($this->request->isFormData());
    }

    public function testIsForm() : void
    {
        self::assertFalse($this->request->isForm());
        $this->request->setHeader(
            'Content-Type',
            'application/x-www-form-urlencoded'
        );
        self::assertTrue($this->request->isForm());
        $this->request->setHeader(
            'Content-Type',
            'multipart/form-data; boundary=---------------------------24713327432370132601268317390'
        );
        self::assertTrue($this->request->isForm());
        $this->request->setHeader(
            'Content-Type',
            'foo'
        );
        self::assertFalse($this->request->isForm());
    }

    public function testIsPost() : void
    {
        self::assertFalse($this->request->isPost());
    }

    public function testHasFiles() : void
    {
        self::assertFalse($this->request->hasFiles());
    }

    public function testLanguage() : void
    {
        self::assertSame([
            'pt-br',
            'es',
            'en',
            'en-us',
        ], $this->request->getLanguages());
        self::assertSame('pt-br', $this->request->negotiateLanguage([
            'pt-br',
            'en',
        ]));
        self::assertSame('pt-br', $this->request->negotiateLanguage([
            'en',
            'pt-br',
        ]));
        self::assertSame('pt-br', $this->request->negotiateLanguage([
            'foo',
            'pt-br',
        ]));
        self::assertSame('foo', $this->request->negotiateLanguage([
            'foo',
            'bar',
        ]));
    }

    public function testMethod() : void
    {
        self::assertSame('GET', $this->request->getMethod());
        self::assertFalse($this->request->isMethod('post'));
        $this->request->setMethod('post');
        self::assertSame('POST', $this->request->getMethod());
        self::assertTrue($this->request->isMethod('post'));
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid request method: Foo');
        $this->request->setMethod('Foo');
    }

    public function testPort() : void
    {
        self::assertSame(80, $this->request->getPort());
    }

    public function testPost() : void
    {
        self::assertSame([
            'username' => 'phpdev',
            'password' => 'Aw3S0me',
            'user' => [
                'name' => 'foo',
                'email' => 'foo@bar.com',
                'city' => 'bar',
            ],
            'csrf_token' => 'foo',
        ], $this->request->getPost());
        self::assertSame('Aw3S0me', $this->request->getPost('password'));
        self::assertSame('phpdev', $this->request->getPost('username'));
        self::assertNull($this->request->getPost('unknow'));
        self::assertFalse($this->request->getPost('unknow', \FILTER_VALIDATE_EMAIL));
        self::assertSame([
            'name' => 'foo',
            'email' => 'foo@bar.com',
            'city' => 'bar',
        ], $this->request->getPost('user'));
        self::assertSame('foo', $this->request->getPost('user[name]'));
        self::assertSame('bar', $this->request->getPost('user[city]'));
        self::assertSame('foo@bar.com', $this->request->getPost('user[email]'));
        self::assertSame(
            'foo@bar.com',
            $this->request->getPost('user[email]', \FILTER_VALIDATE_EMAIL)
        );
        self::assertFalse($this->request->getPost('csrf_token', \FILTER_VALIDATE_EMAIL));
    }

    public function testReferer() : void
    {
        self::assertSame('http://domain.tld/contact.html', (string) $this->request->getReferer());
        self::assertInstanceOf(Url::class, $this->request->getReferer());
        $this->request->referrer = null;
        unset($_SERVER['HTTP_REFERER']);
        self::assertNull($this->request->getReferer());
        $this->request->referrer = null;
        $_SERVER['HTTP_REFERER'] = '0';
        self::assertNull($this->request->getReferer());
    }

    /**
     * @runInSeparateProcess
     */
    public function testRedirectDataEmpty() : void
    {
        \session_start();
        self::assertNull($this->request->getRedirectData());
    }

    /**
     * @runInSeparateProcess
     */
    public function testRedirectData() : void
    {
        \session_start();
        $_SESSION['$']['redirect_data'] = ['foo' => ['bar' => 'baz']];
        self::assertSame($_SESSION['$']['redirect_data'], $this->request->getRedirectData());
        self::assertFalse(isset($_SESSION['$']['redirect_data']));
        self::assertSame(['bar' => 'baz'], $this->request->getRedirectData('foo'));
        self::assertSame('baz', $this->request->getRedirectData('foo[bar]'));
        self::assertNull($this->request->getRedirectData('foo[baz]'));
    }

    public function testRedirectDataWithoutSession() : void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Session must be active to get redirect data');
        $this->request->getRedirectData();
    }

    public function testUrl() : void
    {
        self::assertSame(
            'http://domain.tld/blog/posts?order_by=title&order=asc',
            (string) $this->request->getUrl()
        );
        self::assertInstanceOf(Url::class, $this->request->getUrl());
    }

    public function testId() : void
    {
        self::assertSame('abc123', $this->request->getId());
        self::assertSame('abc123', $this->request->getId());
    }

    public function testCallMethodNotAllowed() : void
    {
        $this->expectException(\BadMethodCallException::class);
        $this->expectExceptionMessage('Method not allowed: prepareStatusLine');
        $this->request->prepareStatusLine(); // @phpstan-ignore-line
    }

    public function testCallMethodNotFound() : void
    {
        $this->expectException(\BadMethodCallException::class);
        $this->expectExceptionMessage('Method not found: fooBar');
        $this->request->fooBar(); // @phpstan-ignore-line
    }

    public function testMakeResponse() : void
    {
        $response = $this->request->makeResponse();
        self::assertInstanceOf(Response::class, $response);
        self::assertNotSame($response, $this->request->makeResponse());
    }

    public function testParseBodyOptions() : void
    {
        self::assertNull($this->request->getParseBodyOptions());
        $options = [
            'foo' => 'bar',
            'bar' => 'baz',
        ];
        $this->request->setParseBodyOptions($options);
        self::assertSame($options, $this->request->getParseBodyOptions());
        $this->request->setParseBodyOptions([]);
        self::assertSame([], $this->request->getParseBodyOptions());
        $this->request->setParseBodyOptions(null);
        self::assertNull($this->request->getParseBodyOptions());
    }
}
