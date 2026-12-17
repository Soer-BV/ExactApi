<?php

namespace SoerBV\Api;
/**
 * @author Rick de Boer <r.deboer@soer.nl>
 */

class Client
{
    protected string $host;
    protected string $administration;
    protected string $apiKey;

    /**
     * Seconds to wait for the connection to be established.
     */
    protected int $connectTimeout = 10;

    /**
     * Maximum number of seconds a request may take in total (0 = no limit).
     */
    protected int $timeout = 300;

    public function __construct(string $host, string $administration, string $apiKey)
    {
        $this->host = $host;
        $this->administration = $administration;
        $this->apiKey = $apiKey;
    }

    public function setConnectTimeout(int $seconds): self
    {
        $this->connectTimeout = $seconds;

        return $this;
    }

    public function setTimeout(int $seconds): self
    {
        $this->timeout = $seconds;

        return $this;
    }

    /**
     * @throws Exception                 Any non-2xx response.
     * @throws TimeoutException          No response in time (curl timeout, or HTTP 524/504 from a proxy such as
     *                                   Cloudflare). The server may still be processing the request: do NOT blindly
     *                                   resend non-idempotent requests.
     * @throws TooManyRequestsException  HTTP 429, e.g. the Globe input file is in use. Safe to retry after a pause.
     * @throws ConnectionException       The request could not be sent or no HTTP response was received.
     */
    public function sendRequest($endpoint, $method, $params = [], $data = null)
    {
        $curl = curl_init();
        $url = $this->host . "/" . $endpoint . "?" . http_build_query($params);

        switch ($method) {
            case "GET":
                curl_setopt($curl, CURLOPT_HTTPGET, 1);
                break;
            case "POST":
                curl_setopt($curl, CURLOPT_POST, 1);
                // Always send a body: a POST without one has no Content-Length header, which IIS/Cloudflare
                // can reject with HTTP 411 Length Required (e.g. api/PurchaseOrder/{number}/Receipt).
                curl_setopt($curl, CURLOPT_POSTFIELDS, $data ? json_encode($data) : '');
                break;
            case "PUT":
                curl_setopt($curl, CURLOPT_CUSTOMREQUEST, "PUT");
                if ($data) {
                    curl_setopt($curl, CURLOPT_POSTFIELDS, json_encode($data));
                }
                break;
            default:
                break;
        }

        curl_setopt($curl, CURLOPT_URL, $url);
        curl_setopt($curl, CURLOPT_RETURNTRANSFER, 1);
        curl_setopt($curl, CURLOPT_CONNECTTIMEOUT, $this->connectTimeout);
        curl_setopt($curl, CURLOPT_TIMEOUT, $this->timeout);
        curl_setopt($curl, CURLOPT_HTTPHEADER, array(
            'X-ApiKey: ' . $this->apiKey,
            'administration: ' . $this->administration,
            'Content-Type: application/json'
        ));

        try {
            $result = curl_exec($curl);
            $errorNumber = curl_errno($curl);
            $errorMessage = curl_error($curl);
            $statusCode = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
        } finally {
            curl_close($curl);
        }

        $this->assertSuccessfulResponse($method, $endpoint, $result, $statusCode, $errorNumber, $errorMessage);

        return $result;
    }

    /**
     * @param string|false $result
     * @throws Exception
     */
    protected function assertSuccessfulResponse(string $method, string $endpoint, $result, int $statusCode, int $errorNumber, string $errorMessage): void
    {
        $request = $method . ' ' . $endpoint;

        if ($errorNumber === CURLE_OPERATION_TIMEDOUT) {
            throw new TimeoutException('Timeout on ' . $request . ' (connect timeout ' . $this->connectTimeout . 's, total timeout ' . $this->timeout . 's): ' . $errorMessage, 0, null, null);
        }

        if ($errorNumber !== 0 || $result === false || $statusCode === 0) {
            throw new ConnectionException('No response for ' . $request . ': ' . $errorMessage, 0, null, null);
        }

        if (in_array($statusCode, [200, 201, 204], true)) {
            return;
        }

        $message = 'Status' . $statusCode . ' received on ' . $request . ': ' . $result;

        if ($statusCode === 524 || $statusCode === 504) {
            throw new TimeoutException($message, $statusCode, null, $result);
        }

        if ($statusCode === 429) {
            throw new TooManyRequestsException($message, $statusCode, null, $result);
        }

        throw new Exception($message, $statusCode, null, $result);
    }

