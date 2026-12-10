<?php
/**
 * @copyright Copyright (c) 2017 Shopify Inc.
 * @license MIT
 */

namespace Shopify;

class ShopifyClientNonOAuth extends ShopifyClient
{
    private $apiKey;
    private $secretKey;

    public function setApiKey(#[\SensitiveParameter] $apiKey)
    {
        $this->apiKey = $apiKey;
    }

    public function setSecretKey(#[\SensitiveParameter] $secretKey)
    {
        $this->secretKey = $secretKey;
    }

    public function __debugInfo(): array
    {
        // 親の get_object_vars() からは、このクラスの private のプロパティが見えないので足す
        return array_merge(parent::__debugInfo(), [
            'apiKey' => $this->apiKey === null ? null : '[FILTERED]',
            'secretKey' => $this->secretKey === null ? null : '[FILTERED]',
        ]);
    }

    protected function authHeaders()
    {
        $authorization = base64_encode($this->apiKey.':'.$this->secretKey);
        return [
            'Content-Type: application/json',
            'authorization: Basic '.$authorization
        ];
    }
}
