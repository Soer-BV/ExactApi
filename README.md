# ExactApi
Exact Globe PHP API with Clickker

Install via composer:
````
composer require soerbv/exactapi
````

Usage:
````php
$client = new Client($host, $administration, $apikey);
$data = $client->getItemStock("BEK0003");
print_r(json_decode($data));
````

Timeouts:
````php
$client->setConnectTimeout(10); // seconds to connect (default 10)
$client->setTimeout(300);       // seconds for the whole request, 0 = no limit (default 300)
````

Errors:

All errors extend `SoerBV\Api\Exception` (`getStatusCode()`, `getResponseBody()`).

| Exception | When | Retry? |
|---|---|---|
| `TimeoutException` | curl timeout, or HTTP 524/504 from a proxy such as Cloudflare (which gives up after ~120s) | **No** for requests that create or change data: the server may still finish the request |
| `TooManyRequestsException` | HTTP 429, e.g. the Globe input file is in use | Yes, after a short pause |
| `ConnectionException` | No HTTP response at all (DNS, connection refused, TLS) | Depends on the request |
| `Exception` | Any other non-2xx response | No |

Large orders:

Creating an order with hundreds of lines in one request can take longer than a proxy allows.
Create the order with a first batch of lines and add the rest in batches:
````php
$order = json_decode($client->createPurchaseOrder(['Header' => $header, 'Lines' => $firstBatch]), true);
$number = $order['Header']['PurchaseOrderNumber'];
$client->addPurchaseOrderLines($number, $nextBatch);
// same for sales orders: createSalesOrder() + addSalesOrderLines()
````
