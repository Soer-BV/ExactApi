<?php

namespace SoerBV\Api;

class Exception extends \Exception
{
    /**
     * Raw response body, when a response was received.
     */
    protected ?string $responseBody;

    public function __construct(string $message = '', int $code = 0, ?\Throwable $previous = null, ?string $responseBody = null)
    {
        parent::__construct($message, $code, $previous);

        $this->responseBody = $responseBody;
    }

    /**
     * HTTP status code of the response, or 0 when no response was received.
     */
    public function getStatusCode(): int
    {
        return $this->getCode();
    }

    public function getResponseBody(): ?string
    {
        return $this->responseBody;
    }
}
