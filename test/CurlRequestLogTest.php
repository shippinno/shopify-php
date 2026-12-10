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
        $logger = new class extends AbstractLogger {
            public $records = [];

            public function log($level, string|\Stringable $message, array $context = []): void
            {
                $this->records[] = [$level, (string) $message, $context];
            }
        };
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
