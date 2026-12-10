<?php
/**
 * @copyright Copyright (c) 2017 Shopify Inc.
 * @license MIT
 */

namespace Shopify;

use PHPUnit\Framework\TestCase;

/**
 * var_dump・print_r でクライアントを表示しても、秘密の値が出ないことを確かめる
 */
class DebugInfoTest extends TestCase
{
    public function testShopifyClientHidesAccessToken()
    {
        $client = new ShopifyClient('abc.myshopify.com');
        $client->setAccessToken('shpat0123456789abcdef');

        foreach ($this->dumps($client) as $dump) {
            $this->assertStringNotContainsString('shpat0123456789abcdef', $dump);
            $this->assertStringContainsString('[FILTERED]', $dump);
            $this->assertStringContainsString('abc.myshopify.com', $dump);
        }
    }

    public function testShopifyClientNonOAuthHidesApiKeyAndSecretKey()
    {
        $client = new ShopifyClientNonOAuth('abc.myshopify.com');
        $client->setApiKey('api-key-value');
        $client->setSecretKey('secret-key-value');

        foreach ($this->dumps($client) as $dump) {
            $this->assertStringNotContainsString('api-key-value', $dump);
            $this->assertStringNotContainsString('secret-key-value', $dump);
            $this->assertStringContainsString('abc.myshopify.com', $dump);
        }
        $info = $client->__debugInfo();
        $this->assertSame('[FILTERED]', $info['apiKey']);
        $this->assertSame('[FILTERED]', $info['secretKey']);
    }

    public function testUnsetSecretsAreShownAsNull()
    {
        $info = (new ShopifyClientNonOAuth('abc.myshopify.com'))->__debugInfo();

        $this->assertNull($info['accessToken']);
        $this->assertNull($info['apiKey']);
        $this->assertNull($info['secretKey']);
    }

    private function dumps($client)
    {
        ob_start();
        var_dump($client);
        $varDump = ob_get_clean();
        return ['var_dump' => $varDump, 'print_r' => print_r($client, true)];
    }
}
