<?php
/**
 * @copyright Copyright (c) 2017 Shopify Inc.
 * @license MIT
 */

namespace Shopify;

use Psr\Log\LoggerAwareTrait;
use Psr\Log\NullLogger;

class CurlRequest implements HttpRequestInterface
{
    use LoggerAwareTrait;

    /**
     * debug ログで値を伏せるヘッダー（小文字）
     */
    private const CREDENTIAL_HEADERS = ['x-shopify-access-token', 'authorization'];

    /**
     * debug ログで値を伏せる、個人情報を持つキー（送る本文・レスポンス本文・URL のクエリ）。
     * 住所はオブジェクトごと伏せる（住所の name は氏名だが、商品などの name は伏せないため）。
     * キーの一覧に無い項目（note、note_attributes・properties の name/value、追跡番号など）は伏せない。
     */
    private const PERSONAL_DATA_KEYS = [
        'email',
        'contact_email',
        'phone',
        'first_name',
        'last_name',
        'browser_ip',
        'client_details',
        'sms_marketing_phone',
        'customer_email',
        'shop_owner',
        'abandoned_checkout_url',
        'order_status_url',
        'billing_address',
        'shipping_address',
        'default_address',
        'addresses',
        'destination',
        'destination_location',
    ];

    public function __construct($logger = null)
    {
        $this->setLogger(is_null($logger) ? new NullLogger : $logger);
    }

    public function request(
        $method,
        $endpoint,
        #[\SensitiveParameter] array $headers = [],
        $payload = null,
        array $parameters = []
    ) {
        $loggedEndpoint = $endpoint;
        if ($parameters) {
            $loggedEndpoint .= "?" . http_build_query($this->maskPersonalData($parameters));
            $endpoint .= "?" . http_build_query($parameters);
        }
        $ch = $this->curlInit($endpoint);
        if ($payload) {
            $this->setCurlOpt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
        }
        if (in_array($method, ["PUT", "DELETE"], true)) {
            $this->setCurlOpt($ch, CURLOPT_CUSTOMREQUEST, $method);
        }
        $this->setCurlOpt($ch, CURLOPT_HTTPHEADER, $headers);
        $this->setCurlOpt($ch, CURLOPT_RETURNTRANSFER, true);
        $this->setCurlOpt($ch, CURLOPT_HEADER, 1);
        $response = $this->execute($ch);
        $curlResponse =  new CurlResponse($response);
        $this->logger->debug('Shopify request&response.', [
            'url' => $loggedEndpoint . ' ' . $method,
            'postFields' => $this->maskPersonalData($payload),
            'headers' => $this->maskCredentialHeaders($headers),
            'response' => $curlResponse->httpStatus() . ' : ' . $this->maskPersonalDataInJson($curlResponse->body())
        ]);
        return $curlResponse;
    }

    private function maskCredentialHeaders(#[\SensitiveParameter] array $headers)
    {
        return array_map(function (#[\SensitiveParameter] $header) {
            $name = strstr($header, ':', true);
            if ($name !== false && in_array(strtolower(trim($name)), self::CREDENTIAL_HEADERS, true)) {
                return $name . ': [FILTERED]';
            }
            return $header;
        }, $headers);
    }

    /**
     * 配列・オブジェクトをたどり、個人情報のキーの値を [FILTERED] にする。null はそのまま残す
     */
    private function maskPersonalData($data)
    {
        if (!is_array($data) && !($data instanceof \stdClass)) {
            return $data;
        }
        $masked = is_array($data) ? [] : new \stdClass();
        foreach ($data as $key => $value) {
            if (is_string($key) && $value !== null && in_array(strtolower($key), self::PERSONAL_DATA_KEYS, true)) {
                $value = '[FILTERED]';
            } else {
                $value = $this->maskPersonalData($value);
            }
            if (is_array($masked)) {
                $masked[$key] = $value;
            } else {
                $masked->{$key} = $value;
            }
        }
        return $masked;
    }

    /**
     * JSON の本文だけ伏せて組み立て直す。JSON でなければそのまま返す
     */
    private function maskPersonalDataInJson($body)
    {
        if (!is_string($body) || $body === '') {
            return $body;
        }
        $decoded = json_decode($body);
        if (!is_array($decoded) && !($decoded instanceof \stdClass)) {
            return $body;
        }
        $encoded = json_encode($this->maskPersonalData($decoded), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        // 組み立て直せないときは、伏せていない元の本文には戻さない
        return $encoded === false ? '[unloggable body]' : $encoded;
    }

    protected function execute($ch)
    {
        return curl_exec($ch);
    }

    protected function curlInit($endpoint)
    {
        return curl_init($endpoint);
    }

    protected function setCurlOpt($ch, $type, #[\SensitiveParameter] $value)
    {
        curl_setopt($ch, $type, $value);
    }
}