    /**
     * Fetch all items with a maximum of 100 from administration
     */
     public function getAllItems($start, $limit, $changeDate = null)
     {
         if ($limit > 500) return "Limit is higher than allowed. The maximum amount of items is 500.";

         $params = array(
             'skip' => $start,
             'take' => $limit,
                'changeDate' => $changeDate
         );

         return $this->sendRequest('api/Item', 'GET', $params);
     }

     /**
      * Fetch Item by Item SKU
      */
     public function getItemByCode($code)
     {
         $params = array(
             'itemCode' => $code,
         );
         return $this->sendRequest("api/Item/ByItemCode", "GET", $params);
     }

     public function getSupplierInfo($code)
     {
         return $this->sendRequest("api/Account/ByCred/" . $code, "GET");
     }

     public function getDebtorInfo($code)
     {
         return $this->sendRequest("api/Account/ByDeb/" . $code, "GET");
     }

     public function getDebtorBalance($skip = 0, $take = 0, $debtorNumber = '', $details = false, $expiredReceivables = false)
     {
         $params = array(
             'skip' => $skip,
             'take' => $take,
             'debtorNumber' => $debtorNumber,
             'details' => $details,
             'expiredReceivables' => $expiredReceivables
         );

         return $this->sendRequest("api/Account/DebtorBalance", "GET", $params);
     }

     public function getAllAccounts($start, $limit, $changeDate = null, $customerType = null)
     {
         if ($limit > 500) return "Limit is higher than allowed. The maximum amount of accounts is 500.";

         $params = array(
             'skip' => $start,
             'take' => $limit,
             'changeDate' => $changeDate,
             'CustomerType' => $customerType
         );

         return $this->sendRequest('api/Account', 'GET', $params);
     }

    /**
     * Create a new creditor or debtor in the Exact Globe administration
     * @throws Exception
     */
    public function createNewAccount($data)
     {
         return $this->sendRequest('api/Account', 'POST', [], $data);
     }

    /**
     * Update account data in the Exact Globe Administration based on AccountCode
     * @throws Exception
     */
    public function updateAccount($data)
     {
         return $this->sendRequest('api/Account', 'PUT', [], $data);
     }

    /**
     * Update the node of an account
     * @throws Exception
     */
    public function updateNote($id, $data)
     {
         return $this->sendRequest("api/Account/" . $id . "/UpdateNote", 'POST', [], $data);
     }

    /**
     * @throws Exception
     */
    public function retrieveSalesOrder($orderNumber)
    {
        return $this->sendRequest("api/SalesOrder/ByNumber/" . $orderNumber, "GET");
    }

    /**
     * @throws Exception
     */
    public function retrieveAllSalesOrders($start, $limit, $modifiedDate = null)
    {
        if ($limit > 500) return "Limit is higher than allowed. The maximum amount of sales orders is 500.";

        $params = array(
            'skip' => $start,
            'take' => $limit,
            'modified' => $modifiedDate
        );

        return $this->sendRequest('api/SalesOrder', 'GET', $params);
    }

    /**
     * @throws Exception
     */
    public function createSalesOrder($data)
    {
        return $this->sendRequest("api/SalesOrder", "POST", [], $data);
    }

    /**
     * @throws Exception
     */
    public function updateSalesOrderHeader($data)
    {
        return $this->sendRequest("api/SalesOrder/Header", "PUT", [], $data);
    }

    /**
     * @throws Exception
     */
    public function updateSalesOrderLine($data)
    {
        return $this->sendRequest("api/SalesOrder/Line", "PUT", [], $data);
    }

