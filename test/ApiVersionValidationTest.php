<?php
/**
 * @copyright Copyright (c) 2017 Shopify Inc.
 * @license MIT
 */

namespace Shopify;

use PHPUnit\Framework\TestCase;

/**
 * readList() の apiVersion の検証。正規表現の `$` は末尾の改行の直前にも一致するので、改行付きの値も弾くことを確かめる
 */
class ApiVersionValidationTest extends TestCase
{
    /**
     * @dataProvider invalidApiVersionProvider
     */
    public function testReadListRejectsInvalidApiVersion($resourceClass, $apiVersion)
    {
        $resource = new $resourceClass($this->createClientThatMustNotBeCalled());

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Version string must be of YYYY-MM or unstable');
        $resource->readList(['apiVersion' => $apiVersion]);
    }

    public function invalidApiVersionProvider()
    {
        return [
            [ShopifyOrder::class, "2023-01\n"],
            [ShopifyOrder::class, "unstable\n"],
            [ShopifyOrder::class, '2023-1'],
            [ShopifyProduct::class, "2023-01\n"],
            [ShopifyProduct::class, "unstable\n"],
            [ShopifyProduct::class, '2023-1'],
        ];
    }

    /**
     * @dataProvider validApiVersionProvider
     */
    public function testReadListAcceptsValidApiVersion($resourceClass, $apiVersion, $expectedResource)
    {
        $client = $this->getMockBuilder(ShopifyClient::class)
            ->setConstructorArgs(['abc.myshopify.com'])
            ->onlyMethods(['call'])
            ->getMock();
        $client->expects($this->once())
            ->method('call')
            ->with('GET', $expectedResource, null, ['status' => 'any'])
            ->willReturn('response');
        $resource = new $resourceClass($client);

        $this->assertSame('response', $resource->readList(['apiVersion' => $apiVersion, 'status' => 'any']));
    }

    public function validApiVersionProvider()
    {
        return [
            [ShopifyOrder::class, '2023-01', 'api/2023-01/orders'],
            [ShopifyOrder::class, 'unstable', 'api/unstable/orders'],
            [ShopifyProduct::class, '2023-01', 'api/2023-01/products'],
            [ShopifyProduct::class, 'unstable', 'api/unstable/products'],
        ];
    }

    private function createClientThatMustNotBeCalled()
    {
        $client = $this->getMockBuilder(ShopifyClient::class)
            ->setConstructorArgs(['abc.myshopify.com'])
            ->onlyMethods(['call'])
            ->getMock();
        $client->expects($this->never())->method('call');
        return $client;
    }
}
