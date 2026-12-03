<?php

namespace App\Exceptions;

use DomainException;

/** A billing request the customer can fix or must be told about (shown as a form error). */
class BillingException extends DomainException {}
