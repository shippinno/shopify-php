<?php
/**
 * @copyright Copyright (c) 2017 Shopify Inc.
 * @license MIT
 */

namespace Shopify;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class ShopifyClientTest extends TestCase
{
    private const INVALID_SHOP_NAME =
        'Shop name should be 3-100 letters, numbers, or hyphens e.g. your-store.myshopify.com';

    public function testSetShopnameTooManyPeriods()
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage(self::INVALID_SHOP_NAME);
        new ShopifyClient("too.many.periods.myshopify.com");
    }

    public function testSetShopnameWithInvalidCharacters()
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage(self::INVALID_SHOP_NAME);
        new ShopifyClient("to*&^%$'abc.myshopify.com");
    }

    public function testSetShopnameTooShort()
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage(self::INVALID_SHOP_NAME);
        new ShopifyClient("ab.myshopify.com");
    }

    public function testSetShopnameTooLong()
    {
        $shopName = str_repeat("a", 101);
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage(self::INVALID_SHOP_NAME);
        new ShopifyClient($shopName . ".myshopify.com");
    }

    public function testSetShopnameAcceptsBetween3And100Characters()
    {
        $client = new ShopifyClient("abc.myshopify.com");
        $client->setHttpClient(new MockRequest());
        $this->assertEquals("https://abc.myshopify.com/admin/shop.json", $client->call("GET", "shop")[1]);

        $shopName = str_repeat("a", 100);
        $client->setShopName($shopName . ".myshopify.io");
        $this->assertEquals("https://" . $shopName . ".myshopify.io/admin/shop.json", $client->call("GET", "shop")[1]);
    }

    public function testSetShopnameNotMyshopify()
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage(self::INVALID_SHOP_NAME);
        new ShopifyClient("josh.joshstore.com");
    }

    public function testSetInvalidAccessToken()
    {
        $client = new ShopifyClient("040350450399894.myshopify.com");
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage("Access token should be between 10 and 100 letters and numbers");
        $client->setAccessToken("abc");
    }

    /**
     * 正規表現の `$` は末尾の改行の直前にも一致するので、改行付きの値も弾くことを確かめる
     */
    public function testSetAccessTokenRejectsTrailingNewline()
    {
        $client = new ShopifyClient('abc.myshopify.com');
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Access token should be between 10 and 100 letters and numbers');
        $client->setAccessToken("abcdefghijk\n");
    }

    public function testSetShopNameRejectsTrailingNewline()
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage(self::INVALID_SHOP_NAME);
        new ShopifyClient("abc.myshopify.com\n");
    }

    public function testRequestOnlyAcceptsValidMethods()
    {
        $client = new ShopifyClient("040350450399894.myshopify.com");
        $client->setHttpClient(new MockRequest());
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage("Method not valid");
        $client->call("OPTIONS", "https://040350450399894.myshopify.com/admin/products.json", null, null);
    }

    public function resourcePropertyProvider()
    {
        return [
            ['orders', ShopifyOrder::class],
            ['fulfillments', ShopifyFulfillment::class],
            ['checkouts', ShopifyCheckout::class],
            ['fulfillment_events', ShopifyFulfillmentEvent::class],
            ['products', ShopifyProduct::class],
            ['shops', ShopifyShop::class],
            ['variants', ShopifyVariant::class],
            ['locations', ShopifyLocation::class],
            ['inventory_levels', ShopifyInventoryLevel::class],
        ];
    }

    /**
     * @dataProvider resourcePropertyProvider
     */
    public function testConstructorSetsResourceProperties($property, $className)
    {
        $client = new ShopifyClient("040350450399894.myshopify.com");
        $this->assertInstanceOf($className, $client->{$property});
    }

    public function testCall()
    {
        $client = new ShopifyClient("040350450399894.myshopify.com");
        $client->setAccessToken("abnini3ruin4ruinc");
        $client->setHttpClient(new MockRequest());
        $response = $client->call("PUT", "messages/3094304723/templates", ['test' => 'call'], ['since_id' => 4]);
        $this->assertEquals("PUT", $response[0]);
        $this->assertEquals("https://040350450399894.myshopify.com/admin/messages/3094304723/templates.json", $response[1]);
        $this->assertEquals(['Content-Type: application/json', 'X-Shopify-Access-Token: abnini3ruin4ruinc'], $response[2]);
        $this->assertEquals(['test' => 'call'], $response[3]);
        $this->assertEquals(['since_id' => 4], $response[4]);
    }

    public function testSetShopNameAndAccessToken()
    {
        $client = new ShopifyClient("040350450399894.myshopify.com");
        $client->setAccessToken("abnini3ruin4ruinc");
        $client->setHttpClient(new MockRequest());
        $client->setShopName('4234322.myshopify.com');
        $response = $client->call("PUT", "messages/3094304723/templates", ['test' => 'call'], ['since_id' => 4]);
        $this->assertEquals("https://4234322.myshopify.com/admin/messages/3094304723/templates.json", $response[1]);
        $this->assertEquals(['Content-Type: application/json', 'X-Shopify-Access-Token: abnini3ruin4ruinc'], $response[2]);
        $client->setAccessToken('xyzrf43f4ff434t43');
        $response = $client->call("PUT", "messages/3094304723/templates", ['test' => 'call'], ['since_id' => 4]);
        $this->assertEquals("https://4234322.myshopify.com/admin/messages/3094304723/templates.json", $response[1]);
        $this->assertEquals(['Content-Type: application/json', 'X-Shopify-Access-Token: xyzrf43f4ff434t43'], $response[2]);
    }
}
