<?php

namespace App\Services\Payments;

use RuntimeException;

/** A gateway is not configured, can't be reached, or gave an answer we can't use. */
class PaymentException extends RuntimeException
{
}
