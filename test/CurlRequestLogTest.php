<?php
/**
 * @copyright Copyright (c) 2017 Shopify Inc.
 * @license MIT
 */

namespace Shopify;

use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;

class CurlRequestLogTest extends TestCase
{
    /**
     * @dataProvider headerProvider
     */
    public function testDebugLogHidesCredentialHeaders(array $headers, array $expectedLoggedHeaders)
    {
        $logger = $this->createRecordingLogger();
        $sentHeaders = null;
        $stub = $this->getMockBuilder(CurlRequest::class)
            ->setConstructorArgs([$logger])
            ->onlyMethods(['setCurlOpt', 'execute', 'curlInit'])
            ->getMock();
        $stub->method('curlInit')->willReturn(123);
        $stub->method('setCurlOpt')->willReturnCallback(function ($ch, $type, $value) use (&$sentHeaders) {
            if ($type === CURLOPT_HTTPHEADER) {
                $sentHeaders = $value;
            }
        });
        $stub->method('execute')->willReturn("HTTP/1.1 200 OK\r\nServer: nginx\r\n\r\n{\"count\": 1}");

        $stub->request('GET', 'https://abc.myshopify.com/admin/orders.json', $headers);

        // リクエストにはそのまま載せる
        $this->assertSame($headers, $sentHeaders);
        // ログには値を伏せて出す
        $this->assertCount(1, $logger->records);
        $this->assertSame($expectedLoggedHeaders, $logger->records[0][2]['headers']);
    }

    /**
     * 送る本文・レスポンス本文・URL のクエリにある個人情報を、debug ログでは伏せる
     */
    public function testDebugLogHidesPersonalData()
    {
        $logger = $this->createRecordingLogger();
        $sent = [];
        $stub = $this->getMockBuilder(CurlRequest::class)
            ->setConstructorArgs([$logger])
            ->onlyMethods(['setCurlOpt', 'execute', 'curlInit'])
            ->getMock();
        $stub->method('curlInit')->willReturnCallback(function ($endpoint) use (&$sent) {
            $sent['endpoint'] = $endpoint;
            return 123;
        });
        $stub->method('setCurlOpt')->willReturnCallback(function ($ch, $type, $value) use (&$sent) {
            if ($type === CURLOPT_POSTFIELDS) {
                $sent['postFields'] = $value;
            }
        });
        $address = [
            'name' => 'Taro Yamada',
            'first_name' => 'Taro',
            'last_name' => 'Yamada',
            'address1' => '1-2-3 Chiyoda',
            'zip' => '100-0001',
            'phone' => '090-0000-0000',
        ];
        $responseOrder = [
            'id' => 1001,
            'name' => '#1001',
            'email' => 'taro@example.com',
            'contact_email' => 'taro@example.com',
            'phone' => null,
            'browser_ip' => '203.0.113.1',
            'billing_address' => $address,
            'shipping_address' => $address,
            'customer' => [
                'id' => 2001,
                'email' => 'taro@example.com',
                'first_name' => 'Taro',
                'last_name' => 'Yamada',
                'default_address' => $address,
                'addresses' => [$address],
            ],
            'line_items' => [['id' => 3001, 'name' => 'T-shirt', 'quantity' => 1]],
        ];
        $responseBody = json_encode(['order' => $responseOrder]);
        $stub->method('execute')->willReturn("HTTP/1.1 201 Created\r\nServer: nginx\r\n\r\n" . $responseBody);
        $payload = ['order' => ['email' => 'taro@example.com', 'shipping_address' => $address, 'note' => 'gift']];

        $stub->request(
            'POST',
            'https://abc.myshopify.com/admin/orders.json',
            [],
            $payload,
            ['email' => 'taro@example.com', 'status' => 'any']
        );

        // リクエストにはそのまま載せる
        $this->assertSame(
            'https://abc.myshopify.com/admin/orders.json?email=taro%40example.com&status=any',
            $sent['endpoint']
        );
        $this->assertSame(json_encode($payload), $sent['postFields']);

        $context = $logger->records[0][2];
        $this->assertSame(
            'https://abc.myshopify.com/admin/orders.json?email=%5BFILTERED%5D&status=any POST',
            $context['url']
        );
        $this->assertSame(
            json_encode(['order' => ['email' => '[FILTERED]', 'shipping_address' => '[FILTERED]', 'note' => 'gift']]),
            $context['postFields']
        );
        $this->assertSame('201 : ' . json_encode(['order' => [
            'id' => 1001,
            'name' => '#1001',
            'email' => '[FILTERED]',
            'contact_email' => '[FILTERED]',
            'phone' => null,
            'browser_ip' => '[FILTERED]',
            'billing_address' => '[FILTERED]',
            'shipping_address' => '[FILTERED]',
            'customer' => [
                'id' => 2001,
                'email' => '[FILTERED]',
                'first_name' => '[FILTERED]',
                'last_name' => '[FILTERED]',
                'default_address' => '[FILTERED]',
                'addresses' => '[FILTERED]',
            ],
            'line_items' => [['id' => 3001, 'name' => 'T-shirt', 'quantity' => 1]],
        ]]), $context['response']);
    }

