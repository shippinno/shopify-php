<?php
/**
 * @copyright Copyright (c) 2017 Shopify Inc.
 * @license MIT
 */

namespace Shopify;

use PHPUnit\Framework\TestCase;

class ShopifyShopTest extends TestCase
{
    public function testRead()
    {
        $client = new ShopifyClient('040350450399894.myshopify.com');
        $client->setAccessToken('ab3fj34oiri23difc');
        $client->setHttpClient(new MockRequest());
        $out = $client->shops->read();
        $this->assertEquals($out[0], "GET");
        $this->assertEquals($out[1], "https://040350450399894.myshopify.com/admin/shop.json");
    }
}
