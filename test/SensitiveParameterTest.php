<?php
/**
 * @copyright Copyright (c) 2017 Shopify Inc.
 * @license MIT
 */

namespace Shopify;

use PHPUnit\Framework\TestCase;

/**
 * 秘密の値を受け取る引数が、例外のトレースに残らないことを確かめる
 */
class SensitiveParameterTest extends TestCase
{
    private $exceptionIgnoreArgs;

    protected function setUp(): void
    {
        // 本体のイメージは zend.exception_ignore_args=1 で引数を残さないので、残す設定にして確かめる
        $this->exceptionIgnoreArgs = ini_set('zend.exception_ignore_args', '0');
    }

    protected function tearDown(): void
    {
        ini_set('zend.exception_ignore_args', $this->exceptionIgnoreArgs);
    }

    /**
     * @dataProvider sensitiveParameterProvider
     */
    public function testParameterIsMarkedSensitive($className, $methodName, $parameterName)
    {
        $parameters = (new \ReflectionMethod($className, $methodName))->getParameters();
        $parameter = current(array_filter($parameters, function ($parameter) use ($parameterName) {
            return $parameter->getName() === $parameterName;
        }));

        $this->assertNotFalse($parameter);
        $this->assertCount(1, $parameter->getAttributes(\SensitiveParameter::class));
    }

    public function sensitiveParameterProvider()
    {
        return [
            [ShopifyClient::class, 'setAccessToken', 'accessToken'],
            [ShopifyClientNonOAuth::class, 'setApiKey', 'apiKey'],
            [ShopifyClientNonOAuth::class, 'setSecretKey', 'secretKey'],
            [CurlRequest::class, 'request', 'headers'],
            [CurlRequest::class, 'setCurlOpt', 'value'],
            [CurlRequest::class, 'maskCredentialHeaders', 'headers'],
        ];
    }

    public function testInvalidAccessTokenDoesNotAppearInTrace()
    {
        $client = new ShopifyClient('abc.myshopify.com');
        try {
            $client->setAccessToken('short-secret');
            $this->fail('例外が投げられなかった');
        } catch (\InvalidArgumentException $e) {
            $this->assertSecretNotInTrace('short-secret', $e);
        }
    }

    public function testHeadersDoNotAppearInTraceWhenRequestFails()
    {
        $stub = $this->getMockBuilder(CurlRequest::class)
            ->onlyMethods(['setCurlOpt', 'execute', 'curlInit'])
            ->getMock();
        $stub->method('curlInit')->willReturn(123);
        // 例外は呼ばれたときに作る（トレースに request() の呼び出しが入るように）
        $stub->method('execute')->willReturnCallback(function () {
            throw new \RuntimeException('connection failed');
        });
        try {
            $stub->request('GET', 'https://abc.myshopify.com/admin/orders.json', [
                'X-Shopify-Access-Token: shpat0123456789abcdef',
            ]);
            $this->fail('例外が投げられなかった');
        } catch (\RuntimeException $e) {
            $this->assertSecretNotInTrace('shpat0123456789abcdef', $e);
        }
    }

    private function assertSecretNotInTrace($secret, \Throwable $e)
    {
        $args = array_merge(...array_map(function ($frame) {
            return $frame['args'] ?? [];
        }, $e->getTrace()));
        $this->assertNotEmpty($args, 'トレースに引数が残る設定になっていない');
        foreach ($this->collectStrings($args) as $value) {
            $this->assertStringNotContainsString($secret, $value);
        }
    }

    /**
     * 配列をたどって文字列だけを集める（PHPUnit のオブジェクトはたどらない）
     */
    private function collectStrings(array $values)
    {
        $strings = [];
        array_walk_recursive($values, function ($value) use (&$strings) {
            if (is_string($value)) {
                $strings[] = $value;
            }
        });
        return $strings;
    }
}