    /**
     * @dataProvider additionalPersonalDataKeyProvider
     */
    public function testDebugLogHidesAdditionalPersonalDataKeys($key, $value)
    {
        $logger = $this->createRecordingLogger();
        $body = json_encode(['order' => ['id' => 1001, $key => $value]]);
        $stub = $this->createCurlRequestStub($logger, "HTTP/1.1 200 OK\r\nServer: nginx\r\n\r\n" . $body);

        $stub->request('GET', 'https://abc.myshopify.com/admin/orders/1001.json');

        $this->assertSame(
            '200 : ' . json_encode(['order' => ['id' => 1001, $key => '[FILTERED]']]),
            $logger->records[0][2]['response']
        );
    }

    public function additionalPersonalDataKeyProvider()
    {
        return [
            ['abandoned_checkout_url', 'https://abc.myshopify.com/1/checkouts/abc/recover?key=xyz'],
            ['order_status_url', 'https://abc.myshopify.com/1/orders/abc/authenticate?key=xyz'],
            ['sms_marketing_phone', '+819000000000'],
            ['shop_owner', 'Taro Yamada'],
            ['customer_email', 'shop@example.com'],
            ['client_details', ['browser_ip' => '203.0.113.1', 'user_agent' => 'Mozilla/5.0']],
            ['destination_location', ['name' => 'Taro Yamada', 'address1' => '1-2-3 Chiyoda']],
            // shop・location は住所をオブジェクトに入れず、直下に並べる
            ['address1', '1-2-3 Chiyoda'],
            ['address2', 'Room 101'],
            ['city', 'Chiyoda-ku'],
            ['zip', '100-0001'],
        ];
    }

    /**
     * キーの大文字小文字を問わない。伏せた値のほかは、本文の書式（空白・エスケープ・数値の表記）をそのまま残す
     */
    public function testDebugLogMasksKeysCaseInsensitivelyAndKeepsBodyFormat()
    {
        $logger = $this->createRecordingLogger();
        $body = '{"products": [{"title": "T\\u30b7\\u30e3\\u30c4\\/\\u767d", "price": 1.0, "Email" : "taro@example.com"}]}';
        $stub = $this->createCurlRequestStub($logger, "HTTP/1.1 200 OK\r\nServer: nginx\r\n\r\n" . $body);

        $stub->request('GET', 'https://abc.myshopify.com/admin/products.json');

        $this->assertSame(
            '200 : {"products": [{"title": "T\\u30b7\\u30e3\\u30c4\\/\\u767d", "price": 1.0, "Email" : "[FILTERED]"}]}',
            $logger->records[0][2]['response']
        );
    }