    /**
     * @throws Exception
     */
    public function createPurchaseOrder($data)
    {
        return $this->sendRequest("api/PurchaseOrder", "POST", [], $data);
    }

    /**
     * @throws Exception
     */
    public function updatePurchaseOrderHeader($data)
    {
        return $this->sendRequest("api/PurchaseOrder/Header", "PUT", [], $data);
    }

    /**
     * @throws Exception
     */
    public function updatePurchaseOrderLine($data)
    {
        return $this->sendRequest("api/PurchaseOrder/Line", "PUT", [], $data);
    }

    /**
     * @throws Exception
     */
    public function authorizePurchaseOrder($orderNumber)
    {
        return $this->sendRequest("api/PurchaseOrder/" . $orderNumber . "/Authorize/", "GET");
    }

    /**
     * Add one or more lines to an existing purchase order.
     *
     * Use this to build large orders in batches, so a single request stays well below the proxy timeout.
     *
     * @param array<int, array<string, mixed>> $lines
     * @throws Exception
     */
    public function addPurchaseOrderLines(string $purchaseOrderNumber, array $lines)
    {
        return $this->sendRequest("api/PurchaseOrder/AddNewLine", "POST", [], [
            'PurchaseOrderNumber' => $purchaseOrderNumber,
            'Lines' => array_values($lines),
        ]);
    }

    /**
     * Add one or more lines to an existing sales order.
     *
     * @param array<int, array<string, mixed>> $lines
     * @throws Exception
     */
    public function addSalesOrderLines(string $salesOrderNumber, array $lines)
    {
        return $this->sendRequest("api/SalesOrder/AddNewLine", "POST", [], [
            'SalesOrderNumber' => $salesOrderNumber,
            'Lines' => array_values($lines),
        ]);
    }

    /**
     * @throws Exception
     */
    public function lockSalesOrder($orderNumber)
    {
        return $this->sendRequest("api/SalesOrder/" . $orderNumber . "/Lock/", "GET");
    }

    /**
     * @throws Exception
     */
    public function unlockSalesOrder($orderNumber)
    {
        return $this->sendRequest("api/SalesOrder/" . $orderNumber . "/Unlock/", "GET");
    }

    /**
     * @throws Exception
     */
    public function fulfillSalesOrder($orderNumber, $date) {
        if(is_null($orderNumber) || is_null($date)) {
            return 'The salesOrderNumber and date fields are mandatory.';
        }
        $params = array(
            'salesOrderNumber' => $orderNumber,
            'processDate' => $date
        );
        return $this->sendRequest("api/SalesOrder/" . $orderNumber . "/Fulfill/", "GET", $params);
    }

     public function fulfillSalesOrderPartially($data)
    {
        return $this->sendRequest("api/SalesOrder/FulfillPartial", "POST", [], $data);
    }

    /**
     * @throws Exception
     */
    public function retrieveAllPurchaseOrders($start, $limit, $modifiedDate = null)
    {
        if ($limit > 500) return "Limit is higher than allowed. The maximum amount of purchase orders is 500.";

        $params = array(
            'skip' => $start,
            'take' => $limit,
            'modified' => $modifiedDate
        );

        return $this->sendRequest("api/PurchaseOrder", "GET", $params);
    }

    public function receiptPurchaseOrderPartially($data)
    {
        return $this->sendRequest("api/PurchaseOrder/ReceiptPartial", "POST", [], $data);
    }

    public function receiptPurchaseOrder($purchaseOrderNumber, $processDate)
    {
        $params = [
            'processDate' => $processDate
        ];
        return $this->sendRequest("api/PurchaseOrder/" . $purchaseOrderNumber . "/Receipt", "POST", $params);
    }

    public function printPurchaseOrder($purchaseOrderNumber, $printLayout)
    {
        $params = [
            'PurchaseOrderNumber' => $purchaseOrderNumber,
            'ProcessMode' => '0',
            'PrintDestination' => '2',
            'PrintLayout' => $printLayout
        ];
        return $this->sendRequest("api/PurchaseOrder/Print", "POST", [], $params);
    }

