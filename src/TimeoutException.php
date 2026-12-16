<?php

namespace SoerBV\Api;

/**
 * No (timely) response was received. The server may still be processing the request, so do not blindly resend requests that create or change data.
 */
class TimeoutException extends Exception
{
}