    /**
     * 文字列の値に括弧・引用符・キーに似た並びがあっても、正しく伏せる
     */
    public function testDebugLogMasksValuesContainingJsonLikeCharacters()
    {
        $logger = $this->createRecordingLogger();
        $body = json_encode(['order' => [
            'shipping_address' => ['address1' => 'Room {1} "A"', 'name' => 'Taro [Yamada]'],
            'addresses' => [['address1' => '1-2-3 }', 'zip' => '100-0001'], ['address1' => '{', 'zip' => ']']],
            'email' => 'a\\"b@example.com',
            'note' => '"email":"not-a-key"',
            'id' => 1,
        ]]);
        $stub = $this->createCurlRequestStub($logger, "HTTP/1.1 200 OK\r\nServer: nginx\r\n\r\n" . $body);

        $stub->request('GET', 'https://abc.myshopify.com/admin/orders.json');

        $this->assertSame('200 : ' . json_encode(['order' => [
            'shipping_address' => '[FILTERED]',
            'addresses' => '[FILTERED]',
            'email' => '[FILTERED]',
            'note' => '"email":"not-a-key"',
            'id' => 1,
        ]]), $logger->records[0][2]['response']);
    }

    /**
     * 整形された（改行・インデント入りの）本文でも伏せる
     */
    public function testDebugLogMasksPrettyPrintedBody()
    {
        $logger = $this->createRecordingLogger();
        $order = ['id' => 1, 'email' => 'taro@example.com', 'shipping_address' => ['name' => 'Taro Yamada']];
        $stub = $this->createCurlRequestStub(
            $logger,
            "HTTP/1.1 200 OK\r\nServer: nginx\r\n\r\n" . json_encode(['order' => $order], JSON_PRETTY_PRINT)
        );

        $stub->request('GET', 'https://abc.myshopify.com/admin/orders/1.json');

        $this->assertSame('200 : ' . json_encode(['order' => [
            'id' => 1,
            'email' => '[FILTERED]',
            'shipping_address' => '[FILTERED]',
        ]], JSON_PRETTY_PRINT), $logger->records[0][2]['response']);
    }

    /**
     * 伏せるキーの中に同じキーがあっても外側でまとめて伏せ、文字列の末尾のバックスラッシュで読み違えない
     */
    public function testDebugLogMasksNestedSameKeyAndTrailingBackslash()
    {
        $logger = $this->createRecordingLogger();
        $body = json_encode(['fulfillment_order' => [
            'destination' => ['destination' => ['address1' => 'x'], 'email' => 'taro@example.com'],
            'note' => 'ends with \\',
            'email' => 'taro@example.com',
            'id' => 1,
        ]]);
        $stub = $this->createCurlRequestStub($logger, "HTTP/1.1 200 OK\r\nServer: nginx\r\n\r\n" . $body);

        $stub->request('GET', 'https://abc.myshopify.com/admin/fulfillment_orders/1.json');

        $this->assertSame('200 : ' . json_encode(['fulfillment_order' => [
            'destination' => '[FILTERED]',
            'note' => 'ends with \\',
            'email' => '[FILTERED]',
            'id' => 1,
        ]]), $logger->records[0][2]['response']);
    }

    /**
     * 送る本文が stdClass でも、レスポンスのトップレベルが配列でも伏せる
     */
    public function testDebugLogMasksStdClassPayloadAndTopLevelArrayResponse()
    {
        $logger = $this->createRecordingLogger();
        $body = json_encode([['id' => 1, 'email' => 'taro@example.com']]);
        $stub = $this->createCurlRequestStub($logger, "HTTP/1.1 200 OK\r\nServer: nginx\r\n\r\n" . $body);
        $payload = new \stdClass();
        $payload->customer = (object) ['email' => 'taro@example.com', 'note' => 'vip'];

        $stub->request('POST', 'https://abc.myshopify.com/admin/customers.json', [], $payload);

        $context = $logger->records[0][2];
        $this->assertSame('{"customer":{"email":"[FILTERED]","note":"vip"}}', $context['postFields']);
        $this->assertSame('taro@example.com', $payload->customer->email, '呼び出し側の値は書き換えない');
        $this->assertSame('200 : [{"id":1,"email":"[FILTERED]"}]', $context['response']);
    }