    /**
     * @throws Exception
     */
    public function retrievePurchaseOrder($orderNumber)
    {
        return $this->sendRequest("api/PurchaseOrder/ByNumber/" . $orderNumber, "GET");
    }

    /**
     * @throws Exception
     */
    public function getItemStock($itemCode = null, $warehouse = null, $start = null, $limit = null, $stockDate = null, $changeDate = null)
    {
        $params = array(
            'itemCode' => $itemCode,
            'warehouse' => $warehouse,
            'start' => $start,
            'limit' => $limit,
            'stockDate' => $stockDate,
            'changeDate' => $changeDate
        );
        return $this->sendRequest("api/Stock/Current", "GET", $params);
    }

    /**
     * @throws Exception
     */
    public function sendCustomQuery($query)
    {
        $verificationCode = json_decode($this->sendRequest("api/CustomQuery", "GET", [], $query));
        $verificationCode = $verificationCode->VerificationCode;

        $post = array(
            'query' => $query,
            'verificationCode' => $verificationCode
        );

        return $this->sendRequest("api/CustomQuery", "POST", [], json_encode($post));
    }

    /**
     * @throws Exception
     */
    public function createItem($data)
    {
        return $this->sendRequest("api/Item", "POST", [], $data);
    }

    /**
     * @throws Exception
     */
    public function updateItem($data)
    {
        return $this->sendRequest("api/Item", "PUT", [], $data);
    }
    public function getItemAccountByCode($code)
    {
        return $this->sendRequest("api/ItemAccount/ByItem/" . $code, "GET");
    }

    public function createItemAccount($data)
    {
        return $this->sendRequest("api/ItemAccount", "POST", [], $data);
    }

    public function updateItemAccount($data)
    {
        return $this->sendRequest("api/ItemAccount", "PUT", [], $data);
    }

    /**
     * @throws Exception
     */
    public function newStockCount($itemcode, $quantity, $grtbk, $description = null)
    {
        $data = array(
            'Itemcode' => $itemcode,
            'Warehouse' => '1   ',
            'Quantity' => $quantity,
            'Description' => $description,
            'GLAccountCost' => $grtbk
        );

        return $this->sendRequest("api/Stock", "POST", [], $data);
    }


    /**
     * PRICELIST
     * These function can be used the get, update or create a pricelist.
     */

    /**
     * Get PriceList
     * @throws Exception
     */
    public function getPriceList($itemCode = null, $debtorNumber = null, $modified = null)
    {
        $params = array(
            'itemCode' => $itemCode,
            'debtorNumber' => $debtorNumber,
            'modified' => $modified,
        );

        return $this->sendRequest('api/PriceList', "GET", $params);
    }

    /**
     * Get all staffels from a singular PriceList
     * @throws Exception
     */
    public function getPriceListByCode($code, $start, $take)
    {
        $params = array(
            'code' => $code,
            'start' => $start,
            'take' => $take,
        );

        return $this->sendRequest('api/PriceList/ByCode', "GET", $params);
    }

    /**
     * Get all pricelists that exist in the Exact Globe administration
     * @throws Exception
     */
    public function getAllPriceLists()
    {
        return $this->sendRequest('api/PriceList/GetAll', "GET");
    }

    /**
     * Get item price for debtor
     * @throws Exception
     */
    public function getDebtorItemPrice($itemCode, $debtorNumber, $quantity, $priceDate)
    {
        $params = array(
            'itemCode' => $itemCode,
            'debtorNumber' => $debtorNumber,
            'quantity' => $quantity,
            'priceDate' => $priceDate
        );

        return $this->sendRequest('api/PriceList/ItemPrice', "GET", $params);
    }

    /**
     * Update a PriceList
     * @throws Exception
     */
    public function updatePriceList($data)
    {
        return $this->sendRequest("api/PriceList", "PUT", [], $data);
    }

    /**
     * Create a new PriceList
     * @throws Exception
     */
    public function newPriceList($data)
    {
        return $this->sendRequest("api/PriceList", "POST", [], $data);
    }
    

}






