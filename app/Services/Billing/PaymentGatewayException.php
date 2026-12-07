<?php

namespace App\Services\Billing;

use RuntimeException;

/**
 * A payment provider call failed. The message is safe to show the customer;
 * provider details go to the log.
 */
class PaymentGatewayException extends RuntimeException {}