    /**
     * エンドポイントに書いてあったクエリも伏せる。送り先の URL は変えない
     */
    public function testDebugLogMasksQueryWrittenInEndpoint()
    {
        $logger = $this->createRecordingLogger();
        $sent = [];
        $stub = $this->createCurlRequestStub($logger, null, $sent);
        $endpoint = 'https://abc.myshopify.com/admin/customers/search.json?email=taro%40example.com&limit=1';

        $stub->request('GET', $endpoint, [], null, ['fields' => 'id']);

        $this->assertSame($endpoint . '?fields=id', $sent['endpoint']);
        $this->assertSame(
            'https://abc.myshopify.com/admin/customers/search.json?email=%5BFILTERED%5D&limit=1?fields=id GET',
            $logger->records[0][2]['url']
        );
    }

    /**
     * クエリのパラメータに stdClass 以外のオブジェクトがあっても、公開プロパティの値を伏せる
     */
    public function testDebugLogMasksCustomObjectInParameters()
    {
        $logger = $this->createRecordingLogger();
        $stub = $this->createCurlRequestStub($logger);
        $filter = new class {
            public $email = 'taro@example.com';
            public $status = 'any';
        };

        $stub->request('GET', 'https://abc.myshopify.com/admin/orders.json', [], null, ['filter' => $filter]);

        $this->assertSame(
            'https://abc.myshopify.com/admin/orders.json?filter%5Bemail%5D=%5BFILTERED%5D&filter%5Bstatus%5D=any GET',
            $logger->records[0][2]['url']
        );
    }

    /**
     * stdClass 以外のオブジェクトを送るときも、実際に送る JSON と同じ形にしてから伏せる
     *
     * @dataProvider customObjectPayloadProvider
     */
    public function testDebugLogMasksCustomObjectPayload($payload, $expected)
    {
        $logger = $this->createRecordingLogger();
        $sent = [];
        $stub = $this->createCurlRequestStub($logger, null, $sent);

        $stub->request('POST', 'https://abc.myshopify.com/admin/customers.json', [], $payload);

        $this->assertStringContainsString('taro@example.com', $sent['postFields'], '送る本文は変えない');
        $this->assertSame($expected, $logger->records[0][2]['postFields']);
    }

    public function customObjectPayloadProvider()
    {
        $customer = new class {
            public $email = 'taro@example.com';
            public $note = 'vip';
        };
        $serializable = new class implements \JsonSerializable {
            public function jsonSerialize(): mixed
            {
                return ['customer' => ['email' => 'taro@example.com', 'note' => 'vip']];
            }
        };
        return [
            '公開プロパティを持つオブジェクトを配列に入れる' => [
                ['customer' => $customer],
                '{"customer":{"email":"[FILTERED]","note":"vip"}}',
            ],
            'JsonSerializable' => [
                $serializable,
                '{"customer":{"email":"[FILTERED]","note":"vip"}}',
            ],
        ];
    }

    /**
     * JSON にできない（自分自身を参照する）本文は、ログに出さない
     *
     * @dataProvider circularPayloadProvider
     */
    public function testDebugLogDoesNotOutputUnencodablePayload($payload)
    {
        $logger = $this->createRecordingLogger();
        $stub = $this->createCurlRequestStub($logger);

        $stub->request('POST', 'https://abc.myshopify.com/admin/customers.json', [], $payload);

        $this->assertSame('[unloggable body]', $logger->records[0][2]['postFields']);
    }

