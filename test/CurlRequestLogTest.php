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

    private function createCurlRequestStub($logger)
    {
        $stub = $this->getMockBuilder(CurlRequest::class)
            ->setConstructorArgs([$logger])
            ->onlyMethods(['setCurlOpt', 'execute', 'curlInit'])
            ->getMock();
        $stub->method('curlInit')->willReturn(123);
        $stub->method('execute')->willReturn("HTTP/1.1 200 OK\r\nServer: nginx\r\n\r\n{\"count\": 1}");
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
