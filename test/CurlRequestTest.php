<?php
/**
 * @copyright Copyright (c) 2017 Shopify Inc.
 * @license MIT
 */

namespace Shopify;

use PHPUnit\Framework\TestCase;

class CurlRequestTest extends TestCase
{
    public function testRequest()
    {
        $calls = [];
        $stub = $this->
        getMockBuilder('Shopify\CurlRequest')
            ->onlyMethods(['setCurlOpt', 'execute', 'curlInit'])
            ->getMock();
        $stub->method('curlInit')->willReturnCallback(function ($endpoint) use (&$calls) {
            $calls[] = ['curlInit', $endpoint];
            return 123;
        });
        $stub->method('setCurlOpt')->willReturnCallback(function ($ch, $type, $value) use (&$calls) {
            $calls[] = ['setCurlOpt', $ch, $type, $value];
        });
        $stub->method('execute')->willReturnCallback(function ($ch) use (&$calls) {
            $calls[] = ['execute', $ch];
            return "HTTP/1.1 201 Created\r\nServer: nginx\r\n\r\n{\"count\": 1}";
        });
        $client = new ShopifyClient('040350450399894.myshopify.com');
        $client->setAccessToken('a1b5f44g5y4544252c456');
        $client->setHttpClient($stub);
        $headers = ['Content-Type: application/json', 'X-Shopify-Access-Token: a1b5f44g5y4544252c456'];
        $client->call("PUT", "orders/123", ['order' => ['note' => 'special order!']], ['created_at_max' => '2018-04-25T16:15:47-04:00']);
        $this->assertEquals([
            [
                'curlInit',
                "https://040350450399894.myshopify.com/admin/orders/123.json"
                . "?created_at_max=2018-04-25T16%3A15%3A47-04%3A00",
            ],
            ['setCurlOpt', 123, 10015, '{"order":{"note":"special order!"}}'],
            ['setCurlOpt', 123, 10036, 'PUT'],
            ['setCurlOpt', 123, 10023, $headers],
            ['setCurlOpt', 123, 19913, true],
            ['setCurlOpt', 123, 42, true],
            ['execute', 123],
        ], $calls);
    }
}