    public function circularPayloadProvider()
    {
        $custom = new class {
            public $email = 'taro@example.com';
            public $self;
        };
        $custom->self = $custom;
        $object = (object) ['email' => 'taro@example.com'];
        $object->self = $object;
        $array = ['email' => 'taro@example.com'];
        $array['self'] = &$array;
        return [
            '独自クラス' => [['customer' => $custom]],
            'stdClass' => [$object],
            '配列' => [$array],
        ];
    }

    /**
     * 送る本文の JSON 化は 1 回だけ。ログのためにもう一度 jsonSerialize() を呼ばない
     */
    public function testPayloadIsSerializedOnlyOnce()
    {
        $logger = $this->createRecordingLogger();
        $stub = $this->createCurlRequestStub($logger);
        $payload = new class implements \JsonSerializable {
            public $calls = 0;

            public function jsonSerialize(): mixed
            {
                $this->calls++;
                return ['customer' => ['email' => 'taro@example.com']];
            }
        };

        $stub->request('POST', 'https://abc.myshopify.com/admin/customers.json', [], $payload);

        $this->assertSame(1, $payload->calls);
        $this->assertSame('{"customer":{"email":"[FILTERED]"}}', $logger->records[0][2]['postFields']);
    }

    /**
     * 前のリクエストの本文が、次のリクエストのログに残らない
     */
    public function testPreviousPayloadDoesNotLeakIntoNextLog()
    {
        $logger = $this->createRecordingLogger();
        $stub = $this->createCurlRequestStub($logger);

        $stub->request('POST', 'https://abc.myshopify.com/admin/customers.json', [], ['customer' => ['note' => 'vip']]);
        $stub->request('GET', 'https://abc.myshopify.com/admin/customers.json');

        $this->assertCount(2, $logger->records);
        $this->assertSame('{"customer":{"note":"vip"}}', $logger->records[0][2]['postFields']);
        $this->assertNull($logger->records[1][2]['postFields']);
    }

    /**
     * 正規表現が処理の上限に達して伏せられなかったときは、伏せていない本文を出さない
     */
    public function testDebugLogDoesNotFallBackToRawBodyWhenMaskingFails()
    {
        // ini_set() の戻り値は失敗すると false になるので、元の値は ini_get() で控える
        $jit = ini_get('pcre.jit');
        $backtrackLimit = ini_get('pcre.backtrack_limit');
        $this->assertNotFalse(ini_set('pcre.jit', '0'));
        $this->assertNotFalse(ini_set('pcre.backtrack_limit', '1'));
        try {
            $logger = $this->createRecordingLogger();
            $stub = $this->createCurlRequestStub(
                $logger,
                "HTTP/1.1 200 OK\r\nServer: nginx\r\n\r\n" . '{"email":"taro@example.com","id":1}'
            );

            $stub->request('GET', 'https://abc.myshopify.com/admin/orders.json');
        } finally {
            ini_set('pcre.jit', $jit);
            ini_set('pcre.backtrack_limit', $backtrackLimit);
        }

        $this->assertSame('200 : [unloggable body]', $logger->records[0][2]['response']);
    }

    /**
     * 伏せるキーの値が途中で切れていて読み切れないときは、一部だけ伏せて残りを出すことはせず、本文を出さない
     *
     * @dataProvider truncatedBodyProvider
     */
    public function testDebugLogDoesNotOutputPartiallyMaskedTruncatedBody($body)
    {
        $logger = $this->createRecordingLogger();
        $stub = $this->createCurlRequestStub($logger, "HTTP/1.1 200 OK\r\nServer: nginx\r\n\r\n" . $body);

        $stub->request('GET', 'https://abc.myshopify.com/admin/orders.json');

        $this->assertSame('200 : [unloggable body]', $logger->records[0][2]['response']);
    }

    public function truncatedBodyProvider()
    {
        return [
            'オブジェクト' => ['{"order": {"shipping_address": {"name": "Taro Yamada", "address1": "Chiyoda 1-2-3"'],
            '配列' => ['{"customer": {"addresses": [{"name": "Taro Yamada"}, {"name": "Hanako'],
            '文字列' => ['{"order": {"id": 1, "email": "taro@exam'],
        ];
    }

