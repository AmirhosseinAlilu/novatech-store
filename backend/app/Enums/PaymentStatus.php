<?php

namespace App\Enums;

/**
 * The state a payment attempt sits in.
 *
 * persisted as a string in `payments.status`. `pending` is the answer while
 * the gateway has not yet returned; `successful`, `failed`, `cancelled` are
 * the terminal states the callback lands it on; `refunded` is a support
 * action's answer, not a gateway's.
 */
enum PaymentStatus: string
{
    case Pending = 'pending';
    case Successful = 'successful';
    case Failed = 'failed';
    case Cancelled = 'cancelled';
    case Refunded = 'refunded';
}
