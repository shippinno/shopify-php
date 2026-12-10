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

    public function __construct($logger = null)
    {
        $this->setLogger(is_null($logger) ? new NullLogger : $logger);
    }

    public function request($method, $endpoint, array $headers = [], $payload = null, array $parameters = [])
    {
        if ($parameters) {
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
            'url' => $endpoint. ' ' . $method,
            'postFields' => $payload,
            'headers' => $this->maskCredentialHeaders($headers),
            'response' => $curlResponse->httpStatus().' : '.$curlResponse->body()
        ]);
        return $curlResponse;
    }

    private function maskCredentialHeaders(array $headers)
    {
        return array_map(function ($header) {
            $name = strstr($header, ':', true);
            if ($name !== false && in_array(strtolower(trim($name)), self::CREDENTIAL_HEADERS, true)) {
                return $name . ': [FILTERED]';
            }
            return $header;
        }, $headers);
    }

    protected function execute($ch)
    {
        return curl_exec($ch);
    }

    protected function curlInit($endpoint)
    {
        return curl_init($endpoint);
    }

    protected function setCurlOpt($ch, $type, $value)
    {
        curl_setopt($ch, $type, $value);
    }
}