    /**
     * JSON でないレスポンス本文はそのまま出す
     */
    public function testDebugLogKeepsNonJsonResponse()
    {
        $logger = $this->createRecordingLogger();
        $stub = $this->createCurlRequestStub($logger, "HTTP/1.1 502 Bad Gateway\r\nServer: nginx\r\n\r\nBad Gateway");

        $stub->request('GET', 'https://abc.myshopify.com/admin/orders.json');

        $this->assertSame('502 : Bad Gateway', $logger->records[0][2]['response']);
    }

    /**
     * ShopifyClient・ShopifyClientNonOAuth が実際に組み立てる認証ヘッダーを CurlRequest に通し、
     * 秘密の値が debug ログのどこにも残らないことを確かめる（ヘッダー名が変わったときの漏れを防ぐ）
     */
    public function testClientCredentialsDoNotAppearInDebugLog()
    {
        $clients = [];
        $client = new ShopifyClient('abc.myshopify.com');
        $client->setAccessToken('shpat0123456789abcdef');
        $clients['shpat0123456789abcdef'] = $client;
        $nonOAuth = new ShopifyClientNonOAuth('abc.myshopify.com');
        $nonOAuth->setApiKey('api-key-value');
        $nonOAuth->setSecretKey('secret-key-value');
        $clients[base64_encode('api-key-value:secret-key-value')] = $nonOAuth;

        foreach ($clients as $secret => $shopifyClient) {
            $logger = $this->createRecordingLogger();
            $shopifyClient->setHttpClient($this->createCurlRequestStub($logger));

            $shopifyClient->call('GET', 'orders');

            $this->assertCount(1, $logger->records);
            $this->assertStringNotContainsString($secret, json_encode($logger->records));
        }
    }

    private function createRecordingLogger()
    {
        return new class extends AbstractLogger {
            public $records = [];

            public function log($level, string|\Stringable $message, array $context = []): void
            {
                $this->records[] = [$level, (string) $message, $context];
            }
        };
    }

    /**
     * @param array|null $sent 渡すと、送った URL（endpoint）と本文（postFields）をここに記録する
     */
    private function createCurlRequestStub($logger, $rawResponse = null, ?array &$sent = null)
    {
        $stub = $this->getMockBuilder(CurlRequest::class)
            ->setConstructorArgs([$logger])
            ->onlyMethods(['setCurlOpt', 'execute', 'curlInit'])
            ->getMock();
        $stub->method('curlInit')->willReturnCallback(function ($endpoint) use (&$sent) {
            $sent['endpoint'] = $endpoint;
            return 123;
        });
        $stub->method('setCurlOpt')->willReturnCallback(function ($ch, $type, $value) use (&$sent) {
            if ($type === CURLOPT_POSTFIELDS) {
                $sent['postFields'] = $value;
            }
        });
        $stub->method('execute')->willReturn(
            $rawResponse ?? "HTTP/1.1 200 OK\r\nServer: nginx\r\n\r\n{\"count\": 1}"
        );
        return $stub;
    }

    public function headerProvider()
    {
        return [
            'アクセストークン' => [
                ['Content-Type: application/json', 'X-Shopify-Access-Token: a1b5f44g5y4544252c456'],
                ['Content-Type: application/json', 'X-Shopify-Access-Token: [FILTERED]'],
            ],
            'Basic 認証（ShopifyClientNonOAuth）' => [
                ['Content-Type: application/json', 'authorization: Basic YWJjOmRlZg=='],
                ['Content-Type: application/json', 'authorization: [FILTERED]'],
            ],
            'ヘッダー名の大文字小文字は問わない' => [
                ['x-shopify-access-token: a1b5f44g5y4544252c456', 'Authorization: Basic YWJjOmRlZg=='],
                ['x-shopify-access-token: [FILTERED]', 'Authorization: [FILTERED]'],
            ],
        ];
    }
}
