<?php
/**
 * @copyright Copyright (c) 2017 Shopify Inc.
 * @license MIT
 */

namespace Shopify;

use PHPUnit\Framework\TestCase;

class ShopifyClientNonOAuthTest extends TestCase
{
    public function testCallSendsBasicAuthorizationHeader()
    {
        $httpClient = new class implements HttpRequestInterface {
            public $requests = [];

            public function request($method, $endpoint, array $headers = [], $payload = null, array $parameters = [])
            {
                $this->requests[] = [$method, $endpoint, $headers, $payload, $parameters];
                return null;
            }
        };
        $client = new ShopifyClientNonOAuth('abc.myshopify.com');
        $client->setApiKey('api-key');
        $client->setSecretKey('secret-key');
        $client->setHttpClient($httpClient);

        $client->call('GET', 'orders', null, ['status' => 'open']);

        $this->assertSame([[
            'GET',
            'https://abc.myshopify.com/admin/orders.json',
            ['Content-Type: application/json', 'authorization: Basic ' . base64_encode('api-key:secret-key')],
            null,
            ['status' => 'open'],
        ]], $httpClient->requests);
    }

    public function testResourcesAreAvailable()
    {
        $client = new ShopifyClientNonOAuth('abc.myshopify.com');
        $this->assertInstanceOf(ShopifyOrder::class, $client->orders);
    }
}
