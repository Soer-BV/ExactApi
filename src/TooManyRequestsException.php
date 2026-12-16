<?php

namespace SoerBV\Api;

/**
 * HTTP 429: the server is busy, e.g. the Globe input file is in use. The request was not processed and can be retried after a short pause.
 */
class TooManyRequestsException extends Exception
{
}
