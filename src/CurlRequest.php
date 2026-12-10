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
     * shop・location は住所をオブジェクトに入れず直下に並べるので、住所の項目も個別に伏せる。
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
        'address1',
        'address2',
        'city',
        'zip',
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
        $loggedEndpoint = $this->maskQueryInEndpoint($endpoint);
        if ($parameters) {
            $loggedEndpoint .= "?" . http_build_query($this->maskPersonalData($parameters));
            $endpoint .= "?" . http_build_query($parameters);
        }
        $ch = $this->curlInit($endpoint);
        // ログにも同じ JSON を使い、本文の JSON 化は 1 回だけにする
        $encodedPayload = null;
        if ($payload) {
            $encodedPayload = json_encode($payload);
            $this->setCurlOpt($ch, CURLOPT_POSTFIELDS, $encodedPayload);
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
            'postFields' => $this->maskPayload($payload, $encodedPayload),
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
     * 送った本文の JSON から、個人情報のキーの値を [FILTERED] にした文字列を作る。
     * 本文を送らなかったときは渡された値をそのまま、JSON にできなかったときは出さない
     */
    private function maskPayload($payload, $encodedPayload)
    {
        if ($encodedPayload === null) {
            return $payload;
        }
        if ($encodedPayload === false) {
            return '[unloggable body]';
        }
        return $this->maskPersonalDataInJson($encodedPayload);
    }

    /**
     * エンドポイントに書いてあったクエリの、個人情報のキーの値を [FILTERED] にする
     */
    private function maskQueryInEndpoint($endpoint)
    {
        $position = strpos($endpoint, '?');
        if ($position === false) {
            return $endpoint;
        }
        parse_str(substr($endpoint, $position + 1), $query);
        return substr($endpoint, 0, $position + 1) . http_build_query($this->maskPersonalData($query));
    }

    /**
     * クエリのパラメータの配列・オブジェクトをたどり、個人情報のキーの値を [FILTERED] にする。null はそのまま残す。
     * stdClass 以外のオブジェクトは、http_build_query() と同じく公開プロパティをたどる
     */
    private function maskPersonalData($data)
    {
        if (is_object($data) && !($data instanceof \stdClass)) {
            $data = (object) get_object_vars($data);
        }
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
     * レスポンス本文の文字列のまま、個人情報のキーの値を [FILTERED] に置き換える。
     * JSON を配列に戻して組み立て直すと本文の何倍ものメモリを使うので、正規表現で置き換える。
     * 伏せた値のほかは、本文の書式（空白・エスケープ・数値の表記）を変えない。
     * 正規表現が処理の上限に達したときや、伏せるキーの値が途中で切れていて読み切れないときは、
     * 一部だけ伏せた本文も出さない
     */
    private function maskPersonalDataInJson($body)
    {
        if (!is_string($body) || $body === '') {
            return $body;
        }
        $unreadable = false;
        $masked = preg_replace_callback(self::personalDataPattern(), function ($matches) use (&$unreadable) {
            if ($matches['unreadable'] !== null) {
                $unreadable = true;
                return $matches[0];
            }
            return $matches['value'] === 'null' ? $matches[0] : $matches['key'] . '"[FILTERED]"';
        }, $body, -1, $count, PREG_UNMATCHED_AS_NULL);
        return ($masked === null || $unreadable) ? '[unloggable body]' : $masked;
    }

    /**
     * 「"キー": 値」に一致する正規表現。値は文字列・数値などに加え、入れ子のオブジェクト・配列ごと取る。
     * 文字列は引用符から引用符までを一つとして読むので、値の中の括弧や「"email":」のような並びには一致しない。
     * 値が { [ " で始まるのに閉じるところまで読めないときは、空の unreadable に一致させて呼び出し側に知らせる
     */
    private static function personalDataPattern()
    {
        static $pattern = null;
        if ($pattern === null) {
            $keys = implode('|', array_map(function ($key) {
                return preg_quote($key, '~');
            }, self::PERSONAL_DATA_KEYS));
            $pattern = '~(?<key>"(?i:' . $keys . ')"\s*+:\s*+)(?:(?<value>(?&val))|(?<unreadable>))'
                . '(?(DEFINE)'
                . '(?<str>"(?:[^"\\\\]++|\\\\.)*+")'
                . '(?<val>(?&str)'
                . '|\{(?:[^{}\[\]"]++|(?&str)|(?&val))*+\}'
                . '|\[(?:[^{}\[\]"]++|(?&str)|(?&val))*+\]'
                . '|[^\s,}\]{\["]++)'
                . ')~s';
        }
        return $pattern;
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
