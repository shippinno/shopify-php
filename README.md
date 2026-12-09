
# 🚧 Work in progress 🚧

[![Build Status](https://travis-ci.org/Shopify/shopify-php.svg?branch=master)](https://travis-ci.org/Shopify/shopify-php) [![codecov](https://codecov.io/gh/Shopify/shopify-php/branch/master/graph/badge.svg)](https://codecov.io/gh/Shopify/shopify-php)


## Getting started

```php
<?php
require 'vendor/autoload.php'; 

use Shopify\ShopifyClient;

$client = new ShopifyClient($access_token, "yourshop.myshopify.com");
$products = $client->products->readList();

```

## Creating orders

```php
$newOrder = ['line_items' => [['title' => 'cool', 'price' => 4]]];
$response = $client->orders->create($newOrder);
```

## Reading orders

```php
$response = $client->orders->read($orderId);
$object = $response->parsedResponse();
```

```php
$orders = $client->orders->readList();
foreach ($order in $orders->parsedResponse()) {
    var_dump($order->id);
}
```

## Updating orders

```php
$response = $client->orders->update($orderId, ["note" => "cool order"]);
```

## Counting open orders

```php
$response = $client->orders->readCount(["status" => "open"]);
```

## Deleting orders

```php
$response = $client->orders->delete($orderId);
```

--- 

## 開発環境

`docker/php83` は shippinno/shippinno-php7.4 の `docker/php83`（`feature/php83-laravel11` のコミット `ad52754`）をそのまま写したもので、本体と同じ PHP・拡張・php.ini でテストできる。ここだけで書き換えず、本体側の変更に合わせて写し直す。

手順は bash で実行する。

```bash
# 依存の取得
docker compose run --rm -u "$(id -u):$(id -g)" -e COMPOSER_HOME=/tmp/composer php composer install

# テスト
docker compose run --rm -u "$(id -u):$(id -g)" php vendor/bin/phpunit

# PHP CodeSniffer
docker compose run --rm -u "$(id -u):$(id -g)" php vendor/bin/phpcs ./src/ --standard=PSR2
docker compose run --rm -u "$(id -u):$(id -g)" php vendor/bin/phpcs ./test/ --standard=PSR2
```
